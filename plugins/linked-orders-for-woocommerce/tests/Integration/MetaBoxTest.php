<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use Automattic\WooCommerce\Utilities\OrderUtil;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\MetaBox;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Tests\Support\CreatesUsersTrait;
use Tiparna\LinkedOrders\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RegistersOrderTypeTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;

#[CoversClass( MetaBox::class )]
final class MetaBoxTest extends TestCase {
	use CreatesUsersTrait;
	use LoadsAdminScreensTrait;
	use OrderStorageTrait;
	use RegistersOrderTypeTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_lowc_max_depth' );

	#[Before]
	protected function log_in(): void {
		wp_set_current_user( 1 );
	}

	#[After]
	protected function clear_meta_boxes(): void {
		global $wp_meta_boxes;
		$wp_meta_boxes = array();
		wp_set_current_user( 0 );
	}

	#[DataProvider( 'storages' )]
	public function test_the_box_sits_beside_an_orders_editor_under_its_id( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order();

		$box = $this->register( $order );

		self::assertSame( 'Linked orders', $box['title'] ?? null );
	}

	#[DataProvider( 'storages' )]
	public function test_the_box_is_not_added_for_a_user_without_its_capabilities_or_beside_other_editors( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$user  = $this->create_user( 'tiparna-lowc-meta-box-editor', 'editor' );
		$order = $this->create_order();
		$post  = get_post( wp_insert_post( array( 'post_title' => 'Not an order' ) ) );
		self::assertInstanceOf( \WP_Post::class, $post );

		try {
			self::assertNull( $this->register( $post, 'post' ) );

			wp_set_current_user( $user );
			self::assertNull( $this->register( $order ) );
		} finally {
			wp_delete_post( $post->ID, true );
		}
	}

	// Sites hide the links or the box from a role by taking one of the two capabilities from it, so each refuses on its own.
	public function test_the_box_needs_both_of_its_capabilities(): void {
		$order = $this->create_order();
		$both  = array( Capabilities::SEE_ORDER_LINKS, Capabilities::SEE_METABOX );

		foreach ( $both as $capability ) {
			self::assertNull( $this->register_as_holder_of( $order, $capability ) );
		}

		self::assertNotNull( $this->register_as_holder_of( $order, ...$both ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_box_shows_the_parent_the_children_and_the_button_to_add_a_child( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( 'tiparna_lowc_max_depth', '2' );
		$root  = $this->create_order();
		$order = $this->create_order();
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $order->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $order->get_id(), $child->get_id() ) );

		$box = $this->render( $order->get_id() );

		$parent = $box->querySelector( '.tiparna-linked-orders__parent a' );
		self::assertSame( wc_get_order( $root->get_id() )->get_edit_order_url(), $parent?->getAttribute( 'href' ) );
		self::assertSame( 'Order #' . $root->get_order_number() . ' - Pending payment (opens in a new tab)', \preg_replace( '/\s+/', ' ', \trim( (string) $parent?->textContent ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		$link = $box->querySelector( '#linked-order-' . $child->get_id() . ' a' );
		self::assertSame( wc_get_order( $child->get_id() )->get_edit_order_url(), $link?->getAttribute( 'href' ) );
		foreach ( array( $parent, $link ) as $opens_tab ) {
			self::assertSame( '_blank', $opens_tab?->getAttribute( 'target' ) );
			self::assertSame( '(opens in a new tab)', \trim( (string) $opens_tab?->querySelector( '.screen-reader-text' )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		}

		$button = $box->querySelector( 'a.button' );
		self::assertSame( 'Add new child order', \trim( (string) $button?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( tiparna_lowc_get_order_node( $order->get_id() )?->get_create_child_url(), $button?->getAttribute( 'href' ) );
		$tree = $box->querySelector( 'a.tiparna-linked-orders__tree' );
		self::assertSame( add_query_arg( '_tiparna_linked_order_id', $order->get_id(), OrderUtil::custom_orders_table_usage_is_enabled() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' ) ), $tree?->getAttribute( 'href' ) );
		self::assertSame( '_blank', $tree?->getAttribute( 'target' ) );
		self::assertSame( 'View all linked (opens in a new tab)', \preg_replace( '/\s+/', ' ', \trim( (string) $tree?->textContent ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	#[DataProvider( 'storages' )]
	public function test_a_childless_order_at_the_maximum_depth_says_no_child_can_be_added( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$root  = $this->create_order();
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );

		$box = $this->render( $child->get_id() );

		self::assertSame( 'There are no attached children. Order #' . $child->get_order_number() . ' is at the maximum linked orders depth, set under WooCommerce > Settings > Advanced > Linked Orders.', \preg_replace( '/\s+/', ' ', \trim( (string) $box->querySelector( '.tiparna-linked-orders__no-children' )?->textContent ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertNull( $box->querySelector( 'a.button' ) );
		self::assertNull( $this->render( $this->create_order()->get_id() )->querySelector( 'a.tiparna-linked-orders__tree' ) );
	}

	// v1 1.2.0 linked any order type its filter named, such as another plugin's.
	#[DataProvider( 'storages' )]
	public function test_another_plugins_order_type_gets_the_box_with_a_link_to_its_own_list( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->register_order_type();
		$root  = $this->create_typed_order();
		$child = $this->create_typed_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		$list = OrderUtil::custom_orders_table_usage_is_enabled() ? admin_url( 'admin.php?page=wc-orders--' . self::ORDER_TYPE ) : admin_url( 'edit.php?post_type=' . self::ORDER_TYPE );

		self::assertSame( 'Linked orders', $this->register( wc_get_order( $root->get_id() ), wc_get_page_screen_id( self::ORDER_TYPE ) )['title'] ?? null );
		$box = $this->render( $root->get_id(), wc_get_page_screen_id( self::ORDER_TYPE ) );
		self::assertSame( add_query_arg( '_tiparna_linked_order_id', $root->get_id(), $list ), $box->querySelector( 'a.tiparna-linked-orders__tree' )?->getAttribute( 'href' ) );
		self::assertStringStartsWith( 'Test order #' . $child->get_order_number(), \trim( (string) $box->querySelector( '#linked-order-' . $child->get_id() . ' a' )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( 'Add new child test order', \trim( (string) $box->querySelector( 'a.button' )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	public function test_a_button_another_plugin_adds_shares_the_spaced_row_of_the_boxs_own(): void {
		$add = static function (): void {
			echo '<a class="button acme" href="#">Add new child subscription</a>';
		};
		add_action( 'linked_orders_for_woocommerce/meta_box/after_add_new_child_button', $add );

		try {
			$box = $this->render( $this->create_order()->get_id() );
			self::assertNotNull( $box->querySelector( '.tiparna-linked-orders__actions > a.button-alt + a.acme' ) );
		} finally {
			remove_action( 'linked_orders_for_woocommerce/meta_box/after_add_new_child_button', $add );
		}
	}

	protected function register_as_holder_of( \WC_Order $order, string ...$capabilities ): ?array {
		wp_set_current_user( $this->create_holder( 'tiparna-lowc-meta-box', ...$capabilities ) );

		return $this->register( $order );
	}

	// The posts editor passes its post to the box and the order-tables editor its order, so a row passes what its storage's editor does.
	protected function register( \WC_Order|\WP_Post $post_or_order, ?string $screen = null ): ?array {
		global $wp_meta_boxes;
		$screen ??= wc_get_page_screen_id( 'shop-order' );
		if ( $post_or_order instanceof \WC_Order && ! OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$post_or_order = get_post( $post_or_order->get_id() );
			self::assertInstanceOf( \WP_Post::class, $post_or_order );
		}

		do_action( 'add_meta_boxes', $screen, $post_or_order );
		return $wp_meta_boxes[ $screen ]['side']['default']['tiparna-linked-orders'] ?? null;
	}

	protected function render( int $order_id, ?string $screen = null ): \Dom\HTMLDocument {
		$order = OrderUtil::custom_orders_table_usage_is_enabled() ? wc_get_order( $order_id ) : get_post( $order_id );
		self::assertTrue( $order instanceof \WC_Order || $order instanceof \WP_Post );
		$box = $this->register( $order, $screen );
		self::assertIsArray( $box );

		\ob_start();
		\call_user_func( $box['callback'], $order, $box );

		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );
	}
}
