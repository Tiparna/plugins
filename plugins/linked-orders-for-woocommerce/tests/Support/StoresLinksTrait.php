<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Support;

// Stands in for links v1 stored without a link's checks.
trait StoresLinksTrait {
	protected static function store_links( \WC_Order $order, int $depth, int $parent_id, array $child_ids ): void {
		$order->update_meta_data( '_tiparna_lowc_depth', (string) $depth );
		$order->update_meta_data( '_tiparna_lowc_parent', 0 === $parent_id ? '' : (string) $parent_id );
		$order->update_meta_data( '_tiparna_lowc_children', $child_ids );
		$order->save();
	}
}
