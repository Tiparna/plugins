<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Integrations;

use Automattic\WooCommerce\StoreApi\Payments\PaymentContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Integrations\PayPalStandard;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\PaysOrdersTrait;

#[CoversClass( PayPalStandard::class )]
final class PayPalStandardTest extends TestCase {
	use CreatesOffersTrait;
	use PaysOrdersTrait;

	public static function payment_methods(): array {
		return array(
			'paypal'                   => array( 'paypal', true, 'pending', false ),
			'paypal-after-the-payment' => array( 'paypal', true, 'processing', true ),
			'paypal-without-a-quote'   => array( 'paypal', false, 'pending', true ),
			'another-payment-method'   => array( 'bacs', true, 'pending', true ),
		);
	}

	// PayPal Standard can let the customer change the address at PayPal of an order that needs shipping, and WooCommerce then replaces its shipping with a rate of the shop.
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
}
