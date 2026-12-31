<?php declare( strict_types=1 );
/**
 * Links orders into trees, creates linked children and walks the trees.
 *
 * @since   2.0.0
 * @version 2.1.0
 *
 * @package Tiparna\LinkedOrders
 */

use Tiparna\LinkedOrders\Linking;
use Tiparna\LinkedOrders\OrderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Returns an order's node, or null when the value names no order of a supported type or the plugin has not booted.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   mixed $order The order, its post or its id.
 *
 * @return  Tiparna_LOWC_Order_Node|null
 */
function tiparna_lowc_get_order_node( mixed $order ): ?Tiparna_LOWC_Order_Node {
	try {
		return new Tiparna_LOWC_Order_Node( $order );
	} catch ( InvalidArgumentException $exception ) {
		return null;
	}
}

/**
 * Returns whether an order is at the top of its tree, or null when it has no node, as no order has until the plugin has booted.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   WC_Order|WP_Post|int|string|false|null $order The order or its id.
 *
 * @return  bool|null
 */
function tiparna_lowc_is_root_order( mixed $order ): ?bool {
	$node = tiparna_lowc_get_order_node( $order );
	return is_null( $node ) ? null : 0 === $node->get_depth();
}

/**
 * Links two orders as parent and child, then fires linked_orders_for_woocommerce/link/created.
 *
 * On a failure it returns an error with the code tiparna_lowc_missing_order when either order has no node, as no order has until the plugin has booted, tiparna_lowc_link_refused when the child is the parent or has a parent or children, tiparna_lowc_linking_busy when another request still links orders after five seconds, or tiparna_lowc_link_not_saved when the child's save does not store its parent or the parent's does not store the child. An error is truthy, so compare the answer with true.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.1.0
 *
 * @param   int $parent_id The id of the parent order.
 * @param   int $child_id  The id of the child order.
 *
 * @return  true|WP_Error
 */
function tiparna_lowc_link_orders( int $parent_id, int $child_id ): true|WP_Error {
	return Linking::link( $parent_id, $child_id );
}

/**
 * Makes an order the root of its own tree, its descendants staying below it, and drops it from its parent's children, then fires linked_orders_for_woocommerce/link/removed.
 *
 * It returns true once the order is a root, an order already at the top of its tree included. On a failure it returns an error with the code tiparna_lowc_missing_order when the order has no node, as no order has until the plugin has booted, tiparna_lowc_linking_busy when another request still links orders after five seconds, or tiparna_lowc_link_not_saved when the order's save does not store it as a root. An error is truthy, so compare the answer with true.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   int $child_id The id of the order to unlink from its parent.
 *
 * @return  true|WP_Error
 */
function tiparna_lowc_unlink_order( int $child_id ): true|WP_Error {
	return Linking::unlink( $child_id );
}

/**
 * Creates an order linked as the child of a supported order, with the parent's customer, addresses and currency, and returns its id.
 *
 * The creator must create a new order, because a refused link deletes what it returned, so the function refuses the parent and any order with a parent or children before it changes them. An existing order without links that a creator returns is still deleted when the link gives up waiting for another request's.
 *
 * On a failure it returns an error with the code tiparna_lowc_missing_order when the parent is missing or unsupported or the plugin has not booted, tiparna_lowc_invalid_creator when the creator is not callable, or tiparna_lowc_no_new_order when it returns no such order, the creator's own error when it fails, or tiparna_lowc_link_orders()'s when the link fails, after deleting the child.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.1.0
 *
 * @param   int                  $parent_id The id of the parent order.
 * @param   array<string, mixed> $args      Optional. The creator's arguments, which also name the creator under 'create_function'. Default is a pending order for the parent's customer, created by wc_create_order().
 *
 * @return  int|WP_Error
 */
function tiparna_lowc_create_linked_child( int $parent_id, array $args = array() ): int|WP_Error {
	$parent = OrderTypes::get_order( $parent_id );
	if ( ! $parent instanceof WC_Order || ! in_array( $parent->get_type(), tiparna_lowc_get_supported_order_types(), true ) ) {
		return new WP_Error( 'tiparna_lowc_missing_order', sprintf( /* translators: %d: The order's id. */ __( 'There is no order %d that can be linked.', 'linked-orders-for-woocommerce' ), $parent_id ) );
	}

	$args = wp_parse_args(
		$args,
		array(
			'status'          => 'pending',
			'customer_id'     => $parent->get_customer_id(),
			'created_via'     => 'tiparna-linking',
			'create_function' => 'wc_create_order',
		)
	);

	/**
	 * Filters the arguments a linked child is created with, which name the creator under 'create_function'.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/linked_order/creation_args.
	 *
	 * @param       array<string, mixed> $args   The creator's arguments.
	 * @param       WC_Order             $parent The parent order.
	 */
	$args = apply_filters_deprecated( 'linked_orders_for_woocommerce/create_linked_order_args', array( $args, $parent ), '2.0.0', 'linked_orders_for_woocommerce/linked_order/creation_args' );

	/**
	 * Filters the arguments a linked child is created with, which name the creator under 'create_function'.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $args   The creator's arguments.
	 * @param   WC_Order             $parent The parent order.
	 */
	$args = apply_filters( 'linked_orders_for_woocommerce/linked_order/creation_args', $args, $parent );
	if ( ! is_callable( $args['create_function'] ?? null ) ) {
		$message = __( 'The linked child\'s create_function argument is not callable.', 'linked-orders-for-woocommerce' );
		_doing_it_wrong( __FUNCTION__, esc_html( $message ), '1.0.0' );
		return new WP_Error( 'tiparna_lowc_invalid_creator', $message );
	}

	$child = call_user_func( $args['create_function'], $args );
	if ( is_wp_error( $child ) ) {
		return $child;
	}

	$node = $child instanceof WC_Order ? tiparna_lowc_get_order_node( $child ) : null;
	if ( ! $child instanceof WC_Order || is_null( $node ) || $parent_id === $child->get_id() || $node->has_parent() || $node->has_children() ) {
		$message = __( 'The linked child\'s create_function returned no new order of a supported type.', 'linked-orders-for-woocommerce' );
		_doing_it_wrong( __FUNCTION__, esc_html( $message ), '1.0.0' );
		return new WP_Error( 'tiparna_lowc_no_new_order', $message );
	}

	$child->set_address( $parent->get_address( 'billing' ), 'billing' );
	$child->set_address( $parent->get_address( 'shipping' ), 'shipping' );
	$child->set_currency( $parent->get_currency( 'edit' ) ); // The stored one, since WooCommerce throws for a currency the shop does not list, which a filter can return.
	$child->add_meta_data( Linking::META_CREATED_BY, (string) get_current_user_id() );

	/**
	 * Fires when a linked child has been created, before it is saved and linked.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/linked_order/created.
	 *
	 * @param       WC_Order $child  The child order.
	 * @param       WC_Order $parent The parent order.
	 */
	do_action_deprecated( 'linked_orders_for_woocommerce/created_linked_order', array( $child, $parent ), '2.0.0', 'linked_orders_for_woocommerce/linked_order/created' );

	/**
	 * Fires when a linked child has been created, before it is saved and linked.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   WC_Order $child  The child order.
	 * @param   WC_Order $parent The parent order.
	 */
	do_action( 'linked_orders_for_woocommerce/linked_order/created', $child, $parent );

	$child->save();
	$linked = tiparna_lowc_link_orders( $parent_id, $child->get_id() );
	if ( is_wp_error( $linked ) ) {
		$child->delete( true );
		return $linked;
	}

	return $child->get_id();
}

/**
 * Returns the node at the top of an order's tree, or null when the order has no node, as no order has until the plugin has booted.
 *
 * A root is its own top, and so is a child whose parent was deleted. The walk stops below an order it has already visited, since v1 stored links without refusing a cycle.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   WC_Order|WP_Post|int|string|false|null $order The order or its id.
 *
 * @return  Tiparna_LOWC_Order_Node|null
 */
function tiparna_lowc_get_root_order( mixed $order ): ?Tiparna_LOWC_Order_Node {
	$node    = tiparna_lowc_get_order_node( $order );
	$visited = array();
	while ( ! is_null( $node ) ) {
		$visited[] = $node->get_order()->get_id();
		$parent    = $node->get_parent();
		if ( is_null( $parent ) || in_array( $parent->get_order()->get_id(), $visited, true ) ) {
			break;
		}

		$node = $parent;
	}

	return $node;
}

/**
 * Returns the ids of an order and its descendants, each child before the next with its own descendants, or null when the order has no node, as no order has until the plugin has booted.
 *
 * Each order is listed once, since v1 stored links without refusing a cycle.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   WC_Order|WP_Post|int|string|false|null $order The order or its id.
 *
 * @return  int[]|null
 */
function tiparna_lowc_get_orders_tree( mixed $order ): ?array {
	$node = tiparna_lowc_get_order_node( $order );
	if ( is_null( $node ) ) {
		return null;
	}

	$tree    = array();
	$pending = array( $node );
	while ( array() !== $pending ) {
		$current = array_pop( $pending );
		$id      = $current->get_order()->get_id();
		if ( in_array( $id, $tree, true ) ) {
			continue;
		}

		$tree[]  = $id;
		$pending = array_merge( $pending, array_reverse( $current->get_children() ) );
	}

	return $tree;
}
