<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Admin;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Accepts a quote for a customer who said yes by phone or email, from a button in the quote's editor.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuoteAcceptance implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The admin-post action that accepts a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string ACTION = 'tiparna_qrwc_accept_quote';

	/**
	 * The start of the nonce action that guards an acceptance, which ends in the quote's id, so that one quote's link accepts no other.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string NONCE = 'tiparna_accept_quote_';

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
		add_action( 'admin_post_' . self::ACTION, array( $this, 'accept_quote' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Prints the button in the actions box of a quote that can be accepted, for a user who may create orders.
	 *
	 * It is a link of its own, because WooCommerce's editor saves its whole form first, which works out the totals again and puts back the status the quote had when the editor was opened.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $quote_id The edited quote's id.
	 *
	 * @return  void
	 */
	public function render_button( int $quote_id ): void {
		$quote = OrderType::get_quote( $quote_id );
		if ( \is_null( $quote ) || OrderType::STATUS_WAITING !== $quote->get_customer_status() || ! Permissions::can_create_orders() ) {
			return;
		}

		$url = add_query_arg(
			array(
				'action'     => self::ACTION,
				'quote_id'   => $quote_id,
				'offer_hash' => $quote->get_offer_hash(),
				'_wpnonce'   => wp_create_nonce( self::NONCE . $quote_id ),
			),
			admin_url( 'admin-post.php' )
		);
		?>
		<li class="wide">
			<a class="button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Accept for the customer', 'quote-requests-for-woocommerce' ); ?></a>
		</li>
		<?php
	}

	/**
	 * Accepts the quote as the editor showed it and opens its order, or returns to the quote with a notice that says why it was not accepted.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  never
	 */
	public function accept_quote(): never {
		$quote_id = \filter_var( wp_unslash( $_GET['quote_id'] ?? '' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0;
		check_admin_referer( self::NONCE . $quote_id );

		$quote = OrderType::get_quote( $quote_id );
		if ( \is_null( $quote ) || ! current_user_can( 'edit_shop_order', $quote_id ) || ! Permissions::can_create_orders() ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- The meta capability of WooCommerce's order type.
			wp_die( esc_html__( 'You may not accept this quote.', 'quote-requests-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$order = tiparna_qrwc_accept_quote( $quote_id, array( 'offer_hash' => \is_string( $_GET['offer_hash'] ?? null ) ? sanitize_key( $_GET['offer_hash'] ) : '' ) );
		if ( is_wp_error( $order ) ) {
			/* translators: %s: Why the quote was not accepted. */
			$this->notices->add( new Notice( 'quote-not-accepted', esc_html( \sprintf( __( 'The quote was not accepted: %s', 'quote-requests-for-woocommerce' ), $order->get_error_message() ) ) ) );
			wp_safe_redirect( $quote->get_edit_order_url() );
			exit;
		}

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	// endregion
}
