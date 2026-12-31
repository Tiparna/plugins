<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Plugin;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\Lock;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\LockClaim;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LinkedOrders\Tests\Support\CreatesUsersTrait;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RegistersOrderTypeTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;
use Tiparna\LinkedOrders\Tests\Support\RunsRequestsTrait;
use Tiparna\LinkedOrders\Tests\Support\StoresLinksTrait;

#[CoversNothing]
final class LinkingTest extends TestCase {
	use CreatesUsersTrait;
	use OrderStorageTrait;
	use RegistersOrderTypeTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;
	use StoresLinksTrait;

	protected const array OPTIONS = array( 'tiparna_lowc_max_depth' );

	protected array $events = array();

	// WooCommerce's order-tables data caching, off by default, keeps each order's meta for the request.
	public static function storages_and_data_caching(): array {
		return self::storages() + array( 'hpos-with-data-caching' => array( true, false, true ) );
	}

	#[Before]
	protected function log_in(): void {
		wp_set_current_user( 1 );
	}

	#[After]
	protected function log_out(): void {
		wp_set_current_user( 0 );
	}

	#[Before]
	protected function listen_for_link_events(): void {
		add_action( 'linked_orders_for_woocommerce/link/created', array( $this, 'record_link_event' ), 10, 2 );
		add_action( 'linked_orders_for_woocommerce/link/removed', array( $this, 'record_link_event' ), 10, 2 );
	}

	#[After]
	protected function stop_listening_for_link_events(): void {
		remove_action( 'linked_orders_for_woocommerce/link/created', array( $this, 'record_link_event' ) );
		remove_action( 'linked_orders_for_woocommerce/link/removed', array( $this, 'record_link_event' ) );
		$this->events = array();
	}

	// A listener that links or unlinks in turn needs the linking lock, so the record notes whether it was free.
	public function record_link_event( int $parent_id, int $child_id ): void {
		$lock = new Lock( new PluginIdentity( TIPARNA_LOWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'linking', 30 );
		$free = LockClaim::Acquired === $lock->acquire( 'listener' );
		if ( $free ) {
			$lock->release( 'listener' );
		}

		$this->events[] = array( current_action(), $parent_id, $child_id, $free );
	}

	#[DataProvider( 'storages' )]
	public function test_a_link_stores_the_childs_parent_and_depth_and_the_parents_children( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$child  = $this->create_order();

		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );

		$stored_parent = wc_get_order( $parent->get_id() );
		$stored_child  = wc_get_order( $child->get_id() );
		self::assertSame( '0', (string) $stored_parent->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( array( $child->get_id() ), $stored_parent->get_meta( '_tiparna_lowc_children' ) );
		self::assertSame( '1', (string) $stored_child->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( (string) $parent->get_id(), (string) $stored_child->get_meta( '_tiparna_lowc_parent' ) );
		self::assertTrue( tiparna_lowc_is_root_order( $parent->get_id() ) );
		self::assertFalse( tiparna_lowc_is_root_order( $child ) );
		self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $child->get_id() )?->get_parent()?->get_id() );
		self::assertSame( $parent->get_id(), tiparna_lowc_get_root_order( $child->get_id() )?->get_id() );
		self::assertSame( array( $parent->get_id(), $child->get_id() ), tiparna_lowc_get_orders_tree( $parent->get_id() ) );
	}

	// The parent's children are one meta value that every link reads and rewrites, so a link must not write back a list another request changed after this one loaded the parent.
	#[DataProvider( 'storages_and_data_caching' )]
	public function test_a_link_keeps_a_child_another_request_linked_after_the_parent_was_loaded( bool $hpos, bool $sync, bool $caching = false ): void {
		$this->use_storage_and_data_caching( $hpos, $sync, $caching );
		$parent = $this->create_order();
		$first  = $this->create_order();
		$second = $this->create_order();
		self::assertSame( array(), tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() );

		$this->link_in_another_request( $hpos, $sync, $parent->get_id(), $first->get_id() );
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $second->get_id() ) );

		// Once as this request reads it after the saves, then as a new request reads it.
		$children = static fn (): array => \array_map( static fn ( \Tiparna_LOWC_Order_Node $child ): int => $child->get_order()->get_id(), tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() ?? array() );
		self::assertSame( array( $first->get_id(), $second->get_id() ), $children() );
		wp_cache_flush();
		self::assertSame( array( $first->get_id(), $second->get_id() ), $children() );
	}

	// A child another request linked after this one loaded it must be refused, so the child's meta is read past the caches too.
	#[DataProvider( 'storages_and_data_caching' )]
	public function test_a_link_is_refused_for_a_child_another_request_linked_after_the_child_was_loaded( bool $hpos, bool $sync, bool $caching = false ): void {
		$this->use_storage_and_data_caching( $hpos, $sync, $caching );
		$parent = $this->create_order();
		$other  = $this->create_order();
		$child  = $this->create_order();
		self::assertFalse( tiparna_lowc_get_order_node( $child->get_id() )?->has_parent() );

		$this->link_in_another_request( $hpos, $sync, $other->get_id(), $child->get_id() );
		self::assertSame( 'tiparna_lowc_link_refused', self::get_code( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) ) );

		wp_cache_flush();
		self::assertSame( array(), tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() );
		self::assertSame( $other->get_id(), tiparna_lowc_get_order_node( $child->get_id() )?->get_parent()?->get_order()->get_id() );
	}

	public function test_a_link_waits_for_another_request_to_finish_linking(): void {
		global $wpdb;
		$parent = $this->create_order();
		$child  = $this->create_order();
		$php    = '$lock = new ' . Lock::class . '( new ' . PluginIdentity::class . '( TIPARNA_LOWC_FILE, "' . Plugin::SLUG . '", "' . Plugin::PREFIX . '" ), "linking", 30 ); $lock->acquire( "another-request" ); sleep( 1 ); $lock->release( "another-request" );';
		\exec( self::command( $php ) . ' > /dev/null 2>&1 &' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The other request must hold the lock while this one links.

		$held  = static fn (): bool => ! \is_null( $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'tiparna_lowc_linking'" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Watches the other request's lock row past the options cache.
		$tries = 0;
		while ( ! $held() && $tries++ < 300 ) {
			\usleep( 50000 );
		}

		try {
			self::assertTrue( $held() );
			self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
			self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $child->get_id() )?->get_parent()?->get_order()->get_id() );
		} finally {
			// The other request releases the lock on its own, and the next row must not find it held.
			$tries = 0;
			while ( $held() && $tries++ < 100 ) {
				\usleep( 50000 );
			}
		}
	}

	public function test_a_link_is_refused_once_another_request_has_held_the_lock_for_five_seconds(): void {
		$parent = $this->create_order();
		$child  = $this->create_order();
		$lock   = new Lock( new PluginIdentity( TIPARNA_LOWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'linking', 30 );
		self::assertSame( LockClaim::Acquired, $lock->acquire( 'another-request' ) );

		$started = \microtime( true );
		try {
			self::assertSame( 'tiparna_lowc_linking_busy', self::get_code( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) ) );
		} finally {
			$lock->release( 'another-request' );
		}

		self::assertGreaterThanOrEqual( 5.0, \microtime( true ) - $started );

		self::assertFalse( tiparna_lowc_get_order_node( $child->get_id() )?->has_parent() );
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_tree_lists_its_root_then_each_child_before_the_next( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root       = $this->create_order();
		$first      = $this->create_order();
		$grandchild = $this->create_order();
		$second     = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $first->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $first->get_id(), $grandchild->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $second->get_id() ) );

		self::assertSame( array( $root->get_id(), $first->get_id(), $grandchild->get_id(), $second->get_id() ), tiparna_lowc_get_orders_tree( $root ) );
		self::assertSame( array( $first->get_id(), $grandchild->get_id() ), tiparna_lowc_get_orders_tree( $first->get_id() ) );
		self::assertSame( 2, tiparna_lowc_get_order_node( $grandchild->get_id() )?->get_depth() );
		self::assertSame( $root->get_id(), tiparna_lowc_get_root_order( $grandchild->get_id() )?->get_id() );
	}

	// A cycle would send every tree walk into endless recursion, and a linked subtree would keep its old depths, so a child is always a lone root.
	#[DataProvider( 'storages' )]
	public function test_a_link_is_refused_for_a_child_with_a_parent_or_children_and_for_the_order_itself( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order();
		$child = $this->create_order();
		$other = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );

		self::assertSame( 'tiparna_lowc_link_refused', self::get_code( tiparna_lowc_link_orders( $other->get_id(), $child->get_id() ) ) );
		self::assertSame( 'tiparna_lowc_link_refused', self::get_code( tiparna_lowc_link_orders( $other->get_id(), $other->get_id() ) ) );
		self::assertSame( 'tiparna_lowc_link_refused', self::get_code( tiparna_lowc_link_orders( $child->get_id(), $root->get_id() ) ) );
		self::assertSame( 'tiparna_lowc_link_refused', self::get_code( tiparna_lowc_link_orders( $other->get_id(), $root->get_id() ) ) );
		self::assertSame( array( $root->get_id(), $child->get_id() ), tiparna_lowc_get_orders_tree( $root->get_id() ) );
		self::assertSame( array( $other->get_id() ), tiparna_lowc_get_orders_tree( $other->get_id() ) );
	}

	// v1 linked orders without refusing a cycle, and every node a walk builds reads the supported types, so the filter ends an endless walk rather than letting it hang the suite.
	#[DataProvider( 'storages' )]
	public function test_a_walk_stops_at_an_order_it_has_already_visited( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$first  = $this->create_order();
		$second = $this->create_order();
		self::store_links( $first, 1, $second->get_id(), array( $second->get_id() ) );
		self::store_links( $second, 1, $first->get_id(), array( $first->get_id() ) );
		$nodes = 0;
		$bound = static function ( array $types ) use ( &$nodes ): array {
			if ( ++$nodes > 1000 ) {
				throw new \RuntimeException( 'The walk did not stop.' );
			}

			return $types;
		};
		add_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', $bound );

		try {
			self::assertSame( array( $first->get_id(), $second->get_id() ), tiparna_lowc_get_orders_tree( $first->get_id() ) );
			self::assertSame( $second->get_id(), tiparna_lowc_get_root_order( $first->get_id() )?->get_id() );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', $bound );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_an_order_that_is_missing_or_not_supported_has_no_node( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order  = $this->create_order();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => 0,
			)
		);
		self::assertInstanceOf( \WC_Order_Refund::class, $refund );

		self::assertNull( tiparna_lowc_get_order_node( $refund->get_id() ) );
		self::assertNull( tiparna_lowc_get_order_node( \PHP_INT_MAX ) );
		self::assertNull( tiparna_lowc_is_root_order( \PHP_INT_MAX ) );
		self::assertNull( tiparna_lowc_get_root_order( \PHP_INT_MAX ) );
		self::assertNull( tiparna_lowc_get_orders_tree( \PHP_INT_MAX ) );
		foreach ( array( array( $order->get_id(), \PHP_INT_MAX ), array( \PHP_INT_MAX, $order->get_id() ) ) as $pair ) {
			$error = tiparna_lowc_link_orders( ...$pair );
			self::assertSame( 'tiparna_lowc_missing_order', self::get_code( $error ) );
			self::assertSame( 'There is no order ' . \PHP_INT_MAX . ' that can be linked.', $error->get_error_message() );
		}

		self::assertSame( 'tiparna_lowc_missing_order', self::get_code( tiparna_lowc_unlink_order( \PHP_INT_MAX ) ) );
		self::assertSame( 'tiparna_lowc_missing_order', self::get_code( tiparna_lowc_unlink_order( $refund->get_id() ) ) );
		self::assertNull( tiparna_lowc_is_supported_order( 0 ) );
		self::assertNull( tiparna_lowc_is_supported_order( $refund ) );
		self::assertTrue( tiparna_lowc_is_supported_order( $order->get_id() ) );
	}

	// The depth column, the depth filter and the maximum depth read the stored depth, so the children of an order deleted for good become roots in their meta, while a trashed order, which can come back, keeps them.
	#[DataProvider( 'storages' )]
	public function test_an_order_deleted_for_good_leaves_its_children_as_roots( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent     = $this->create_order();
		$child      = $this->create_order();
		$grandchild = $this->create_order();
		$sibling    = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $child->get_id(), $grandchild->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $sibling->get_id() ) );

		wc_get_order( $parent->get_id() )->delete();
		self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $child->get_id() )?->get_parent()?->get_id() );

		wc_get_order( $parent->get_id() )->delete( true );

		foreach ( array( $child, $sibling ) as $root ) {
			$stored = wc_get_order( $root->get_id() );
			self::assertSame( '0', (string) $stored->get_meta( '_tiparna_lowc_depth' ) );
			self::assertSame( '', (string) $stored->get_meta( '_tiparna_lowc_parent' ) );
			self::assertTrue( tiparna_lowc_is_root_order( $root->get_id() ) );
		}

		self::assertSame( '1', (string) wc_get_order( $grandchild->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( $child->get_id(), tiparna_lowc_get_root_order( $grandchild->get_id() )?->get_id() );
		self::assertSame( array( $child->get_id(), $grandchild->get_id() ), tiparna_lowc_get_orders_tree( $child->get_id() ) );
	}

	// The posts storage's orders list and WordPress's scheduled trash emptying delete an order through the posts API, which does not fire woocommerce_before_delete_order, while on the order tables WooCommerce refuses to delete the post of an order that exists.
	#[DataProvider( 'storages' )]
	public function test_deleting_an_order_post_for_good_roots_its_children_only_on_the_posts_storage( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$child  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );

		self::assertSame( ! $hpos, wp_delete_post( $parent->get_id(), true ) instanceof \WP_Post );

		$stored = wc_get_order( $child->get_id() );
		self::assertSame( $hpos, wc_get_order( $parent->get_id() ) instanceof \WC_Order );
		self::assertSame( $hpos ? '1' : '0', (string) $stored->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( $hpos ? (string) $parent->get_id() : '', (string) $stored->get_meta( '_tiparna_lowc_parent' ) );
	}

	// WordPress empties the trash of a type nobody registers any more, and WooCommerce deletes an order of a type the plugin does not support at the moment, such as while its filter is off.
	#[DataProvider( 'storages' )]
	public function test_an_order_of_a_type_that_is_switched_off_leaves_its_children_as_roots_when_deleted_for_good( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->register_order_type();
		$parent = $this->create_typed_order();
		$child  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
		$parent_id    = $parent->get_id();
		$this->events = array();

		if ( $hpos || $sync ) { // WooCommerce keeps the order tables' copy of a post whose type nobody registers.
			remove_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', array( $this, 'support_order_type' ) );
			$parent->delete( true );
		} else {
			$this->unregister_order_type();
			wp_delete_post( $parent_id, true );
		}

		$stored = wc_get_order( $child->get_id() );
		self::assertSame( '0', (string) $stored->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( '', (string) $stored->get_meta( '_tiparna_lowc_parent' ) );
		self::assertSame( array( array( 'linked_orders_for_woocommerce/link/removed', $parent_id, $child->get_id(), true ) ), $this->events );
	}

	// Another plugin's order type goes while that plugin is inactive, and comes back with its orders, whose links have to be there then.
	#[DataProvider( 'storages' )]
	public function test_linking_and_unlinking_keeps_the_links_to_orders_of_a_type_that_is_switched_off( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->register_order_type();
		$root   = $this->create_typed_order();
		$middle = $this->create_order();
		$first  = $this->create_order();
		$typed  = $this->create_typed_order();
		$child  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $middle->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $middle->get_id(), $first->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $middle->get_id(), $typed->get_id() ) );

		remove_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', array( $this, 'support_order_type' ) );
		self::assertTrue( tiparna_lowc_link_orders( $middle->get_id(), $child->get_id() ) );
		add_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', array( $this, 'support_order_type' ) );
		self::assertSame( array( $root->get_id(), $middle->get_id(), $first->get_id(), $typed->get_id(), $child->get_id() ), tiparna_lowc_get_orders_tree( tiparna_lowc_get_root_order( $child->get_id() )?->get_order() ) );

		remove_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', array( $this, 'support_order_type' ) );
		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );
		add_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', array( $this, 'support_order_type' ) );
		self::assertSame( array( $root->get_id(), $middle->get_id(), $first->get_id(), $typed->get_id() ), tiparna_lowc_get_orders_tree( $root->get_id() ) );
		self::assertSame( $root->get_id(), tiparna_lowc_get_root_order( $typed->get_id() )?->get_id() );
	}

	// An unlink takes an order out of its tree with its subtree, so the order can join another tree.
	#[DataProvider( 'storages' )]
	public function test_an_unlink_makes_the_order_the_root_of_its_subtree_and_drops_it_from_its_parent( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root       = $this->create_order();
		$child      = $this->create_order();
		$grandchild = $this->create_order();
		$sibling    = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $child->get_id(), $grandchild->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $sibling->get_id() ) );

		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );

		$stored_child      = wc_get_order( $child->get_id() );
		$stored_grandchild = wc_get_order( $grandchild->get_id() );
		self::assertSame( '0', (string) $stored_child->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( '', (string) $stored_child->get_meta( '_tiparna_lowc_parent' ) );
		self::assertSame( array( $grandchild->get_id() ), $stored_child->get_meta( '_tiparna_lowc_children' ) );
		self::assertSame( '1', (string) $stored_grandchild->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( (string) $child->get_id(), (string) $stored_grandchild->get_meta( '_tiparna_lowc_parent' ) );
		self::assertSame( array( $sibling->get_id() ), wc_get_order( $root->get_id() )->get_meta( '_tiparna_lowc_children' ) );
		self::assertTrue( tiparna_lowc_is_root_order( $child->get_id() ) );
		self::assertSame( array( $child->get_id(), $grandchild->get_id() ), tiparna_lowc_get_orders_tree( $child->get_id() ) );
		self::assertSame( array( $root->get_id(), $sibling->get_id() ), tiparna_lowc_get_orders_tree( $root->get_id() ) );

		self::assertTrue( tiparna_lowc_unlink_order( $grandchild->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $sibling->get_id(), $grandchild->get_id() ) );
		self::assertSame( 2, tiparna_lowc_get_order_node( $grandchild->get_id() )?->get_depth() );
		self::assertSame( array( $root->get_id(), $sibling->get_id(), $grandchild->get_id() ), tiparna_lowc_get_orders_tree( $root->get_id() ) );
	}

	// An order at the top of its tree already is what an unlink makes of it.
	#[DataProvider( 'storages' )]
	public function test_an_unlink_of_a_root_answers_true_and_changes_nothing( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order();
		$child = $this->create_order();
		$lone  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );

		self::assertTrue( tiparna_lowc_unlink_order( $root->get_id() ) );
		self::assertTrue( tiparna_lowc_unlink_order( $lone->get_id() ) );

		self::assertSame( array( $root->get_id(), $child->get_id() ), tiparna_lowc_get_orders_tree( $root->get_id() ) );
		self::assertSame( '', wc_get_order( $lone->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( array( array( 'linked_orders_for_woocommerce/link/created', $root->get_id(), $child->get_id(), true ) ), $this->events );
	}

	// An unlink rewrites the parent's children too, so it must not write back a list another request changed after this one loaded the parent.
	#[DataProvider( 'storages_and_data_caching' )]
	public function test_an_unlink_keeps_a_child_another_request_linked_after_the_parent_was_loaded( bool $hpos, bool $sync, bool $caching = false ): void {
		$this->use_storage_and_data_caching( $hpos, $sync, $caching );
		$parent = $this->create_order();
		$first  = $this->create_order();
		$second = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $first->get_id() ) );
		self::assertCount( 1, tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() ?? array() );

		$this->link_in_another_request( $hpos, $sync, $parent->get_id(), $second->get_id() );
		self::assertTrue( tiparna_lowc_unlink_order( $first->get_id() ) );

		wp_cache_flush();
		self::assertSame( array( $second->get_id() ), wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );
		self::assertTrue( tiparna_lowc_is_root_order( $first->get_id() ) );
	}

	// An unlink that trusted the order as this request loaded it would take it for a root and answer true with the link in place.
	#[DataProvider( 'storages_and_data_caching' )]
	public function test_an_unlink_removes_a_link_another_request_made_after_the_order_was_loaded( bool $hpos, bool $sync, bool $caching = false ): void {
		$this->use_storage_and_data_caching( $hpos, $sync, $caching );
		$parent = $this->create_order();
		$child  = $this->create_order();
		self::assertTrue( tiparna_lowc_is_root_order( $child->get_id() ) );

		$this->link_in_another_request( $hpos, $sync, $parent->get_id(), $child->get_id() );
		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );

		wp_cache_flush();
		self::assertTrue( tiparna_lowc_is_root_order( $child->get_id() ) );
		self::assertSame( array(), wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );
	}

	public function test_an_unlink_is_refused_once_another_request_has_held_the_lock_for_five_seconds(): void {
		$parent = $this->create_order();
		$child  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
		$lock = new Lock( new PluginIdentity( TIPARNA_LOWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'linking', 30 );
		self::assertSame( LockClaim::Acquired, $lock->acquire( 'another-request' ) );

		$started = \microtime( true );
		try {
			self::assertSame( 'tiparna_lowc_linking_busy', self::get_code( tiparna_lowc_unlink_order( $child->get_id() ) ) );
		} finally {
			$lock->release( 'another-request' );
		}

		self::assertGreaterThanOrEqual( 5.0, \microtime( true ) - $started );

		self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $child->get_id() )?->get_parent()?->get_order()->get_id() );
		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );
	}

	// WooCommerce catches what a save throws and logs it, as it does a failed database write, so an unlink reads the order back before it moves its descendants or drops it from its parent's children.
	#[DataProvider( 'storages' )]
	public function test_an_unlink_is_refused_and_the_tree_left_as_it_was_when_the_order_is_not_saved( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent     = $this->create_order();
		$child      = $this->create_order();
		$grandchild = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $child->get_id(), $grandchild->get_id() ) );
		$fail = self::fail_saving( $child->get_id() );

		try {
			self::assertSame( 'tiparna_lowc_link_not_saved', self::get_code( tiparna_lowc_unlink_order( $child->get_id() ) ) );
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}

		self::assertSame( array( $child->get_id() ), wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );
		self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $child->get_id() )?->get_parent()?->get_order()->get_id() );
		self::assertSame( '1', (string) wc_get_order( $child->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( '2', (string) wc_get_order( $grandchild->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertCount( 2, $this->events );
		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );
	}

	// v1 left a child naming a parent that was deleted while the plugin did not run, and an unlink removes that link too.
	#[DataProvider( 'storages' )]
	public function test_an_unlink_of_an_order_whose_parent_is_gone_makes_it_a_root_and_names_the_parent_it_named( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$gone    = $this->create_order();
		$child   = $this->create_order();
		$gone_id = $gone->get_id();
		$gone->delete( true );
		self::store_links( $child, 1, $gone_id, array() );

		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );

		$stored = wc_get_order( $child->get_id() );
		self::assertSame( '0', (string) $stored->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( '', (string) $stored->get_meta( '_tiparna_lowc_parent' ) );
		self::assertSame( array( array( 'linked_orders_for_woocommerce/link/removed', $gone_id, $child->get_id(), true ) ), $this->events );
	}

	// A child whose save fails keeps its parent, so the deletion announces only the children it rerooted.
	#[DataProvider( 'storages' )]
	public function test_a_deleted_parent_announces_only_the_children_it_rerooted( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$first  = $this->create_order();
		$second = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $first->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $second->get_id() ) );
		$this->events = array();
		$fail         = self::fail_saving( $second->get_id() );

		try {
			wc_get_order( $parent->get_id() )->delete( true );
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}

		self::assertSame( array( array( 'linked_orders_for_woocommerce/link/removed', $parent->get_id(), $first->get_id(), true ) ), $this->events );
	}

	// Each event fires once the lock is released, so a listener can link or unlink in turn.
	#[DataProvider( 'storages' )]
	public function test_each_link_and_unlink_fires_its_event_once_the_lock_is_released( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent  = $this->create_order();
		$child   = $this->create_order();
		$sibling = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
		self::assertSame( 'tiparna_lowc_link_refused', self::get_code( tiparna_lowc_link_orders( $sibling->get_id(), $child->get_id() ) ) );
		$created = tiparna_lowc_create_linked_child( $parent->get_id() );
		self::assertIsInt( $created );
		$this->orders[] = $created;
		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );
		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $sibling->get_id(), $child->get_id() ) );

		wc_get_order( $sibling->get_id() )->delete( true );

		self::assertSame(
			array(
				array( 'linked_orders_for_woocommerce/link/created', $parent->get_id(), $child->get_id(), true ),
				array( 'linked_orders_for_woocommerce/link/created', $parent->get_id(), $created, true ),
				array( 'linked_orders_for_woocommerce/link/removed', $parent->get_id(), $child->get_id(), true ),
				array( 'linked_orders_for_woocommerce/link/created', $sibling->get_id(), $child->get_id(), true ),
				array( 'linked_orders_for_woocommerce/link/removed', $sibling->get_id(), $child->get_id(), true ),
			),
			$this->events
		);
	}

	#[DataProvider( 'storages' )]
	public function test_a_node_proxies_its_order_and_names_it_with_its_type_number_and_status( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order();
		$node  = tiparna_lowc_get_order_node( $order );

		self::assertInstanceOf( \Tiparna_LOWC_Order_Node::class, $node );
		self::assertSame( $order->get_id(), $node->get_id() );
		self::assertSame( $order->get_id(), $node->get_order()->get_id() );
		self::assertSame( 'shop_order', $node->get_post_type()->name );
		self::assertNull( $node->no_such_method() );
		self::assertSame( 'Order #' . $order->get_order_number() . ' - Pending payment', $node->get_formatted_name() );
	}

	public function test_a_node_of_an_unsupported_order_cannot_be_built(): void {
		$this->expectException( \InvalidArgumentException::class );

		new \Tiparna_LOWC_Order_Node( \PHP_INT_MAX );
	}

	// A user who may edit orders may still not edit another user's, which WooCommerce checks before it opens one.
	#[DataProvider( 'storages' )]
	public function test_a_child_is_created_only_by_a_user_who_may_edit_that_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order  = $this->create_order();
		$user   = $this->create_user( 'tiparna-lowc-linking-editor', 'subscriber' );
		$editor = new \WP_User( $user );
		$editor->add_cap( 'edit_shop_orders' );
		$editor->add_cap( Capabilities::CREATE_LINKED_CHILDREN );

		self::assertFalse( tiparna_lowc_get_order_node( $order->get_id() )?->can_create_child( $user ) );

		$editor->add_cap( 'edit_others_shop_orders' );
		self::assertTrue( tiparna_lowc_get_order_node( $order->get_id() )?->can_create_child( $user ) );
	}

	// An access manager adds capabilities to the current user's object alone, while WordPress reads a user it is asked about by id from the database.
	#[DataProvider( 'storages' )]
	public function test_a_child_can_be_created_by_a_current_user_given_the_capabilities_at_run_time( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$node = tiparna_lowc_get_order_node( $this->create_order()->get_id() );
		$user = $this->create_user( 'tiparna-lowc-linking-run-time', 'subscriber' );
		wp_set_current_user( $user );
		wp_get_current_user()->allcaps += \array_fill_keys( array( Capabilities::CREATE_LINKED_CHILDREN, 'edit_shop_orders', 'edit_others_shop_orders' ), true );

		self::assertTrue( $node?->can_create_child() );
		self::assertFalse( $node?->can_create_child( $user ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_child_can_be_created_below_the_maximum_depth_by_a_user_who_may_edit_the_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order();
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );

		update_option( 'tiparna_lowc_max_depth', '1' );
		self::assertTrue( tiparna_lowc_get_order_node( $root->get_id() )?->can_create_child() );
		self::assertFalse( tiparna_lowc_get_order_node( $child->get_id() )?->can_create_child() );

		update_option( 'tiparna_lowc_max_depth', '2' );
		self::assertTrue( tiparna_lowc_get_order_node( $child->get_id() )?->can_create_child() );

		self::assertFalse( tiparna_lowc_get_order_node( $root->get_id() )?->can_create_child( $this->create_user( 'tiparna-lowc-linking-customer', 'customer' ) ) );
	}

	// v1 ran without strict types, so a callback written for it can answer 1.
	public function test_the_child_filters_answer_is_read_as_yes_or_no(): void {
		$node   = tiparna_lowc_get_order_node( $this->create_order()->get_id() );
		$answer = '__return_zero';
		add_filter( 'linked_orders_for_woocommerce/node/can_create_child', $answer );

		try {
			self::assertFalse( $node?->can_create_child() );
			remove_filter( 'linked_orders_for_woocommerce/node/can_create_child', $answer );
			$answer = static fn (): int => 1;
			add_filter( 'linked_orders_for_woocommerce/node/can_create_child', $answer );
			self::assertTrue( $node?->can_create_child( 0 ) );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/node/can_create_child', $answer );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_a_child_cannot_be_created_from_an_order_whose_status_is_not_valid_for_one( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order    = $this->create_order();
		$statuses = static fn ( array $statuses ): array => \array_values( \array_diff( $statuses, array( 'pending' ) ) );
		add_filter( 'linked_orders_for_woocommerce/post_type/valid_statuses_for_new_child', $statuses );

		try {
			self::assertFalse( tiparna_lowc_get_order_node( $order->get_id() )?->can_create_child() );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/post_type/valid_statuses_for_new_child', $statuses );
		}
	}

	public function test_the_supported_types_are_shop_orders_and_every_status_is_valid_for_a_new_child(): void {
		self::assertSame( array( 'shop_order' ), tiparna_lowc_get_supported_order_types() );
		self::assertSame( \array_map( static fn ( string $status ): string => \substr( $status, 3 ), \array_keys( wc_get_order_statuses() ) ), tiparna_lowc_get_valid_statuses_for_new_child() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_linked_child_is_created_with_the_parents_customer_addresses_and_currency_and_linked( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order(
			array(
				'customer_id' => 1,
				'status'      => 'processing',
			)
		);
		$parent->set_address(
			array(
				'first_name' => 'Ada',
				'city'       => 'London',
			),
			'billing'
		);
		$parent->set_address( array( 'city' => 'Paris' ), 'shipping' );
		$parent->set_currency( 'CHF' );
		$parent->save();

		$id = tiparna_lowc_create_linked_child( $parent->get_id() );

		self::assertIsInt( $id );
		$this->orders[] = $id;
		$child          = wc_get_order( $id );
		self::assertInstanceOf( \WC_Order::class, $child );
		self::assertSame( 'pending', $child->get_status() );
		self::assertSame( 1, $child->get_customer_id() );
		self::assertSame( 'tiparna-linking', $child->get_created_via() );
		self::assertSame( 'Ada', $child->get_billing_first_name() );
		self::assertSame( 'London', $child->get_billing_city() );
		self::assertSame( 'Paris', $child->get_shipping_city() );
		self::assertSame( 'CHF', $child->get_currency() );
		self::assertSame( '1', (string) $child->get_meta( '_tiparna_lowc_created_by' ) );
		self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $id )?->get_parent()?->get_id() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_linked_child_is_not_created_for_an_unsupported_parent_or_an_uncallable_creator( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$wrong = array();
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		$record = static function ( string $function_name ) use ( &$wrong ): void {
			$wrong[] = $function_name;
		};
		add_action( 'doing_it_wrong_run', $record );

		try {
			self::assertSame( 'tiparna_lowc_missing_order', self::get_code( tiparna_lowc_create_linked_child( \PHP_INT_MAX ) ) );
			self::assertSame( 'tiparna_lowc_invalid_creator', self::get_code( tiparna_lowc_create_linked_child( $this->create_order()->get_id(), array( 'create_function' => 'tiparna_lowc_no_such_function' ) ) ) );
			self::assertSame( 'tiparna_lowc_no_new_order', self::get_code( tiparna_lowc_create_linked_child( $this->create_order()->get_id(), array( 'create_function' => static fn (): string => 'not an order' ) ) ) );
		} finally {
			remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
			remove_action( 'doing_it_wrong_run', $record );
		}

		self::assertSame( array( 'tiparna_lowc_create_linked_child', 'tiparna_lowc_create_linked_child' ), $wrong );
	}

	// WooCommerce's creator opens and saves the order an order_id names, and a refused link deletes what the creator returned.
	#[DataProvider( 'storages' )]
	public function test_a_linked_child_is_not_created_from_the_parent_or_an_order_already_linked( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$root   = $this->create_order();
		$linked = $this->create_order();
		$parent->set_address( array( 'city' => 'London' ), 'billing' );
		$parent->save();
		$linked->set_address( array( 'city' => 'Paris' ), 'billing' );
		$linked->save();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $linked->get_id() ) );
		$wrong = array();
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		$record = static function ( string $function_name ) use ( &$wrong ): void {
			$wrong[] = $function_name;
		};
		add_action( 'doing_it_wrong_run', $record );

		try {
			self::assertSame( 'tiparna_lowc_no_new_order', self::get_code( tiparna_lowc_create_linked_child( $parent->get_id(), array( 'order_id' => $parent->get_id() ) ) ) );
			self::assertSame( 'tiparna_lowc_no_new_order', self::get_code( tiparna_lowc_create_linked_child( $parent->get_id(), array( 'order_id' => $linked->get_id() ) ) ) );
		} finally {
			remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
			remove_action( 'doing_it_wrong_run', $record );
		}

		self::assertSame( array( 'tiparna_lowc_create_linked_child', 'tiparna_lowc_create_linked_child' ), $wrong );
		foreach ( array( $parent, $linked ) as $order ) {
			$stored = wc_get_order( $order->get_id() );
			self::assertInstanceOf( \WC_Order::class, $stored );
			self::assertSame( '', $stored->get_meta( '_tiparna_lowc_created_by' ) );
		}

		self::assertSame( 'Paris', wc_get_order( $linked->get_id() )->get_billing_city() );
		self::assertSame( array(), tiparna_lowc_get_order_node( $parent->get_id() )?->get_children() );
		self::assertSame( $root->get_id(), tiparna_lowc_get_order_node( $linked->get_id() )?->get_parent()?->get_id() );
	}

	// WooCommerce catches what a save throws and logs it, as it does a failed database write, so a link reads the child's parent back before it saves the parent.
	#[DataProvider( 'storages' )]
	public function test_a_link_is_refused_and_the_parent_left_unsaved_when_the_child_is_not_saved( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$child  = $this->create_order();
		$fail   = self::fail_saving( $child->get_id() );

		try {
			self::assertSame( 'tiparna_lowc_link_not_saved', self::get_code( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) ) );
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}

		self::assertSame( '', wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );
		self::assertFalse( tiparna_lowc_get_order_node( $child->get_id() )?->has_parent() );
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
	}

	// A child that names a parent which does not list it would miss from the parent's tree, and could join no other.
	#[DataProvider( 'storages' )]
	public function test_a_link_is_refused_and_the_child_left_as_a_root_when_the_parent_is_not_saved( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$child  = $this->create_order();
		$fail   = self::fail_saving( $parent->get_id() );

		try {
			$answer = tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() );
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}

		self::assertInstanceOf( \WP_Error::class, $answer );
		self::assertSame( array( 'tiparna_lowc_link_not_saved' => array( "Order #{$parent->get_id()} could not be saved." ) ), $answer->errors );
		self::assertSame( array(), $this->events );
		self::assertSame( '', (string) wc_get_order( $child->get_id() )->get_meta( '_tiparna_lowc_parent' ) );
		self::assertTrue( tiparna_lowc_is_root_order( $child->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
		self::assertSame( array( $parent->get_id(), $child->get_id() ), tiparna_lowc_get_orders_tree( $parent->get_id() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_linked_child_that_is_not_saved_is_deleted_and_an_error_returned( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent  = $this->create_order();
		$created = 0;
		$fail    = null;
		$record  = static function ( \WC_Order $child ) use ( &$created, &$fail ): void {
			$created = $child->get_id();
			$fail    = self::fail_saving( $created );
		};
		add_action( 'linked_orders_for_woocommerce/linked_order/created', $record );

		try {
			$result = tiparna_lowc_create_linked_child( $parent->get_id() );
		} finally {
			remove_action( 'linked_orders_for_woocommerce/linked_order/created', $record );
			if ( $fail instanceof \Closure ) {
				remove_action( 'woocommerce_before_order_object_save', $fail );
			}
		}

		$this->orders[] = \is_int( $result ) ? $result : $created;
		self::assertInstanceOf( \WP_Error::class, $result );
		self::assertSame( array( 'tiparna_lowc_link_not_saved' => array( "Order #$created could not be saved." ) ), $result->errors );
		self::assertFalse( wc_get_order( $created ) );
		self::assertSame( '', wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_creator_error_is_returned( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$error = new \WP_Error( 'failed', 'Failed.' );

		self::assertSame( $error, tiparna_lowc_create_linked_child( $this->create_order()->get_id(), array( 'create_function' => static fn (): \WP_Error => $error ) ) );
	}

	protected static function get_code( mixed $answer ): mixed {
		return is_wp_error( $answer ) ? $answer->get_error_code() : $answer;
	}

	// The trait keeps the order tables' data caching off, which these rows also need on.
	protected function use_storage_and_data_caching( bool $hpos, bool $sync, bool $caching ): void {
		$this->use_storage( $hpos, $sync );
		$hook = 'pre_option_woocommerce_hpos_datastore_caching_enabled';
		remove_filter( $hook, $this->storage_filters[ $hook ] );
		$this->storage_filters[ $hook ] = static fn (): string => $caching ? 'yes' : 'no';
		add_filter( $hook, $this->storage_filters[ $hook ] );
	}

	// The other request runs on the row's storage, as the shared tests site stores orders on the order tables.
	protected function link_in_another_request( bool $hpos, bool $sync, int $parent_id, int $child_id ): void {
		$php     = \sprintf( 'add_filter( "pre_option_woocommerce_custom_orders_table_enabled", fn () => "%s" ); add_filter( "pre_option_woocommerce_custom_orders_table_data_sync_enabled", fn () => "%s" ); echo var_export( tiparna_lowc_link_orders( %d, %d ), true );', $hpos ? 'yes' : 'no', $sync ? 'yes' : 'no', $parent_id, $child_id );
		$request = self::request( $php );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( 'true', $request['last'], $request['output'] );
	}
}
