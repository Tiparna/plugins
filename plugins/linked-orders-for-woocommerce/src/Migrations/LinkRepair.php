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
 * Under the linking lock, a child whose parent no longer exists becomes the root of its own tree, a child its parent does not list joins the parent's children, and a child stored at any other depth than one below its parent moves there with its descendants.
 *
 * An order that exists but does not load, such as one whose type belongs to a plugin that is inactive at the moment, keeps its links, which have to be there once the type is back.
 *
 * @since   2.0.0
 * @version 2.1.0
 */
final class LinkRepair implements BatchedMigrationStepInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.1.0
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

				$this->refresh( $order );
				$order_id  = $order->get_id();
				$parent_id = $this->get_parent_id( $order, $this->get_depth( $order ) );
				$parent    = $this->load( $parent_id );
				if ( ! \is_null( $parent_id ) && \is_null( $parent ) ) { // The parent's type is switched off, so its depth and children cannot be read.
					continue;
				}

				$depth = 0;
				if ( ! \is_null( $parent ) ) {
					$this->refresh( $parent );
					$depth     = $this->get_depth( $parent ) + 1;
					$child_ids = $this->get_child_ids( $parent );
					// Two of v1's links at a time could lose a child from its parent's list.
					if ( ! \in_array( $order_id, $child_ids, true ) ) {
						$this->save( $parent, $this->get_depth( $parent ), array( ...$child_ids, $order_id ) );
						$this->refresh( $parent );
						if ( ! \in_array( $order_id, $this->get_child_ids( $parent ), true ) ) {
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
	 * @version 2.1.0
	 *
	 * @param   mixed $id The order's id.
	 *
	 * @throws  \RuntimeException Thrown when the order cannot be read.
	 *
	 * @return  \WC_Order|null
	 */
	protected function load( mixed $id ): ?\WC_Order {
		$order = \is_int( $id ) ? $this->read( $id, OrderTypes::get_order( ... ) ) : null;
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
	 * Returns whether an order exists, whether or not it loads.
	 *
	 * WooCommerce reads the type of an order from its row, so it answers for a type nobody registers too.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   int $id The order's id.
	 *
	 * @throws  \RuntimeException Thrown when the order's row cannot be read.
	 *
	 * @return  bool
	 */
	protected function exists( int $id ): bool {
		return 0 !== $id && \is_string( $this->read( $id, static fn ( int $id ): ?string => OrderUtil::get_order_type( $id ) ?: null ) ); // On the posts storage, WordPress reads the global post for 0 and returns false for a missing one.
	}

	/**
	 * Reads an order's links again from the database.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @throws  \RuntimeException Thrown when the links cannot be read.
	 *
	 * @return  void
	 */
	protected function refresh( \WC_Order $order ): void {
		$this->read(
			$order->get_id(),
			static function () use ( $order ): null {
				Linking::refresh_links( $order );
				return null;
			}
		);
	}

	/**
	 * Returns what a callback reads of an order, or null where the database holds nothing.
	 *
	 * A failed query finds nothing either, and the repair would then pass over the order or drop links for good.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @global  array<mixed>|null $EZSQL_ERROR The errors of this request's queries.
	 *
	 * @template TValue
	 *
	 * @param   int                      $id   The order's id.
	 * @param   \Closure( int ): ?TValue $read The callback, which takes the id.
	 *
	 * @throws  \RuntimeException Thrown when the query failed.
	 *
	 * @return  TValue|null
	 */
	protected function read( int $id, \Closure $read ): mixed {
		global $EZSQL_ERROR;

		$errors = \count( (array) $EZSQL_ERROR ); // WooCommerce can log a failed read into the database, which clears the connection's last error.
		$value  = $read( $id );
		if ( \is_null( $value ) && \count( (array) $EZSQL_ERROR ) > $errors ) {
			throw new \RuntimeException( "The order $id could not be read." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
		}

		return $value;
	}

	/**
	 * Returns the id of the parent an order at a depth names, which only an order below the root has, where that parent exists.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order $order The order.
	 * @param   int       $depth The order's depth.
	 *
	 * @return  int|null
	 */
	protected function get_parent_id( \WC_Order $order, int $depth ): ?int {
		$id = $depth > 0 ? \filter_var( $order->get_meta( '_tiparna_lowc_parent' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) : null;
		return \is_int( $id ) && $this->exists( $id ) ? $id : null;
	}

	/**
	 * Returns the ids of the children an order lists that exist.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  list<int>
	 */
	protected function get_child_ids( \WC_Order $order ): array {
		return \array_values( \array_filter( Linking::parse_child_ids( $order->get_meta( '_tiparna_lowc_children' ) ), $this->exists( ... ) ) );
	}

	/**
	 * Stores an order at a depth with its children, and the parent that depth lets it keep, as v1's node saves it.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   \WC_Order $order     The order.
	 * @param   int       $depth     The order's depth.
	 * @param   list<int> $child_ids The ids of the order's children.
	 *
	 * @return  void
	 */
	protected function save( \WC_Order $order, int $depth, array $child_ids ): void {
		$order->update_meta_data( '_tiparna_lowc_depth', (string) $depth );
		$order->update_meta_data( '_tiparna_lowc_parent', (string) $this->get_parent_id( $order, $depth ) );
		$order->update_meta_data( '_tiparna_lowc_children', $child_ids );
		$order->save();
	}

	/**
	 * Stores an order at a depth and each of its descendants one level below its parent, from the leaves up.
	 *
	 * The order itself is stored last, because its depth is what tells the walk that the tree needs a repair. A run stopped before that leaves it as it was, so the next run stores the whole tree again, the descendants with lower ids included, which the walk has passed.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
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

			$this->refresh( $order );
			$child_ids   = $this->get_child_ids( $order );
			$tree[ $id ] = array( $order, $child_ids );
			foreach ( $child_ids as $child_id ) {
				if ( ! isset( $depths[ $child_id ] ) ) {
					$depths[ $child_id ] = $depths[ $id ] + 1;
					$pending[]           = $child_id;
				}
			}
		}

		foreach ( \array_reverse( $tree, true ) as $id => list( $order, $child_ids ) ) {
			$this->save( $order, $depths[ $id ], $child_ids );
			$this->refresh( $order );
			if ( $this->get_depth( $order ) !== $depths[ $id ] ) {
				throw new \RuntimeException( "The order $id could not be stored at depth {$depths[ $id ]}." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}
	}

	// endregion
}
