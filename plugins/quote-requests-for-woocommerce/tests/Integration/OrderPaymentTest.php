<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use Automattic\WooCommerce\StoreApi\Payments\PaymentContext;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\AgreedOrder;
use Tiparna\QuoteRequests\OrderPayment;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\ReadsPagesTrait;

#[CoversClass( OrderPayment::class )]
final class OrderPaymentTest extends TestCase {
	use CreatesOffersTrait;
	use ReadsPagesTrait;

	#[After]
	protected function leave_the_pay_page(): void {
		$_GET = array();
		unset( $GLOBALS['wp']->query_vars['order-pay'] );
		wp_set_current_user( 0 );
	}

	public static function stocks(): array {
		return array(
			'none-left' => array( 0 ),
			'too-few'   => array( 2 ),
		);
	}

	// WooCommerce checks the stock again once a payment has failed.
	#[DataProvider( 'stocks' )]
	public function test_an_order_from_a_quote_is_paid_after_a_failed_payment_whatever_is_in_stock( int $stock ): void {
		$quote = $this->create_offer( 1 );
		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		$order->update_status( 'failed' );
		wc_update_product_stock( $this->products[0], $stock );

		$other = $this->create_order(
			array(
				'customer_id' => 1,
				'status'      => 'pending',
			)
		);
		$other->add_product( wc_get_product( $this->products[0] ), 3 );
		$other->calculate_totals();
		$other->update_status( 'failed' );

		self::assertStringContainsString( 'in stock', self::text( $this->open_pay_page( $other )->body ) );
		$page = $this->open_pay_page( $order );
		self::assertStringNotContainsString( 'in stock', self::text( $page->body ) );
		self::assertNotNull( $page->querySelector( '#order_review' ) );
		self::assertStringContainsString( '333.33', self::text( $page->querySelector( '#order_review' ) ) );

		wc_get_order( $order->get_id() )->payment_complete();
		self::assertTrue( wc_get_order( $order->get_id() )->is_paid() );
		self::assertSame( $stock - 3, wc_get_product( $this->products[0] )->get_stock_quantity() );
	}

	public static function coupons(): array {
		return array(
			'none-in-the-shop' => array( false, 200, 'on-hold' ),
			'used-up-since'    => array( true, 409, 'pending' ),
		);
	}

	// The wallet buttons of the pay page send this request, on which WooCommerce works out an order's taxes and coupons again.
	#[DataProvider( 'coupons' )]
	public function test_paying_through_the_store_api_leaves_every_amount_as_agreed( bool $is_used_up, int $answer, string $status ): void {
		$quote  = $this->create_offer();
		$coupon = new \WC_Coupon();
		$coupon->set_props(
			array(
				'code'        => 'spring',
				'amount'      => 1,
				'usage_limit' => 1,
				'usage_count' => 1,
			)
		);
		$is_used_up && $coupon->save();
		$product = wc_get_product( $this->products[0] );
		$product->set_manage_stock( false ); // WooCommerce notes the stock it took on the order's line.
		$product->save();
		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );

		try {
			$response = self::pay_through_the_store_api( $order, 'bacs' );
		} finally {
			$coupon->delete( true );
		}

		self::assertNotInstanceOf( AgreedOrder::class, wc_get_order( $order->get_id() ) );
		wp_cache_flush();
		self::assertSame( $answer, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		self::assertSame( $status, wc_get_order( $order->get_id() )->get_status() );
		self::assertSame( self::get_amounts( $quote ), self::get_amounts( wc_get_order( $order->get_id() ) ) );
	}

	public static function payment_methods(): array {
		return array(
			'paypal'                   => array( 'paypal', true, 'pending', false ),
			'paypal-after-the-payment' => array( 'paypal', true, 'processing', true ),
			'paypal-without-a-quote'   => array( 'paypal', false, 'pending', true ),
			'another-payment-method'   => array( 'bacs', true, 'pending', true ),
		);
	}

	// PayPal Standard lets the customer change the address at PayPal of an order that needs shipping, and WooCommerce then replaces its shipping with a rate of the shop.
	#[DataProvider( 'payment_methods' )]
	public function test_paypal_is_told_that_the_agreed_shipping_stays( string $method, bool $from_quote, string $status, bool $needs_shipping ): void {
		$order = tiparna_qrwc_accept_quote( $this->create_offer()->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		$order->set_payment_method( $method );
		$order->set_status( $status );
		$from_quote || $order->delete_meta_data( '_origin_quote_id' );
		$order->save();
		add_filter( 'pre_transient_wc_shipping_method_count', array( self::class, 'count_one_shipping_method' ) );

		try {
			self::assertSame( $needs_shipping, $order->needs_shipping() );
		} finally {
			remove_filter( 'pre_transient_wc_shipping_method_count', array( self::class, 'count_one_shipping_method' ) );
		}
	}

	// The order keeps PayPal as its payment method after a customer went there and came back without paying.
	public function test_an_order_first_tried_with_paypal_refuses_another_address_from_a_wallet_and_can_still_be_paid_with_paypal(): void {
		$order = tiparna_qrwc_accept_quote( $this->create_offer()->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		$order->set_payment_method( 'paypal' );
		$order->save();
		$asked = array();
		$ask   = static function ( PaymentContext $context ) use ( &$asked ): void {
			$asked[] = $context->order->needs_shipping();
		};
		add_filter( 'pre_transient_wc_shipping_method_count', array( self::class, 'count_one_shipping_method' ) );
		add_action( 'woocommerce_rest_checkout_process_payment_with_context', $ask, 1 );

		try {
			$refused = self::pay_through_the_store_api( $order, 'bacs', array( 'state' => 'HI' ) );
			$paid    = self::pay_through_the_store_api( $order, 'paypal' );
		} finally {
			remove_filter( 'pre_transient_wc_shipping_method_count', array( self::class, 'count_one_shipping_method' ) );
			remove_action( 'woocommerce_rest_checkout_process_payment_with_context', $ask, 1 );
		}

		self::assertSame( array( 400, 200 ), array( $refused->get_status(), $paid->get_status() ), (string) wp_json_encode( array( $refused->get_data(), $paid->get_data() ) ) );
		self::assertSame( array( false ), $asked );
		wp_cache_flush();
		self::assertSame( $order->get_address( 'shipping' ), wc_get_order( $order->get_id() )->get_address( 'shipping' ) );
	}

	public static function count_one_shipping_method(): array {
		return array(
			'version'  => \WC_Cache_Helper::get_transient_version( 'shipping' ),
			'legacy'   => 0,
			'enabled'  => 1,
			'disabled' => 0,
		);
	}

	protected static function pay_through_the_store_api( \WC_Order $order, string $method, array $shipping = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', "/WC/Store/checkout/{$order->get_id()}" );
		$request->set_body_params(
			array(
				'id'               => "{$order->get_id()}x",
				'key'              => $order->get_order_key(),
				'billing_email'    => $order->get_billing_email(),
				'billing_address'  => $order->get_address(),
				'shipping_address' => $shipping + $order->get_address( 'shipping' ),
				'payment_method'   => $method,
			)
		);
		$gateway     = new \WC_Gateway_BACS();
		$gateway->id = $method;
		$gateways    = static fn (): array => array( $method => $gateway );
		$allow       = static function ( array $endpoints ) use ( $method ): array {
			$endpoints['/wc/store/checkout/(?P<id>[\d]+)'][0]['args']['payment_method']['enum'][] = $method;
			return $endpoints;
		};
		add_filter( 'rest_endpoints', $allow );
		add_filter( 'woocommerce_available_payment_gateways', $gateways );
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );

		try {
			return rest_do_request( $request );
		} finally {
			remove_filter( 'rest_endpoints', $allow );
			remove_filter( 'woocommerce_available_payment_gateways', $gateways );
			remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		}
	}

	protected function open_pay_page( \WC_Order $order ): \Dom\HTMLDocument {
		wp_set_current_user( 1 );
		$_GET                                   = array(
			'pay_for_order' => 'true',
			'key'           => $order->get_order_key(),
		);
		$GLOBALS['wp']->query_vars['order-pay'] = (string) $order->get_id();
		\ob_start();
		\WC_Shortcode_Checkout::output( array() );

		return self::parse( (string) \ob_get_clean() );
	}
}
