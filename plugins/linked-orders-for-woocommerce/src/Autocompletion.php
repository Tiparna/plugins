<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Completes an order's descendants when the order is completed, where the site turned the setting on.
 *
 * @since   2.0.0
 * @version 2.1.0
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
	 * Each order of the tree, the completed one first, is set to completed with a note, unless it is completed already, is a draft, trashed, cancelled or refunded, or it is not paid and the site did not turn on the setting for those, or a filter decides otherwise. The completed order itself changes only through a filter, and gets a note that names each order left alone for its own state and says why.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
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

		$tree  = tiparna_lowc_get_orders_tree( $order_id ) ?? array();
		$pass  = \array_diff_key( \array_fill_keys( $tree, true ), $this->covered );
		$notes = array();
		try {
			$this->covered += $pass;
			foreach ( $tree as $descendant_id ) {
				$order = tiparna_lowc_get_order_node( $descendant_id )?->get_order();
				if ( \is_null( $order ) ) { // A callback of this pass deleted the order.
					continue;
				}

				$stored = $order->get_status( 'edit' ); // Shops can filter the status and the total they show, so the stored ones decide.
				$note   = match ( true ) {
					'trash' === $stored => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it is in the trash.', 'linked-orders-for-woocommerce' ),
					'cancelled' === $stored => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it is cancelled.', 'linked-orders-for-woocommerce' ),
					'refunded' === $stored => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it has been refunded.', 'linked-orders-for-woocommerce' ),
					\in_array( $stored, array( 'auto-draft', 'draft', 'checkout-draft', 'new' ), true ) => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it is a draft.', 'linked-orders-for-woocommerce' ),
					// WC_Order::needs_payment() answers whether the customer can pay now, so it leaves out an order on hold, and shops filter it for the payment page.
					\in_array( $stored, array( 'pending', 'failed', 'on-hold' ), true ) && 0 < $order->get_total( 'edit' ) && ! Options::get_bool( 'tiparna_lowc_autocomplete_unpaid' ) => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it has not been paid.', 'linked-orders-for-woocommerce' ),
					default => null,
				};

				/**
				 * Filters whether an order of the completed order's tree is completed too, the completed order itself included.
				 *
				 * @since   1.0.0
				 * @version 2.1.0
				 *
				 * @param   bool $should_autocomplete Whether the order is completed, which is false for a draft, for a trashed, cancelled or refunded order, and, unless the site completes unpaid orders too, for one that is pending payment, failed or on hold with a total above 0.
				 * @param   int  $descendant_id       The order's id.
				 */
				$should_autocomplete = apply_filters( 'linked_orders_for_woocommerce/autocompletion/should_autocomplete', \is_null( $note ), $descendant_id );
				if ( true !== $should_autocomplete ) {
					if ( ! \is_null( $note ) ) { // An order that only a site's own filter keeps back needs no word from the plugin.
						$notes[] = \sprintf( $note, \sprintf( '<a href="%s">#%s</a>', esc_url( $order->get_edit_order_url() ), esc_html( $order->get_order_number() ) ) );
					}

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

				// WooCommerce sets an order to pending payment for a status it does not know, and announces the status an order has once more where a shop shows another one. A callback can have set the status without saving the order, so the stored one counts.
				if ( \is_string( $status ) && $node->get_order()->is_valid_status( $status ) && $status !== $node->get_order()->get_base_data()['status'] ) {
					$node->get_order()->update_status( $status, __( 'Status set by Linked Orders\' autocompletion.', 'linked-orders-for-woocommerce' ) );
				}
			}
		} finally {
			$this->covered = \array_diff_key( $this->covered, $pass );
		}

		if ( array() !== $notes ) {
			tiparna_lowc_get_order_node( $order_id )?->get_order()->add_order_note( \implode( "\n", $notes ) );
		}
	}

	// endregion
}
