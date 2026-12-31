<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

trait PaysOrdersTrait {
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
		$server      = $_SERVER;

		$_SERVER['REQUEST_URI'] = '/wp-json' . $request->get_route();
		add_filter( 'rest_endpoints', $allow );
		add_filter( 'woocommerce_available_payment_gateways', $gateways );
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );

		try {
			return rest_do_request( $request );
		} finally {
			$_SERVER = $server;
			remove_filter( 'rest_endpoints', $allow );
			remove_filter( 'woocommerce_available_payment_gateways', $gateways );
			remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		}
	}
}
