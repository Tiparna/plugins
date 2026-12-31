<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Integrations;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Integrations\LinkedOrders;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\NoticeScope;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( LinkedOrders::class )]
final class LinkedOrdersTest extends TestCase {
	use CreatesQuotesTrait;
	use CreatesUsersTrait;
	use RecordsMessagesTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const string LINK = 'tiparna_qrwc_linked_orders_link_quotes';

	protected const string AS_CHILDREN = 'tiparna_qrwc_linked_orders_quotes_as_children';

	protected const array OPTIONS = array( self::LINK, self::AS_CHILDREN, 'tiparna_lowc_max_depth', 'tiparna_lowc_autocomplete_descendants' );

	#[Before]
	protected function prepare_shop(): void {
		update_option( self::LINK, 'no' );
		update_option( self::AS_CHILDREN, 'no' );
		update_option( 'tiparna_lowc_max_depth', '1' );
		wp_set_current_user( 1 );
	}

	#[After]
	protected function log_out(): void {
		wp_set_current_user( 0 );
	}

	public function test_the_plugin_boots_without_linked_orders(): void {
		self::assertTrue( LinkedOrders::should_load() );
		$order   = $this->create_order()->get_id();
		$request = self::request( "\$quote = tiparna_qrwc_create_quote_from_order( $order ); echo wp_json_encode( array( " . LinkedOrders::class . '::should_load(), $quote->get_type(), $quote->delete( true ) ) );', '--skip-plugins=linked-orders-for-woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( '[false,"tiparna_shop_quote",true]', $request['last'], $request['output'] );
	}

	#[DataProvider( 'storages' )]
	public function test_quotes_are_linked_only_where_the_shop_allows_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_quote();
		$other = $this->create_quote();

		self::assertFalse( tiparna_lowc_is_supported_order( $quote ) );
		self::assertInstanceOf( \WP_Error::class, tiparna_lowc_link_orders( $quote->get_id(), $other->get_id() ) );

		update_option( self::LINK, 'yes' );
		self::assertTrue( tiparna_lowc_is_supported_order( $quote ) );
		self::assertTrue( tiparna_lowc_link_orders( $quote->get_id(), $other->get_id() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_new_child_of_a_quote_in_any_status_is_a_quote( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::LINK, 'yes' );
		$addresses = array();
		$listen    = static function ( \Tiparna_QRWC_Quote $quote ) use ( &$addresses ): void {
			$addresses[ $quote->get_id() ] = array( $quote->get_billing_email(), $quote->get_shipping_city() );
		};
		foreach ( array( 'quote-request', 'quote-accepted', 'quote-cancelled' ) as $status ) {
			$parent = $this->create_quote( $status );
			$parent->set_currency( 'JPY' );
			$parent->set_shipping_city( 'Springfield' );
			$parent->save();
			self::assertTrue( tiparna_lowc_get_order_node( $parent->get_id() )?->can_create_child() );

			add_action( 'quote_requests_for_woocommerce/quote/status_changed', $listen );
			$child = tiparna_lowc_create_linked_child( $parent->get_id() );
			remove_action( 'quote_requests_for_woocommerce/quote/status_changed', $listen );

			self::assertIsInt( $child );
			$this->orders[] = $child;
			self::assertSame( array( 'grace@example.com', 'Springfield' ), $addresses[ $child ] ?? null );
			$child = tiparna_qrwc_get_quote( $child );
			self::assertSame( array( 'quote-request', 'grace@example.com', 'JPY' ), array( $child?->get_status(), $child?->get_billing_email(), $child?->get_currency() ) );
			self::assertSame( $parent->get_id(), tiparna_lowc_get_order_node( $child )?->get_parent()?->get_order()->get_id() );
		}

		self::assertSame( 'Add new child quote', get_post_type_object( 'tiparna_shop_quote' )->labels->linked_orders_for_woocommerce_add_new_child ?? null );
	}

	#[DataProvider( 'storages' )]
	public function test_the_new_child_of_an_order_stays_an_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::LINK, 'yes' );
		update_option( self::AS_CHILDREN, 'yes' );

		$child = tiparna_lowc_create_linked_child( $this->create_order()->get_id() );

		self::assertIsInt( $child );
		$this->orders[] = $child;
		self::assertSame( array( 'shop_order', 'pending' ), array( wc_get_order( $child )->get_type(), wc_get_order( $child )->get_status() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_made_from_an_order_becomes_its_child_where_the_shop_allows_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order();

		self::assertNull( $this->get_parent_of_a_quote_from( $order ) );
		update_option( self::LINK, 'yes' );
		self::assertNull( $this->get_parent_of_a_quote_from( $order ) );

		update_option( self::LINK, 'no' );
		update_option( self::AS_CHILDREN, 'yes' );
		self::assertSame( $order->get_id(), $this->get_parent_of_a_quote_from( $order ) );
		self::assertSame( array(), $this->get_messages() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_link_keeps_what_another_plugin_changes_on_the_new_quote( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::AS_CHILDREN, 'yes' );
		$change = static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_conditions( 'Half in advance.' );
		add_action( 'quote_requests_for_woocommerce/quote_from_order/created', $change, 5 );

		try {
			$order = $this->create_order();
			$quote = tiparna_qrwc_create_quote_from_order( $order->get_id() );
		} finally {
			remove_action( 'quote_requests_for_woocommerce/quote_from_order/created', $change, 5 );
		}

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		$this->orders[] = $quote->save();
		$stored         = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( array( 'Half in advance.', (string) $order->get_id() ), array( $stored?->get_conditions(), $stored?->get_meta( '_tiparna_lowc_parent' ) ) );
	}

	// A job has no user, and a customer whose request runs the function has no place for a notice to staff.
	#[DataProvider( 'storages' )]
	public function test_code_that_runs_without_staff_links_the_quote_and_shows_nobody_a_failure( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::AS_CHILDREN, 'yes' );
		$order    = $this->create_order();
		$customer = $this->create_user( 'tiparna-qrwc-customer', 'customer' );
		$refuse   = static fn ( array $order_types ): array => \array_diff( $order_types, array( 'shop_order' ) );

		try {
			foreach ( array( 0, $customer ) as $user_id ) {
				wp_set_current_user( $user_id );
				self::assertSame( $order->get_id(), $this->get_parent_of_a_quote_from( $order ) );

				add_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', $refuse, 11 );
				self::assertNull( $this->get_parent_of_a_quote_from( $order ) );
				remove_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', $refuse, 11 );
			}

			self::assertSame( array(), $this->notices->get_notices( NoticeScope::User, $customer ) );
			self::assertSame( array( 'error', 'error' ), \array_values( $this->logged ) );
			self::assertStringContainsString( "was not linked to order {$order->get_id()}: ", \array_key_first( $this->logged ) );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', $refuse, 11 );
		}
	}

	// With quotes under orders alone, the quote's own box offers no child, as in v1.
	public function test_a_quote_under_an_order_gets_no_children_of_its_own_until_quotes_are_linked_too(): void {
		update_option( self::AS_CHILDREN, 'yes' );
		update_option( 'tiparna_lowc_max_depth', '3' );
		$quote = $this->create_quote();
		self::assertTrue( tiparna_lowc_link_orders( $this->create_order()->get_id(), $quote->get_id() ) );

		self::assertFalse( tiparna_lowc_get_order_node( $quote->get_id() )?->can_create_child() );
		update_option( self::LINK, 'yes' );
		self::assertTrue( tiparna_lowc_get_order_node( $quote->get_id() )?->can_create_child() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_that_cannot_be_linked_stays_and_the_reason_is_shown( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::AS_CHILDREN, 'yes' );
		$root  = $this->create_order();
		$order = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $order->get_id() ) ); // At the maximum depth.
		$refuse = static fn (): bool => false;

		self::assertNull( $this->get_parent_of_a_quote_from( $order ) );
		self::assertCount( 1, $this->get_messages() );
		self::assertStringEndsWith( " was not linked to order #{$order->get_id()}: The order cannot have a new linked child.", $this->get_messages()[0] );

		add_filter( 'linked_orders_for_woocommerce/node/can_create_child', $refuse );
		try {
			self::assertNull( $this->get_parent_of_a_quote_from( $root ) );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/node/can_create_child', $refuse );
		}

		self::assertCount( 2, $this->get_messages() );
		self::assertStringEndsWith( " was not linked to order #{$root->get_id()}: The order cannot have a new linked child.", $this->get_messages()[1] );
	}

	#[DataProvider( 'storages' )]
	public function test_a_tree_names_a_quotes_status_wherever_it_shows( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::AS_CHILDREN, 'yes' );
		$order = $this->create_order();
		$quote = $this->create_quote( 'quote-waiting' );
		self::assertTrue( tiparna_lowc_link_orders( $order->get_id(), $quote->get_id() ) );

		$children = tiparna_lowc_get_order_node( $order->get_id() )?->get_children() ?? array();

		self::assertSame( "Quote #{$quote->get_id()} - Waiting on customer", $children[0]?->get_formatted_name() );
		self::assertSame( "Order #{$order->get_id()} - Pending payment", $children[0]?->get_parent()?->get_formatted_name() );
	}

	#[DataProvider( 'storages' )]
	public function test_completing_an_order_leaves_the_quotes_under_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::AS_CHILDREN, 'yes' );
		update_option( 'tiparna_lowc_autocomplete_descendants', 'yes' );
		$order = $this->create_order();
		$quote = $this->create_quote( 'quote-waiting' );
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $order->get_id(), $quote->get_id() ) );
		self::assertTrue( tiparna_lowc_link_orders( $order->get_id(), $child->get_id() ) );

		wc_get_order( $order->get_id() )->update_status( 'completed' );

		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( 'completed', wc_get_order( $child->get_id() )->get_status() );
	}

	// v1 put the new order under the first order of the tree, which the repair began with.
	#[DataProvider( 'storages' )]
	public function test_the_order_from_a_quote_goes_under_the_order_the_tree_begins_with( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( self::AS_CHILDREN, 'yes' );
		update_option( 'tiparna_lowc_max_depth', '3' );
		$root  = $this->create_order();
		$child = $this->create_order();
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $child->get_id() ) );
		$under_child = $this->create_quote( 'quote-waiting' );
		self::assertTrue( tiparna_lowc_link_orders( $child->get_id(), $under_child->get_id() ) );

		self::assertSame( $root->get_id(), $this->get_parent_of_an_order_from( $under_child ) );
		self::assertNull( $this->get_parent_of_an_order_from( $this->create_quote( 'quote-waiting' ) ) );

		$under_quote = $this->create_quote( 'quote-waiting' );
		update_option( self::LINK, 'yes' );
		self::assertTrue( tiparna_lowc_link_orders( $this->create_quote()->get_id(), $under_quote->get_id() ) );
		self::assertNull( $this->get_parent_of_an_order_from( $under_quote ) );

		$without_setting = $this->create_quote( 'quote-waiting' );
		self::assertTrue( tiparna_lowc_link_orders( $root->get_id(), $without_setting->get_id() ) );
		update_option( self::AS_CHILDREN, 'no' );
		self::assertNull( $this->get_parent_of_an_order_from( $without_setting ) );
		self::assertSame( array( array(), array() ), array( $this->get_messages(), $this->logged ) );
	}

	// The customer has accepted by then, so a missing link is for staff to add.
	public function test_an_order_that_cannot_be_linked_stays_the_quotes_order(): void {
		update_option( self::AS_CHILDREN, 'yes' );
		$quote = $this->create_quote( 'quote-waiting' );
		self::assertTrue( tiparna_lowc_link_orders( $this->create_order()->get_id(), $quote->get_id() ) );
		$refuse = static fn ( array $order_types ): array => doing_action( 'quote_requests_for_woocommerce/order_from_quote/created' ) ? array( 'tiparna_shop_quote' ) : $order_types;
		add_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', $refuse, 11 );
		wp_set_current_user( 0 );

		try {
			self::assertNull( $this->get_parent_of_an_order_from( $quote ) );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', $refuse, 11 );
		}

		self::assertInstanceOf( \WC_Order::class, tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order() );
		self::assertSame( array( 'error' ), \array_values( $this->logged ) );
		self::assertSame( array(), $this->get_messages() );
	}

	protected function get_parent_of_an_order_from( \Tiparna_QRWC_Quote $quote ): ?int {
		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		$this->orders[] = $order->get_id();

		return tiparna_lowc_get_order_node( $order->get_id() )?->get_parent()?->get_order()->get_id();
	}

	protected function get_parent_of_a_quote_from( \WC_Order $order ): ?int {
		$quote = tiparna_qrwc_create_quote_from_order( $order->get_id() );
		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		$this->orders[] = $quote->get_id();
		self::assertSame( tiparna_qrwc_get_quote( $quote->get_id() )?->get_meta( '_tiparna_lowc_parent' ), $quote->get_meta( '_tiparna_lowc_parent' ) ); // The caller gets the quote as it is stored.

		return tiparna_lowc_get_order_node( $quote->get_id() )?->get_parent()?->get_order()->get_id();
	}
}
