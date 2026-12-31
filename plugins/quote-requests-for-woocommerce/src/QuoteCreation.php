<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Automattic\WooCommerce\Enums\OrderStatus;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Creates a quote for an order's customer from a button in the order's editor, as one of WooCommerce's order actions, so the order is saved first.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuoteCreation implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The order action that creates a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string ACTION = 'tiparna_qrwc_create_quote';

	/**
	 * The URL of the editor of each quote the request created, keyed by the id of the order it was created from.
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
	 * @param   AdminNotices       $notices The notices that report a quote that could not be created.
	 * @param   PsrLoggerInterface $logger  The plugin's logger, which records a quote that could not be created.
	 */
	public function __construct(
		protected AdminNotices $notices,
		protected PsrLoggerInterface $logger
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
		add_action( 'woocommerce_order_actions_end', array( $this, 'render_button' ) );
		add_action( 'woocommerce_order_action_' . self::ACTION, array( $this, 'create_quote' ) );
		add_filter( 'woocommerce_redirect_order_location', array( $this, 'redirect_to_quote' ), 10, 2 );
		add_filter( 'redirect_post_location', array( $this, 'redirect_to_quote' ), 10, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Prints the button in the actions box of a stored order, for a user who may create quotes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $order_id The edited order's id.
	 *
	 * @return  void
	 */
	public function render_button( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || $order->has_status( OrderStatus::AUTO_DRAFT ) || ! $this->can_create() ) {
			return;
		}

		?>
		<li class="wide">
			<button type="submit" class="button" name="wc_order_action" value="<?php echo esc_attr( self::ACTION ); ?>"><?php esc_html_e( 'Create quote', 'quote-requests-for-woocommerce' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Creates a quote for the saved order's customer, or reports why there is none, for a user who may create quotes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  void
	 */
	public function create_quote( \WC_Order $order ): void {
		if ( ! $this->can_create() ) {
			return;
		}

		$quote = tiparna_qrwc_create_quote_from_order( $order->get_id(), array( 'created_via' => 'admin' ) );
		if ( ! is_wp_error( $quote ) ) {
			$this->urls[ $order->get_id() ] = $quote->get_edit_order_url();
			return;
		}

		$this->logger->error(
			'No quote was created from order {order}: {reason}',
			array(
				'order'  => $order->get_id(),
				'reason' => $quote->get_error_message(),
			)
		);
		$this->notices->add( new Notice( 'quote-failed', esc_html( \sprintf( /* translators: %s: Why the quote could not be created. */ __( 'No quote was created from this order: %s', 'quote-requests-for-woocommerce' ), $quote->get_error_message() ) ) ) );
	}

	/**
	 * Replaces the address the editor returns to with that of the quote the request created from the order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $location The URL the request redirects to.
	 * @param   int    $order_id The id of the saved order or post.
	 *
	 * @return  string
	 */
	public function redirect_to_quote( string $location, int $order_id ): string {
		return $this->urls[ $order_id ] ?? $location;
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether the current user may create quotes, by the rights WooCommerce asks for before it opens the editor of a new one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected function can_create(): bool {
		return current_user_can( 'publish_shop_orders' ) || current_user_can( 'manage_woocommerce' );
	}

	// endregion
}
