<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Quotes;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( Permissions::class )]
final class PermissionsTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use VisitsQuotesTrait;

	#[After]
	protected function forget_the_endpoint(): void {
		unset( $GLOBALS['wp']->query_vars['order-received'], $GLOBALS['wp']->query_vars['order-pay'] );
		set_query_var( 'order-received', '' );
	}

	public static function pages(): array {
		return array(
			'view-order'              => array( true, 'show_in_account' ),
			'order-received'          => array( true, 'show_as_received' ),
			'order-received-guest'    => array( false, 'show_as_received' ),
			'order-received-in-block' => array( false, 'show_as_received_in_block' ),
			'tracking'                => array( false, 'show_as_tracked' ),
			'store-api'               => array( false, 'show_in_store_api' ),
			'store-api-unversioned'   => array( false, 'show_in_store_api_unversioned' ),
			'store-api-id-in-query'   => array( false, 'show_in_store_api_by_query' ),
			'store-api-account'       => array( true, 'show_in_store_api' ),
		);
	}

	// The quote was never sent. Each page opens an order with the same customer, key and email, so it would open the quote too.
	#[DataProvider( 'pages' )]
	public function test_no_page_of_woocommerce_opens_a_quote( bool $has_account, string $show ): void {
		$customer_id = $has_account ? $this->create_user( 'grace', 'customer' ) : 0;
		wp_set_current_user( $customer_id );

		foreach ( self::storages() as $storage => $arguments ) {
			$this->delete_orders_and_restore_storage();
			$this->use_storage( ...$arguments );
			$order = $this->create_order( array( 'customer_id' => $customer_id ) );
			$order->set_billing_email( 'grace@example.com' );
			$item = new \WC_Order_Item_Product();
			$item->set_name( 'Engine' );
			$item->set_total( '333.33' );
			$order->add_item( $item );
			$order->set_total( '333.33' );
			$order->save();
			self::assertStringContainsString( '333', $this->$show( $order ), $storage );

			foreach ( array( 'quote-request', 'quote-cancelled', 'quote-waiting' ) as $status ) {
				$shown = $this->$show( $this->create_offer( $customer_id, $status ) );
				foreach ( array( '333.33', '33333', '250.25', '25025', 'Engine', 'Hopper', 'Main Street' ) as $part ) { // The Store API writes amounts without the decimal point.
					self::assertStringNotContainsString( $part, $shown, "$storage $status" );
				}
			}

			$this->delete_orders_and_restore_storage(); // The next storage does not find them.
		}
	}

	#[DataProvider( 'storages' )]
	public function test_a_customer_has_no_right_of_an_orders_owner_over_a_quote( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer( 1 );
		$order = $this->create_order( array( 'customer_id' => 1 ) );

		foreach ( array( 'view_order', 'pay_for_order', 'order_again', 'cancel_order' ) as $capability ) {
			self::assertTrue( user_can( 1, $capability, $order->get_id() ), $capability );
			self::assertFalse( user_can( 1, $capability, $quote->get_id() ), $capability );
		}

		self::assertTrue( user_can( 1, 'pay_for_order' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own, which it also asks about without an order.
		self::assertTrue( user_can( 1, 'edit_shop_order', $quote->get_id() ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- The meta capability of WooCommerce's order type.
	}

	// WooCommerce's REST API for staff reads quotes by the rights to read orders.
	public function test_staff_read_a_quote_through_the_rest_api_and_nobody_else(): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_offer( $owner );
		foreach ( array( array( 1, 200 ), array( 0, 401 ), array( $owner, 403 ) ) as list( $user_id, $status ) ) {
			wp_set_current_user( $user_id );
			self::assertSame( $status, rest_do_request( new \WP_REST_Request( 'GET', "/wc/v3/orders/{$quote->get_id()}" ) )->get_status() );
		}
	}

	public function test_the_store_api_does_not_tell_a_quote_from_a_number_without_an_order(): void {
		$answer = static fn ( int $id ): array => rest_do_request( new \WP_REST_Request( 'GET', "/wc/store/v1/order/$id" ) )->get_data();

		self::assertSame( $answer( \PHP_INT_MAX ), $answer( $this->create_offer()->get_id() ) );
	}

	protected function show_in_account( \WC_Order $order ): string {
		\ob_start();
		\WC_Shortcode_My_Account::view_order( $order->get_id() );

		return (string) \ob_get_clean();
	}

	protected function show_as_received( \WC_Order $order ): string {
		$GLOBALS['wp']->query_vars['order-received'] = (string) $order->get_id();
		$_GET['key']                                 = $order->get_order_key();
		\ob_start();
		\WC_Shortcode_Checkout::output( array() );

		return (string) \ob_get_clean();
	}

	protected function show_as_received_in_block( \WC_Order $order ): string {
		set_query_var( 'order-received', "{$order->get_id()}x" ); // The blocks read it as a number.
		$_GET['key'] = $order->get_order_key();
		$this->run_hooked( 'template_redirect', Permissions::class );

		$page = do_blocks( '<!-- wp:woocommerce/order-confirmation-summary /--><!-- wp:woocommerce/order-confirmation-totals /-->' );
		remove_filter( 'woocommerce_order_shipping_to_display_shipped_via', '__return_empty_string' ); // WooCommerce leaves it for the rest of the request.
		return $page;
	}

	protected function show_as_tracked( \WC_Order $order ): string {
		$GLOBALS['post'] = get_post( (int) wc_get_page_id( 'myaccount' ) );
		$_REQUEST        = array(
			'orderid'                          => (string) $order->get_id(),
			'order_email'                      => $order->get_billing_email(),
			'woocommerce-order-tracking-nonce' => wp_create_nonce( 'woocommerce-order_tracking' ),
		);

		return do_shortcode( '[woocommerce_order_tracking]' );
	}

	protected function show_in_store_api( \WC_Order $order, string $root = 'wc/store/v1' ): string {
		$request = new \WP_REST_Request( 'GET', "/$root/order/{$order->get_id()}" );
		$request->set_query_params(
			array(
				'key'           => $order->get_order_key(),
				'billing_email' => $order->get_billing_email(),
			)
		);

		return (string) wp_json_encode( rest_do_request( $request )->get_data() );
	}

	protected function show_in_store_api_unversioned( \WC_Order $order ): string {
		return $this->show_in_store_api( $order, 'WC/Store' ); // WordPress finds a route in any case.
	}

	// A parameter of the query goes before the one of the same name in the route, and WooCommerce reads it as a number.
	protected function show_in_store_api_by_query( \WC_Order $order ): string {
		$request = new \WP_REST_Request( 'GET', "/wc/store/v1/order/{$this->create_order()->get_id()}" );
		$request->set_query_params(
			array(
				'id'            => "{$order->get_id()}x",
				'key'           => $order->get_order_key(),
				'billing_email' => $order->get_billing_email(),
			)
		);

		return (string) wp_json_encode( rest_do_request( $request )->get_data() );
	}
}
