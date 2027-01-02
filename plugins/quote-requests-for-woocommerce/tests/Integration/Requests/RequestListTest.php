<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestCart;
use Tiparna\QuoteRequests\Requests\RequestList;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesShippingZonesTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\StartsSessionTrait;

#[CoversClass( RequestCart::class )]
#[CoversClass( RequestList::class )]
final class RequestListTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesShippingZonesTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use StartsSessionTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_disable_purchase',
		'tiparna_qrwc_hide_price',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_removed_from_list_message',
		'woocommerce_enable_coupons',
	);

	protected array $coupons = array();

	#[Before]
	protected function open_requests_to_everyone(): void {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		update_option( 'woocommerce_enable_coupons', 'yes' );
	}

	#[After]
	protected function delete_coupons(): void {
		foreach ( $this->coupons as $coupon ) {
			$coupon->delete( true );
		}

		$this->coupons = array();
		wp_set_current_user( 0 );
	}

	// What the next page shows: the quantity of each product by its key.
	protected function read(): array {
		$list = new RequestList();
		$cart = $list->open();
		try {
			return \array_column( $cart->get_cart(), 'quantity', 'key' );
		} finally {
			$list->close();
		}
	}

	protected static function get_session(): array {
		$keys = array( 'cart', 'cart_totals', 'applied_coupons', 'coupon_discount_totals', 'coupon_discount_tax_totals', 'removed_cart_contents', 'chosen_shipping_methods', 'previous_shipping_methods', 'shipping_method_counts', 'shipping_for_package_0', 'order_awaiting_payment', 'store_api_draft_order' );
		return \array_combine( $keys, \array_map( static fn ( string $key ): string => (string) maybe_serialize( WC()->session->get( $key ) ), $keys ) );
	}

	// Everything WooCommerce keeps of the customer's own cart.
	protected static function get_own_cart(): array {
		$cart = WC()->cart;
		return array(
			'items'    => \array_map( static fn ( array $item ): array => \array_diff_key( $item, array( 'data' => null ) ), $cart->get_cart() ),
			'totals'   => $cart->get_totals(),
			'coupons'  => $cart->get_applied_coupons(),
			'shipping' => \array_map( static fn ( \WC_Shipping_Rate $rate ): string => $rate->get_id(), $cart->get_shipping_methods() ),
			'choices'  => \array_map( static fn ( array $package ): array => \array_keys( $package['rates'] ), WC()->shipping()->get_packages() ),
			'session'  => self::get_session(),
			'saved'    => \array_column( get_user_meta( get_current_user_id(), '_woocommerce_persistent_cart_' . get_current_blog_id(), true )['cart'], 'quantity', 'key' ),
		);
	}

	// WooCommerce starts a visitor's session with something in the cart, and without one the next page would find no request.
	public function test_the_first_product_starts_a_visitors_session(): void {
		$started = 0;
		add_filter(
			'woocommerce_set_cookie_enabled',
			static function ( bool $enabled, string $name ) use ( &$started ): bool {
				$started += (int) \str_starts_with( $name, 'wp_woocommerce_session_' );
				return $enabled;
			},
			10,
			2
		);

		$this->read();
		self::assertSame( 0, $started );
		$this->add_to_request( $this->create_product( 5 ) );
		self::assertSame( 1, $started );
		$this->read();
		self::assertSame( 1, $started );
	}

	public function test_the_customers_own_cart_stays_as_it_is_whatever_happens_to_the_request(): void {
		$bought    = $this->create_product( 5 );
		$requested = $this->create_product( 5 );
		$zone      = $this->create_zone();
		$courier   = $zone->add_shipping_method( 'flat_rate' );
		$pickup    = $zone->add_shipping_method( 'local_pickup' );
		$coupon    = new \WC_Coupon();
		$coupon->set_code( 'spring' );
		$coupon->set_amount( 10 );
		$coupon->set_product_ids( array( $bought->get_id() ) );
		$coupon->save();
		$this->coupons[] = $coupon;

		wp_set_current_user( $this->create_user( 'grace', 'customer' ) );
		WC()->customer->set_shipping_location( 'US', 'VA', '22201', 'Arlington' );
		WC()->customer->set_calculated_shipping( true );
		$own = WC()->cart;
		self::assertIsString( $own->add_to_cart( $bought->get_id(), 2 ) );
		self::assertTrue( $own->apply_coupon( 'spring' ) );
		WC()->session->set( 'chosen_shipping_methods', array( "local_pickup:$pickup" ) );
		$own->calculate_totals();
		WC()->session->set( 'store_api_draft_order', 77 );
		WC()->session->set( 'order_awaiting_payment', 78 );
		$before = self::get_own_cart();
		self::assertSame( array( array( 'spring' ), array( "local_pickup:$pickup" ), array( array( "flat_rate:$courier", "local_pickup:$pickup" ) ) ), array( $before['coupons'], $before['shipping'], $before['choices'] ) );

		$key   = '';
		$steps = array(
			'a look at the empty request'  => static fn () => null,
			'a first product'              => static function ( \WC_Cart $cart ) use ( $requested, &$key ): void {
				$key = (string) $cart->add_to_cart( $requested->get_id() );
			},
			'the same product once more'   => static fn ( \WC_Cart $cart ) => $cart->add_to_cart( $requested->get_id() ),
			'more than there is'           => static fn ( \WC_Cart $cart ) => $cart->add_to_cart( $requested->get_id(), 50 ),
			'another quantity'             => static function ( \WC_Cart $cart ) use ( &$key ): void {
				$cart->set_quantity( $key, 4 );
			},
			'the checks before it is sent' => static fn () => do_action( 'woocommerce_check_cart_items' ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action.
			'the totals'                   => static fn ( \WC_Cart $cart ) => $cart->calculate_totals(),
			'the last product taken out'   => static function ( \WC_Cart $cart ) use ( &$key ): void {
				$cart->remove_cart_item( $key );
			},
			'the totals of an emptied one' => static fn ( \WC_Cart $cart ) => $cart->calculate_totals(),
		);
		foreach ( $steps as $step => $run ) {
			$list = new RequestList();
			$cart = $list->open();
			self::assertSame( $cart, WC()->cart, $step );
			$run( $cart );
			$list->close();

			self::assertSame( $own, WC()->cart, $step );
			self::assertSame( $before, self::get_own_cart(), $step );
		}

		self::assertNotSame( '', $key );

		// WooCommerce works on the customer's cart again as before.
		$own->add_to_cart( $requested->get_id() );
		self::assertNotSame( $before['session']['cart_totals'], self::get_session()['cart_totals'] );
		$own->remove_cart_item( \array_key_first( $own->get_cart() ) ?? '' );
		do_action( 'woocommerce_check_cart_items' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action.
		self::assertSame( array(), $own->get_applied_coupons() );
	}

	// A plugin with prices by quantity looks at WooCommerce's cart when it is told to work out the totals of the one it is given.
	public function test_totals_are_only_worked_out_for_the_cart_that_is_in_place(): void {
		WC()->cart->add_to_cart( $this->create_product( 5 )->get_id() );
		$others = 0;
		add_action(
			'woocommerce_before_calculate_totals',
			static function ( \WC_Cart $cart ) use ( &$others ): void {
				$others += WC()->cart === $cart ? 0 : 1;
			}
		);

		$key  = $this->add_to_request( $this->create_product( 5 ) );
		$list = new RequestList();
		$cart = $list->open();
		$cart->calculate_totals();
		$cart->remove_cart_item( $key );
		$list->close();

		self::assertSame( 0, $others );
	}

	public function test_what_is_wrong_with_the_customers_own_cart_is_not_said_about_the_request(): void {
		$bought = $this->create_product( 5 );
		WC()->cart->add_to_cart( $bought->get_id(), 5 );
		$this->add_to_request( $this->create_product( 5 ) );
		$bought->set_stock_quantity( 1 );
		$bought->save();
		WC()->cart->cart_contents[ \array_key_first( WC()->cart->cart_contents ) ]['data'] = wc_get_product( $bought->get_id() );

		$list = new RequestList();
		$list->open();
		do_action( 'woocommerce_check_cart_items' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action.
		$list->close();

		self::assertSame( array(), wc_get_notices() );
	}

	public function test_a_request_opened_before_anything_read_the_cart_does_not_take_the_carts_products(): void {
		$key = $this->add_to_request( $this->create_product( 5 ) );
		WC()->cart->add_to_cart( $this->create_product( 5 )->get_id(), 2 );
		unset( $GLOBALS['wp_actions']['woocommerce_load_cart_from_session'] ); // As early in a page load.

		self::assertSame( array( $key => 1 ), $this->read() );
		self::assertSame( array( 2 ), \array_column( WC()->cart->get_cart(), 'quantity' ) );
	}

	public function test_an_empty_request_leaves_nothing_in_the_session(): void {
		$key = $this->add_to_request( $this->create_product( 5 ) );
		self::assertSame( array( $key => 1 ), $this->read() );

		$list = new RequestList();
		$list->open()->remove_cart_item( $key );
		$list->close();

		self::assertNull( WC()->session->get( RequestList::SESSION_KEY ) );
		self::assertSame( array(), $this->read() );
	}

	// A part looks for the product it belongs to.
	public function test_the_next_page_finds_the_request_with_what_other_plugins_keep_in_it(): void {
		$product = $this->create_product( 5 );
		$key     = $this->add_to_request( $product, 2, array( 'engraving' => 'for Grace' ) );
		$part    = $this->add_to_request( $this->create_product( 5 ), 1, array( 'part_of' => $key ) );
		$loaded  = array();
		add_filter(
			'woocommerce_get_cart_item_from_session',
			static fn ( array $item, array $values ): array => array(
				'engraving'       => \strtoupper( $values['engraving'] ?? '' ),
				'has_its_product' => array() !== WC()->cart->get_cart_item( $values['part_of'] ?? '' ),
			) + $item,
			10,
			2
		);
		add_filter( 'woocommerce_cart_contents_changed', static fn ( array $items ): array => \array_map( static fn ( array $item ): array => array( 'is_checked' => true ) + $item, $items ) );
		add_action(
			'woocommerce_cart_loaded_from_session',
			static function ( \WC_Cart $cart ) use ( &$loaded ): void {
				$loaded[] = array( WC()->cart === $cart, \count( $cart->cart_contents ) );
			}
		);

		$list  = new RequestList();
		$items = $list->open()->get_cart();
		$list->close();

		self::assertSame( array( 2, 'FOR GRACE', true, $product->get_id() ), array( $items[ $key ]['quantity'], $items[ $key ]['engraving'], $items[ $key ]['is_checked'], $items[ $key ]['data']->get_id() ) );
		self::assertSame( array( false, true ), array( $items[ $key ]['has_its_product'], $items[ $part ]['has_its_product'] ) );
		self::assertSame( array( array( true, 2 ) ), $loaded );
	}

	// Plugins that count visitors print what goes into a cart, and WooCommerce makes a cookie of what the session keeps of it.
	public function test_neither_other_plugins_nor_the_session_learn_a_hidden_price_from_a_request(): void {
		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		update_option( 'tiparna_qrwc_hide_price', 'yes' );
		$product = $this->create_product( 5 );
		$prices  = array();
		$follow  = static function () use ( $product, &$prices ): void {
			$prices[] = $product->get_price();
		};
		add_action( 'woocommerce_add_to_cart', $follow );
		add_action( 'woocommerce_cart_loaded_from_session', $follow );

		$key  = $this->add_to_request( $product );
		$list = new RequestList();
		$list->open()->set_quantity( $key, 2 );
		$list->close();

		self::assertSame( array( '', '', '' ), $prices );
		self::assertSame( array( 2, 0.0 ), array( WC()->session->get( RequestList::SESSION_KEY )[ $key ]['quantity'], (float) WC()->session->get( RequestList::SESSION_KEY )[ $key ]['line_total'] ) );
		$list->open( with_prices: true );
		$list->close();
		self::assertSame( '999', \end( $prices ) );
	}

	public function test_only_a_request_counts_as_a_request_cart(): void {
		$list = new RequestList();

		self::assertFalse( tiparna_qrwc_is_request_cart( WC()->cart ) );
		self::assertTrue( tiparna_qrwc_is_request_cart( $list->open() ) );
		$list->close();
		self::assertFalse( tiparna_qrwc_is_request_cart( null ) );
	}

	public static function changes(): array {
		return array(
			'requests-are-off'        => array( static fn () => update_option( 'tiparna_qrwc_requests_enabled', 'no' ) ),
			'only-for-who-logs-in'    => array( static fn () => update_option( 'tiparna_qrwc_requests_customers', 'logged_in' ) ),
			'the-product-is-left-out' => array(
				static function ( \WC_Product $product ): void {
					$product->update_meta_data( '_tiparna_qrwc_requestable', 'no' );
					$product->save();
				},
			),
			'it-is-withdrawn'         => array(
				static function ( \WC_Product $product ): void {
					$product->set_status( 'draft' );
					$product->save();
				},
			),
			'it-is-in-the-trash'      => array( static fn ( \WC_Product $product ) => $product->delete() ),
			'another-plugin-says-so'  => array( static fn () => add_filter( 'woocommerce_cart_item_is_purchasable', '__return_false' ) ),
			'it-is-deleted-for-good'  => array( static fn ( \WC_Product $product ) => $product->delete( true ), 'A product has been removed from your quote request because it no longer exists.' ),
		);
	}

	#[DataProvider( 'changes' )]
	public function test_what_can_no_longer_be_requested_leaves_the_request_with_the_shops_message( \Closure $change, string $message = 'No more Machine.' ): void {
		update_option( 'tiparna_qrwc_removed_from_list_message', 'No more {product_name}.' );
		$product = $this->create_product( 5 );
		$this->add_to_request( $product );

		$change( $product );

		self::assertSame( array(), $this->read() );
		self::assertSame( array( $message ), \array_column( wc_get_notices( 'notice' ), 'notice' ) );

		wc_clear_notices();
		$this->read();
		self::assertSame( array(), wc_get_notices() );
	}

	public function test_the_rest_of_the_request_stays(): void {
		add_filter( 'quote_requests_for_woocommerce/request/is_part', static fn ( bool $is_part, array $item ): bool => isset( $item['acme_part'] ), 10, 2 );
		$first = $this->add_to_request( $this->create_product( 5 ) );
		$gone  = $this->create_product( 5 );
		$this->add_to_request( $gone, 1, array( 'acme_part' => true ) );
		$refused = $this->create_product( 5 );
		$this->add_to_request( $refused );
		$last = $this->add_to_request( $this->create_product( 5 ), 3 );
		$gone->delete( true );
		$refused->update_meta_data( '_tiparna_qrwc_requestable', 'no' );
		$refused->save();
		update_option( 'tiparna_qrwc_removed_from_list_message', '' );

		self::assertSame( array( $first => 1, $last => 3 ), $this->read() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The quantities.
		self::assertSame(
			array(
				'A product has been removed from your quote request because it no longer exists.',
				'Machine has been removed from your quote request because a quote for it can no longer be requested. Please contact us if you need assistance.',
			),
			\array_column( wc_get_notices( 'notice' ), 'notice' )
		);
	}

	public function test_a_product_that_has_changed_since_has_to_be_added_again(): void {
		$product = $this->create_product( 5 );
		$this->add_to_request( $product );
		add_filter( 'woocommerce_cart_item_data_to_validate', static fn ( array $data ): array => array( 'type' => 'variable' ) + $data ); // As after the shop gave the product another type.

		self::assertSame( array(), $this->read() );
		$notices = \array_column( wc_get_notices( 'notice' ), 'notice' );
		self::assertCount( 1, $notices );
		self::assertStringContainsString( esc_url( (string) $product->get_permalink() ), $notices[0] );
	}

	// As WooCommerce Product Bundles and WooCommerce Composite Products keep the parts of a product beside it.
	public function test_the_rules_do_not_ask_a_part_of_another_product(): void {
		$part = $this->create_product( 5 );
		$part->update_meta_data( '_tiparna_qrwc_requestable', 'no' );
		$part->set_regular_price( '' );
		$part->save();
		add_filter( 'quote_requests_for_woocommerce/request/is_part', static fn ( bool $is_part, array $item ): bool => $is_part || isset( $item['acme_part_of'] ), 10, 2 );
		add_filter( 'woocommerce_cart_item_is_purchasable', static fn ( bool $can, string $key, array $item ): bool => $can || isset( $item['acme_part_of'] ), 10, 3 );
		add_filter( 'woocommerce_is_purchasable', '__return_true' );
		add_filter( 'woocommerce_add_cart_item', static fn ( array $item ): array => \array_diff_key( $item, array( 'data_hash' => null ) ) ); // Those plugins store none for a part.
		$key = $this->add_to_request( $part, 1, array( 'acme_part_of' => 'x' ) );
		remove_filter( 'woocommerce_is_purchasable', '__return_true' );

		self::assertSame( array( $key => 1 ), $this->read() );
	}
}
