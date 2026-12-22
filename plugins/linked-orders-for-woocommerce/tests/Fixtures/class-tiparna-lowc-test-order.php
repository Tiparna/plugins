<?php declare( strict_types=1 );

// Stands in for another plugin's order class, whose type WooCommerce stores with each of its orders.
final class Tiparna_LOWC_Test_Order extends WC_Order {
	#[\Override]
	public function get_type(): string {
		return 'tiparna_test_order';
	}
}
