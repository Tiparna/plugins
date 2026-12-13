<?php declare( strict_types=1 );

namespace DeepWebSolutions\LockedPaymentMethods\Tests\Support;

trait ChecksStrategiesTrait {
	protected static function should_lock( string $gateway_id, int $user_id, int $order_id = 0 ): mixed {
		return apply_filters( 'locked_payment_methods_for_woocommerce/payment_method/should_lock', true, $gateway_id, $user_id, $order_id );
	}

	protected static function parse( string $markup ): \Dom\HTMLDocument {
		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . $markup . '</body></html>', \LIBXML_NOERROR );
	}
}
