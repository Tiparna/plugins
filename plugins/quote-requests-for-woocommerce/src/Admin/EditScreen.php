<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Admin;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\Quotes\OrderType;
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
	 * The quote whose status field WooCommerce prints.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     \Tiparna_QRWC_Quote
	 */
	protected \Tiparna_QRWC_Quote $printed_quote;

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
		add_action( 'add_meta_boxes', array( $this, 'remove_meta_boxes' ), 999 );
		add_filter( 'woocommerce_admin_order_should_render_refunds', array( $this, 'hide_refunds' ), 10, 3 );
		add_filter( 'woocommerce_order_actions', array( $this, 'remove_order_actions' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_payment_info', array( $this, 'prepare_data_box' ), 999 );
	}

	// endregion

	// region HOOKS

	/**
	 * Removes the boxes of an order's downloads and of the visit that led to it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $screen_id The editor's screen id, which is the post type where orders are stored as posts.
	 *
	 * @return  void
	 */
	public function remove_meta_boxes( string $screen_id ): void {
		if ( wc_get_page_screen_id( OrderType::NAME ) === $screen_id ) {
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
	 * Hooks the limit on the statuses before WooCommerce prints a quote's status field, and lets staff read the customer's message where the shop's checkout asks for none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The edited order.
	 *
	 * @return  void
	 */
	public function prepare_data_box( \WC_Order $order ): void {
		if ( $order instanceof \Tiparna_QRWC_Quote ) {
			$this->printed_quote = $order;
			add_filter( 'wc_order_statuses', array( $this, 'limit_statuses' ), 999 );
			add_filter( 'woocommerce_enable_order_notes_field', '__return_true', \PHP_INT_MAX ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
		}
	}

	/**
	 * Limits the statuses, for the one read that prints the status field, to the quote's own and those staff can give it now, among them never that the customer accepted it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $statuses The label of each status by the status with its 'wc-' prefix.
	 *
	 * @return  array<string, string>
	 */
	public function limit_statuses( array $statuses ): array {
		remove_filter( 'wc_order_statuses', array( $this, 'limit_statuses' ), 999 );

		$present  = "wc-{$this->printed_quote->get_status( 'edit' )}";
		$quotes   = OrderType::get_statuses();
		$offered  = array();
		$withheld = array( OrderType::STATUS_ACCEPTED );
		if ( ! isset( $quotes[ $present ] ) ) { // A new quote has yet to go to a customer, so nothing can have ended it.
			$offered  = \array_intersect_key( $statuses, array( $present => '' ) );
			$withheld = array( OrderType::STATUS_ACCEPTED, OrderType::STATUS_EXPIRED, OrderType::STATUS_REJECTED, OrderType::STATUS_CANCELLED );
		}

		foreach ( $quotes as $status => $label ) {
			$name = OrderUtil::remove_status_prefix( $status );
			if ( $present === $status || ( ! \in_array( $name, $withheld, true ) && $this->printed_quote->can_change_status_to( $name ) ) ) {
				$offered[ $status ] = $label;
			}
		}

		return $offered;
	}

	// endregion
}
