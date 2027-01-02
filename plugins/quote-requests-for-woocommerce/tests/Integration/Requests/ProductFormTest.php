<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\ProductForm;
use Tiparna\QuoteRequests\Requests\RequestRules;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\ShowsProductsTrait;
use Tiparna\QuoteRequests\Tests\Support\StartsSessionTrait;

#[CoversClass( ProductForm::class )]
final class ProductFormTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;
	use ShowsProductsTrait;
	use StartsSessionTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_request_page',
		'tiparna_qrwc_disable_purchase',
		'tiparna_qrwc_hide_price',
		'tiparna_qrwc_allow_out_of_stock',
		'woocommerce_myaccount_page_id',
	);

	protected const string BUTTON = 'button[name="tiparna_qrwc_request_product"]';

	protected const string BUY = '.single_add_to_cart_button, button[name="add-to-cart"]';

	protected array $pages = array();

	#[Before]
	protected function open_requests_to_everyone(): void {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		foreach ( array( 'tiparna_qrwc_request_page', 'woocommerce_myaccount_page_id' ) as $option ) {
			$this->pages[] = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_title'  => $option,
					'post_status' => 'publish',
				)
			);
			update_option( $option, \end( $this->pages ) );
		}

		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		wp_set_current_user( 0 );
	}

	#[After]
	protected function delete_pages(): void {
		foreach ( $this->pages as $page ) {
			wp_delete_post( $page, true );
		}

		$this->pages = array();
		unset( $GLOBALS['product'] );
		wp_set_current_user( 0 );
	}

	protected static function turn_on( string ...$rules ): void {
		foreach ( $rules as $rule ) {
			update_option( "tiparna_qrwc_$rule", 'yes' );
		}
	}

	protected function change( \WC_Product $product, string $price, int $stock ): \WC_Product {
		foreach ( $product->is_type( 'variable' ) ? $product->get_children() : array( $product->get_id() ) as $id ) {
			$sold = wc_get_product( $id );
			self::assertInstanceOf( \WC_Product::class, $sold );
			$sold->set_regular_price( $price );
			$sold->set_manage_stock( true );
			$sold->set_stock_quantity( $stock );
			$sold->save();
		}

		$product->is_type( 'variable' ) && \WC_Product_Variable::sync( $product->get_id() );
		$product = wc_get_product( $product->get_id() );
		self::assertInstanceOf( \WC_Product::class, $product );
		return $product;
	}

	public static function only_requested(): iterable {
		$shops = array(
			// What the shop turns on, then the product's price and stock.
			'sold-only-by-quote' => array( array( 'disable_purchase' ), '20', 5 ),
			'with-hidden-price'  => array( array( 'disable_purchase', 'hide_price' ), '20', 5 ),
			'without-a-price'    => array( array(), '', 5 ),
			'not-in-stock'       => array( array( 'allow_out_of_stock' ), '20', 0 ),
		);
		foreach ( array( 'form', 'new-form' ) as $place ) {
			foreach ( array( 'simple', 'variable' ) as $type ) {
				foreach ( $shops as $shop => $row ) {
					yield "$type-$shop-in-the-$place" => array( $place, $type, ...$row );
				}
			}
		}
	}

	#[DataProvider( 'only_requested' )]
	#[IgnoreDeprecations( 'Calling is_a\(\) with a string' )] // PHP 8.6 reports it in WooCommerce's ProductSchema, for the attributes of each variation.
	public function test_what_can_only_be_requested_keeps_its_form_and_loses_the_button_to_buy( string $place, string $type, array $rules, string $price, int $stock ): void {
		self::turn_on( ...$rules );
		$product = $this->change( 'variable' === $type ? $this->create_variable_product() : $this->create_product( 5 ), $price, $stock );

		$page = $this->show( $place, $product );

		self::assertCount( 1, $page->querySelectorAll( self::BUTTON ) );
		self::assertCount( 0, $page->querySelectorAll( self::BUY ) );
		self::assertGreaterThan( 0, $page->querySelectorAll( 'input[name="quantity"], .wc-block-components-quantity-selector' )->length );
		if ( 'variable' === $type && 'form' === $place ) {
			$variations = \json_decode( (string) $page->querySelector( 'form.variations_form' )?->getAttribute( 'data-product_variations' ), true );
			self::assertSame( array( array( true, true ), array( true, true ) ), \array_map( static fn ( array $variation ): array => array( $variation['is_purchasable'], $variation['is_in_stock'] ), $variations ) );
		}

		self::assertNull( Safeguards::get_lift() );
		self::assertSame( $product, $GLOBALS['product'] );
	}

	public static function refused(): array {
		return array(
			'a-guest-who-can-log-in'      => array( 'logged_in', '', 'This product cannot be bought online. Please log in to request a quote for it.' ),
			'a-customer-it-is-not-for'    => array( 'guests', 'customer', 'This product cannot be bought online. Please contact us if you are interested in it.' ),
			'a-guest-it-is-not-for-alone' => array( 'roles', 'subscriber', 'This product cannot be bought online. Please contact us if you are interested in it.' ),
			'a-guest-while-it-is-gone'    => array( 'logged_in', '', 'This product cannot be bought online. Please contact us if you are interested in it.', 0 ),
		);
	}

	#[DataProvider( 'refused' )]
	public function test_who_can_neither_buy_nor_request_reads_why( string $customers, string $role, string $expected, int $stock = 5 ): void {
		self::turn_on( 'disable_purchase' );
		update_option( 'tiparna_qrwc_requests_customers', $customers );
		$product = $this->create_product( $stock );
		'' !== $role && wp_set_current_user( $this->create_user( 'grace', $role ) );

		foreach ( array( 'form', 'new-form' ) as $place ) {
			$page = $this->show( $place, $product );

			self::assertSame( $expected, self::text( $page->querySelector( '.tiparna-quote-requests-refusal' ) ), $place );
			self::assertSame( 0 === $stock ? 'Out of stock' : '5 in stock', self::text( $page->querySelector( '.stock' ) ) );
			self::assertSame( \str_contains( $expected, 'log in' ) ? wc_get_page_permalink( 'myaccount' ) : null, $page->querySelector( '.tiparna-quote-requests-refusal a' )?->getAttribute( 'href' ) );
			self::assertCount( 0, $page->querySelectorAll( 'button, form.cart' ) );
		}
	}

	public static function lookups(): array {
		return array(
			'a-variation-of-a-bundled-product' => array( 'get_variation', static fn ( int $id ): array => array( 'product_id' => '7', 'composite_id' => '7', 'custom_data' => array( 'bundle_id' => (string) $id ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One call.
			'a-choice-of-a-composite'          => array( 'woocommerce_show_composited_product', static fn ( int $id ): array => array( 'product_id' => '7', 'composite_id' => (string) $id, 'custom_data' => array( 'bundle_id' => '7' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One call.
			'more-choices-of-a-composite'      => array( 'woocommerce_show_component_options', static fn ( int $id ): array => array( 'composite_id' => (string) $id ) ),
		);
	}

	#[DataProvider( 'lookups' )]
	public function test_what_a_part_answers_in_the_background_goes_by_the_whole( string $call, \Closure $name ): void {
		self::turn_on( 'disable_purchase', 'hide_price' );
		$whole = $this->create_product( 5 );

		foreach ( array( 'no' => null, 'yes' => array( 'priceless' => true, 'prices' => false ) ) as $is_requestable => $expected ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One answer each.
			$whole->update_meta_data( '_tiparna_qrwc_requestable', $is_requestable );
			$whole->save();
			$_POST = $name( $whole->get_id() );
			try {
				$this->run_hooked( "wc_ajax_$call", ProductForm::class );
				self::assertSame( $expected, Safeguards::get_lift() );
			} finally {
				$_POST = array();
				Safeguards::restore();
			}
		}
	}

	#[TestWith( array( 'add_order_item' ) )]
	#[TestWith( array( 'configure_bundle_order_item' ) )]
	#[TestWith( array( 'edit_bundle_in_order' ) )]
	#[TestWith( array( 'configure_composite_order_item' ) )]
	#[TestWith( array( 'edit_composite_in_order' ) )]
	#[TestWith( array( 'get_composited_product_data' ) )]
	public function test_staff_alone_choose_parts_that_are_sold_only_by_quote( string $call ): void {
		self::turn_on( 'disable_purchase', 'hide_price' );
		$part    = $this->create_product( 5 );
		$answers = array();
		foreach ( array( 'customer', 'shop_manager' ) as $role ) {
			wp_set_current_user( $this->create_user( "qrwc-form-$role", $role ) );
			try {
				$this->run_hooked( "wp_ajax_woocommerce_$call", ProductForm::class );
				$answers[ $role ] = array( $part->is_purchasable(), $part->get_price() );
			} finally {
				Safeguards::restore();
			}
		}

		self::assertSame(
			array(
				'customer'     => array( false, '' ),
				'shop_manager' => array( true, '999' ),
			),
			$answers
		);
	}

	#[IgnoreDeprecations( 'Calling is_a\(\) with a string' )] // PHP 8.6 reports it in WooCommerce's ProductSchema, for the attributes of each variation.
	public function test_the_older_form_of_a_single_variation_follows_its_product(): void {
		self::turn_on( 'disable_purchase' );
		$product   = $this->create_variable_product();
		$variation = wc_get_product( $product->get_children()[1] );

		$page = self::parse( self::render_in_product( $variation, '<!-- wp:woocommerce/add-to-cart-form /-->' ) );

		self::assertSame( (string) $variation->get_id(), $page->querySelector( self::BUTTON )?->getAttribute( 'value' ) );
		self::assertCount( 0, $page->querySelectorAll( self::BUY ) );

		$product->update_meta_data( RequestRules::META_CUSTOMERS, 'logged_in' );
		$product->save();
		self::assertStringContainsString( 'log in', self::render_in_product( wc_get_product( $variation->get_id() ), '<!-- wp:woocommerce/add-to-cart-form /-->' ) );
	}

	// WooCommerce looks the chosen variation up in the background where a product has many of them.
	public function test_the_lookup_of_a_variation_finds_one_that_can_only_be_requested(): void {
		self::turn_on( 'disable_purchase', 'hide_price' );
		$product = $this->create_variable_product();

		$answer = self::request( "\$_POST = array( 'product_id' => '{$product->get_id()}', 'attribute_size' => 'L' ); do_action( 'wc_ajax_get_variation' );" );

		$variation = \json_decode( $answer['last'], true );
		self::assertSame( array( $product->get_children()[1], true, 0 ), array( $variation['variation_id'] ?? null, $variation['is_purchasable'] ?? null, $variation['display_price'] ?? null ), $answer['output'] );
		self::assertStringContainsString( 'Price on request', $variation['price_html'] );
	}
}
