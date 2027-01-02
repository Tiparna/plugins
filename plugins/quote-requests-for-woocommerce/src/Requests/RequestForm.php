<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Customer\Blocks;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Takes what customers do on the page of their request: a changed quantity, a product taken out, and the request itself.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Item from RequestCart
 */
final class RequestForm implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The name of the form's buttons, whose value says what to do: update, send, or remove- with a product's key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string BUTTON = 'tiparna_qrwc_request';

	/**
	 * The nonce's action. WooCommerce binds those that start with its name to the visitor's session, which WordPress does for logged-in users alone.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string ACTION = 'woocommerce-tiparna-qrwc-request';

	/**
	 * The names of the fields that kept the request from being sent, as keys.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, true>
	 */
	protected array $invalid_fields = array();

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestList    $requests Keeps what the customer requests.
	 * @param   RequestSending $sending  Makes the quote of a request.
	 */
	public function __construct(
		protected RequestList $requests,
		protected RequestSending $sending
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'take_request' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns the form's fields by name, as woocommerce_form_field() takes them, each with what the customer entered, or else with what WooCommerce knows of them, as its default.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, array<string, mixed>>
	 */
	public function get_fields(): array {
		$checkout = new RequestCheckout();
		$fields   = $checkout->get_fields();
		foreach ( $fields as $key => $field ) {
			$entered = $_POST[ $key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- The form prints what was typed, whatever its nonce says, and it is cleaned below.

			$fields[ $key ]['default'] = isset( $_POST[ self::BUTTON ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
				? ( \is_string( $entered ) ? sanitize_textarea_field( wp_unslash( $entered ) ) : '' )
				: $checkout->get_value( $key ) ?? $field['default'] ?? '';
			if ( isset( $this->invalid_fields[ $key ] ) ) {
				$fields[ $key ]['class'] = array( ...(array) ( $field['class'] ?? array() ), 'woocommerce-invalid' );

				$fields[ $key ]['custom_attributes']['aria-invalid'] = 'true';
			}
		}

		return $fields;
	}

	// endregion

	// region HOOKS

	/**
	 * Does what the customer pressed on the page's form and leads to the quote of a request that was sent. Otherwise the page shows what came of it, with everything that was typed.
	 *
	 * The page's script gets the block alone, with its messages, because some themes print the messages of a page elsewhere.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function take_request(): void {
		$action = $_POST[ self::BUTTON ] ?? null; // phpcs:ignore WordPress.Security -- Checked below, and compared with literals and the keys of the customer's own products.
		if ( ! \is_string( $action ) || ! RequestPage::is_shown() ) {
			return;
		}

		$url = null;
		if ( false === wp_verify_nonce( \is_string( $_POST['_wpnonce'] ?? null ) ? sanitize_key( $_POST['_wpnonce'] ) : '', self::ACTION ) ) {
			wc_add_notice( esc_html__( 'Nothing was changed or sent because the page was open for too long. Please try again.', 'quote-requests-for-woocommerce' ), 'error' );
		} else {
			$url = $this->change_or_send( $action );
		}

		if ( ! \is_null( $url ) ) {
			wp_safe_redirect( '' === $url ? Options::get_request_page_url() : $url );
			exit;
		}

		if ( wp_is_json_request() ) {
			wp_send_json( array( 'html' => render_block( array( 'blockName' => RequestPage::BLOCK ) + Blocks::EMPTY_BLOCK ) ) );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Changes the products as the form says, and sends the request where the customer pressed Send and every check passes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $action What the customer asked for.
	 *
	 * @return  string|null The address of the request's quote, which is empty where the shop has no page for it, or null where no request was sent.
	 */
	protected function change_or_send( string $action ): ?string {
		$cart = $this->requests->open();
		try {
			$is_as_entered = $this->change_products( $cart, $action );
			$cart->calculate_totals();
			$hides_price = \array_any( $cart->get_products(), static fn ( array $item ): bool => Safeguards::should_hide_price( $item['data'] ) );
			$is_sending  = 'send' === $action && ! $cart->is_empty();
			$values      = $is_sending ? $this->get_valid_values( $cart, $is_as_entered ) : null;
			$quote       = ! $hides_price && ! \is_null( $values ) ? $this->sending->store( $cart, $values ) : null;
		} finally {
			$this->requests->close();
		}

		if ( $hides_price && ! \is_null( $values ) ) {
			$cart = $this->requests->open( with_prices: true );
			try {
				$cart->calculate_totals();
				$quote = $this->sending->store( $cart, $values );
			} finally {
				$this->requests->close();
			}
		}

		if ( ! \is_null( $quote ) ) {
			$url = $quote->get_view_order_url();
			WC()->session->set( RequestList::SENT_KEY, array( $url, self::get_posted_hash() ) );
			$this->sending->announce( $quote );

			return $url;
		}

		// The second press of a double click finds the products gone, and the browser shows its answer alone. It leads to the quote of the first where it sends the same products.
		list( $url, $hash ) = (array) WC()->session->get( RequestList::SENT_KEY ) + array( '', '' );
		return 'send' === $action && ! $is_sending && self::get_posted_hash() === $hash && \is_string( $url ) ? $url : null;
	}

	/**
	 * Takes a product out, or takes over the quantities the customer changed, as far as the stock and other plugins allow. A part of another product stays as long as that one does.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart $cart   The request's products.
	 * @param   string      $action What the customer asked for.
	 *
	 * @return  bool Whether every change of a quantity was accepted.
	 */
	protected function change_products( RequestCart $cart, string $action ): bool {
		$entered = \is_array( $_POST['cart'] ?? null ) ? wc_clean( wp_unslash( $_POST['cart'] ) ) : array(); // phpcs:ignore WordPress.Security -- wc_clean() goes through arrays, and take_request() has checked the nonce.
		$removed = \str_starts_with( $action, 'remove-' ) ? \substr( $action, 7 ) : '';
		$result  = true;
		foreach ( $cart->get_products() as $key => $item ) {
			if ( array() === $cart->get_cart_item( $key ) ) {
				continue; // It was a part of a product that has just left.
			}

			if ( $key === $removed && ! RequestCart::is_part( $item ) ) {
				$cart->remove_cart_item( $key );
				continue;
			}

			$row      = (array) ( $entered[ $key ] ?? array() );
			$quantity = $row['qty'] ?? null;
			if ( ! \is_numeric( $quantity ) ) {
				continue;
			}

			$quantity = apply_filters( 'woocommerce_stock_amount_cart_item', wc_stock_amount( $quantity ), $key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter. @phpstan-ignore argument.type (PHP makes the largest number of a text with more digits, and warns of a float.)
			$quantity = \is_numeric( $quantity ) ? \max( 0, $quantity + 0 ) : $item['quantity']; // A whole zero, also for 0.0, at which alone WooCommerce takes the product out.
			if ( (float) $quantity !== (float) $item['quantity'] && ! $this->change_quantity( $cart, $key, $item, $quantity ) ) {
				$result = false;
			}
		}

		return $result;
	}

	/**
	 * Gives a product another quantity, or leaves it as it was and tells the customer why.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart          $cart     The request's products.
	 * @param   string               $key      The product's key among them.
	 * @param   array<string, mixed> $item     The product as the cart holds it.
	 * @param   int|float            $quantity The new quantity.
	 *
	 * @phpstan-param Item           $item
	 *
	 * @return  bool Whether the product has the new quantity.
	 */
	protected function change_quantity( RequestCart $cart, string $key, array $item, int|float $quantity ): bool {
		$errors = wc_notice_count( 'error' );
		if ( ! (bool) apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $quantity ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
			if ( wc_notice_count( 'error' ) === $errors ) { // The plugin that refuses it can have said why.
				/* translators: %s: product name */
				wc_add_notice( \sprintf( esc_html__( 'The quantity of &ldquo;%s&rdquo; could not be changed.', 'quote-requests-for-woocommerce' ), esc_html( $item['data']->get_name() ) ), 'error' );
			}

			return false;
		}

		$cart->set_quantity( $key, $quantity, false ); // @phpstan-ignore argument.type (WooCommerce takes the decimals that other plugins allow.)
		if ( $quantity < $item['quantity'] ) {
			return true; // Less is always fine, also while another product is short.
		}

		$stock = $item['data']->is_sold_individually()
			/* translators: %s: product name */
			? new \WP_Error( 'sold-individually', \sprintf( __( 'You can only request one of &ldquo;%s&rdquo;.', 'quote-requests-for-woocommerce' ), $item['data']->get_name() ) )
			: $cart->check_cart_item_stock();
		if ( ! is_wp_error( $stock ) ) {
			return true;
		}

		wc_add_notice( wp_kses_post( $stock->get_error_message() ), 'error' );
		$cart->set_quantity( $key, $item['quantity'], false ); // @phpstan-ignore argument.type (WooCommerce takes the decimals that other plugins allow.)

		return false;
	}

	/**
	 * Returns what the customer entered where the request can be sent as it stands, and otherwise tells them why not and returns null.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart $cart          The request's products.
	 * @param   bool        $is_as_entered Whether every change of a quantity was accepted.
	 *
	 * @return  array<string, string>|null
	 */
	protected function get_valid_values( RequestCart $cart, bool $is_as_entered ): ?array {
		if ( ! $is_as_entered || self::get_posted_hash() !== $cart->get_hash() ) {
			wc_add_notice( esc_html__( 'Your request is not sent yet, because its products or prices have changed since you saw them. Please check them and send it again.', 'quote-requests-for-woocommerce' ), 'error' );
			return null;
		}

		$count    = wc_notice_count( 'error' );
		$errors   = new \WP_Error();
		$checkout = new RequestCheckout();
		$values   = $checkout->get_checked_values( $errors );

		/**
		 * Fires while a request is checked before it is sent, for further checks, such as a captcha.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \WP_Error             $errors What is wrong so far. The customer reads each message that is added, and the request stays unsent while there is one. An entry id in the data of an error names the field to mark.
		 * @param   array<string, string> $values What the customer entered, by field.
		 */
		do_action( 'quote_requests_for_woocommerce/request_form/errors', $errors, $values );

		$this->invalid_fields = array();
		foreach ( $errors->get_error_codes() as $code ) {
			$data = (array) $errors->get_error_data( $code );
			if ( \is_string( $data['id'] ?? null ) ) {
				$this->invalid_fields[ $data['id'] ] = true;
			}

			foreach ( $errors->get_error_messages( $code ) as $message ) {
				wc_add_notice( wp_kses_post( $message ), 'error', $data );
			}
		}

		$is_valid = (bool) $cart->check_cart_items(); // A theme can keep its messages back.
		$checkout->check_cart_items(); // Other plugins check their products on it.

		return $is_valid && ! $errors->has_errors() && wc_notice_count( 'error' ) === $count ? $values : null;
	}

	/**
	 * Returns the fingerprint of the products as the customer saw them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	protected static function get_posted_hash(): string {
		return \is_string( $_POST['request_hash'] ?? null ) ? sanitize_key( $_POST['request_hash'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- take_request() has checked it.
	}

	// endregion
}
