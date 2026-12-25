<?php declare( strict_types=1 );
/**
 * Keeps the names v1 gave its functions, constants and model, for code written against v1.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\LinkedOrders
 */

use Tiparna\LinkedOrders\Migrations;
use Tiparna\LinkedOrders\Options;

defined( 'ABSPATH' ) || exit;

// Code written against v1 type-hints the model under v1's name, which stays an alias of the class.
class_alias( Tiparna_LOWC_Order_Node::class, 'DWS_Order_Node' );

/**
 * The plugin's header values that v1's constants and getters returned, read once per request.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @var     array<string, string>
 */
$tiparna_lowc_header = get_file_data(
	TIPARNA_LOWC_FILE,
	array(
		'Name'        => 'Plugin Name',
		'Version'     => 'Version',
		'RequiresWP'  => 'Requires at least',
		'RequiresPHP' => 'Requires PHP',
	)
);

/**
 * The plugin's untranslated name.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_plugin_name().
 */
define( 'DWS_LOWC_NAME', $tiparna_lowc_header['Name'] );

/**
 * The plugin's version.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_plugin_version().
 */
define( 'DWS_LOWC_VERSION', $tiparna_lowc_header['Version'] );

/**
 * The path of the plugin's main file.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use TIPARNA_LOWC_FILE.
 */
define( 'DWS_LOWC_PATH', TIPARNA_LOWC_FILE );

/**
 * The oldest PHP version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 */
define( 'DWS_LOWC_MIN_PHP', $tiparna_lowc_header['RequiresPHP'] );

/**
 * The oldest WordPress version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 */
define( 'DWS_LOWC_MIN_WP', $tiparna_lowc_header['RequiresWP'] );

unset( $tiparna_lowc_header );

/**
 * Returns the plugin's name, translated once init has fired.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_plugin_name().
 *
 * @return      string
 */
function dws_lowc_name(): string {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_get_plugin_name()' );
	return tiparna_lowc_get_plugin_name();
}

/**
 * Returns the plugin's version.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_plugin_version().
 *
 * @return      string
 */
function dws_lowc_version(): string {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_get_plugin_version()' );
	return tiparna_lowc_get_plugin_version();
}

/**
 * Returns the path of the plugin's main file.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use TIPARNA_LOWC_FILE.
 *
 * @return      string
 */
function dws_lowc_path(): string {
	_deprecated_function( __FUNCTION__, '2.0.0', 'TIPARNA_LOWC_FILE' );
	return DWS_LOWC_PATH;
}

/**
 * Returns the oldest PHP version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @return      string
 */
function dws_lowc_min_php(): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	return DWS_LOWC_MIN_PHP;
}

/**
 * Returns the oldest WordPress version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @return      string
 */
function dws_lowc_min_wp(): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	return DWS_LOWC_MIN_WP;
}

/**
 * Returns a hook name under the plugin's v1 root, its non-empty parts joined with slashes, with spaces and backslashes as underscores, control and non-ASCII bytes stripped and lowercased, as v1 built it.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @param       string               $name  The hook's name.
 * @param       string|array<string> $extra Optional. The name's further parts. Default is none.
 *
 * @return      string
 */
function dws_lowc_get_hook_tag( string $name, mixed $extra = array() ): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	return strtolower( (string) filter_var( str_replace( array( ' ', '\\' ), '_', implode( '/', array_filter( array_merge( array( 'linked_orders_for_woocommerce', $name ), (array) $extra ), 'boolval' ) ) ), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH ) );
}

/**
 * Returns a hook name under one of v1's components, as v1 built it.
 *
 * Its non-empty parts join with slashes, with spaces and backslashes as underscores, control and non-ASCII bytes stripped and lowercased, under the root v1 named the component's hooks under: its id with dashes as underscores.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @param       string               $component_id The v1 component's id.
 * @param       string               $name         The hook's name.
 * @param       string|array<string> $extra        Optional. The name's further parts. Default is none.
 *
 * @return      string
 */
function dws_lowc_get_component_hook_tag( string $component_id, string $name, mixed $extra = array() ): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	return strtolower( (string) filter_var( str_replace( array( ' ', '\\' ), '_', implode( '/', array_filter( array_merge( array( 'linked_orders_for_woocommerce', str_replace( '-', '_', $component_id ), $name ), (array) $extra ), 'boolval' ) ) ), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH ) );
}

/**
 * Returns an order's node, or null when the value names no order of a supported type or the plugin has not booted.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_order_node().
 *
 * @param       mixed $order The order, its post or its id.
 *
 * @return      Tiparna_LOWC_Order_Node|null
 */
function dws_lowc_get_order_node( mixed $order ): ?Tiparna_LOWC_Order_Node {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_get_order_node()' );
	return tiparna_lowc_get_order_node( $order );
}

/**
 * Returns whether an order is at the top of its tree, or null when it has no node, as no order has until the plugin has booted.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_is_root_order().
 *
 * @param       WC_Order|WP_Post|int|string|false|null $order The order or its id.
 *
 * @return      bool|null
 */
function dws_lowc_is_root_order( mixed $order ): ?bool {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_is_root_order()' );
	return tiparna_lowc_is_root_order( $order );
}

/**
 * Links two orders as parent and child, then fires linked_orders_for_woocommerce/link/created, and returns whether they are linked, or null when either order has no node, as no order has until the plugin has booted.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_link_orders().
 *
 * @param       int $parent_id The id of the parent order.
 * @param       int $child_id  The id of the child order.
 *
 * @return      bool|null
 */
function dws_lowc_link_orders( int $parent_id, int $child_id ): ?bool {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_link_orders()' );
	$linked = tiparna_lowc_link_orders( $parent_id, $child_id );
	if ( is_wp_error( $linked ) ) {
		return 'tiparna_lowc_missing_order' === $linked->get_error_code() ? null : false;
	}

	return true;
}

/**
 * Returns the node at the top of an order's tree, or null when the order has no node, as no order has until the plugin has booted.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_root_order().
 *
 * @param       WC_Order|WP_Post|int|string|false|null $order The order or its id.
 *
 * @return      Tiparna_LOWC_Order_Node|null
 */
function dws_lowc_get_root_order( mixed $order ): ?Tiparna_LOWC_Order_Node {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_get_root_order()' );
	return tiparna_lowc_get_root_order( $order );
}

/**
 * Returns the ids of an order and its descendants, each child before the next with its own descendants, or null when the order has no node, as no order has until the plugin has booted.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_orders_tree().
 *
 * @param       WC_Order|WP_Post|int|string|false|null $order The order or its id.
 *
 * @return      int[]|null
 */
function dws_lowc_get_orders_tree( mixed $order ): ?array {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_get_orders_tree()' );
	return tiparna_lowc_get_orders_tree( $order );
}

/**
 * Returns the order types whose orders can be linked.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_supported_order_types().
 *
 * @return      string[]
 */
function dws_lowc_get_supported_order_types(): array {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_get_supported_order_types()' );
	return tiparna_lowc_get_supported_order_types();
}

/**
 * Returns whether an order is of a type that can be linked, or null when it is not an order or the plugin has not booted.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_is_supported_order().
 *
 * @param       WC_Order|WP_Post|int|string|false|null $order The order or its id.
 *
 * @return      bool|null
 */
function dws_lowc_is_supported_order( mixed $order ): ?bool {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_is_supported_order()' );
	return tiparna_lowc_is_supported_order( $order );
}

/**
 * Returns the statuses, without their 'wc-' prefix, that an order must have for a child to be created from it.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_get_valid_statuses_for_new_child().
 *
 * @param       string        $order_type Optional. The order type, which the order's type replaces when an order is given. Default is 'shop_order'.
 * @param       WC_Order|null $order      Optional. The order the child would be created from. Default is null.
 *
 * @return      string[]
 */
function dws_lowc_get_valid_statuses_for_new_child( string $order_type = 'shop_order', ?WC_Order $order = null ): array {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_get_valid_statuses_for_new_child()' );
	return tiparna_lowc_get_valid_statuses_for_new_child( $order_type, $order );
}

/**
 * Creates an order linked as the child of a supported order, with the parent's customer and addresses, and returns its id.
 *
 * As in v1, it returns null when the parent is missing or unsupported, or when the creator is not callable or returns no new order of a supported type.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_lowc_create_linked_child().
 *
 * @param       int                  $parent_id The id of the parent order.
 * @param       array<string, mixed> $args      Optional. The creator's arguments, which also name the creator under 'create_function'. Default is a pending order for the parent's customer, created by wc_create_order().
 *
 * @return      int|WP_Error|null
 */
function dws_lowc_create_linked_child( int $parent_id, array $args = array() ): int|WP_Error|null {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_lowc_create_linked_child()' );
	$child = tiparna_lowc_create_linked_child( $parent_id, $args );
	return is_wp_error( $child ) && in_array( $child->get_error_code(), array( 'tiparna_lowc_missing_order', 'tiparna_lowc_invalid_creator', 'tiparna_lowc_no_new_order' ), true ) ? null : $child;
}

/**
 * Returns the stored value of a setting, or null for a setting that is not stored or a group v1 did not have.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use get_option() on the option the notice names.
 *
 * @param       string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
 * @param       string|null $group    Optional. The field's v1 group, with or without its '-settings' suffix. Default is null.
 *
 * @return      mixed
 */
function dws_lowc_get_raw_setting( string $field_id, ?string $group = null ): mixed {
	$name = Migrations::find_v1_setting( $field_id, $group )['name'] ?? null;
	_deprecated_function( __FUNCTION__, '2.0.0', esc_html( is_null( $name ) ? 'get_option()' : "get_option() on $name" ) );

	return is_null( $name ) ? null : get_option( $name, null );
}

/**
 * Returns the validated value of a setting, through v1's filters, or null for a group v1 did not have.
 *
 * As in v1, a read without a group is filtered even for an id no group maps, so an extension's callback can answer for it.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use get_option() on the option the notice names.
 *
 * @param       string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
 * @param       string|null $group    Optional. The field's v1 group, with or without its '-settings' suffix. Default is null.
 *
 * @return      mixed
 */
function dws_lowc_get_validated_setting( string $field_id, ?string $group = null ): mixed {
	$setting = Migrations::find_v1_setting( $field_id, $group );
	$name    = $setting['name'] ?? null;
	_deprecated_function( __FUNCTION__, '2.0.0', esc_html( is_null( $name ) ? 'get_option()' : "get_option() on $name" ) );

	$value = is_null( $setting ) ? null : Options::read_v1_setting( $setting );
	if ( ! is_null( $group ) ) {
		return $value;
	}

	/**
	 * Filters the validated value of a setting read through the section, after its group's filter, or null for an id no group maps.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use the hook the deprecation notice names.
	 *
	 * @param       mixed  $value    The validated value.
	 * @param       string $field_id The field's v1 id, prefixed with its group and a slash.
	 */
	return apply_filters_deprecated( 'linked_orders_for_woocommerce/settings/get_validated_option_value', array( $value, $field_id ), '2.0.0', Options::get_v1_filter_replacement( $name ) );
}

/**
 * Returns a value validated as the plugin validates the given built-in setting, or the value itself for any other field.
 *
 * @api
 *
 * @since       1.1.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @param       mixed       $value    The value to validate.
 * @param       string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
 * @param       string|null $group    Optional. The field's v1 group, with or without its '-settings' suffix. Default is null.
 *
 * @return      mixed
 */
function dws_lowc_validate_setting( mixed $value, string $field_id, ?string $group = null ): mixed {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	$name = Migrations::find_v1_setting( $field_id, $group )['name'] ?? null;

	return is_null( $name ) ? $value : Options::validate( $name, $value );
}
