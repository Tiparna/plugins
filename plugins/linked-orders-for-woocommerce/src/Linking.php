<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\Lock;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\LockClaim;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginIdentity;

\defined( 'ABSPATH' ) || exit;

/**
 * Links and unlinks orders, and holds what keeps the links consistent: their stored names, rerooting, depths, the linking lock and the order queries by link.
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
	 * A link reads and rewrites the parent's list of children, so it holds the linking lock and reads both orders' meta from the database under it. WooCommerce logs a save that fails and returns as if it had saved, so the parent lists the child only once the child's parent reads back from the database, and the child is a root again where the parent's list does not.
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
			self::refresh_links( $parent->get_order(), $child->get_order() );
			if ( $child->has_parent() || $child->has_children() || $child->get_order()->get_id() === $parent->get_order()->get_id() ) {
				return new \WP_Error( 'tiparna_lowc_link_refused', \sprintf( /* translators: 1: The order type's singular name. 2: The order number. */ __( '%1$s #%2$s cannot become a child, because it has a parent or children or is the parent itself.', 'linked-orders-for-woocommerce' ), OrderTypes::get_singular_name( $child->get_post_type() ), $child->get_order()->get_order_number() ) );
			}

			$unsaved = null;
			self::store_links( $child->get_order(), $parent->get_depth() + 1, $parent, array() );
			self::refresh_links( $child->get_order() );
			if ( (string) $parent->get_order()->get_id() !== $child->get_order()->get_meta( self::META_PARENT ) ) {
				$unsaved = $child;
			} else {
				self::store_links( $parent->get_order(), $parent->get_depth(), $parent->get_parent(), array( ...$parent->get_children(), $child ) );
				self::refresh_links( $parent->get_order() );
				if ( ! \in_array( $child->get_order()->get_id(), self::parse_child_ids( $parent->get_order()->get_meta( self::META_CHILDREN ) ), true ) ) {
					self::store_links( $child->get_order(), 0, null, array() );
					$unsaved = $parent;
				}
			}

			if ( ! \is_null( $unsaved ) ) {
				return new \WP_Error( 'tiparna_lowc_link_not_saved', \sprintf( /* translators: 1: The order type's singular name. 2: The order number. */ __( '%1$s #%2$s could not be saved.', 'linked-orders-for-woocommerce' ), OrderTypes::get_singular_name( $unsaved->get_post_type() ), $unsaved->get_order()->get_order_number() ) );
			}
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
		do_action( 'linked_orders_for_woocommerce/link/created', $parent->get_order()->get_id(), $child->get_order()->get_id() );
		return true;
	}

	/**
	 * Makes an order the root of its own tree with its descendants below it, then fires linked_orders_for_woocommerce/link/removed, and returns true, or the error that says why it is not a root.
	 *
	 * An unlink rewrites the parent's list of children, so it holds the linking lock and reads the orders' meta from the database under it. It rewrites the order's descendants and its parent's children only once the order reads back as a root, so a refused unlink leaves the tree as it was.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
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

		$parent_id = null;
		try {
			$order = $node->get_order();
			self::refresh_links( $order );
			if ( 0 === $node->get_depth() ) {
				return true;
			}

			$parent    = $node->get_parent();
			$parent_id = \filter_var( $order->get_meta( self::META_PARENT ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE );
			if ( ! self::store_as_root( $order->get_id() ) ) {
				return new \WP_Error( 'tiparna_lowc_link_not_saved', \sprintf( /* translators: 1: The order type's singular name. 2: The order number. */ __( '%1$s #%2$s could not be saved.', 'linked-orders-for-woocommerce' ), OrderTypes::get_singular_name( $node->get_post_type() ), $order->get_order_number() ) );
			}

			if ( ! \is_null( $parent ) ) {
				self::refresh_links( $parent->get_order() );
				$children = \array_filter( $parent->get_children(), static fn ( \Tiparna_LOWC_Order_Node $child ): bool => $child->get_order()->get_id() !== $order->get_id() );
				self::store_links( $parent->get_order(), $parent->get_depth(), $parent->get_parent(), \array_values( $children ) );
			}
		} finally {
			$lock->release( $owner );
		}

		if ( ! \is_null( $parent_id ) ) {
			self::fire_link_removed( $parent_id, $order_id );
		}

		return true;
	}

	/**
	 * Makes each child of an order the root of its own tree, as when the order is deleted for good, then fires linked_orders_for_woocommerce/link/removed for each child stored as a root.
	 *
	 * The children's and their descendants' stored depths decide the depth column, the depth filter and the maximum depth, so the rewrite holds the linking lock, and runs without it only once another request has held it for five seconds. The order is being deleted, so its own list of children stays as it is.
	 *
	 * An order of a type that is switched off can be deleted too, so the children's ids come from its meta rather than from a node, and from its post's meta where nobody registers the type, since WooCommerce loads no such order.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   int $order_id The id of the order.
	 *
	 * @return  void
	 */
	public static function reroot_children( int $order_id ): void {
		$order         = OrderTypes::get_order( $order_id );
		$get_child_ids = static fn (): array => self::parse_child_ids( \is_null( $order ) ? get_post_meta( $order_id, self::META_CHILDREN, true ) : $order->get_meta( self::META_CHILDREN ) );
		if ( array() === $get_child_ids() ) {
			return;
		}

		$owner    = wp_generate_uuid4();
		$lock     = self::acquire_lock( $owner );
		$rerooted = array();
		try {
			if ( ! \is_null( $order ) ) {
				self::refresh_links( $order );
			}

			foreach ( $get_child_ids() as $child_id ) {
				$child = tiparna_lowc_get_order_node( $child_id )?->get_order();
				if ( (string) $order_id === $child?->get_meta( self::META_PARENT ) && self::store_as_root( $child_id ) ) {
					$rerooted[] = $child_id;
				}
			}
		} finally {
			if ( ! \is_null( $lock ) ) {
				$lock->release( $owner );
			}
		}

		foreach ( $rerooted as $child_id ) {
			self::fire_link_removed( $order_id, $child_id );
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
	 * Reads orders' meta again from the database, past WooCommerce's order-tables data caching.
	 *
	 * This request may hold an order as loaded before another request changed its links, and the caching answers even a forced read from that load, so the reads run with the caching off, and the saves that follow, with it back on, clear what it kept.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order ...$orders The orders.
	 *
	 * @return  void
	 */
	public static function refresh_links( \WC_Order ...$orders ): void {
		$no_data_caching = static fn (): string => 'no';
		add_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching, \PHP_INT_MAX );
		try {
			foreach ( $orders as $order ) {
				$order->read_meta_data( true );
			}
		} finally {
			remove_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching, \PHP_INT_MAX );
		}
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
	 * Stores an order's depth, parent and children in its meta, as v1 stored them, and saves the order.
	 *
	 * A parent or child that has no node stays stored, because its order type may be switched off for a while, as when the plugin that registers it is inactive, and the link has to be there once the type is back. Whatever reads the links passes over an order without a node, one that was deleted included.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order                      $order       The order.
	 * @param   int                            $depth       The order's depth, 0 for a root.
	 * @param   \Tiparna_LOWC_Order_Node|null  $parent_node The parent's node, or null for a root or to keep the stored parent.
	 * @param   list<\Tiparna_LOWC_Order_Node> $children    The nodes of all children that have one.
	 *
	 * @return  void
	 */
	public static function store_links( \WC_Order $order, int $depth, ?\Tiparna_LOWC_Order_Node $parent_node, array $children ): void {
		$child_ids = \array_map( static fn ( \Tiparna_LOWC_Order_Node $child ): int => $child->get_order()->get_id(), $children );
		$others    = \array_diff( self::parse_child_ids( $order->get_meta( self::META_CHILDREN ) ), $child_ids );
		$nodeless  = \array_filter( $others, static fn ( int $id ): bool => \is_null( tiparna_lowc_get_order_node( $id ) ) );

		$order->update_meta_data( self::META_DEPTH, (string) $depth );
		if ( 0 === $depth || ! \is_null( $parent_node ) ) {
			$order->update_meta_data( self::META_PARENT, (string) $parent_node?->get_order()->get_id() );
		}

		$order->update_meta_data( self::META_CHILDREN, array( ...$nodeless, ...$child_ids ) );
		$order->save();
	}

	/**
	 * Returns the ids in a stored list of children, without what is no id, or none for a value that is no list.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   mixed $stored The value an order's meta holds under META_CHILDREN.
	 *
	 * @return  list<int>
	 */
	public static function parse_child_ids( mixed $stored ): array {
		return \is_array( $stored ) ? \array_values( \array_filter( \filter_var( $stored, \FILTER_VALIDATE_INT, \FILTER_REQUIRE_ARRAY | \FILTER_NULL_ON_FAILURE ), \is_int( ... ) ) ) : array();
	}

	// endregion

	// region HELPERS

	/**
	 * Stores an order as the root of its tree and each descendant one level below its parent, and returns false when the order's depth does not read back as stored.
	 *
	 * The caller holds the linking lock, or has waited for it in vain. WooCommerce logs a save that fails and returns as if it had saved, so the order's depth reads back before any descendant is rewritten, and one that does not leaves them as they were.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   int $order_id The id of the order.
	 *
	 * @return  bool
	 */
	protected static function store_as_root( int $order_id ): bool {
		$depths  = array( $order_id => 0 );
		$pending = array( $order_id );
		while ( array() !== $pending ) {
			$id   = \array_shift( $pending );
			$node = tiparna_lowc_get_order_node( $id );
			if ( \is_null( $node ) ) {
				if ( $order_id === $id ) {
					return false;
				}

				continue;
			}

			$order = $node->get_order();
			self::refresh_links( $order );
			self::store_links( $order, $depths[ $id ], null, $node->get_children() );
			if ( $order_id === $id ) {
				self::refresh_links( $order );
				if ( 0 !== \filter_var( $order->get_meta( self::META_DEPTH ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ) {
					return false;
				}
			}

			foreach ( $node->get_children() as $child ) {
				$child_id = $child->get_order()->get_id();
				if ( ! isset( $depths[ $child_id ] ) ) {
					$depths[ $child_id ] = $depths[ $id ] + 1;
					$pending[]           = $child_id;
				}
			}
		}

		return true;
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
