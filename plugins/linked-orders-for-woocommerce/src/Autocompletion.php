<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Completes an order's descendants when the order is completed, where the site turned the setting on.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Autocompletion implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The ids of the orders a pass in progress covers, whose completion it already handles.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<int, true>
	 */
	protected array $covered = array();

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
		add_action( 'woocommerce_order_status_completed', array( $this, 'complete_descendants' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Completes an order's descendants.
	 *
	 * Each order of the tree, the completed one first, is set to completed with a note, unless it is trashed, cancelled or refunded or a filter decides otherwise. The completed order itself changes only through a filter.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $order_id The id of the completed order.
	 *
	 * @return  void
	 */
	public function complete_descendants( int $order_id ): void {
		// Completing a descendant fires this hook again, so an order a pass in progress covers starts no pass of its own.
		if ( isset( $this->covered[ $order_id ] ) || ! Options::get_bool( 'tiparna_lowc_autocomplete_descendants' ) ) {
			return;
		}

		$tree = tiparna_lowc_get_orders_tree( $order_id ) ?? array();
		$pass = \array_diff_key( \array_fill_keys( $tree, true ), $this->covered );
		try {
			$this->covered += $pass;
			foreach ( $tree as $descendant_id ) {
				$is_left_alone = tiparna_lowc_get_order_node( $descendant_id )?->get_order()->has_status( array( 'trash', 'cancelled', 'refunded' ) );

				/**
				 * Filters whether an order of the completed order's tree is completed too, the completed order itself included.
				 *
				 * @since   1.0.0
				 * @version 2.0.0
				 *
				 * @param   bool $should_autocomplete Whether the order is completed, which is false for a trashed, cancelled or refunded one.
				 * @param   int  $descendant_id       The order's id.
				 */
				$should_autocomplete = apply_filters( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', false === $is_left_alone, $descendant_id );
				if ( true !== $should_autocomplete ) {
					continue;
				}

				// Read again, since a callback above may have saved the order.
				$node = tiparna_lowc_get_order_node( $descendant_id );
				if ( \is_null( $node ) ) {
					continue;
				}

				/**
				 * Filters the status an order of the completed order's tree is set to, the completed order itself included.
				 *
				 * @since   1.0.0
				 * @version 2.0.0
				 *
				 * @param   string    $status     The status, without its 'wc-' prefix. An unknown one leaves the order as it is.
				 * @param   \WC_Order $descendant The order.
				 */
				$status = apply_filters( 'linked_orders_for_woocommerce/autocompletion/completed_status', 'completed', $node->get_order() );

				// WooCommerce sets an order to pending payment for a status it does not know.
				if ( \is_string( $status ) && $node->get_order()->is_valid_status( $status ) ) {
					$node->get_order()->update_status( $status, __( 'Status set by Linked Orders\' autocompletion.', 'linked-orders-for-woocommerce' ) );
				}
			}
		} finally {
			$this->covered = \array_diff_key( $this->covered, $pass );
		}
	}

	// endregion
}
