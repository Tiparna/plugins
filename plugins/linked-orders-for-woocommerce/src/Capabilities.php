<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

\defined( 'ABSPATH' ) || exit;

/**
 * Names the plugin's capabilities, the names v1 granted them under, and the roles that receive them.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Capabilities {
	// region FIELDS AND CONSTANTS

	/**
	 * The capability a user needs, beside permission to edit the parent order, to create a linked child order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string CREATE_LINKED_CHILDREN = 'create_tiparna_linked_children';

	/**
	 * The capability a user needs to see any of the plugin's order screens.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SEE_ORDER_LINKS = 'see_tiparna_order_links';

	/**
	 * The capability a user needs, beside the one to see order links, to see the linked orders meta box.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SEE_METABOX = 'see_tiparna_linked_orders_metabox';

	/**
	 * The capability a user needs, beside the one to see order links, to see the depth column, filter and actions of the orders list.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SEE_TABLE_COLUMN = 'see_tiparna_linked_orders_column';

	/**
	 * The capabilities each role receives, as v1 granted them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, list<string>>
	 */
	public const array GRANTS = array(
		'administrator' => array( self::CREATE_LINKED_CHILDREN, self::SEE_ORDER_LINKS, self::SEE_METABOX, self::SEE_TABLE_COLUMN ),
		'shop_manager'  => array( self::CREATE_LINKED_CHILDREN, self::SEE_ORDER_LINKS, self::SEE_METABOX, self::SEE_TABLE_COLUMN ),
	);

	/**
	 * The names v1 granted the capabilities under, each its present name with 'dws' in place of 'tiparna'.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<non-empty-string>
	 */
	public const array V1_NAMES = array( 'create_dws_linked_children', 'see_dws_order_links', 'see_dws_linked_orders_metabox', 'see_dws_linked_orders_column' );

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion
}
