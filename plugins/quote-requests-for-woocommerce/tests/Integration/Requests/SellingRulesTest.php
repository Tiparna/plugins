<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestRules;
use Tiparna\QuoteRequests\Requests\SellingRules;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( SellingRules::class )]
final class SellingRulesTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_disable_purchase',
		'tiparna_qrwc_hide_price',
		'tiparna_qrwc_hidden_price_text',
		'tiparna_qrwc_allow_out_of_stock',
	);

	#[Before]
	protected function open_requests_to_everyone(): void {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		wp_set_current_user( 0 );
	}

	#[After]
	protected function put_the_button_back(): void {
		remove_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
		add_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
		wp_set_current_user( 0 );
	}

	public static function texts(): array {
		return array(
			'nothing-stored' => array( null, 'Price on request' ),
			'its-own'        => array( 'Ask <us>', 'Ask &lt;us&gt;' ),
			'emptied'        => array( '', 'Price on request' ),
		);
	}

	#[DataProvider( 'texts' )]
	public function test_a_hidden_price_shows_the_shops_text( ?string $stored, string $expected ): void {
		null !== $stored && update_option( 'tiparna_qrwc_hidden_price_text', $stored );
		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		$products = array( $this->create_product( 5 ), $this->create_variable_product() );
		self::assertStringNotContainsString( 'hidden-price', $products[0]->get_price_html() . $products[1]->get_price_html() );

		update_option( 'tiparna_qrwc_hide_price', 'yes' );

		foreach ( $products as $product ) {
			self::assertSame( '<span class="tiparna-quote-requests-hidden-price">' . $expected . '</span>', $product->get_price_html() );
		}
	}

	public static function stocks(): array {
		return array(
			'nothing-stored'         => array( null, '', false ),
			'the-shop-allows-it'     => array( 'yes', '', true ),
			'the-product-does-not'   => array( 'yes', 'no', false ),
			'only-the-product-does'  => array( null, 'yes', true ),
			'it-cannot-be-requested' => array( 'yes', 'yes', false, 'no' ),
		);
	}

	#[DataProvider( 'stocks' )]
	public function test_what_is_not_in_stock_can_be_requested_where_the_shop_or_the_product_allows_it( ?string $shop, string $own, bool $expected, string $requestable = '' ): void {
		null !== $shop && update_option( 'tiparna_qrwc_allow_out_of_stock', $shop );
		$product = $this->create_product( 0 );
		$product->update_meta_data( '_tiparna_qrwc_allow_out_of_stock', $own );
		$product->update_meta_data( '_tiparna_qrwc_requestable', $requestable );
		$product->save();

		RequestRules::lift_for( $product );
		try {
			self::assertSame( array( $expected, $expected, 'Out of stock' ), array( $product->is_in_stock(), $product->has_enough_stock( 7 ), $product->get_availability()['availability'] ) );
		} finally {
			Safeguards::restore();
		}

		self::assertFalse( $product->is_in_stock() );
	}

	// WooCommerce leaves a part that cannot be bought out of the price of its bundle, so the difference would tell a hidden one.
	public function test_a_part_with_a_hidden_price_stays_out_unless_the_price_of_the_whole_tells_nothing_about_it(): void {
		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		$shown  = $this->create_product( 5 );
		$hidden = $this->create_product( 5 );
		$hidden->update_meta_data( '_tiparna_qrwc_hide_price', 'yes' );
		$hidden->save();

		$sum = new class( $this->create_product( 5 )->get_id() ) extends \WC_Product_Simple {
			public bool $adds_up = true;

			public function contains( string $what ): bool {
				return 'priced_individually' === $what && $this->adds_up;
			}
		};

		$fixed          = clone $sum;
		$fixed->adds_up = false;

		$answers = array();
		foreach ( array( $shown, $hidden, $sum, $fixed ) as $whole ) {
			RequestRules::lift_for( $whole );
			$answers[] = array( $shown->is_purchasable(), $hidden->is_purchasable(), $hidden->get_price() );
			Safeguards::restore();
		}

		self::assertSame( array( array( true, false, '' ), array( true, true, '' ), array( true, false, '' ), array( true, true, '' ) ), $answers );
		self::assertFalse( $shown->is_purchasable() );
	}

	// The plugins for bundles and composites store the sum of what a customer can have, where WooCommerce's price filters read it.
	public function test_no_sum_is_stored_while_hidden_parts_count(): void {
		$product = $this->create_product( 5 );
		foreach ( array( 'bundles', 'composite' ) as $type ) {
			$ask = static fn ( bool $should_store ): mixed => apply_filters( "woocommerce_{$type}_update_price_meta", $should_store, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Those plugins' own filters.
			self::assertSame( array( true, false ), array( $ask( true ), $ask( false ) ) );

			RequestRules::lift_for( $product );
			self::assertFalse( $ask( true ) );
			Safeguards::restore();
		}
	}

	public function test_paypals_button_goes_with_woocommerces(): void {
		$product = $this->create_product( 5 );
		$ask     = static fn ( bool $is_supported ): mixed => apply_filters( 'woocommerce_paypal_payments_product_supports_payment_request_button', $is_supported, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- PayPal Payments' own filter.
		self::assertSame( array( true, false ), array( $ask( true ), $ask( false ) ) );

		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		self::assertFalse( $ask( true ) );

		update_option( 'tiparna_qrwc_disable_purchase', 'no' );
		$product->set_price( '' );
		self::assertFalse( $ask( true ) );
	}

	// WooCommerce keeps the highest price a filter offers for a day, and throws it away with its other data on products.
	public function test_saving_the_settings_drops_the_prices_that_woocommerce_kept(): void {
		$count = did_action( 'woocommerce_delete_product_transients' );
		update_option( 'tiparna_qrwc_requests_enabled', 'no' ); // Saving would make the page for requests too.

		do_action( 'woocommerce_update_options_tiparna-quote-requests_requests' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- As WooCommerce's settings page does.

		self::assertSame( $count + 1, did_action( 'woocommerce_delete_product_transients' ) );
	}

	public static function orders(): array {
		return array(
			'all-sold-only-by-quote'  => array( array( 'yes', 'yes' ), false ),
			'one-can-still-be-bought' => array( array( 'yes', '' ), true ),
			'all-can-still-be-bought' => array( array( '' ), true ),
		);
	}

	// WooCommerce empties the cart first, and then puts nothing in.
	#[DataProvider( 'orders' )]
	public function test_an_order_of_what_is_sold_only_by_quote_cannot_be_ordered_again( array $products, bool $has_button ): void {
		$user  = $this->create_user( 'grace', 'customer' );
		$order = $this->create_order( array( 'customer_id' => $user ) );
		$order->remove_order_items();
		foreach ( $products as $disable_purchase ) {
			$product = $this->create_product( 5 );
			$product->update_meta_data( '_tiparna_qrwc_disable_purchase', $disable_purchase );
			$product->save();
			$order->add_product( $product );
		}

		$order->set_status( 'completed' );
		$order->save();
		wp_set_current_user( $user );

		\ob_start();
		do_action( 'woocommerce_order_details_after_order_table', $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- As WooCommerce's page does.
		$page = (string) \ob_get_clean();

		self::assertSame( $has_button, \str_contains( $page, "order_again={$order->get_id()}" ) );
	}
}
