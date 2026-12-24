<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Migrations;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\LinkedOrders\Linking;
use Tiparna\LinkedOrders\OrderTypes;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Repairs the links between orders that v1 left inconsistent, walking the linked orders by id, 50 per batch.
 *
 * Under the linking lock, a child whose parent no longer loads becomes the root of its own tree, a child its parent does not list joins the parent's children, and a child stored at any other depth than one below its parent moves there with its descendants.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class LinkRepair implements BatchedMigrationStepInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when the linked orders could not be read or a repair does not read back.
	 */
	#[\Override]
	public function process_batch( int $last_id ): ?int {
		global $wpdb;

		list( $table, $column ) = OrderUtil::custom_orders_table_usage_is_enabled() ? array( "{$wpdb->prefix}wc_orders_meta", 'order_id' ) : array( $wpdb->postmeta, 'post_id' );

		$wpdb->flush();
		$ids = \array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT %i FROM %i WHERE meta_key = '_tiparna_lowc_parent' AND %i > %d ORDER BY %i LIMIT 50", $column, $table, $column, $last_id, $column ) ?? '' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wc_get_orders() cannot ask both storages for the orders after an id.
		if ( '' !== $wpdb->last_error ) { // A failed query returns an empty list too, which would end the repair with orders left.
			throw new \RuntimeException( 'The linked orders could not be read.' );
		}

		$owner = wp_generate_uuid4();
		$lock  = Linking::acquire_lock( $owner );
		if ( \is_null( $lock ) ) { // Another request held the lock for the whole wait, so the same batch runs again.
			return $last_id;
		}

		try {
			foreach ( $ids as $id ) {
				$order = $this->load( $id );
				if ( \is_null( $order ) ) {
					continue;
				}

				Linking::refresh_links( $order );
				$order_id = $order->get_id();
				$parent   = $this->get_parent( $order, $this->get_depth( $order ) );
				$depth    = 0;
				if ( ! \is_null( $parent ) ) {
					Linking::refresh_links( $parent );
					$depth    = $this->get_depth( $parent ) + 1;
					$children = $this->get_children( $parent );
					// Two of v1's links at a time could lose a child from its parent's list.
					if ( ! \in_array( $order_id, $this->get_ids( $children ), true ) ) {
						$this->save( $parent, $this->get_depth( $parent ), array( ...$children, $order ) );
						Linking::refresh_links( $parent );
						if ( ! \in_array( $order_id, $this->get_ids( $this->get_children( $parent ) ), true ) ) {
							throw new \RuntimeException( "The order $order_id could not be listed among its parent's children." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
						}
					}
				}

				// A child of an order v1 deleted keeps its depth, and a request killed while it rewrote a tree's depths left some unwritten.
				if ( $this->get_depth( $order ) !== $depth ) {
					$this->store_depths( $order_id, $depth );
				}
			}
		} finally {
			$lock->release( $owner );
		}

		return \count( $ids ) < 50 ? null : \end( $ids );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns an order of a supported type with a registered post type once the plugin has booted, or null.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $id The order's id.
	 *
	 * @return  \WC_Order|null
	 */
	protected function load( mixed $id ): ?\WC_Order {
		$order = \is_int( $id ) ? OrderTypes::get_order( $id ) : null;
		return ! \is_null( $order ) && \in_array( $order->get_type(), tiparna_lowc_get_supported_order_types(), true ) && ! \is_null( get_post_type_object( $order->get_type() ) ) ? $order : null;
	}

	/**
	 * Returns an order's stored depth, 0 where none is stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  int
	 */
	protected function get_depth( \WC_Order $order ): int {
		return \filter_var( $order->get_meta( '_tiparna_lowc_depth' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0;
	}

	/**
	 * Returns the parent an order at a depth names, which only an order below the root has, where it loads.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order.
	 * @param   int       $depth The order's depth.
	 *
	 * @return  \WC_Order|null
	 */
	protected function get_parent( \WC_Order $order, int $depth ): ?\WC_Order {
		return $depth > 0 ? $this->load( \filter_var( $order->get_meta( '_tiparna_lowc_parent' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ) : null;
	}

	/**
	 * Returns the children an order lists that load.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  list<\WC_Order>
	 */
	protected function get_children( \WC_Order $order ): array {
		$ids = $order->get_meta( '_tiparna_lowc_children' );
		$ids = \is_array( $ids ) ? \filter_var( $ids, \FILTER_VALIDATE_INT, \FILTER_REQUIRE_ARRAY | \FILTER_NULL_ON_FAILURE ) : array();

		return \array_values( \array_filter( \array_map( $this->load( ... ), \is_array( $ids ) ? $ids : array() ), static fn ( ?\WC_Order $child ): bool => ! \is_null( $child ) ) );
	}

	/**
	 * Returns the ids of orders.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<\WC_Order> $orders The orders.
	 *
	 * @return  list<int>
	 */
	protected function get_ids( array $orders ): array {
		return \array_map( static fn ( \WC_Order $order ): int => $order->get_id(), $orders );
	}

	/**
	 * Stores an order at a depth with its children, and the parent that depth lets it keep, as v1's node saves it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order       $order    The order.
	 * @param   int             $depth    The order's depth.
	 * @param   list<\WC_Order> $children The order's children.
	 *
	 * @return  void
	 */
	protected function save( \WC_Order $order, int $depth, array $children ): void {
		$order->update_meta_data( '_tiparna_lowc_depth', (string) $depth );
		$order->update_meta_data( '_tiparna_lowc_parent', (string) $this->get_parent( $order, $depth )?->get_id() );
		$order->update_meta_data( '_tiparna_lowc_children', $this->get_ids( $children ) );
		$order->save();
	}

	/**
	 * Stores an order at a depth and each of its descendants one level below its parent, from the leaves up.
	 *
	 * The order itself is stored last, because its depth is what tells the walk that the tree needs a repair. A run stopped before that leaves it as it was, so the next run stores the whole tree again, the descendants with lower ids included, which the walk has passed.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $order_id The order's id.
	 * @param   int $depth    The order's new depth.
	 *
	 * @throws  \RuntimeException Thrown when an order's depth does not read back as stored.
	 *
	 * @return  void
	 */
	protected function store_depths( int $order_id, int $depth ): void {
		$depths  = array( $order_id => $depth );
		$pending = array( $order_id );
		$tree    = array();
		while ( array() !== $pending ) {
			$id    = \array_shift( $pending );
			$order = $this->load( $id );
			if ( \is_null( $order ) ) {
				continue;
			}

			Linking::refresh_links( $order );
			$children    = $this->get_children( $order );
			$tree[ $id ] = array( $order, $children );
			foreach ( $children as $child ) {
				$child_id = $child->get_id();
				if ( ! isset( $depths[ $child_id ] ) ) {
					$depths[ $child_id ] = $depths[ $id ] + 1;
					$pending[]           = $child_id;
				}
			}
		}

		foreach ( \array_reverse( $tree, true ) as $id => list( $order, $children ) ) {
			$this->save( $order, $depths[ $id ], $children );
			Linking::refresh_links( $order );
			if ( $this->get_depth( $order ) !== $depths[ $id ] ) {
				throw new \RuntimeException( "The order $id could not be stored at depth {$depths[ $id ]}." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}
	}

	// endregion
}
