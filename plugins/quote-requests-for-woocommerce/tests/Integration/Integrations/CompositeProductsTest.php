<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Integrations\CompositeProducts;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;

#[CoversClass( CompositeProducts::class )]
final class CompositeProductsTest extends TestCase {
	use CreatesQuotesTrait;
	use OpensScreensTrait;

	public function test_the_integration_loads_only_beside_the_plugin(): void {
		self::assertFalse( CompositeProducts::should_load() );
	}

	// The plugin registers its script on every admin screen and loads it on a fixed list of them, which knows orders and subscriptions.
	#[DataProvider( 'storages' )]
	#[RunInSeparateProcess]
	public function test_staff_configure_a_composite_in_a_quote_as_in_an_order( bool $hpos, bool $sync ): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/composite-products.php';
		self::assertTrue( CompositeProducts::should_load() );
		$this->use_storage( $hpos, $sync );
		$integration = new CompositeProducts();
		$integration->register_hooks();
		self::assertSame( 20, has_action( 'admin_enqueue_scripts', array( $integration, 'enqueue_order_script' ) ) );
		wp_register_script( 'wc-composite-admin-order-panel', 'https://example.org/meta-boxes-order.js', array(), '1', false );
		wp_register_style( 'wc-composite-edit-order-css', 'https://example.org/meta-boxes-order.css', array(), '1' );

		foreach ( array( $this->create_order(), $this->create_quote() ) as $order ) {
			$this->open_editor( $order );
			$integration->enqueue_order_script();
			$expected = $order instanceof \Tiparna_QRWC_Quote;
			self::assertSame( array( $expected, $expected ), array( wp_script_is( 'wc-composite-admin-order-panel' ), wp_style_is( 'wc-composite-edit-order-css' ) ) );
		}

		$params = (string) wp_scripts()->get_data( 'wc-composite-admin-order-panel', 'data' );
		self::assertStringContainsString( 'wc_composite_admin_order_params', $params );
		self::assertStringContainsString( wp_create_nonce( 'wc_bto_edit_composite' ), $params );
	}

	#[RunInSeparateProcess]
	public function test_the_plugins_answers_about_a_part_are_kept_apart_while_its_composite_can_only_be_requested(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/composite-products.php';
		new CompositeProducts()->register_hooks();
		$get_key = static fn ( int $part = 7 ): string => (string) wp_json_encode( apply_filters( 'woocommerce_composite_component_hash', array( 5, $part ) ) );

		$key = $get_key();
		self::assertNotSame( $key, $get_key( 8 ) );
		Safeguards::lift(
			array(
				'priceless' => true,
				'prices'    => false,
			)
		);
		self::assertNotSame( $key, $get_key() );
		Safeguards::restore();
		self::assertSame( $key, $get_key() );
	}

	#[RunInSeparateProcess]
	public function test_the_choices_show_no_price_to_who_sees_none(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/composite-products.php';
		new CompositeProducts()->register_hooks();
		$ask = static function ( ?array $lift, bool $is_hidden = false ): mixed {
			Safeguards::lift( $lift );
			try {
				return apply_filters( 'woocommerce_composite_component_option_prices_hide', $is_hidden );
			} finally {
				Safeguards::restore();
			}
		};

		$lift = static fn ( bool $priceless, bool $prices ): array => array(
			'priceless' => $priceless,
			'prices'    => $prices,
		);
		self::assertSame( array( false, true, true, false, false ), array( $ask( null ), $ask( null, true ), $ask( $lift( true, false ) ), $ask( $lift( false, false ) ), $ask( $lift( true, true ) ) ) );
	}

	#[RunInSeparateProcess]
	public function test_a_request_tells_a_part_by_the_product_it_belongs_to(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/composite-products.php';
		new CompositeProducts()->register_hooks();

		$is_part = static fn ( array $item ): mixed => apply_filters( 'quote_requests_for_woocommerce/request/is_part', false, $item );
		self::assertSame( array( true, false ), array( $is_part( array( 'composite_parent' => 'ab12' ) ), $is_part( array( 'quantity' => 1 ) ) ) );
		self::assertTrue( apply_filters( 'quote_requests_for_woocommerce/request/is_part', true, array( 'quantity' => 1 ) ) );
	}
}
