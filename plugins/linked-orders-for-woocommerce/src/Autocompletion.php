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

		$tree           = tiparna_lowc_get_orders_tree( $order_id ) ?? array();
		$covered        = $this->covered; // Holds another tree's orders where a callback of a pass over that tree completed this order.
		$this->covered += \array_fill_keys( $tree, true );
		$notes          = array();
		foreach ( $tree as $descendant_id ) {
			$order = tiparna_lowc_get_order_node( $descendant_id )?->get_order();
			if ( \is_null( $order ) ) { // Deleted since the pass listed the tree.
				continue;
			}

			$note = match ( $order->get_status() ) {
				'trash' => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it is in the trash.', 'linked-orders-for-woocommerce' ),
				'cancelled' => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it is cancelled.', 'linked-orders-for-woocommerce' ),
				'refunded' => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it has been refunded.', 'linked-orders-for-woocommerce' ),
				'auto-draft', 'draft', 'checkout-draft' => /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it is a draft.', 'linked-orders-for-woocommerce' ),
				'pending', 'failed', 'on-hold' => 0 < $order->get_total() && ! Options::get_bool( 'tiparna_lowc_autocomplete_unpaid' ) ? /* translators: %s: The order's number, linked to the order. */ __( 'Linked order %s was not completed, because it has not been paid.', 'linked-orders-for-woocommerce' ) : null, // WC_Order::needs_payment() leaves out an order on hold.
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

			/**
			 * Filters the status an order of the completed order's tree is set to, the completed order itself included.
			 *
			 * @since   1.0.0
			 * @version 2.0.0
			 *
			 * @param   string    $status     The status, without its 'wc-' prefix. An unknown one leaves the order as it is.
			 * @param   \WC_Order $descendant The order.
			 */
			$status = apply_filters( 'linked_orders_for_woocommerce/autocompletion/completed_status', 'completed', $order );

			// WooCommerce sets an order to pending payment for a status it does not know.
			if ( \is_string( $status ) && $order->is_valid_status( $status ) ) {
				$order->update_status( $status, __( 'Status set by Linked Orders\' autocompletion.', 'linked-orders-for-woocommerce' ) );
			}
		}

		$this->covered = $covered;
		if ( array() !== $notes ) {
			tiparna_lowc_get_order_node( $order_id )?->get_order()->add_order_note( \implode( "\n", $notes ) );
		}
	}

	// endregion
}
