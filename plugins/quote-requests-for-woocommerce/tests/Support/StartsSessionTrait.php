<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Tiparna\QuoteRequests\Requests\RequestList;

// Gives each row a visitor with an empty cart. It reuses WooCommerce's cart, because two carts that share a session overwrite what the other stored.
trait StartsSessionTrait {
	protected array $hooks = array();

	protected \WC_Customer $customer;

	#[Before]
	protected function start_session(): void {
		// These are built once per process and hook themselves, so they have to exist before the hooks are kept, or the end of the row would take theirs away for good.
		rest_get_server(); // WooCommerce hooks its Store API's payment with it.
		WC()->mailer();
		WC()->payment_gateways();
		\WC_Admin_Settings::get_settings_pages();

		$this->hooks = \array_map( static fn ( \WP_Hook $hook ): \WP_Hook => clone $hook, $GLOBALS['wp_filter'] );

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

	protected function add_to_request( \WC_Product $product, int $quantity = 1, array $data = array() ): string {
		$list = new RequestList();
		try {
			$key = $list->open()->add_to_cart( $product->get_id(), $quantity, 0, array(), $data );
		} finally {
			$list->close();
		}

		self::assertIsString( $key );
		return $key;
	}
}
