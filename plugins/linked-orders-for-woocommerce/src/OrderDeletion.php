<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Makes the children of an order deleted for good the roots of their own trees, on either order storage.
 *
 * @since   2.0.0
 * @version 2.1.0
 */
final class OrderDeletion implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'woocommerce_before_delete_order', array( $this, 'reroot_children' ) );
		add_action( 'before_delete_post', array( $this, 'reroot_children' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Makes the children of the order being deleted the roots of their own trees. A post that is no order has none.
	 *
	 * The posts storage's orders list and WordPress's scheduled trash emptying delete an order through the posts API, which does not fire woocommerce_before_delete_order, so before_delete_post runs it too. On the order tables, WooCommerce refuses to delete the post of an order that exists.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   int $order_id The id of the order or post being deleted.
	 *
	 * @return  void
	 */
	public function reroot_children( int $order_id ): void {
		Linking::reroot_children( $order_id );
	}

	// endregion
}
