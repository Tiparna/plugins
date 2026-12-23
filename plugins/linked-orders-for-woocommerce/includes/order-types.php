<?php declare( strict_types=1 );
/**
 * Tells which order types can be linked and which statuses allow a new child.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\LinkedOrders
 */

use Tiparna\LinkedOrders\OrderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the order types whose orders can be linked.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @return  string[]
 */
function tiparna_lowc_get_supported_order_types(): array {
	/**
	 * Filters the order types whose orders can be linked.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @param   string[] $types The order types.
	 */
	return apply_filters( 'linked_orders_for_woocommerce/post_type/supported_order_types', array( 'shop_order' ) );
}

/**
 * Returns whether an order is of a type that can be linked, or null when it is not an order or the plugin has not booted.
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
function tiparna_lowc_is_supported_order( mixed $order ): ?bool {
	if ( false === $order ) { // wc_get_order() reads the global post for false.
		return null;
	}

	$order = OrderTypes::get_order( $order );
	return $order instanceof WC_Order ? in_array( $order->get_type(), tiparna_lowc_get_supported_order_types(), true ) : null;
}

/**
 * Returns the statuses, without their 'wc-' prefix, that an order must have for a child to be created from it.
 *
 * Until the plugin has booted, the filter starts from no statuses.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   string        $order_type Optional. The order type, which the order's type replaces when an order is given. Default is 'shop_order'.
 * @param   WC_Order|null $order      Optional. The order the child would be created from. Default is null.
 *
 * @return  string[]
 */
function tiparna_lowc_get_valid_statuses_for_new_child( string $order_type = 'shop_order', ?WC_Order $order = null ): array {
	$statuses   = OrderTypes::get_statuses();
	$order_type = is_null( $order ) ? $order_type : $order->get_type();

	/**
	 * Filters the statuses an order must have for a child to be created from it.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @param   string[]      $statuses   The statuses, without their 'wc-' prefix.
	 * @param   string        $order_type The order type.
	 * @param   WC_Order|null $order      The order the child would be created from.
	 */
	return apply_filters( 'linked_orders_for_woocommerce/post_type/valid_statuses_for_new_child', $statuses, $order_type, $order );
}
