<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class DeprecatedHooksTest extends TestCase {
	use LoadsAdminScreensTrait;
	use OrderStorageTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_lowc_autocomplete_descendants' );

	public static function renamed_hooks(): array {
		return array(
			'creation-args'              => array( 'create_linked_order_args', 'linked_orders_for_woocommerce/linked_order/creation_args', 'create_linked_child' ),
			'created'                    => array( 'created_linked_order', 'linked_orders_for_woocommerce/linked_order/created', 'create_linked_child' ),
			'formatted-name'             => array( 'node/get_formatted_name', 'linked_orders_for_woocommerce/node/formatted_name', 'format_node_name' ),
			'after-add-new-child-button' => array( 'metabox_output/after_add_new_child_button', 'linked_orders_for_woocommerce/meta_box/after_add_new_child_button', 'render_meta_box' ),
			'preceding-column'           => array( 'list_table_output/column/insert_after', 'linked_orders_for_woocommerce/list_table/preceding_column', 'list_columns' ),
			'column-content'             => array( 'list_table_output/column/content', 'linked_orders_for_woocommerce/list_table/column_content', 'render_depth_cell' ),
		);
	}

	public static function shared_hooks(): array {
		return array(
			'supported-order-types'        => array( 'post_type/supported_order_types', 'read_supported_order_types', array( 'array' ) ),
			'valid-statuses-for-new-child' => array( 'post_type/valid_statuses_for_new_child', 'check_child_creation', array( 'array', 'string', \WC_Order::class ) ),
			'status-name'                  => array( 'node/status_name', 'format_node_name', array( 'string', \WP_Post_Type::class, \WC_Order::class, \Tiparna_LOWC_Order_Node::class ) ),
			'can-create-child'             => array( 'node/can_create_child', 'check_child_creation', array( 'bool', 'null', \WC_Order::class, \Tiparna_LOWC_Order_Node::class ) ),
			'should-autocomplete'          => array( 'autocompletion/should_autocomplete', 'complete_order', array( 'bool', 'int' ) ),
			'completed-status'             => array( 'autocompletion/completed_status', 'complete_order', array( 'string', \WC_Order::class ) ),
		);
	}

	#[Before]
	protected function log_in(): void {
		wp_set_current_user( 1 );
	}

	// The column hooks of the orders list would stay for the tests after this one.
	#[After]
	protected function reset_the_screen(): void {
		global $wp_meta_boxes;
		$wp_meta_boxes = array();
		$screen        = wc_get_page_screen_id( 'shop-order' );
		remove_all_filters( "manage_{$screen}_columns" );
		remove_all_actions( "manage_{$screen}_custom_column" );
		unset( $GLOBALS['current_screen'] );
		wp_set_current_user( 0 );
	}

	// A v1 filter returns a value of its own, so the v2 name receives what the v1 listener made of the value and the same further arguments.
	#[DataProvider( 'renamed_hooks' )]
	public function test_a_renamed_hook_fires_its_v1_literal_then_its_v2_name_with_its_arguments( string $v1_leaf, string $v2, string $trigger ): void {
		$v1    = "linked_orders_for_woocommerce/$v1_leaf";
		$fired = array();
		$made  = static fn ( mixed $value ): mixed => match ( true ) {
			\is_bool( $value )   => ! $value,
			\is_string( $value ) => $value . ' (v1)',
			\is_array( $value )  => $value + array( 'tiparna_lowc_v1' => 'tiparna_lowc_v1' ),
			default              => $value,
		};
		$spy   = static function ( mixed ...$arguments ) use ( &$fired, $made ): mixed {
			$fired[] = array( current_filter(), $arguments );
			return $made( $arguments[0] );
		};
		add_filter( $v1, $spy, 10, 9 );
		add_filter( $v2, $spy, 10, 9 );

		try {
			$this->{$trigger}();
		} finally {
			remove_filter( $v1, $spy );
			remove_filter( $v2, $spy );
		}

		self::assertSame( array( $v1, $v2 ), \array_column( $fired, 0 ) );
		list( $v1_arguments, $v2_arguments ) = \array_column( $fired, 1 );
		self::assertSame( $made( $v1_arguments[0] ), $v2_arguments[0] );
		self::assertSame( \array_slice( $v1_arguments, 1 ), \array_slice( $v2_arguments, 1, \count( $v1_arguments ) - 1 ) );
		self::assertSame( array( array( $v1, $v2 ) ), $this->deprecated );
	}

	// Under the slug root these names equal v1's, so each fires once, as v1 fired it and with v1's arguments, with no deprecated twin.
	#[DataProvider( 'shared_hooks' )]
	public function test_a_hook_that_keeps_its_v1_name_fires_once_without_a_deprecation( string $leaf, string $trigger, array $types ): void {
		$name  = "linked_orders_for_woocommerce/$leaf";
		$fired = array();
		$spy   = static function ( mixed ...$arguments ) use ( &$fired ): mixed {
			$fired[] = \array_map( static fn ( mixed $argument ): string => $argument instanceof \WC_Order ? \WC_Order::class : \get_debug_type( $argument ), $arguments );
			return $arguments[0];
		};
		add_filter( $name, $spy, 10, 9 );

		try {
			$this->{$trigger}();
		} finally {
			remove_filter( $name, $spy );
		}

		self::assertSame( array( $types ), $fired );
		self::assertNotContains( $name, \array_column( $this->deprecated, 0 ) );
	}

	protected function read_supported_order_types(): void {
		tiparna_lowc_get_supported_order_types();
	}

	protected function create_linked_child(): void {
		$id = tiparna_lowc_create_linked_child( $this->create_order()->get_id() );
		self::assertIsInt( $id );
		$this->orders[] = $id;
	}

	protected function format_node_name(): void {
		tiparna_lowc_get_order_node( $this->create_order() )?->get_formatted_name();
	}

	protected function check_child_creation(): void {
		tiparna_lowc_get_order_node( $this->create_order() )?->can_create_child();
	}

	// A lone order's tree is the order alone, so each autocompletion filter runs once.
	protected function complete_order(): void {
		$parent = $this->create_order();
		update_option( 'tiparna_lowc_autocomplete_descendants', 'yes' );

		wc_get_order( $parent->get_id() )->update_status( 'completed' );
	}

	protected function render_meta_box(): void {
		global $wp_meta_boxes;
		$order  = $this->create_order();
		$screen = wc_get_page_screen_id( 'shop-order' );
		do_action( 'add_meta_boxes', $screen, $order );
		$box = $wp_meta_boxes[ $screen ]['side']['default']['tiparna-linked-orders'];

		\ob_start();
		\call_user_func( $box['callback'], $order, $box );
		\ob_end_clean();
	}

	protected function list_columns(): void {
		$screen = $this->open_list();
		apply_filters( "manage_{$screen}_columns", array( 'order_total' => 'Total' ) );
	}

	protected function render_depth_cell(): void {
		$screen = $this->open_list();
		\ob_start();
		do_action( "manage_{$screen}_custom_column", 'tiparna_lowc_depth', $this->create_order() );
		\ob_end_clean();
	}

	protected function open_list(): string {
		$screen = wc_get_page_screen_id( 'shop-order' );
		set_current_screen( $screen );

		return $screen;
	}
}
