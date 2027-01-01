<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Integrations;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Integrations\ProductBundles;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;

#[CoversClass( ProductBundles::class )]
final class ProductBundlesTest extends TestCase {
	use CreatesQuotesTrait;
	use OpensScreensTrait;

	#[After]
	protected function forget_the_script(): void {
		wp_deregister_script( 'wc-pb-admin-order-panel' );
		wp_deregister_style( 'wc-pb-admin-edit-order-css' );
	}

	public function test_the_integration_loads_only_beside_the_plugin(): void {
		self::assertFalse( ProductBundles::should_load() );
	}

	// The plugin registers its script on every admin screen and loads it on a fixed list of them, which knows orders and subscriptions.
	#[DataProvider( 'storages' )]
	#[RunInSeparateProcess]
	public function test_staff_configure_a_bundle_in_a_quote_as_in_an_order( bool $hpos, bool $sync ): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/product-bundles.php';
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/class-wc-pb-admin.php';
		self::assertTrue( ProductBundles::should_load() );
		$this->use_storage( $hpos, $sync );
		$integration = new ProductBundles();
		$integration->register_hooks();
		self::assertSame( 20, has_action( 'admin_enqueue_scripts', array( $integration, 'enqueue_order_script' ) ) );
		wp_register_script( 'wc-pb-admin-order-panel', 'https://example.org/meta-boxes-order.js', array(), '1', false );
		wp_register_style( 'wc-pb-admin-edit-order-css', 'https://example.org/meta-boxes-order.css', array(), '1' );

		foreach ( array( $this->create_order(), $this->create_quote() ) as $order ) {
			$this->open_editor( $order );
			$integration->enqueue_order_script();
			$expected = $order instanceof \Tiparna_QRWC_Quote;
			self::assertSame( array( $expected, $expected ), array( wp_script_is( 'wc-pb-admin-order-panel' ), wp_style_is( 'wc-pb-admin-edit-order-css' ) ) );
		}

		$params = (string) wp_scripts()->get_data( 'wc-pb-admin-order-panel', 'data' );
		self::assertStringContainsString( 'wc_bundles_admin_order_params', $params );
		self::assertStringContainsString( wp_create_nonce( 'wc_bundles_edit_bundle' ), $params );
		self::assertSame( 10, has_action( 'admin_footer', array( 'WC_PB_Admin', 'admin_variation_template' ) ) );
	}

	// WordPress would call a method that is not there in the editor's footer, and the page would end before its scripts.
	#[RunInSeparateProcess]
	public function test_an_older_version_without_the_template_gets_its_script_alone(): void {
		\class_alias( self::class, 'WC_PB_Admin' ); // Any class without the template's method.
		wp_register_script( 'wc-pb-admin-order-panel', 'https://example.org/meta-boxes-order.js', array(), '1', false );
		$this->open_editor( $this->create_quote() );

		new ProductBundles()->enqueue_order_script();

		self::assertTrue( wp_script_is( 'wc-pb-admin-order-panel' ) );
		self::assertFalse( has_action( 'admin_footer', array( 'WC_PB_Admin', 'admin_variation_template' ) ) );
	}

	#[RunInSeparateProcess]
	public function test_the_parts_come_and_go_with_their_product_on_a_request(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/product-bundles.php';
		new ProductBundles()->register_hooks();

		$is_part = static fn ( array $item ): mixed => apply_filters( 'quote_requests_for_woocommerce/request/is_part', false, $item );
		self::assertSame( array( true, false ), array( $is_part( array( 'bundled_by' => 'ab12' ) ), $is_part( array( 'quantity' => 1 ) ) ) );
		self::assertTrue( apply_filters( 'quote_requests_for_woocommerce/request/is_part', true, array( 'quantity' => 1 ) ) );
	}
}
