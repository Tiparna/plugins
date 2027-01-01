<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Customer\Blocks;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Takes what customers do on the page of their request: a changed quantity, a product taken out, and the request itself.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Item from RequestCart
 *
 * @phpstan-type Field array{label?: string, required?: bool, hidden?: bool, type?: string, validate?: array<string>, maxlength?: int, class?: array<string>, custom_attributes?: array<string, scalar>, default?: mixed, ...}
 * @phpstan-type FilledField Field&array{default: string, ...}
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
	 * The classes that place the fields which the form takes from WooCommerce's billing address, by field. Whether the shop asks for a company and a phone number is WooCommerce's setting.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, string>
	 */
	protected const array BILLING_FIELDS = array(
		'billing_first_name' => 'form-row-first',
		'billing_last_name'  => 'form-row-last',
		'billing_email'      => 'form-row-first',
		'billing_phone'      => 'form-row-last',
		'billing_company'    => 'form-row-wide',
	);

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
	 * Returns the form's fields as woocommerce_form_field() takes them, each with what the customer entered, or else with what their account holds, as its default.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, FilledField>
	 */
	public function get_fields(): array {
		$countries = WC()->countries;
		$billing   = $countries->get_address_fields( $countries->get_base_country(), 'billing_' );
		$fields    = array();
		foreach ( \array_intersect_key( self::BILLING_FIELDS, $billing ) as $key => $class ) {
			$fields[ $key ] = array( 'class' => array( $class ) ) + (array) $billing[ $key ];
		}

		$fields['order_comments'] = array(
			'type'        => 'textarea',
			'label'       => __( 'Your message', 'quote-requests-for-woocommerce' ),
			'description' => '',
			'class'       => array( 'form-row-wide' ),
			'maxlength'   => 5000,
			'input_class' => array( 'tiparna-quote-requests__message-field' ),
		);
		if ( Options::get_bool( 'tiparna_qrwc_requests_ask_shipping_address' ) ) {
			$country = $this->get_value( 'shipping_country' );
			$fields += $countries->get_address_fields( '' === $country ? $countries->get_base_country() : $country, 'shipping_' );
		}

		/**
		 * Filters the fields of the form that sends a request. What a customer enters in them comes with quote_requests_for_woocommerce/quote/before_request.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   array<string, Field> $fields The fields by name, as woocommerce_form_field() takes them. Those whose names start with shipping_ stand below the others, under a heading of their own.
		 */
		$fields = apply_filters( 'quote_requests_for_woocommerce/request_form/fields', $fields ); // @phpstan-ignore parameter.phpDocType (WooCommerce documents no type for its fields.)
		foreach ( $fields as $key => $field ) {
			$fields[ $key ] = array( 'default' => $this->get_value( $key, $field ) ) + $field + array( 'maxlength' => 100 );
			if ( isset( $this->invalid_fields[ $key ] ) ) {
				$fields[ $key ]['class'][] = 'woocommerce-invalid';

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
		$quote = null;
		$cart  = $this->requests->open();
		try {
			$is_as_entered = $this->change_products( $cart, $action );
			$cart->calculate_totals();
			$is_sending = 'send' === $action && ! $cart->is_empty();
			if ( $is_sending ) {
				$fields = $this->get_fields();
				$values = self::get_values( $fields );
				$quote  = $this->can_send( $cart, $fields, $values, $is_as_entered ) ? $this->sending->store( $cart, $values ) : null;
			}
		} finally {
			$this->requests->close();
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
	 * Returns whether the request can be sent as it stands, and otherwise tells the customer why not.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart           $cart          The request's products.
	 * @param   array<string, Field>  $fields        The form's fields by name.
	 * @param   array<string, string> $values        What the customer entered, by field.
	 * @param   bool                  $is_as_entered Whether every change of a quantity was accepted.
	 *
	 * @return  bool
	 */
	protected function can_send( RequestCart $cart, array $fields, array $values, bool $is_as_entered ): bool {
		if ( ! $is_as_entered || self::get_posted_hash() !== $cart->get_hash() ) {
			wc_add_notice( esc_html__( 'Your request is not sent yet, because its products or prices have changed since you saw them. Please check them and send it again.', 'quote-requests-for-woocommerce' ), 'error' );
			return false;
		}

		$this->invalid_fields = array();
		$errors               = new \WP_Error();
		foreach ( $fields as $key => $field ) {
			$label = $field['label'] ?? '';
			/* translators: %s: The label of a field. */
			$label   = \str_starts_with( $key, 'shipping_' ) ? \sprintf( __( 'Shipping address: %s', 'quote-requests-for-woocommerce' ), $label ) : $label;
			$problem = $this->find_problem( $label, $field, $values[ $key ], $values['shipping_country'] ?? '' );
			if ( '' !== $problem ) {
				$this->invalid_fields[ $key ] = true;
				$errors->add( $key, $problem );
			}
		}

		/**
		 * Fires while a request is checked before it is sent, for further checks, such as a captcha.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \WP_Error            $errors What is wrong so far. The customer reads each message that is added, and the request stays unsent while there is one.
		 * @param   array<string, string> $values What the customer entered, by field.
		 */
		do_action( 'quote_requests_for_woocommerce/request_form/errors', $errors, $values );
		foreach ( $errors->get_error_codes() as $code ) {
			foreach ( $errors->get_error_messages( $code ) as $message ) {
				wc_add_notice( wp_kses_post( $message ), 'error', isset( $this->invalid_fields[ $code ] ) ? array( 'id' => $code ) : array() );
			}
		}

		$count    = wc_notice_count( 'error' );
		$is_valid = (bool) $cart->check_cart_items(); // A theme can keep its messages back.
		do_action( 'woocommerce_check_cart_items' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action, on which other plugins check their products.

		return $is_valid && ! $errors->has_errors() && wc_notice_count( 'error' ) === $count;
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

	/**
	 * Returns what the customer has to correct in a field, or an empty string where it is right.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string               $label   What the customer knows the field by.
	 * @param   array<string, mixed> $field   The field.
	 * @param   string               $value   What the customer entered.
	 * @param   string               $country The country of the shipping address, by which its other fields are checked.
	 *
	 * @phpstan-param Field          $field
	 *
	 * @return  string
	 */
	protected function find_problem( string $label, array $field, string $value, string $country ): string {
		$label = '<strong>' . esc_html( $label ) . '</strong>';
		if ( '' === $value ) {
			/* translators: %s: The field's label. */
			return true === ( $field['required'] ?? false ) && true !== ( $field['hidden'] ?? false ) ? \sprintf( __( '%s is a required field.', 'quote-requests-for-woocommerce' ), $label ) : '';
		}

		$states = WC()->countries->get_states( $country );
		$checks = $field['validate'] ?? array();
		return match ( true ) {
			/* translators: 1: The field's label, 2: A number. */
			\mb_strlen( $value ) > ( $field['maxlength'] ?? 0 ) => \sprintf( __( '%1$s can have at most %2$d characters.', 'quote-requests-for-woocommerce' ), $label, $field['maxlength'] ?? 0 ),
			\in_array( 'email', $checks, true ) && false === is_email( $value ),
			\in_array( 'phone', $checks, true ) && ! \WC_Validation::is_phone( $value ),
			\in_array( 'postcode', $checks, true ) && ! \WC_Validation::is_postcode( $value, $country ),
			\in_array( 'state', $checks, true ) && \is_array( $states ) && array() !== $states && ! isset( $states[ $value ] ),
			/* translators: %s: The field's label. */
			'country' === ( $field['type'] ?? '' ) && ! isset( WC()->countries->get_shipping_countries()[ $value ] ) => \sprintf( __( '%s is not valid. Please check it.', 'quote-requests-for-woocommerce' ), $label ),
			default => '',
		};
	}

	/**
	 * Returns what the customer entered, by field.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, FilledField> $fields The form's fields by name.
	 *
	 * @return  array<string, string>
	 */
	protected static function get_values( array $fields ): array {
		$values = \array_map( static fn ( array $field ): string => $field['default'], $fields );
		if ( isset( $values['shipping_postcode'] ) ) {
			$values['shipping_postcode'] = wc_format_postcode( $values['shipping_postcode'], $values['shipping_country'] ?? '' );
		}

		return $values;
	}

	/**
	 * Returns what the customer entered in a field, or what WooCommerce knows of them where the form was not sent yet.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string               $key   The field's name.
	 * @param   array<string, mixed> $field Optional. The field, whose own default counts where WooCommerce knows nothing. Default is one line of text.
	 *
	 * @phpstan-param Field          $field
	 *
	 * @return  string
	 */
	protected function get_value( string $key, array $field = array() ): string {
		if ( ! isset( $_POST[ self::BUTTON ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- It only decides what the form prints.
			$value = WC()->checkout()->get_value( $key ) ?? $field['default'] ?? '';
			return \is_scalar( $value ) ? (string) $value : '';
		}

		$value = $_POST[ $key ] ?? ''; // phpcs:ignore WordPress.Security -- The form prints what was typed, whatever its nonce says, take_request() has checked it before it stores anything, and the value is sanitized below.
		$value = \is_string( $value ) ? wp_unslash( $value ) : '';
		return 'textarea' === ( $field['type'] ?? '' ) ? sanitize_textarea_field( \str_replace( "\r\n", "\n", $value ) ) : sanitize_text_field( $value );
	}

	// endregion
}
