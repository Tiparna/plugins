<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Quotes\QuoteAccess;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows a quote in blocks that a shop arranges in the editor, on its page for quotes and in the customer's account.
 *
 * The block around the others gets a QuoteView as block context. A block that prints personal data, an answer or a way to pay asks it first whether the visitor is the quote's customer.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuotePage implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The name of the block that shows a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string BLOCK = 'tiparna-quote-requests/quote';

	/**
	 * The parsed block of a quote without blocks of its own, which shows all of them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{blockName: string, attrs: array<string, mixed>, innerBlocks: array<never>, innerHTML: string, innerContent: array<never>}
	 */
	public const array DEFAULT_BLOCK = array( 'blockName' => self::BLOCK ) + Blocks::EMPTY_BLOCK;


	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   LinkSending $links Offers to send the link to a quote again.
	 */
	public function __construct( protected LinkSending $links ) {}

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
		add_filter( 'render_block_context', array( $this, 'add_view' ), 10, 2 );
		add_action( 'template_redirect', array( $this, 'send_headers' ) );
		add_shortcode( 'dws_qrwc_quote_tracking', static fn (): string => render_block( self::DEFAULT_BLOCK ) ); // The page of a shop that comes from v1 holds this one.
	}

	// endregion

	// region HOOKS

	/**
	 * Hands the quote that a link, the form or the account's address names to the blocks inside, as far as the visitor may see it.
	 *
	 * The links that v1 sent carry the quote's number and the customer's email address, which only fill in the form. The account shows what belongs to the account, whatever else its address carries.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \WP $wp The current request.
	 *
	 * @param   array<string, mixed> $context The block's context.
	 * @param   array<string, mixed> $block   The parsed block about to render.
	 *
	 * @return  array<string, mixed>
	 */
	public function add_view( array $context, array $block ): array {
		global $wp;

		if ( self::BLOCK !== $block['blockName'] ) {
			return $context;
		}

		$account_id = $wp->query_vars['view-quote'] ?? null;
		$is_page    = \is_null( $account_id );
		// phpcs:disable WordPress.Security.NonceVerification -- A look-up changes nothing, and a link carries the quote's key.
		$is_lookup = $is_page && isset( $_POST['quote_email'] );
		$number    = \is_string( $_REQUEST['quote_id'] ?? null ) ? \ltrim( sanitize_text_field( wp_unslash( $_REQUEST['quote_id'] ) ), '#' ) : '';
		$email     = \is_string( $_REQUEST['quote_email'] ?? null ) ? sanitize_email( sanitize_text_field( wp_unslash( $_REQUEST['quote_email'] ) ) ) : '';
		$key       = $is_page && \is_string( $_GET['quote_key'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['quote_key'] ) ) : null;
		// phpcs:enable

		$quote       = OrderType::get_quote( $account_id ?? ( $is_lookup ? self::find_quote_id( $number ) : $number ) );
		$access      = Permissions::get_access( $quote, $key ?? '', $is_lookup ? $email : '' );
		$is_customer = ! \is_null( $quote ) && QuoteAccess::Full === $access;
		$visible     = $access->can_see() ? $quote : null;
		$has_asked   = ! $is_page || $is_lookup || ! \is_null( $key );

		$context['tiparna-quote-requests/view'] = new QuoteView(
			quote: $visible,
			number: (string) $visible?->get_order_number(),
			is_customer: $is_customer,
			message: $has_asked || QuoteAccess::None !== $access ? $this->render_message( $quote, $access, $number, $email ) : '',
			notes: $is_customer ? $quote->get_customer_order_notes() : array(), // @phpstan-ignore argument.type (WooCommerce returns comments, unlike its stubs say.)
			lookup: $is_page && QuoteAccess::None === $access ? \compact( 'number', 'email' ) : null
		);
		return $context;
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

	// endregion

	// region METHODS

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
	public static function find_quote_id( string $number ): int {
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

	// region HELPERS

	/**
	 * Renders what the visitor reads in place of what they may not do, with WooCommerce's login form where an account helps, or a button that sends the link where that does.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote|null $quote  The quote, or null where there is none.
	 * @param   QuoteAccess              $access How far the visitor may go.
	 * @param   string                   $number The number the visitor entered.
	 * @param   string                   $email  The email address the visitor entered.
	 *
	 * @return  string
	 */
	protected function render_message( ?\Tiparna_QRWC_Quote $quote, QuoteAccess $access, string $number, string $email ): string {
		$message = $access->get_message();
		$message = '' === $message ? '' : '<p class="tiparna-quote-requests__message">' . esc_html( $message ) . '</p>';
		if ( ! \is_null( $quote ) && \in_array( $access, array( QuoteAccess::LoginToSee, QuoteAccess::LoginToAnswer ), true ) ) {
			\ob_start();
			woocommerce_login_form( array( 'redirect' => remove_query_arg( 'quote_key', $quote->get_view_order_url() ) ) ); // It prints nothing for a visitor who is logged in.
			$message .= \ob_get_clean();
		} elseif ( ! \is_null( $quote ) && QuoteAccess::LinkToAnswer === $access ) {
			$message .= $this->links->render_form( $quote, $number, $email );
		}

		return Blocks::escape_shortcodes( $message );
	}

	// endregion
}
