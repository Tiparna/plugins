<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use Automattic\WooCommerce\Utilities\OrderUtil;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\ChildCreation;
use Tiparna\LinkedOrders\ListTable;
use Tiparna\LinkedOrders\Plugin;
use Tiparna\LinkedOrders\Tests\Support\CreatesUsersTrait;
use Tiparna\LinkedOrders\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RegistersOrderTypeTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;
use Tiparna\LinkedOrders\Tests\Support\RunsRequestsTrait;

#[CoversClass( ListTable::class )]
final class ListTableTest extends TestCase {
	use CreatesUsersTrait;
	use LoadsAdminScreensTrait;
	use OrderStorageTrait;
	use RegistersOrderTypeTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( 'tiparna_lowc_max_depth' );

	protected const array COLUMNS = array(
		'cb'           => '',
		'order_number' => 'Order',
		'order_total'  => 'Total',
		'wc_actions'   => 'Actions',
	);

	#[Before]
	protected function log_in(): void {
		wp_set_current_user( 1 );
	}

	// A screen's column hooks stay for the rest of the process, as they stay for the rest of a request. WooCommerce adds its own only in admin requests, so clearing them removes none of its.
	#[After]
	protected function leave_screen(): void {
		foreach ( array( 'shop_order', self::ORDER_TYPE ) as $type ) {
			$suffix = 'shop_order' === $type ? '' : "--$type";
			foreach ( array( "edit-$type", "woocommerce_page_wc-orders$suffix", "admin_page_wc-orders$suffix" ) as $screen ) {
				remove_all_filters( "manage_{$screen}_columns" );
				remove_all_actions( "manage_{$screen}_custom_column" );
			}

			remove_all_actions( "manage_{$type}_posts_custom_column" );
		}

		unset( $GLOBALS['current_screen'], $GLOBALS['typenow'], $_GET['_tiparna_lowc_depth'], $_GET['_guest_customer_user'], $_GET['_tiparna_linked_order_id'], $_GET['_customer_user'], $_GET['action'] );
		wp_dequeue_script( Plugin::SLUG . '-orders-list-table' );
		wp_dequeue_style( Plugin::SLUG . '-orders-list-table-icons' );
		wp_deregister_script( Plugin::SLUG . '-orders-list-table' );
		wp_deregister_style( Plugin::SLUG . '-orders-list-table-icons' );
		wp_set_current_user( 0 );
	}

	#[DataProvider( 'storages' )]
	public function test_the_depth_column_follows_the_total_and_names_each_orders_level( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order();
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		$screen = $this->open_list();

		self::assertSame( array( 'cb', 'order_number', 'order_total', 'tiparna_lowc_depth', 'wc_actions' ), \array_keys( apply_filters( "manage_{$screen}_columns", self::COLUMNS ) ) );
		self::assertSame( 'Depth', apply_filters( "manage_{$screen}_columns", self::COLUMNS )['tiparna_lowc_depth'] );
		self::assertSame( 'Root', $this->render_cell( $root->get_id() ) );
		self::assertSame( 'Child (level 2)', $this->render_cell( $child->get_id() ) );
		self::assertSame( '', $this->render_cell( $child->get_id(), 'order_total' ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_user_without_the_columns_capability_sees_the_list_unchanged( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order( array( 'customer_id' => 1 ) );
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $order->get_id(), $child->get_id() ) );
		wp_set_current_user( $this->create_user( 'tiparna-lowc-list-table-editor', 'editor' ) );
		$screen = $this->open_list();

		self::assertSame( self::COLUMNS, apply_filters( "manage_{$screen}_columns", self::COLUMNS ) );
		self::assertSame( array(), apply_filters( 'woocommerce_admin_order_actions', array(), wc_get_order( $order->get_id() ) ) );
		self::assertSame( '', $this->render_filters() );
		$_GET['_tiparna_lowc_depth'] = '1'; // A narrowed list would tell the user which orders are children.
		self::assertSame( array( $order->get_id(), $child->get_id() ), \array_values( \array_intersect( $this->query(), array( $order->get_id(), $child->get_id() ) ) ) );
	}

	// The order tables' editor shares its list's screen, whose options would offer the list's column, and WordPress shows every hidden column of the list again once the box is clicked there.
	#[TestWith( array( 'edit' ), 'edited-order' )]
	#[TestWith( array( 'new' ), 'new-order' )]
	public function test_an_orders_editor_does_not_offer_the_lists_column( string $action ): void {
		$this->use_storage( true, false );
		$_GET['action'] = $action;
		$screen         = $this->open_list();

		self::assertSame( self::COLUMNS, apply_filters( "manage_{$screen}_columns", self::COLUMNS ) );
	}

	// The posts list's form sends the chosen bulk action along when its Filter button is clicked, and another plugin's order type can offer WordPress's Edit.
	public function test_the_posts_list_keeps_the_column_while_a_bulk_edit_is_chosen(): void {
		$this->use_storage( false, false );
		$_GET['action'] = 'edit';
		$screen         = $this->open_list();

		self::assertArrayHasKey( 'tiparna_lowc_depth', apply_filters( "manage_{$screen}_columns", self::COLUMNS ) );
	}

	// Sites hide the links or the column from a role by taking one of the two capabilities from it, so each refuses on its own.
	public function test_the_list_needs_both_of_its_capabilities(): void {
		$both  = array( Capabilities::SEE_ORDER_LINKS, Capabilities::SEE_COLUMN );
		$shows = function ( string ...$capabilities ): bool {
			wp_set_current_user( $this->create_holder( 'tiparna-lowc-list-table', ...$capabilities ) );
			$screen = $this->open_list();

			return \array_key_exists( 'tiparna_lowc_depth', apply_filters( "manage_{$screen}_columns", self::COLUMNS ) );
		};

		foreach ( $both as $capability ) {
			self::assertFalse( $shows( $capability ) );
		}

		self::assertTrue( $shows( ...$both ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_depth_filter_lists_every_level_up_to_the_deepest_stored_or_allowed( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		// The shallower order is newer, so only an order by depth finds the deep one.
		foreach ( array( 3, 1 ) as $depth ) {
			$order = $this->create_order();
			$order->update_meta_data( '_tiparna_lowc_depth', (string) $depth );
			$order->set_date_created( \time() + DAY_IN_SECONDS / $depth );
			$order->save();
		}

		$this->open_list();
		$_GET['_tiparna_lowc_depth'] = '2';

		$filters = $this->parse_filters();

		$label = $filters->querySelector( 'label[for="tiparna_lowc_depth_filter_dropdown"]' );
		self::assertSame( 'Filter by depth', \trim( (string) $label?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertContains( 'screen-reader-text', \explode( ' ', (string) $label?->getAttribute( 'class' ) ) );
		$options = \iterator_to_array( $filters->querySelectorAll( 'select[name="_tiparna_lowc_depth"] option' ) );
		self::assertSame( array( '', '0', '1', '2', '3' ), \array_map( static fn ( \Dom\Element $option ): string => $option->getAttribute( 'value' ) ?? '', $options ) );
		self::assertSame( array( 'All depths', 'Roots', 'Children (level 2)', 'Children (level 3)', 'Children (level 4)' ), \array_map( static fn ( \Dom\Element $option ): string => \trim( $option->textContent ), $options ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertTrue( $options[3]->hasAttribute( 'selected' ) );
		self::assertNotNull( $filters->querySelector( 'input[type="hidden"][name="_guest_customer_user"]' ) );
		self::assertNotNull( $filters->querySelector( 'input[type="hidden"][name="_tiparna_linked_order_id"]' ) );

		$_GET['_tiparna_lowc_depth'] = '0';
		self::assertSame( '0', $this->parse_filters()->querySelector( 'select[name="_tiparna_lowc_depth"] option[selected]' )?->getAttribute( 'value' ) );

		update_option( 'tiparna_lowc_max_depth', '5' );
		self::assertSame( array( '', '0', '1', '2', '3', '4', '5' ), \array_map( static fn ( \Dom\Element $option ): string => $option->getAttribute( 'value' ) ?? '', \iterator_to_array( $this->parse_filters()->querySelectorAll( 'select[name="_tiparna_lowc_depth"] option' ) ) ) );
	}

	// v1 read the deepest depth from every order of the type, whatever its status: the Trash, which the list's Trash view shows, or a status another plugin registers only as a post status.
	#[DataProvider( 'storages' )]
	public function test_the_depth_filter_counts_an_order_in_any_status_at_the_deepest_level( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$deep = $this->create_order();
		$deep->update_meta_data( '_tiparna_lowc_depth', '5' );
		$this->open_list();

		register_post_status( 'wc-tiparna-custom' );
		$accepted = static fn ( array $statuses ): array => $statuses + array( 'wc-tiparna-custom' => 'Custom' );
		try {
			foreach ( array( 'trash', 'tiparna-custom' ) as $status ) {
				add_filter( 'wc_order_statuses', $accepted );
				$deep->set_status( $status );
				$deep->save();
				remove_filter( 'wc_order_statuses', $accepted );
				self::assertSame( $status, wc_get_order( $deep->get_id() ) ? wc_get_order( $deep->get_id() )->get_status() : null );

				self::assertNotNull( $this->parse_filters()->querySelector( 'select[name="_tiparna_lowc_depth"] option[value="5"]' ), $status );
			}
		} finally {
			remove_filter( 'wc_order_statuses', $accepted );
			unset( $GLOBALS['wp_post_statuses']['wc-tiparna-custom'] );
		}
	}

	// The tree and guest filters come from a row's link, not the filter bar, and the bar's hidden fields keep them, so the bar says which is on and links to the list without it.
	#[DataProvider( 'storages' )]
	public function test_an_active_tree_or_guest_filter_shows_with_a_link_that_removes_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order();
		$this->open_list();
		$uri                         = $_SERVER['REQUEST_URI'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Restored unchanged after the row.
		$_SERVER['REQUEST_URI']      = '/wp-admin/admin.php?page=wc-orders&paged=2&_tiparna_lowc_depth=1&_tiparna_linked_order_id=' . $order->get_id() . '&_guest_customer_user=guest%2Bbar%40example.com';
		$_GET['_tiparna_lowc_depth'] = '1';

		try {
			self::assertNull( $this->parse_filters()->querySelector( '.tiparna-linked-orders__filter' ) );

			$_GET['_tiparna_linked_order_id'] = (string) $order->get_id();
			$_GET['_guest_customer_user']     = 'guest+bar@example.com';
			$lines                            = \iterator_to_array( $this->parse_filters()->querySelectorAll( '.tiparna-linked-orders__filter' ) );
		} finally {
			$_SERVER['REQUEST_URI'] = $uri;
		}

		self::assertSame( array( 'Billed to guest+bar@example.com. Remove this filter', 'Linked to #' . $order->get_order_number() . '. Remove this filter' ), \array_map( static fn ( \Dom\Element $line ): string => \preg_replace( '/\s+/', ' ', \trim( $line->textContent ) ), $lines ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( array( '/wp-admin/admin.php?page=wc-orders&_tiparna_lowc_depth=1&_tiparna_linked_order_id=' . $order->get_id(), '/wp-admin/admin.php?page=wc-orders&_tiparna_lowc_depth=1&_guest_customer_user=guest%2Bbar%40example.com' ), \array_map( static fn ( \Dom\Element $line ): string => (string) $line->querySelector( 'a' )?->getAttribute( 'href' ), $lines ) );
	}

	// WooCommerce counts the order tables' list from its cache only when the query holds no argument beyond its own.
	public function test_an_unfiltered_list_keeps_its_query_as_it_came(): void {
		$this->use_storage( true, false );
		$this->open_list();

		$args = array(
			'type'   => 'shop_order',
			'status' => array( 'wc-pending' ),
			'limit'  => 20,
			'page'   => 1,
		);

		self::assertSame( $args, apply_filters( 'woocommerce_order_list_table_prepare_items_query_args', $args ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_list_filters_by_depth_by_guest_email_and_by_tree( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root   = $this->create_order( array( 'customer_id' => 0 ) );
		$child  = $this->create_order();
		$other  = $this->create_order();
		$sister = $this->create_order( array( 'customer_id' => 0 ) );
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		foreach ( array( $root, $sister ) as $guest ) {
			$guest = wc_get_order( $guest->get_id() );
			$guest->set_billing_email( 'guest-' . $root->get_id() . '@example.com' );
			$guest->save();
		}

		$this->open_list();

		$_GET['_tiparna_lowc_depth'] = '1';
		self::assertSame( array( $child->get_id() ), \array_values( \array_intersect( $this->query(), array( $root->get_id(), $child->get_id(), $other->get_id() ) ) ) );
		$_GET['_tiparna_lowc_depth'] = '0';
		self::assertSame( array( $root->get_id(), $other->get_id() ), \array_values( \array_intersect( $this->query(), array( $root->get_id(), $child->get_id(), $other->get_id() ) ) ) );
		unset( $_GET['_tiparna_lowc_depth'] );

		$_GET['_guest_customer_user'] = 'guest-' . $root->get_id() . '@example.com';
		self::assertSame( array( $root->get_id(), $sister->get_id() ), $this->query() );
		unset( $_GET['_guest_customer_user'] );

		$_GET['_tiparna_linked_order_id'] = (string) $child->get_id();
		self::assertSame( array( $root->get_id(), $child->get_id() ), $this->query() );
		$_GET['_tiparna_linked_order_id'] = (string) \PHP_INT_MAX;
		self::assertSame( array(), $this->query() );
	}

	#[DataProvider( 'storages' )]
	public function test_the_depth_filter_narrows_another_extensions_alternatives_rather_than_joining_them( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order();
		$child = $this->create_order();
		$other = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		foreach ( array( $root, $child ) as $flagged ) {
			$flagged = wc_get_order( $flagged->get_id() );
			$flagged->update_meta_data( '_tiparna_lowc_test_flag', 'yes' );
			$flagged->save();
		}

		$this->open_list();
		$_GET['_tiparna_lowc_depth'] = '0';

		$either = array(
			'relation' => 'OR',
			array(
				'key'   => '_tiparna_lowc_test_flag',
				'value' => 'yes',
			),
			array(
				'key'   => '_tiparna_lowc_test_flag',
				'value' => 'maybe',
			),
		);

		self::assertSame( array( $root->get_id() ), \array_values( \array_intersect( $this->query( null, $either ), array( $root->get_id(), $child->get_id(), $other->get_id() ) ) ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_search_of_a_tree_finds_only_orders_of_the_tree( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root   = $this->create_order();
		$child  = $this->create_order();
		$sister = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		foreach ( array( $child, $sister ) as $order ) {
			$order = wc_get_order( $order->get_id() );
			$order->set_billing_email( 'searched-' . $root->get_id() . '@example.com' );
			$order->save();
		}

		$this->open_list();
		self::assertSame( array( $child->get_id(), $sister->get_id() ), $this->search( 'searched-' . $root->get_id() . '@example.com' ) );
		$_GET['_tiparna_linked_order_id'] = (string) $root->get_id();
		self::assertSame( array( $child->get_id() ), $this->search( 'searched-' . $root->get_id() . '@example.com' ) );
		wp_set_current_user( $this->create_user( 'tiparna-lowc-list-table-editor', 'editor' ) ); // A narrowed list would tell the user which orders are linked.
		self::assertSame( array( $child->get_id(), $sister->get_id() ), $this->search( 'searched-' . $root->get_id() . '@example.com' ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_tree_filter_narrows_the_orders_another_extension_found_rather_than_replacing_them( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order();
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		$this->open_list();
		$_GET['_tiparna_linked_order_id'] = (string) $child->get_id();

		self::assertSame( array( $child->get_id() ), $this->query( array( $child->get_id(), $this->create_order()->get_id() ) ) );
	}

	#[DataProvider( 'storages' )]
	public function test_an_order_row_offers_its_customers_orders_its_tree_and_a_new_child( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order( array( 'customer_id' => 1 ) );
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		$this->open_list();
		$list = OrderUtil::custom_orders_table_usage_is_enabled() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );

		$actions = apply_filters( 'woocommerce_admin_order_actions', array( 'complete' => array( 'action' => 'complete' ) ), wc_get_order( $root->get_id() ) );

		self::assertSame( array( 'view_all_customer_orders', 'view_all_linked_orders', 'create_empty_linked_child', 'complete' ), \array_keys( $actions ) );
		self::assertSame( add_query_arg( '_customer_user', 1, $list ), $actions['view_all_customer_orders']['url'] );
		self::assertSame( 'View all from this customer', $actions['view_all_customer_orders']['name'] );
		self::assertSame( 'View all from this customer (opens in a new tab)', $actions['view_all_customer_orders']['title'] ?? null );
		self::assertSame( add_query_arg( '_tiparna_linked_order_id', $root->get_id(), $list ), $actions['view_all_linked_orders']['url'] );
		self::assertSame( 'View all linked', $actions['view_all_linked_orders']['name'] );
		self::assertSame( 'View all linked (opens in a new tab)', $actions['view_all_linked_orders']['title'] ?? null );
		self::assertArrayNotHasKey( 'title', $actions['create_empty_linked_child'] );
		self::assertSame( 'Add new child order', $actions['create_empty_linked_child']['name'] );
		self::assertSame( ChildCreation::get_url( $root->get_id() ), $actions['create_empty_linked_child']['url'] ?? null );
		self::assertSame( array( 'view-all-customer-orders', 'view-all-linked-orders', 'create-empty-linked-child', 'complete' ), \array_column( $actions, 'action' ) );

		$_GET['_customer_user']           = '1';
		$_GET['_tiparna_linked_order_id'] = (string) $root->get_id();
		self::assertSame( array( 'create_empty_linked_child' ), \array_keys( apply_filters( 'woocommerce_admin_order_actions', array(), wc_get_order( $root->get_id() ) ) ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_row_offers_its_tree_to_a_child_and_to_a_parent_whose_only_child_was_deleted( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$child  = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $parent->get_id(), $child->get_id() ) );
		$this->open_list();

		self::assertArrayHasKey( 'view_all_linked_orders', apply_filters( 'woocommerce_admin_order_actions', array(), wc_get_order( $child->get_id() ) ) );

		wc_get_order( $child->get_id() )->delete( true );

		self::assertArrayHasKey( 'view_all_linked_orders', apply_filters( 'woocommerce_admin_order_actions', array(), wc_get_order( $parent->get_id() ) ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_guest_row_offers_the_orders_of_its_billing_email_unless_the_list_shows_them( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$guest = $this->create_order( array( 'customer_id' => 0 ) );
		$guest->set_billing_email( 'guest+row@example.com' );
		$guest->save();
		$this->open_list();
		$list = OrderUtil::custom_orders_table_usage_is_enabled() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );

		$actions = apply_filters( 'woocommerce_admin_order_actions', array(), $guest );
		self::assertSame( add_query_arg( '_guest_customer_user', \rawurlencode( 'guest+row@example.com' ), $list ), $actions['view_all_customer_orders']['url'] );
		self::assertArrayNotHasKey( 'view_all_linked_orders', $actions );

		$_GET['_guest_customer_user'] = 'guest+row@example.com';
		self::assertArrayNotHasKey( 'view_all_customer_orders', apply_filters( 'woocommerce_admin_order_actions', array(), $guest ) );
	}

	// A request registers the assets once, so each screen starts without them.
	#[DataProvider( 'storages' )]
	public function test_the_list_loads_the_script_and_the_icons_only_on_order_lists_for_a_user_who_sees_the_column( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$enqueued = static function ( string $screen ): array {
			wp_dequeue_script( Plugin::SLUG . '-orders-list-table' );
			wp_dequeue_style( Plugin::SLUG . '-orders-list-table-icons' );
			wp_deregister_script( Plugin::SLUG . '-orders-list-table' );
			wp_deregister_style( Plugin::SLUG . '-orders-list-table-icons' );
			set_current_screen( $screen );
			do_action( 'admin_enqueue_scripts', 'edit.php' );

			return array( wp_script_is( Plugin::SLUG . '-orders-list-table' ), wp_style_is( Plugin::SLUG . '-orders-list-table-icons' ) );
		};
		$list     = $this->open_list();

		self::assertSame( array( true, true ), $enqueued( $list ) );
		self::assertSame( array( false, false ), $enqueued( 'edit-post' ) );
		$_GET['action'] = 'edit';
		self::assertSame( array( false, false ), $enqueued( $hpos ? $list : 'shop_order' ) );
		unset( $_GET['action'] );

		wp_set_current_user( $this->create_user( 'tiparna-lowc-list-table-assets-editor', 'editor' ) );
		self::assertSame( array( false, false ), $enqueued( $list ) );
	}

	// v1 1.2.0 linked any order type its filter named, such as another plugin's.
	#[DataProvider( 'storages' )]
	public function test_another_plugins_order_type_gets_the_column_the_filter_and_links_to_its_own_list( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->register_order_type();
		$root  = $this->create_typed_order();
		$child = $this->create_typed_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		$deeper = $this->create_order();
		$deeper->update_meta_data( '_tiparna_lowc_depth', '3' );
		$deeper->save();
		$screen = $this->open_list( self::ORDER_TYPE );
		$list   = OrderUtil::custom_orders_table_usage_is_enabled() ? admin_url( 'admin.php?page=wc-orders--' . self::ORDER_TYPE ) : admin_url( 'edit.php?post_type=' . self::ORDER_TYPE );

		self::assertSame( 'Depth', apply_filters( "manage_{$screen}_columns", self::COLUMNS )['tiparna_lowc_depth'] ?? null );
		self::assertSame( 'Child (level 2)', $this->render_cell( $child->get_id(), 'tiparna_lowc_depth', self::ORDER_TYPE ) );
		$filters = $this->parse_filters( self::ORDER_TYPE );
		self::assertSame( 'Filter by depth', \trim( (string) $filters->querySelector( 'label[for="tiparna_lowc_depth_filter_dropdown"]' )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertCount( 3, $filters->querySelectorAll( 'select[name="_tiparna_lowc_depth"] option' ) );
		$actions = apply_filters( 'woocommerce_admin_order_actions', array(), wc_get_order( $root->get_id() ) );
		self::assertSame( add_query_arg( '_tiparna_linked_order_id', $root->get_id(), $list ), $actions['view_all_linked_orders']['url'] ?? null );
		self::assertSame( 'Add new child test order', $actions['create_empty_linked_child']['name'] ?? null );
	}

	// WooCommerce lists each order type on a screen of its own, so one type's list never shows the whole tree.
	#[DataProvider( 'storages' )]
	public function test_the_list_of_a_tree_links_to_the_lists_of_the_trees_other_order_types( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->register_order_type();
		$root    = $this->create_typed_order();
		$child   = $this->create_order();
		$sister  = $this->create_order();
		$trashed = $this->create_typed_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $sister->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $child->get_id(), $trashed->get_id() ) );
		wc_get_order( $trashed->get_id() )->delete();
		$_GET['_tiparna_linked_order_id'] = (string) $child->get_id();
		$screens                          = OrderUtil::custom_orders_table_usage_is_enabled() ? 'admin.php?page=wc-orders--' : 'edit.php?post_type=';

		$this->open_list();
		$line = $this->parse_filters()->querySelector( '.tiparna-linked-orders__other-lists' );
		self::assertSame( 'Also linked: Test orders (1).', \trim( (string) $line?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( add_query_arg( '_tiparna_linked_order_id', $child->get_id(), admin_url( $screens . self::ORDER_TYPE ) ), $line->querySelector( 'a' )?->getAttribute( 'href' ) );

		$this->open_list( self::ORDER_TYPE );
		$line = $this->parse_filters( self::ORDER_TYPE )->querySelector( '.tiparna-linked-orders__other-lists' );
		self::assertSame( 'Also linked: Orders (2).', \trim( (string) $line?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.

		self::assertTrue( tiparna_lowc_unlink_order( $child->get_id() ) );
		$this->open_list();
		self::assertNull( $this->parse_filters()->querySelector( '.tiparna-linked-orders__other-lists' ) );
	}

	// A plugin that shows an admin screen's parts on the front end or in a REST response sets a screen there, where WooCommerce's admin functions are missing.
	public function test_a_screen_set_outside_wp_admin_is_not_an_order_list(): void {
		$this->use_storage( true, false );
		$request = self::request( 'require_once ABSPATH . "wp-admin/includes/admin.php"; set_current_screen( "dashboard" ); echo wp_json_encode( array( function_exists( "wc_get_page_screen_id" ), get_current_screen()->id ) );', '--user=1' );

		self::assertSame( '[false,"dashboard"]', $request['last'], $request['output'] );
	}

	protected function open_list( string $type = 'shop_order' ): string {
		$screen = OrderUtil::custom_orders_table_usage_is_enabled() ? wc_get_page_screen_id( $type ) : "edit-$type";
		set_current_screen( $screen );
		$GLOBALS['typenow'] = $type;

		return $screen;
	}

	protected function render_cell( int $order_id, string $column = 'tiparna_lowc_depth', string $type = 'shop_order' ): string {
		\ob_start();
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			do_action( 'manage_' . wc_get_page_screen_id( $type ) . '_custom_column', $column, wc_get_order( $order_id ) );
		} else {
			do_action( "manage_{$type}_posts_custom_column", $column, $order_id );
		}

		return \trim( (string) \ob_get_clean() );
	}

	protected function parse_filters( string $type = 'shop_order' ): \Dom\HTMLDocument {
		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . $this->render_filters( $type ) . '</body></html>', \LIBXML_NOERROR );
	}

	protected function render_filters( string $type = 'shop_order' ): string {
		\ob_start();
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			do_action( 'woocommerce_order_list_table_restrict_manage_orders', $type, 'top' );
		} else {
			do_action( 'restrict_manage_posts', $type, 'top' );
		}

		return \trim( (string) \ob_get_clean() );
	}

	// WooCommerce's orders list sets the term on the order tables' query, while its posts list, which it builds only in admin requests, replaces the query's ids with those of the orders it found.
	protected function search( string $term ): array {
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return $this->query( null, array(), array( 's' => $term ) );
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once WC_ABSPATH . 'includes/admin/list-tables/class-wc-admin-list-table-orders.php';
		$hooks = \array_map( static fn ( \WP_Hook $hook ): \WP_Hook => clone $hook, $GLOBALS['wp_filter'] );
		$page  = $GLOBALS['pagenow'] ?? null;
		new \WC_Admin_List_Table_Orders();
		$GLOBALS['pagenow'] = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored after the query.
		$_GET['s']          = $term;

		try {
			return $this->query( null, array(), array( 's' => $term ) );
		} finally {
			$GLOBALS['wp_filter'] = $hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The hooks from before the list.
			$GLOBALS['pagenow']   = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The value it had.
			unset( $_GET['s'] );
		}
	}

	// The found ids stand in for the orders another extension narrowed the list to, under the key each storage's query reads.
	protected function query( ?array $found = null, array $meta_query = array(), array $others = array() ): array {
		$others += array() === $meta_query ? array() : array( 'meta_query' => $meta_query );
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$args = apply_filters(
				'woocommerce_order_list_table_prepare_items_query_args',
				$others + ( \is_null( $found ) ? array() : array( 'id' => $found ) ) + array(
					'type'    => 'shop_order',
					'status'  => 'any',
					'limit'   => -1,
					'return'  => 'ids',
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			);
			return \array_map( 'intval', wc_get_orders( $args ) );
		}

		$vars = apply_filters(
			'request',
			$others + ( \is_null( $found ) ? array() : array( 'post__in' => $found ) ) + array(
				'post_type'      => 'shop_order',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		// WordPress runs the posts list as its request's main query.
		$main                    = $GLOBALS['wp_the_query'];
		$GLOBALS['wp_the_query'] = new \WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored after the query.
		try {
			return \array_map( 'intval', $GLOBALS['wp_the_query']->query( $vars ) );
		} finally {
			$GLOBALS['wp_the_query'] = $main; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The query it was.
		}
	}
}
