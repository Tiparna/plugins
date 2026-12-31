<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows a quote to a customer without an account, on the shop's page that holds the plugin's block or v1's shortcode.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuotePage implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The nonce action of the form that looks up a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string LOOKUP_ACTION = 'tiparna-qrwc-lookup';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Templates $templates The renderer of the plugin's templates.
	 */
	public function __construct( protected Templates $templates ) {}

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
		if ( \is_null( WC()->session ) ) { // The editor's preview has no visitor.
			return $this->wrap( $this->templates->render( 'quote-lookup', $this->get_lookup_args( '', '' ) ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A link carries the quote's key in place of a nonce.
		$is_lookup = \is_string( $_POST['_wpnonce'] ?? null ) && false !== wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), self::LOOKUP_ACTION );
		$request   = $is_lookup ? $_POST : $_GET;
		$number    = \is_string( $request['quote_id'] ?? null ) ? \ltrim( sanitize_text_field( wp_unslash( $request['quote_id'] ) ), '#' ) : '';
		$email     = \is_string( $request['quote_email'] ?? null ) ? sanitize_email( sanitize_text_field( wp_unslash( $request['quote_email'] ) ) ) : '';
		$key       = \is_string( $_GET['quote_key'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['quote_key'] ) ) : null;
		// phpcs:enable

		$quote  = OrderType::get_quote( $is_lookup ? $this->find_quote_id( $number ) : \filter_var( $number, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0 );
		$access = $is_lookup ? Permissions::get_access( $quote, '', $email ) : Permissions::get_access( $quote, $key ?? '' );
		$output = wc_print_notices( true );
		if ( $is_lookup || ! \is_null( $key ) || QuoteAccess::None !== $access ) {
			$output .= $this->templates->render_quote( $quote, $access );
		}

		if ( QuoteAccess::None === $access ) {
			$output .= $this->templates->render( 'quote-lookup', $this->get_lookup_args( $number, $email ) );
		}

		return $this->wrap( $output );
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

	/**
	 * Returns the variables of the form's template.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $number The number that fills in the form.
	 * @param   string $email  The email address that fills in the form.
	 *
	 * @return  array<string, string>
	 */
	protected function get_lookup_args( string $number, string $email ): array {
		return array(
			'number'       => $number,
			'email'        => $email,
			'button_class' => Templates::get_button_class(),
		);
	}

	/**
	 * Returns a page's contents in the element that WooCommerce's styles and the plugin's class names start from.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $contents The contents.
	 *
	 * @return  string
	 */
	protected function wrap( string $contents ): string {
		return '<div class="woocommerce tiparna-quote-requests">' . $contents . '</div>';
	}

	// endregion
}
