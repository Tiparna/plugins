<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Migrations;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\LinkedOrders\Linking;
use Tiparna\LinkedOrders\OrderTypes;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Repairs the links between orders that v1 left inconsistent, walking the orders below a root by id, 50 per batch.
 *
 * Under the linking lock, an order whose parent was deleted becomes the root of its own tree, a child its parent does not list joins the parent's children, and a child stored at any other depth than one below its parent moves there. v1 created each child from its parent, so a parent has the lower id and its depth is right before its children's turn comes.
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
	 */
	#[\Override]
	public function process_batch( int $last_id ): ?int {
		global $wpdb;

		list( $table, $column ) = OrderUtil::custom_orders_table_usage_is_enabled() ? array( "{$wpdb->prefix}wc_orders_meta", 'order_id' ) : array( $wpdb->postmeta, 'post_id' );

		$owner = wp_generate_uuid4();
		$lock  = Linking::acquire_lock( $owner );
		if ( \is_null( $lock ) ) { // Another request held the lock for the whole wait, so the same batch runs again.
			return $last_id;
		}

		try {
			$ids = \array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT %i FROM %i WHERE meta_key = '_tiparna_lowc_depth' AND meta_value <> '0' AND %i > %d ORDER BY %i LIMIT 50", $column, $table, $column, $last_id, $column ) ?? '' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wc_get_orders() cannot ask both storages for the orders after an id.
			foreach ( $ids as $id ) {
				$order = OrderTypes::get_order( $id );
				if ( \is_null( $order ) ) {
					continue;
				}

				Linking::refresh_links( $order );
				$parent_id = (int) \filter_var( $order->get_meta( '_tiparna_lowc_parent' ), \FILTER_VALIDATE_INT );
				$parent    = OrderTypes::get_order( $parent_id );
				if ( \is_null( $parent ) && 0 !== $parent_id && '' !== (string) OrderUtil::get_order_type( $parent_id ) ) { // WooCommerce reads the type from the order's row, which only a deleted order lacks.
					continue;
				}

				$depth = 0;
				if ( ! \is_null( $parent ) ) {
					Linking::refresh_links( $parent );
					$depth     = (int) \filter_var( $parent->get_meta( '_tiparna_lowc_depth' ), \FILTER_VALIDATE_INT ) + 1;
					$child_ids = Linking::parse_child_ids( $parent->get_meta( '_tiparna_lowc_children' ) );
					// Two of v1's links at a time could lose a child from its parent's list.
					if ( ! \in_array( $id, $child_ids, true ) ) {
						$parent->update_meta_data( '_tiparna_lowc_children', array( ...$child_ids, $id ) );
						$parent->save();
					}
				}

				if ( (int) \filter_var( $order->get_meta( '_tiparna_lowc_depth' ), \FILTER_VALIDATE_INT ) !== $depth ) {
					$order->update_meta_data( '_tiparna_lowc_depth', (string) $depth );
					$order->update_meta_data( '_tiparna_lowc_parent', 0 === $depth ? '' : (string) $parent_id );
					$order->save();
				}
			}
		} finally {
			$lock->release( $owner );
		}

		return \count( $ids ) < 50 ? null : \end( $ids );
	}

	// endregion
}
