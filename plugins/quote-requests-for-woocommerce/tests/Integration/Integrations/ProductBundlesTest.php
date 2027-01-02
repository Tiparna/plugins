<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Integrations;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Integrations\ProductBundles;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( ProductBundles::class )]
final class ProductBundlesTest extends TestCase {
	use CreatesOffersTrait;
	use OpensScreensTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_disable_purchase',
		'tiparna_qrwc_hide_price',
	);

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

	// That plugin asks whether a bundle can be bought before it prints a price.
	#[RunInSeparateProcess]
	public function test_a_bundle_that_can_only_be_requested_shows_its_price_or_the_shops_text(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/product-bundles.php';
		new ProductBundles()->register_hooks();
		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		wp_set_current_user( 0 );
		$bundle = new class( $this->create_product( 5 )->get_id() ) extends \WC_Product_Simple {
			public function get_type(): string {
				return 'bundle';
			}

			public function get_price_html( $deprecated = '' ): string {
				return $this->is_purchasable() ? parent::get_price_html() : apply_filters( 'woocommerce_bundle_empty_price_html', '', $this );
			}
		};
		$price  = $bundle->get_price_html();

		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		self::assertFalse( $bundle->is_purchasable() );
		self::assertSame( $price, $bundle->get_price_html() );
		update_option( 'tiparna_qrwc_hide_price', 'yes' );
		self::assertSame( 'Price on request', wp_strip_all_tags( $bundle->get_price_html() ) );
		update_option( 'tiparna_qrwc_requests_enabled', 'no' );
		$bundle->set_regular_price( '' );
		$bundle->set_price( '' );
		self::assertSame( '', $bundle->get_price_html() );
	}

	// A part that is sold only by quote keeps a bundle from being sold that the shop has no rule for.
	#[RunInSeparateProcess]
	public function test_a_bundle_shows_its_price_where_only_a_part_keeps_it_from_being_bought(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/product-bundles.php';
		new ProductBundles()->register_hooks();
		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		$bundle = new class( $this->create_product( 5 )->get_id() ) extends \WC_Product_Simple {
			public function is_purchasable(): bool {
				return ! \is_null( Safeguards::get_lift() );
			}

			public function get_price_html( $deprecated = '' ): string {
				return $this->is_purchasable() ? parent::get_price_html() : apply_filters( 'woocommerce_bundle_empty_price_html', '', $this );
			}
		};

		self::assertSame( '$999.00', \html_entity_decode( wp_strip_all_tags( $bundle->get_price_html() ) ) );
		update_post_meta( $bundle->get_id(), '_tiparna_qrwc_requestable', 'no' );
		self::assertSame( '', $bundle->get_price_html() );
	}

	#[RunInSeparateProcess]
	public function test_the_plugins_answers_about_a_part_are_kept_apart_while_its_bundle_can_only_be_requested(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/product-bundles.php';
		new ProductBundles()->register_hooks();
		$get_key = static fn ( int $part = 7 ): string => (string) wp_json_encode( apply_filters( 'woocommerce_bundled_item_hash', array( 5, $part ) ) );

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
	public function test_a_request_tells_a_part_by_the_product_it_belongs_to(): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/product-bundles.php';
		new ProductBundles()->register_hooks();

		$is_part = static fn ( array $item ): mixed => apply_filters( 'quote_requests_for_woocommerce/request/is_part', false, $item );
		self::assertSame( array( true, false ), array( $is_part( array( 'bundled_by' => 'ab12' ) ), $is_part( array( 'quantity' => 1 ) ) ) );
		self::assertTrue( apply_filters( 'quote_requests_for_woocommerce/request/is_part', true, array( 'quantity' => 1 ) ) );
	}
}
