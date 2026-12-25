<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RecordsDeprecationsTrait;

#[CoversNothing]
final class DeprecatedApiTest extends TestCase {
	use OrderStorageTrait;
	use RecordsDeprecationsTrait;

	public static function hook_tags(): array {
		return array(
			'plugin'          => array( 'dws_lowc_get_hook_tag', array( 'post_type', 'supported_order_types' ), 'linked_orders_for_woocommerce/post_type/supported_order_types' ),
			'plugin-no-extra' => array( 'dws_lowc_get_hook_tag', array( 'created_linked_order' ), 'linked_orders_for_woocommerce/created_linked_order' ),
			'plugin-unsafe'   => array( 'dws_lowc_get_hook_tag', array( 'Some Name', array( 'A\\B', '' ) ), 'linked_orders_for_woocommerce/some_name/a_b' ),
			'plugin-bytes'    => array( 'dws_lowc_get_hook_tag', array( 'name', array( "ex\x01tra\u{e9}" ) ), 'linked_orders_for_woocommerce/name/extra' ),
			'component'       => array( 'dws_lowc_get_component_hook_tag', array( 'list-table-output', 'column', 'insert_after' ), 'linked_orders_for_woocommerce/list_table_output/column/insert_after' ),
			'component-bytes' => array( 'dws_lowc_get_component_hook_tag', array( 'general-settings', "get_group\x01_fields\u{e9}" ), 'linked_orders_for_woocommerce/general_settings/get_group_fields' ),
		);
	}

	public function test_the_v1_getters_answer_from_the_plugin_header(): void {
		$header = self::read_header();

		self::assertSame( tiparna_lowc_get_plugin_name(), dws_lowc_name() );
		self::assertSame( $header['Version'], dws_lowc_version() );
		self::assertSame( TIPARNA_LOWC_FILE, dws_lowc_path() );
		self::assertSame( $header['RequiresPHP'], dws_lowc_min_php() );
		self::assertSame( $header['RequiresWP'], dws_lowc_min_wp() );
		self::assertSame(
			array(
				array( 'dws_lowc_name', 'tiparna_lowc_get_plugin_name()' ),
				array( 'dws_lowc_version', 'tiparna_lowc_get_plugin_version()' ),
				array( 'dws_lowc_path', 'TIPARNA_LOWC_FILE' ),
				array( 'dws_lowc_min_php', '' ),
				array( 'dws_lowc_min_wp', '' ),
			),
			$this->deprecated
		);
	}

	public function test_the_v1_constants_hold_the_plugin_header(): void {
		$header = self::read_header();

		self::assertSame( 'Linked Orders for WooCommerce', DWS_LOWC_NAME );
		self::assertSame( $header['Version'], DWS_LOWC_VERSION );
		self::assertSame( TIPARNA_LOWC_FILE, DWS_LOWC_PATH );
		self::assertSame( $header['RequiresPHP'], DWS_LOWC_MIN_PHP );
		self::assertSame( $header['RequiresWP'], DWS_LOWC_MIN_WP );
	}

	// The shims build each name as v1 built it, so a name v1 normalized still matches the hook the plugin fires.
	#[DataProvider( 'hook_tags' )]
	public function test_a_v1_hook_tag_builds_as_v1_built_it( string $shim, array $arguments, string $expected ): void {
		self::assertSame( $expected, $shim( ...$arguments ) );
		self::assertSame( array( array( $shim, '' ) ), $this->deprecated );
	}

	// v1's setters write the links outside the linking lock, so each names the functions that write them under it, and keeps working as v1's did.
	#[DataProvider( 'storages' )]
	public function test_the_node_setters_store_links_as_v1_did_and_name_their_replacements( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent      = $this->create_order();
		$child       = $this->create_order();
		$other       = $this->create_order();
		$parent_node = tiparna_lowc_get_order_node( $parent->get_id() );
		$child_node  = tiparna_lowc_get_order_node( $child->get_id() );
		$other_node  = tiparna_lowc_get_order_node( $other->get_id() );
		self::assertInstanceOf( \Tiparna_LOWC_Order_Node::class, $parent_node );
		self::assertInstanceOf( \Tiparna_LOWC_Order_Node::class, $child_node );
		self::assertInstanceOf( \Tiparna_LOWC_Order_Node::class, $other_node );

		self::assertTrue( $parent_node->add_child( $child_node ) );
		$child_node->save();
		$parent_node->save();
		self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $child->get_id() )?->get_parent()?->get_order()->get_id() );
		self::assertSame( array( $parent->get_id(), $child->get_id() ), tiparna_lowc_get_orders_tree( $parent->get_id() ) );

		$other_node->set_parent( $parent_node );
		self::assertSame( 1, $other_node->get_depth() );
		$parent_node->set_children( array( $other_node, 'not a node' ) );
		$other_node->set_depth( 3 );
		$other_node->save();
		$parent_node->save();

		$stored = wc_get_order( $other->get_id() );
		self::assertSame( '3', (string) $stored->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( (string) $parent->get_id(), (string) $stored->get_meta( '_tiparna_lowc_parent' ) );
		self::assertSame( array( $other->get_id() ), wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );

		$either = 'tiparna_lowc_link_orders() or tiparna_lowc_unlink_order()';
		self::assertSame(
			array(
				array( 'Tiparna_LOWC_Order_Node::add_child', 'tiparna_lowc_link_orders()' ),
				array( 'Tiparna_LOWC_Order_Node::save', $either ),
				array( 'Tiparna_LOWC_Order_Node::save', $either ),
				array( 'Tiparna_LOWC_Order_Node::set_parent', 'tiparna_lowc_link_orders()' ),
				array( 'Tiparna_LOWC_Order_Node::set_children', $either ),
				array( 'Tiparna_LOWC_Order_Node::set_depth', $either ),
				array( 'Tiparna_LOWC_Order_Node::save', $either ),
				array( 'Tiparna_LOWC_Order_Node::save', $either ),
			),
			$this->deprecated
		);
	}

	// An extension that adds a child through its node saves both nodes, so an accepted child with a parent of its own would end up in two trees.
	public function test_a_node_adds_only_a_lone_root_and_keeps_the_children_it_has(): void {
		$root  = $this->create_order();
		$child = $this->create_order();
		$lone  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		$get_node = static fn ( \WC_Order $order ): \Tiparna_LOWC_Order_Node => new \Tiparna_LOWC_Order_Node( $order->get_id() );

		foreach ( array( $root, $child, $lone ) as $refused ) {
			self::assertFalse( $get_node( $lone )->add_child( $get_node( $refused ) ) );
		}

		$root_node = $get_node( $root );
		$lone_node = $get_node( $lone );
		self::assertTrue( $root_node->add_child( $lone_node ) );
		self::assertSame( 1, $lone_node->get_depth() );
		self::assertSame( array( $child->get_id(), $lone->get_id() ), \array_map( static fn ( \Tiparna_LOWC_Order_Node $node ): int => $node->get_order()->get_id(), $root_node->get_children() ) );
	}

	// The node reads its order's meta on first use, which must not undo a depth set before it.
	public function test_a_depth_set_on_a_node_nothing_has_read_yet_stays(): void {
		$node = new \Tiparna_LOWC_Order_Node( $this->create_order()->get_id() );

		$node->set_depth( 2 );

		self::assertSame( 2, $node->get_depth() );
	}

	// The v1 hooks fire at the earliest priority, so every v1 listener runs before a v2 listener of any later one.
	public function test_the_v1_boot_hooks_fire_at_the_earliest_priority_with_the_failure(): void {
		$fired = array();
		$spy   = static function ( mixed $error = null ) use ( &$fired ): void {
			$fired[] = array( current_action(), $error );
		};
		add_action( 'dws_lowc_initialized', $spy );
		add_action( 'dws_lowc_initialization_failure', $spy );
		add_action( 'linked_orders_for_woocommerce/boot/succeeded', $spy, PHP_INT_MIN + 1 );
		add_action( 'linked_orders_for_woocommerce/boot/failed', $spy, PHP_INT_MIN + 1 );
		$error = new \RuntimeException( 'Failed.' );

		try {
			do_action( 'linked_orders_for_woocommerce/boot/succeeded' );
			do_action( 'linked_orders_for_woocommerce/boot/failed', $error );
		} finally {
			remove_action( 'dws_lowc_initialized', $spy );
			remove_action( 'dws_lowc_initialization_failure', $spy );
			remove_action( 'linked_orders_for_woocommerce/boot/succeeded', $spy, PHP_INT_MIN + 1 );
			remove_action( 'linked_orders_for_woocommerce/boot/failed', $spy, PHP_INT_MIN + 1 );
		}

		self::assertSame(
			array(
				array( 'dws_lowc_initialized', null ),
				array( 'linked_orders_for_woocommerce/boot/succeeded', '' ),
				array( 'dws_lowc_initialization_failure', $error ),
				array( 'linked_orders_for_woocommerce/boot/failed', $error ),
			),
			$fired
		);
		self::assertSame(
			array(
				array( 'dws_lowc_initialized', 'linked_orders_for_woocommerce/boot/succeeded' ),
				array( 'dws_lowc_initialization_failure', 'linked_orders_for_woocommerce/boot/failed' ),
			),
			$this->deprecated
		);
		foreach ( array( 'linked_orders_for_woocommerce/boot/succeeded', 'linked_orders_for_woocommerce/boot/failed' ) as $hook ) {
			$relays = \array_filter( $GLOBALS['wp_filter'][ $hook ]->callbacks[ PHP_INT_MIN ] ?? array(), static fn ( array $callback ): bool => $callback['function'] instanceof \Closure && \dirname( TIPARNA_LOWC_FILE ) . '/src/Plugin.php' === new \ReflectionFunction( $callback['function'] )->getFileName() );
			self::assertCount( 1, $relays, $hook );
		}
	}

	public function test_each_v1_function_answers_as_its_replacement(): void {
		$parent = $this->create_order();
		$linked = $this->create_order();
		self::assertTrue( dws_lowc_link_orders( $parent->get_id(), $linked->get_id() ) );
		$child = dws_lowc_create_linked_child( $parent->get_id() );
		self::assertIsInt( $child );
		$this->orders[] = $child;
		$calls          = array(
			'link_orders'                      => null,
			'create_linked_child'              => null,
			'get_order_node'                   => array( $child ),
			'is_root_order'                    => array( $parent->get_id() ),
			'get_root_order'                   => array( $child ),
			'get_orders_tree'                  => array( $child ),
			'get_supported_order_types'        => array(),
			'is_supported_order'               => array( $child ),
			'get_valid_statuses_for_new_child' => array( 'shop_order', $parent ),
		);

		foreach ( \array_filter( $calls, 'is_array' ) as $name => $arguments ) {
			self::assertEquals( "tiparna_lowc_$name"( ...$arguments ), "dws_lowc_$name"( ...$arguments ), $name );
		}

		self::assertSame( \array_map( static fn ( string $name ): array => array( "dws_lowc_$name", "tiparna_lowc_$name()" ), \array_keys( $calls ) ), $this->deprecated );
	}

	// v1's functions told a failure by false or null, which code written against v1 compares with.
	public function test_v1s_link_functions_answer_a_failure_as_v1_did(): void {
		$parent = $this->create_order();
		$linked = $this->create_order();
		$lone   = $this->create_order();
		$error  = new \WP_Error( 'failed', 'Failed.' );
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $linked->get_id() ) );
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );

		try {
			self::assertFalse( dws_lowc_link_orders( $lone->get_id(), $linked->get_id() ) );
			self::assertNull( dws_lowc_link_orders( $lone->get_id(), \PHP_INT_MAX ) );
			self::assertNull( dws_lowc_create_linked_child( \PHP_INT_MAX ) );
			self::assertNull( dws_lowc_create_linked_child( $lone->get_id(), array( 'create_function' => 'tiparna_lowc_no_such_function' ) ) );
			self::assertNull( dws_lowc_create_linked_child( $lone->get_id(), array( 'create_function' => '__return_zero' ) ) );
			self::assertSame( $error, dws_lowc_create_linked_child( $lone->get_id(), array( 'create_function' => static fn (): \WP_Error => $error ) ) );
		} finally {
			remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		}
	}

	// Code written against v1 type-hints the model and tests for it under v1's name.
	public function test_the_model_answers_to_v1s_name(): void {
		self::assertSame( \Tiparna_LOWC_Order_Node::class, new \ReflectionClass( 'DWS_Order_Node' )->getName() );
	}

	protected static function read_header(): array {
		return get_file_data(
			TIPARNA_LOWC_FILE,
			array(
				'Version'     => 'Version',
				'RequiresWP'  => 'Requires at least',
				'RequiresPHP' => 'Requires PHP',
			)
		);
	}
}
