<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class OrderTypesTest extends TestCase {
	use OrderStorageTrait;
	use RunsRequestsTrait;

	public function test_the_order_functions_find_no_order_until_the_plugin_has_booted(): void {
		global $wp_actions;

		$parent = $this->create_order();
		$child  = $this->create_order();
		self::assertNotNull( tiparna_lowc_get_order_node( $parent->get_id() ) );
		self::assertGreaterThan( 0, did_action( 'linked_orders_for_woocommerce/boot/succeeded' ) );
		$fired = $wp_actions['linked_orders_for_woocommerce/boot/succeeded'];
		unset( $wp_actions['linked_orders_for_woocommerce/boot/succeeded'] );

		try {
			self::assertNull( tiparna_lowc_get_order_node( $parent->get_id() ) );
			self::assertNull( tiparna_lowc_is_root_order( $parent->get_id() ) );
			self::assertNull( tiparna_lowc_get_root_order( $parent->get_id() ) );
			self::assertNull( tiparna_lowc_get_orders_tree( $parent->get_id() ) );
			self::assertNull( tiparna_lowc_is_supported_order( $parent->get_id() ) );
			self::assertSame( array(), tiparna_lowc_get_valid_statuses_for_new_child() );
			foreach ( array( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ), tiparna_lowc_unlink_order( $child->get_id() ), tiparna_lowc_create_linked_child( $parent->get_id() ) ) as $error ) {
				self::assertInstanceOf( \WP_Error::class, $error );
				self::assertSame( 'tiparna_lowc_missing_order', $error->get_error_code() );
			}
		} finally {
			$wp_actions['linked_orders_for_woocommerce/boot/succeeded'] = $fired;
		}
	}

	// wc_get_order() reads the global post for false, which on the classic order screen is the order being edited.
	public function test_false_names_no_order_on_the_classic_order_screen(): void {
		$this->use_storage( false, false );
		$post            = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = get_post( $this->create_order()->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen sets it.

		try {
			self::assertInstanceOf( \WC_Order::class, wc_get_order( false ) );
			self::assertNull( tiparna_lowc_get_order_node( false ) );
			self::assertNull( tiparna_lowc_is_supported_order( false ) );
		} finally {
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As it was.
		}
	}

	public function test_with_woocommerce_inactive_the_order_functions_find_no_order(): void {
		$request = self::request( 'echo wp_json_encode( array_map( fn ( $answer ) => is_wp_error( $answer ) ? $answer->get_error_code() : $answer, array( tiparna_lowc_get_order_node( 1 ), tiparna_lowc_is_root_order( 1 ), tiparna_lowc_link_orders( 1, 2 ), tiparna_lowc_unlink_order( 2 ), tiparna_lowc_get_root_order( 1 ), tiparna_lowc_get_orders_tree( 1 ), tiparna_lowc_is_supported_order( 1 ), tiparna_lowc_get_valid_statuses_for_new_child(), tiparna_lowc_create_linked_child( 1 ) ) ) );', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( '[null,null,"tiparna_lowc_missing_order","tiparna_lowc_missing_order",null,null,null,[],"tiparna_lowc_missing_order"]', $request['last'], $request['output'] );
	}

	// wc_get_order() rebuilds an order it is handed, which only the posts-table rows show, since WooCommerce's OrderCache, on whenever the order tables are authoritative, answers a second load there.
	#[DataProvider( 'storages' )]
	public function test_a_node_loads_its_order_once( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order();
		$loads = 0;
		$count = static function ( mixed $classname, mixed $type, mixed $id ) use ( &$loads, $order ): mixed {
			if ( $order->get_id() === $id ) {
				++$loads;
			}

			return $classname;
		};
		add_filter( 'woocommerce_order_class', $count, 10, 3 );

		try {
			$node = tiparna_lowc_get_order_node( $order->get_id() );
		} finally {
			remove_filter( 'woocommerce_order_class', $count );
		}

		self::assertInstanceOf( \Tiparna_LOWC_Order_Node::class, $node );
		self::assertSame( 1, $loads );
	}
}
