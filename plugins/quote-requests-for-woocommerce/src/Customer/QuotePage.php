<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Quotes\QuoteAccess;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows a quote to a customer without an account, on the shop's page that holds the plugin's block or v1's shortcode.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuotePage implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'template_redirect', array( $this, 'send_headers' ) );
		add_shortcode( 'dws_qrwc_quote_tracking', array( $this, 'render' ) ); // The page of a shop that comes from v1 holds this one.
	}

	// endregion

	// region HOOKS

	/**
	 * Registers the block, which the editor shows as the server renders it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function register_block(): void {
		register_block_type(
			'tiparna-quote-requests/quote',
			array(
				'api_version'     => 3,
				'title'           => __( 'Quote', 'quote-requests-for-woocommerce' ),
				'description'     => __( 'Shows customers the quote whose link they opened, or a form to look one up.', 'quote-requests-for-woocommerce' ),
				'category'        => 'woocommerce',
				'icon'            => 'media-text',
				'supports'        => array(
					'autoRegister' => true,
					'multiple'     => false,
				),
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Keeps the page, and any other whose address carries a quote's key, out of caches, search engines and the addresses that browsers hand on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function send_headers(): void {
		$page = Options::get_tracking_page();
		if ( ! isset( $_GET['quote_key'] ) && ( 0 === $page || ! is_page( $page ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The answer depends on nothing but the parameter's presence.
			return;
		}

		wc_nocache_headers();
		add_filter( 'wp_robots', 'wp_robots_sensitive_page' );
		add_action( 'wp_head', 'wp_strict_cross_origin_referrer' );
	}

	/**
	 * Returns the quote that a link or the form names, as far as the visitor may see it, or the form.
	 *
	 * The links that v1 sent carry the quote's number and the customer's email address, which only fill in the form.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function render(): string {
		// phpcs:disable WordPress.Security.NonceVerification -- A look-up changes nothing, and a link carries the quote's key.
		$is_lookup = isset( $_POST['quote_email'] );
		$number    = \is_string( $_REQUEST['quote_id'] ?? null ) ? \ltrim( sanitize_text_field( wp_unslash( $_REQUEST['quote_id'] ) ), '#' ) : '';
		$email     = \is_string( $_REQUEST['quote_email'] ?? null ) ? sanitize_email( sanitize_text_field( wp_unslash( $_REQUEST['quote_email'] ) ) ) : '';
		$key       = \is_string( $_GET['quote_key'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['quote_key'] ) ) : null;
		// phpcs:enable

		$quote  = OrderType::get_quote( $is_lookup ? $this->find_quote_id( $number ) : $number );
		$access = Permissions::get_access( $quote, $key ?? '', $is_lookup ? $email : '' );
		$output = \is_null( WC()->session ) ? '' : wc_print_notices( true ); // The Site Editor and scheduled jobs render the page too, where WooCommerce loads neither a session nor its notices.
		if ( $is_lookup || ! \is_null( $key ) || QuoteAccess::None !== $access ) {
			$output .= Templates::render_quote( $quote, $access );
		}

		if ( QuoteAccess::None === $access ) {
			$args    = array(
				'number'       => $number,
				'email'        => $email,
				'button_class' => Templates::get_button_class(),
			);
			$output .= Templates::render( 'quote-lookup', $args );
		}

		return '<div class="woocommerce tiparna-quote-requests">' . $output . '</div>';
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the id of the quote with a number, which is the number itself unless another plugin gives quotes numbers of their own.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $number The number a customer entered.
	 *
	 * @return  int
	 */
	protected function find_quote_id( string $number ): int {
		/**
		 * Filters the id of the quote that a customer looks up by its number.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   int    $quote_id The id, or 0 where the number names no quote.
		 * @param   string $number   The number the customer entered, without a leading #.
		 */
		return (int) apply_filters( 'quote_requests_for_woocommerce/quote_lookup/quote_id', \filter_var( $number, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0, $number );
	}

	// endregion
}
