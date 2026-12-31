<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Accepts a quote for a customer who said yes by phone or email, from a button in the quote's editor, as one of WooCommerce's order actions, so the quote is saved first.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuoteAcceptance implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The order action that accepts a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string ACTION = 'tiparna_qrwc_accept_quote';

	/**
	 * The URL of the editor of each order the request created, keyed by the id of the quote it was created from.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<int, string>
	 */
	protected array $urls = array();

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   AdminNotices $notices The notices that report a quote that could not be accepted.
	 */
	public function __construct( protected AdminNotices $notices ) {}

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
		add_action( 'woocommerce_order_actions_end', array( $this, 'render_button' ) );
		add_action( 'woocommerce_order_action_' . self::ACTION, array( $this, 'accept_quote' ) );
		add_filter( 'woocommerce_redirect_order_location', array( $this, 'redirect_to_order' ), 10, 2 );
		add_filter( 'redirect_post_location', array( $this, 'redirect_to_order' ), 10, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Prints the button in the actions box of a quote that can be accepted, for a user who may create orders.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $quote_id The edited quote's id.
	 *
	 * @return  void
	 */
	public function render_button( int $quote_id ): void {
		if ( OrderType::STATUS_WAITING !== OrderType::get_quote( $quote_id )?->get_customer_status() || ! Permissions::can_create_orders() ) {
			return;
		}

		?>
		<li class="wide">
			<button type="submit" class="button" name="wc_order_action" value="<?php echo esc_attr( self::ACTION ); ?>"><?php esc_html_e( 'Accept for the customer', 'quote-requests-for-woocommerce' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Accepts the saved quote, or reports why it was not accepted, for a user who may create orders.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $quote The quote.
	 *
	 * @return  void
	 */
	public function accept_quote( \WC_Order $quote ): void {
		if ( ! Permissions::can_create_orders() ) {
			return;
		}

		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		if ( is_wp_error( $order ) ) {
			/* translators: %s: Why the quote was not accepted. */
			$this->notices->add( new Notice( 'quote-not-accepted', esc_html( \sprintf( __( 'The quote was not accepted: %s', 'quote-requests-for-woocommerce' ), $order->get_error_message() ) ) ) );
			return;
		}

		$this->urls[ $quote->get_id() ] = $order->get_edit_order_url();
	}

	/**
	 * Replaces the address the editor returns to with that of the order the request created from the quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $location The URL the request redirects to.
	 * @param   int    $quote_id The id of the saved quote or post.
	 *
	 * @return  string
	 */
	public function redirect_to_order( string $location, int $quote_id ): string {
		return $this->urls[ $quote_id ] ?? $location;
	}

	// endregion
}
