<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

// Gives each row a visitor with an empty cart. It is the one WooCommerce made for this process, because another would share the session with it, and each would store itself over the other.
trait StartsSessionTrait {
	protected array $hooks = array();

	protected \WC_Customer $customer;

	#[Before]
	protected function start_session(): void {
		// WooCommerce builds these once per request, with hooks of their own, so where a row needed them first, its end would switch those hooks off for the rest of the process.
		WC()->mailer();
		WC()->payment_gateways();
		\WC_Admin_Settings::get_settings_pages();

		foreach ( $GLOBALS['wp_filter'] as $name => $hook ) {
			$this->hooks[ $name ] = clone $hook;
		}

		add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		$this->customer = WC()->customer;
		WC()->session->set( 'customer', null ); // Another test class can have left an address.
		WC()->customer = new \WC_Customer( 0, true );
		self::assertSame( array(), WC()->cart->get_cart() );

		new \ReflectionProperty( \WC_Checkout::class, 'instance' )->setValue( null, null ); // It keeps the first account whose details it filled in.
	}

	#[After]
	protected function end_session(): void {
		wc_clear_notices();
		WC()->cart->empty_cart();
		WC()->session->destroy_session();
		WC()->customer        = $this->customer;
		$GLOBALS['wp_filter'] = $this->hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As the row found it.
	}
}
