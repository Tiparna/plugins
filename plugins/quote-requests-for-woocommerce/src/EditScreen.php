<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Takes out of a quote's editor what only an order can have, and offers the statuses the quote can take.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class EditScreen implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The quote whose status field WooCommerce prints, if any.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     \Tiparna_QRWC_Quote|null
	 */
	protected ?\Tiparna_QRWC_Quote $printed_quote = null;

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
		add_action( 'add_meta_boxes', array( $this, 'remove_meta_boxes' ), 999, 2 );
		add_filter( 'woocommerce_admin_order_should_render_refunds', array( $this, 'hide_refunds' ), 10, 3 );
		add_filter( 'woocommerce_order_actions', array( $this, 'remove_order_actions' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_payment_info', array( $this, 'start_status_field' ), 999 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'end_status_field' ), 1 );
	}

	// endregion

	// region HOOKS

	/**
	 * Removes the boxes of an order's downloads and of the visit that led to it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $screen_id     The editor's screen id, which is the post type where orders are stored as posts.
	 * @param   mixed  $post_or_order The edited post or order.
	 *
	 * @return  void
	 */
	public function remove_meta_boxes( string $screen_id, mixed $post_or_order ): void {
		if ( ! \is_null( OrderType::get_quote( $post_or_order ) ) ) {
			remove_meta_box( 'woocommerce-order-downloads', $screen_id, 'normal' );
			remove_meta_box( 'woocommerce-order-source-data', $screen_id, 'side' );
		}
	}

	/**
	 * Hides the refund button of a quote, which nobody pays.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool      $render   Whether WooCommerce prints the button.
	 * @param   int       $order_id The order's id.
	 * @param   \WC_Order $order    The order.
	 *
	 * @return  bool
	 */
	public function hide_refunds( bool $render, int $order_id, \WC_Order $order ): bool {
		return $render && ! $order instanceof \Tiparna_QRWC_Quote;
	}

	/**
	 * Removes WooCommerce's order actions from a quote: two emails about an order and the permissions for its downloads.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $actions The label of each action by its name.
	 * @param   \WC_Order|null        $order   Optional. The order. Default is none, since other plugins apply the filter with the actions alone.
	 *
	 * @return  array<string, string>
	 */
	public function remove_order_actions( array $actions, ?\WC_Order $order = null ): array {
		return $order instanceof \Tiparna_QRWC_Quote ? \array_diff_key( $actions, \array_flip( array( 'send_order_details', 'send_order_details_admin', 'regenerate_download_permissions' ) ) ) : $actions;
	}

	/**
	 * Hooks the limit on the statuses before WooCommerce prints a quote's status field.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The edited order.
	 *
	 * @return  void
	 */
	public function start_status_field( \WC_Order $order ): void {
		$this->printed_quote = OrderType::get_quote( $order );
		if ( ! \is_null( $this->printed_quote ) ) {
			add_filter( 'wc_order_statuses', array( $this, 'limit_statuses' ), 999 );
		}
	}

	/**
	 * Gives WooCommerce its whole list of statuses back once it printed the status field.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function end_status_field(): void {
		remove_filter( 'wc_order_statuses', array( $this, 'limit_statuses' ), 999 );
	}

	/**
	 * Limits the statuses to the printed quote's own and those staff can give it now, which never include that the customer accepted it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $statuses The label of each status by the status with its 'wc-' prefix.
	 *
	 * @return  array<string, string>
	 */
	public function limit_statuses( array $statuses ): array {
		$quote = $this->printed_quote;
		if ( \is_null( $quote ) ) {
			return $statuses;
		}

		// A new quote has yet to go to a customer, so nothing can have ended it.
		$present = "wc-{$quote->get_status( 'edit' )}";
		$quotes  = OrderType::get_statuses();
		$endings = isset( $quotes[ $present ] ) ? array() : array( OrderType::STATUS_EXPIRED, OrderType::STATUS_REJECTED, OrderType::STATUS_CANCELLED );
		$offered = \array_filter(
			$quotes,
			static function ( string $status ) use ( $quote, $present, $endings ): bool {
				$name = OrderUtil::remove_status_prefix( $status );
				return $present === $status || ( ! \in_array( $name, array( OrderType::STATUS_ACCEPTED, ...$endings ), true ) && $quote->can_change_status_to( $name ) );
			},
			\ARRAY_FILTER_USE_KEY
		);

		return \array_diff_key( \array_intersect_key( $statuses, array( $present => '' ) ), $offered ) + $offered;
	}

	// endregion
}
