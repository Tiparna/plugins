<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\Lock;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\LockClaim;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginIdentity;

\defined( 'ABSPATH' ) || exit;

/**
 * Links and unlinks orders, and holds what keeps the links consistent: their stored names, rerooting, depths, the linking lock and the maximum depth.
 *
 * @since   2.0.0
 * @version 2.1.0
 */
final class Linking {
	// region FIELDS AND CONSTANTS

	/**
	 * The order meta key that holds an order's depth below its root, 0 for a root.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_DEPTH = '_tiparna_lowc_depth';

	/**
	 * The order meta key that holds the id of an order's parent, empty for a root.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_PARENT = '_tiparna_lowc_parent';

	/**
	 * The order meta key that holds the ids of an order's children.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_CHILDREN = '_tiparna_lowc_children';

	/**
	 * The order meta key that holds the id of the user who created a linked child.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_CREATED_BY = '_tiparna_lowc_created_by';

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

	// region METHODS

	/**
	 * Links two orders as parent and child, then fires linked_orders_for_woocommerce/link/created, and returns true, or the error that says why they are not linked.
	 *
	 * A link reads and rewrites the parent's list of children, so it holds the linking lock and reads both orders' meta from the database under it.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   int $parent_id The id of the parent order.
	 * @param   int $child_id  The id of the child order.
	 *
	 * @return  true|\WP_Error
	 */
	public static function link( int $parent_id, int $child_id ): true|\WP_Error {
		$parent = tiparna_lowc_get_order_node( $parent_id );
		$child  = tiparna_lowc_get_order_node( $child_id );
		if ( \is_null( $parent ) || \is_null( $child ) ) {
			return new \WP_Error( 'tiparna_lowc_missing_order', \sprintf( /* translators: %d: The order's id. */ __( 'There is no order %d that can be linked.', 'linked-orders-for-woocommerce' ), \is_null( $parent ) ? $parent_id : $child_id ) );
		}

		$owner = wp_generate_uuid4();
		$lock  = self::acquire_lock( $owner );
		if ( \is_null( $lock ) ) {
			return new \WP_Error( 'tiparna_lowc_linking_busy', __( 'Another link was being saved at the same time. Try again.', 'linked-orders-for-woocommerce' ) );
		}

		try {
			$parent_order = $parent->get_order();
			$child_order  = $child->get_order();
			self::refresh_links( $parent_order );
			self::refresh_links( $child_order );
			if ( $child->has_parent() || $child->has_children() || $child_id === $parent_id ) {
				return new \WP_Error( 'tiparna_lowc_link_refused', \sprintf( /* translators: 1: The order type's singular name. 2: The order number. */ __( '%1$s #%2$s cannot become a child, because it has a parent or children or is the parent itself.', 'linked-orders-for-woocommerce' ), OrderTypes::get_singular_name( $child->get_post_type() ), $child_order->get_order_number() ) );
			}

			$child_order->update_meta_data( self::META_DEPTH, (string) ( $parent->get_depth() + 1 ) );
			$child_order->update_meta_data( self::META_PARENT, (string) $parent_id );
			$child_order->update_meta_data( self::META_CHILDREN, self::parse_child_ids( $child_order->get_meta( self::META_CHILDREN ) ) ); // A linked order without children stores an empty list.
			$child_order->save();

			$parent_order->update_meta_data( self::META_DEPTH, (string) $parent->get_depth() );
			$parent_order->update_meta_data( self::META_CHILDREN, array( ...self::parse_child_ids( $parent_order->get_meta( self::META_CHILDREN ) ), $child_id ) );
			$parent_order->save();
		} finally {
			$lock->release( $owner );
		}

		/**
		 * Fires once two orders are linked as parent and child.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   int $parent_id The id of the parent order.
		 * @param   int $child_id  The id of the child order.
		 */
		do_action( 'linked_orders_for_woocommerce/link/created', $parent_id, $child_id );
		return true;
	}

	/**
	 * Makes an order the root of its own tree with its descendants below it, then fires linked_orders_for_woocommerce/link/removed, and returns true, or the error that says why it is not a root.
	 *
	 * An unlink rewrites the parent's list of children, so it holds the linking lock and reads the orders' meta from the database under it. It saves the order itself last, so an unlink that was cut short finishes when it runs again.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   int $order_id The id of the order.
	 *
	 * @return  true|\WP_Error
	 */
	public static function unlink( int $order_id ): true|\WP_Error {
		$node = tiparna_lowc_get_order_node( $order_id );
		if ( \is_null( $node ) ) {
			return new \WP_Error( 'tiparna_lowc_missing_order', \sprintf( /* translators: %d: The order's id. */ __( 'There is no order %d that can be linked.', 'linked-orders-for-woocommerce' ), $order_id ) );
		}

		$owner = wp_generate_uuid4();
		$lock  = self::acquire_lock( $owner );
		if ( \is_null( $lock ) ) {
			return new \WP_Error( 'tiparna_lowc_linking_busy', __( 'Another link was being saved at the same time. Try again.', 'linked-orders-for-woocommerce' ) );
		}

		try {
			$order = $node->get_order();
			self::refresh_links( $order );
			if ( 0 === $node->get_depth() ) {
				return true;
			}

			$parent_id = \filter_var( $order->get_meta( self::META_PARENT ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE );
			$parent    = OrderTypes::get_order( $parent_id );
			if ( ! \is_null( $parent ) ) {
				self::refresh_links( $parent );
				$parent->update_meta_data( self::META_CHILDREN, \array_values( \array_diff( self::parse_child_ids( $parent->get_meta( self::META_CHILDREN ) ), array( $order_id ) ) ) );
				$parent->save();
			}

			self::store_depths( $order );
		} finally {
			$lock->release( $owner );
		}

		if ( ! \is_null( $parent_id ) ) {
			self::fire_link_removed( $parent_id, $order_id );
		}

		return true;
	}

	/**
	 * Makes each child of an order the root of its own tree, as when the order is deleted for good, then fires linked_orders_for_woocommerce/link/removed for each.
	 *
	 * The children's and their descendants' stored depths decide the depth column, the depth filter and the maximum depth, so the rewrite holds the linking lock, and runs without it only once another request has held it for five seconds. The order's own list of children stays as it is, since the order is being deleted.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   int $order_id The id of the order.
	 *
	 * @return  void
	 */
	public static function reroot_children( int $order_id ): void {
		$order = OrderTypes::get_order( $order_id );
		if ( \is_null( $order ) || array() === self::parse_child_ids( $order->get_meta( self::META_CHILDREN ) ) ) {
			return;
		}

		$owner = wp_generate_uuid4();
		$lock  = self::acquire_lock( $owner );
		try {
			self::refresh_links( $order );
			$children = self::read_children( $order );
			foreach ( $children as $child ) {
				self::store_depths( $child );
			}
		} finally {
			$lock?->release( $owner );
		}

		foreach ( $children as $child ) {
			self::fire_link_removed( $order_id, $child->get_id() );
		}
	}

	/**
	 * Waits up to five seconds for the lock that serializes changes to links across requests, and returns it once the owner holds it, or null when another request still holds it.
	 *
	 * A change holds the lock for milliseconds, so the next one waits for it rather than refusing at once.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $owner The token that identifies the holder.
	 *
	 * @return  Lock|null
	 */
	public static function acquire_lock( string $owner ): ?Lock {
		$lock     = new Lock( new PluginIdentity( TIPARNA_LOWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'linking', 30 );
		$deadline = \microtime( true ) + 5;
		while ( LockClaim::Busy === $lock->acquire( $owner ) ) {
			if ( \microtime( true ) >= $deadline ) {
				return null;
			}

			\usleep( 50000 );
		}

		return $lock;
	}

	/**
	 * Reads an order's meta again from the database, past WooCommerce's order-tables data caching.
	 *
	 * This request may hold the order as loaded before another request changed its links, and the caching answers even a forced read from that load, so this read runs with the caching off, and the save that follows, with it back on, clears what it kept.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  void
	 */
	public static function refresh_links( \WC_Order $order ): void {
		$no_data_caching = static fn (): string => 'no';
		add_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching );
		$order->read_meta_data( true );
		remove_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching );
	}

	/**
	 * Returns the deepest level a linked order can be created at.
	 *
	 * It reads the stored number inside the settings field's limits, then through v1's filter, which can go below them to stop new children.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  int
	 */
	public static function get_max_depth(): int {
		return Options::get_int( 'tiparna_lowc_max_depth' );
	}

	/**
	 * Returns the ids in a stored list of children, or none where no list is stored.
	 *
	 * An order has no node while its type is switched off, as when the plugin that registers it is inactive, and the link has to be there once the type is back. So whatever rewrites a list starts from the stored ids, and whatever reads it passes over an order that does not load, one that was deleted included.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   mixed $stored The value an order's meta holds under META_CHILDREN.
	 *
	 * @return  list<int>
	 */
	public static function parse_child_ids( mixed $stored ): array {
		return \is_array( $stored ) ? \array_values( wp_parse_id_list( $stored ) ) : array();
	}

	// endregion

	// region HELPERS

	/**
	 * Reads an order's children from the database, leaving out a listed order that names another parent or none.
	 *
	 * One deletion can run the rerooting twice, and a copied or imported order can list orders that are not its own.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  list<\WC_Order>
	 */
	protected static function read_children( \WC_Order $order ): array {
		$children = array();
		foreach ( self::parse_child_ids( $order->get_meta( self::META_CHILDREN ) ) as $child_id ) {
			$child = OrderTypes::get_order( $child_id );
			if ( \is_null( $child ) ) {
				continue;
			}

			self::refresh_links( $child );
			if ( (string) $order->get_id() === $child->get_meta( self::META_PARENT ) ) {
				$children[] = $child;
			}
		}

		return $children;
	}

	/**
	 * Stores an order at a depth, where 0 makes it a root, after each of its descendants one level below its parent.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order $order The order.
	 * @param   int       $depth Optional. The order's depth. Default is 0.
	 *
	 * @return  void
	 */
	protected static function store_depths( \WC_Order $order, int $depth = 0 ): void {
		foreach ( self::read_children( $order ) as $child ) {
			self::store_depths( $child, $depth + 1 );
		}

		$order->update_meta_data( self::META_DEPTH, (string) $depth );
		if ( 0 === $depth ) {
			$order->update_meta_data( self::META_PARENT, '' );
		}

		$order->save();
	}

	/**
	 * Announces a removed link, which its callers do once they have released the linking lock, so a listener can link or unlink in turn.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $parent_id The id of the order that was the parent.
	 * @param   int $child_id  The id of the order that was the child.
	 *
	 * @return  void
	 */
	protected static function fire_link_removed( int $parent_id, int $child_id ): void {
		/**
		 * Fires once an order is no longer the child of another, through an unlink or because the parent is deleted for good.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   int $parent_id The id of the order that was the parent.
		 * @param   int $child_id  The id of the order that was the child.
		 */
		do_action( 'linked_orders_for_woocommerce/link/removed', $parent_id, $child_id );
	}

	// endregion
}
