<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestSending;
use Tiparna\QuoteRequests\Tests\Support\CreatesTaxRatesTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\LosesTransactionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsRequestsTrait;

#[CoversClass( RequestSending::class )]
final class RequestSendingTest extends TestCase {
	use CreatesTaxRatesTrait;
	use InterruptsHooksTrait;
	use LosesTransactionsTrait;
	use RecordsEmailsTrait;
	use RecordsMessagesTrait;
	use VisitsRequestsTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_request_page',
		'tiparna_qrwc_requests_ask_shipping_address',
		'woocommerce_calc_taxes',
		'woocommerce_prices_include_tax',
		'woocommerce_tax_based_on',
		'woocommerce_ship_to_countries',
		'woocommerce_specific_ship_to_countries',
		'woocommerce_ship_to_destination',
		'woocommerce_checkout_address_2_field',
		'woocommerce_checkout_company_field',
		'woocommerce_checkout_phone_field',
	);

	protected const array SHIPPING = array(
		'shipping_first_name' => 'Howard',
		'shipping_last_name'  => 'Aiken',
		'shipping_country'    => 'US',
		'shipping_address_1'  => '2 Side Street',
		'shipping_city'       => 'Philadelphia',
		'shipping_state'      => 'PA',
		'shipping_postcode'   => '19103',
	);

	protected const array BILLING = array(
		'billing_first_name' => 'Howard',
		'billing_last_name'  => 'Aiken',
		'billing_country'    => 'US',
		'billing_address_1'  => '2 Side Street',
		'billing_city'       => 'Philadelphia',
		'billing_state'      => 'PA',
		'billing_postcode'   => '19103',
	);

	#[After]
	protected function forget_the_connection(): void {
		unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
	}

	// Staff answer what the customer saw, so the products, taxes and fees stand on the quote as WooCommerce's own checkout would store them.
	#[DataProvider( 'storages' )]
	public function test_the_quote_holds_what_the_customer_saw( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		$this->create_tax_rate( '20' );
		add_action( 'woocommerce_cart_calculate_fees', static fn ( \WC_Cart $cart ) => $cart->add_fee( 'Packing', 10, true ) );
		add_action( 'woocommerce_checkout_create_order_line_item', static fn ( \WC_Order_Item_Product $item, string $key, array $values ) => $item->add_meta_data( 'Engraving', $values['engraving'] ), 10, 3 );
		$product = $this->create_product( 5 );
		$this->add_to_request( $product, 2, array( 'engraving' => 'For Ada' ) );
		$shown = self::text( $this->open_request()->querySelector( '.tiparna-quote-requests__totals' ) );

		$this->send_form( $this->get_form( 'send' ) );

		$quotes = $this->get_quotes();
		self::assertCount( 1, $quotes );
		$quote = tiparna_qrwc_get_quote( $quotes[0]->get_id() );
		self::assertStringContainsString( '$2,409.60', $shown );
		self::assertSame( array( '2409.60', '401.6', 'USD', 'checkout', false ), array( $quote?->get_total(), $quote?->get_cart_tax(), $quote?->get_currency(), $quote?->get_created_via(), $quote?->get_prices_include_tax() ) );
		self::assertSame(
			array(
				array( 'line_item', 'Machine', '1998', '399.6' ),
				array( 'fee', 'Packing', '10', '2' ),
			),
			\array_map( static fn ( \WC_Order_Item_Product|\WC_Order_Item_Fee $item ): array => array( $item->get_type(), $item->get_name(), $item->get_total(), $item->get_total_tax() ), \array_values( $quote->get_items( array( 'line_item', 'fee' ) ) ) )
		);
		self::assertSame( array( $product->get_id(), 2, 'For Ada' ), array( \current( $quote->get_items() )->get_product_id(), \current( $quote->get_items() )->get_quantity(), \current( $quote->get_items() )->get_meta( 'Engraving' ) ) );
		self::assertCount( 1, $quote->get_taxes() );
		self::assertSame( 5, wc_get_product( $product->get_id() )->get_stock_quantity() );
	}

	public static function addresses(): array {
		return array(
			'asked-for'     => array( 'yes', array( 'Howard', '2 Side Street', 'US' ) ),
			'not-asked-for' => array( 'no', array( 'Grace', '3 Back Street', 'US' ) ),
		);
	}

	// Without the address of the account, staff would have to ask for what the shop knows already.
	#[DataProvider( 'addresses' )]
	public function test_the_quote_takes_the_accounts_addresses_and_what_the_form_asks_for( string $setting, array $expected ): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', $setting );
		$user = $this->create_customer();
		$this->add_to_request( $this->create_product( 5 ) );

		$this->send_form(
			array( 'billing_first_name' => 'Ada' ) + self::SHIPPING + $this->get_form( 'send', $user ),
			$user
		);

		$quote = $this->get_quotes()[0];
		self::assertSame( array( 'Ada', '1 Main Street' ), array( $quote->get_billing_first_name(), $quote->get_billing_address_1() ) );
		self::assertSame( $expected, array( $quote->get_shipping_first_name(), $quote->get_shipping_address_1(), $quote->get_shipping_country() ) );

		// The quote's page and both emails show it, although nobody has chosen a shipping method yet.
		$shown = array( self::text( $this->visit_with_key( $quote, $user )->body ), ...$this->read_emails() );
		self::assertCount( 3, $shown );
		foreach ( $shown as $text ) {
			self::assertMatchesRegularExpression( "/billing address.*1 Main Street.*shipping address.*$expected[1]/i", $text );
		}

		// Once there is a method, it decides, on an offer too.
		$quote->set_status( 'quote-waiting' );
		$pickup = new \WC_Order_Item_Shipping();
		$pickup->set_method_id( 'local_pickup' );
		$quote->add_item( $pickup );
		self::assertFalse( $quote->needs_shipping_address() );
		$quote->remove_order_items( 'shipping' );
		self::assertTrue( $quote->needs_shipping_address() );
		$quote->set_shipping_address_1( '' );
		$quote->set_shipping_address_2( '' );
		self::assertFalse( $quote->needs_shipping_address() );
	}

	// WooCommerce shows no shipping address in such a shop, and takes the billing address for it. The taxes go by the address on the quote.
	public function test_the_form_asks_for_the_billing_address_where_the_shop_delivers_to_no_other(): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		update_option( 'woocommerce_ship_to_destination', 'billing_only' );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_based_on', 'billing' );
		$this->create_tax_rate( '10' );
		$this->create_tax_rate( '8', 'US', '19103' );
		$user = $this->create_customer();
		WC()->customer->set_billing_location( 'US', 'CA', '90210', 'Beverly Hills' );
		$this->add_to_request( $this->create_product( 5 ) );

		$this->send_form(
			array(
				'billing_address_2' => 'Apartment 4',
			) + self::BILLING + $this->get_form( 'send', $user ),
			$user
		);

		$quote    = $this->get_quotes()[0];
		$expected = array( 'Howard', 'Aiken', '2 Side Street', 'Apartment 4', 'Philadelphia', 'PA', '19103', 'US' );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$address = $quote->get_address( $type );
			self::assertSame( $expected, \array_map( static fn ( string $part ): string => $address[ $part ], array( 'first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) ) );
		}

		self::assertSame( array( '79.92', '90210' ), array( $quote->get_cart_tax(), WC()->customer->get_billing_postcode() ) );
		$shown = array( self::text( $this->visit_with_key( $quote, $user )->body ), ...$this->read_emails() );
		self::assertCount( 3, $shown );
		foreach ( $shown as $text ) {
			self::assertStringContainsString( '2 Side Street', $text );
		}
	}

	public static function known_addresses(): array {
		return array(
			'shipping'     => array( 'shipping', 'shipping', array( '3 Back Street', 'Chicago', '60601' ) ),
			'billing-only' => array( 'billing_only', 'billing', array( '1 Main Street', 'Arlington', '22201' ) ),
		);
	}

	#[DataProvider( 'known_addresses' )]
	public function test_the_form_starts_with_the_address_the_shop_delivers_to( string $destination, string $type, array $expected ): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		update_option( 'woocommerce_ship_to_destination', $destination );
		$user = $this->create_customer();
		$this->add_to_request( $this->create_product( 5 ) );

		$form = $this->get_form( 'send', $user );

		self::assertSame( $expected, array( $form[ "{$type}_address_1" ], $form[ "{$type}_city" ], $form[ "{$type}_postcode" ] ) );
	}

	public static function shops_without_shipping(): array {
		return array(
			'switched-off' => array( 'disabled' ),
			'no-countries' => array( 'specific' ),
		);
	}

	// Nobody could fill in an address without a country to choose, and WooCommerce's own checkout takes none from the account either.
	#[DataProvider( 'shops_without_shipping' )]
	public function test_a_shop_that_ships_nowhere_knows_no_shipping_address( string $ships_to ): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		update_option( 'woocommerce_ship_to_countries', $ships_to );
		update_option( 'woocommerce_specific_ship_to_countries', array() );
		$this->tax_by( 'shipping' );
		$user = $this->create_customer();
		$this->add_to_request( $this->create_product( 5 ) );
		$form = $this->get_form( 'send', $user );

		$this->send_form( $form, $user );

		self::assertSame( array(), \preg_grep( '/_address_1$/', \array_keys( $form ) ) );
		$quote = $this->get_quotes()[0];
		self::assertSame( array( '', '79.92' ), array( $quote->get_shipping_postcode(), $quote->get_cart_tax() ) );
	}

	public function test_an_account_ships_to_its_billing_address_where_the_shop_delivers_to_no_other(): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'no' );
		update_option( 'woocommerce_ship_to_destination', 'billing_only' );
		$user = $this->create_customer();
		$this->add_to_request( $this->create_product( 5 ) );

		$this->send_form( array( 'billing_first_name' => 'Howard' ) + $this->get_form( 'send', $user ), $user );

		$quote = $this->get_quotes()[0];
		self::assertSame( array( 'Howard', '1 Main Street', '22201' ), array( $quote->get_billing_first_name(), $quote->get_billing_address_1(), $quote->get_billing_postcode() ) );
		self::assertSame( array( 'Howard', '1 Main Street', '22201' ), array( $quote->get_shipping_first_name(), $quote->get_shipping_address_1(), $quote->get_shipping_postcode() ) );
	}

	public static function taxed_addresses(): array {
		return array(
			'billing'                      => array( 'billing', 'yes', array( 'billing', 'shipping' ), '19103', '79.92' ),
			'shipping'                     => array( 'shipping', 'no', array( 'billing', 'shipping' ), '60601', '119.88' ),
			'billing-for-want-of-shipping' => array( 'shipping', 'no', array( 'billing' ), '', '79.92' ),
		);
	}

	// Staff who work out the totals again get the same taxes, whatever addresses the customer's own cart goes by.
	#[DataProvider( 'taxed_addresses' )]
	public function test_the_taxes_go_by_the_addresses_on_the_quote( string $based_on, string $is_asked, array $stored, string $postcode, string $tax ): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', $is_asked );
		$this->tax_by( $based_on );
		$user = $this->create_customer( $stored );
		WC()->customer->set_billing_location( 'US', 'CA', '90210', 'Beverly Hills' );
		WC()->customer->set_shipping_location( 'US', 'CA', '90210', 'Beverly Hills' );
		$this->add_to_request( $this->create_product( 5 ) );

		$this->send_form( ( 'yes' === $is_asked ? self::SHIPPING : array() ) + $this->get_form( 'send', $user ), $user );

		$quote = $this->get_quotes()[0];
		self::assertSame( array( $postcode, $tax ), array( $quote->get_shipping_postcode(), $quote->get_cart_tax() ) );
		$quote->calculate_totals();
		self::assertSame( $tax, $quote->get_cart_tax() );
		self::assertSame( array( '90210', '90210' ), array( WC()->customer->get_billing_postcode(), WC()->customer->get_shipping_postcode() ) );
	}

	public static function guests(): array {
		return array(
			'billing'      => array( 'billing', '60601', '', '49.95' ),
			'billing-only' => array( 'billing_only', '90210', '19103', '229.77' ),
		);
	}

	// The form starts with the address of a started checkout, but the quote takes only what the guest enters.
	#[DataProvider( 'guests' )]
	public function test_a_guest_is_taxed_by_the_billing_address_on_the_quote_or_else_in_the_session( string $destination, string $known, string $postcode, string $tax ): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		update_option( 'woocommerce_ship_to_destination', $destination );
		$this->tax_by( 'billing' );
		WC()->customer->set_billing_location( 'US', 'CA', '90210', 'Beverly Hills' );
		WC()->customer->set_shipping_location( 'US', 'IL', '60601', 'Chicago' );
		$this->add_to_request( $this->create_product( 5 ) );
		$form = $this->get_form( 'send' );

		$this->send_form( ( 'billing' === $destination ? self::SHIPPING : self::BILLING ) + $form );

		$quote = $this->get_quotes()[0];
		self::assertSame( array( $known, $postcode, $tax ), array( $form['shipping_postcode'] ?? $form['billing_postcode'], $quote->get_billing_postcode(), $quote->get_cart_tax() ) );
	}

	// A rate of its own for each address in these tests.
	protected function tax_by( string $address ): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_based_on', $address );
		$this->create_tax_rate( '10' );
		$this->create_tax_rate( '8', 'US', '22201', 'VA', 'Arlington' );
		$this->create_tax_rate( '12', 'US', '60601', 'IL', 'Chicago' );
		$this->create_tax_rate( '23', 'US', '19103' );
		$this->create_tax_rate( '5', 'US', '90210' );
	}

	public static function destinations(): array {
		return array(
			'a-separate-address'      => array( 'billing', array( '1 Main Street', 'Apartment 8', 'Navy Yard' ) ),
			'the-billing-address-too' => array( 'billing_only', array( '2 Side Street', '', '' ) ),
		);
	}

	// Where the shop hides these fields, the form cannot empty them, and what is stored would end up on another street.
	#[DataProvider( 'destinations' )]
	public function test_no_line_of_an_old_address_is_left_on_a_new_one( string $destination, array $billing ): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		update_option( 'woocommerce_ship_to_destination', $destination );
		update_option( 'woocommerce_checkout_address_2_field', 'hidden' );
		update_option( 'woocommerce_checkout_company_field', 'hidden' );
		$user = $this->create_customer();
		$this->add_to_request( $this->create_product( 5 ) );

		$this->send_form( ( 'billing' === $destination ? self::SHIPPING : self::BILLING ) + $this->get_form( 'send', $user ), $user );

		$quote = $this->get_quotes()[0];
		self::assertSame( array( '2 Side Street', '', '' ), array( $quote->get_shipping_address_1(), $quote->get_shipping_address_2(), $quote->get_shipping_company() ) );
		self::assertSame( $billing, array( $quote->get_billing_address_1(), $quote->get_billing_address_2(), $quote->get_billing_company() ) );
	}

	protected function create_customer( array $stored = array( 'billing', 'shipping' ) ): int {
		$user      = $this->create_user( 'grace', 'customer' );
		$account   = new \WC_Customer( $user );
		$addresses = array(
			'billing'  => array( '1 Main Street', '22201', 'VA', 'Arlington' ),
			'shipping' => array( '3 Back Street', '60601', 'IL', 'Chicago' ),
		);
		foreach ( \array_intersect_key( $addresses, \array_flip( $stored ) ) as $type => list( $street, $postcode, $state, $city ) ) {
			$account->{"set_{$type}_first_name"}( 'Grace' );
			$account->{"set_{$type}_company"}( 'Navy Yard' );
			$account->{"set_{$type}_postcode"}( $postcode );
			$account->{"set_{$type}_state"}( $state );
			$account->{"set_{$type}_city"}( $city );
			$account->{"set_{$type}_address_1"}( $street );
			$account->{"set_{$type}_address_2"}( 'Apartment 8' );
			$account->{"set_{$type}_country"}( 'US' );
		}

		$account->save();
		wp_set_current_user( $user );
		return $user;
	}

	protected function read_emails(): array {
		return \array_map( static fn ( array $email ): string => self::text( self::parse( $email['message'] )->body ), $this->emails );
	}

	// The page shows the taxes of the address the shop knows, the quote those of the one the customer enters, also for a discount. The postcode reads as WooCommerce's checkout stores it.
	public function test_the_taxes_go_by_the_address_the_customer_enters(): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_based_on', 'shipping' );
		$this->create_tax_rate( '10' );
		$this->create_tax_rate( '23', 'PL', '00-227' );
		WC()->customer->set_shipping_location( 'US', 'CA', '90210', 'Beverly Hills' );
		WC()->cart->add_to_cart( $this->create_product( 5 )->get_id() );
		WC()->session->set( 'chosen_shipping_methods', array( 'local_pickup:1' ) ); // For the cart, whose products are taxed where the shop is.
		WC()->session->set( 'previous_shipping_methods', array( array( 'local_pickup:1' ) ) );
		$this->add_to_request( $this->create_product( 5 ) );
		add_action( 'woocommerce_cart_calculate_fees', static fn ( \WC_Cart $cart ) => $cart->add_fee( 'Discount', -100 ) );
		$form = $this->get_form( 'send' );
		self::assertStringContainsString( 'Total $988.90', self::text( $this->open_request()->querySelector( '.tiparna-quote-requests__totals' ) ) );

		$this->send_form(
			array(
				'shipping_first_name' => 'Maria',
				'shipping_last_name'  => 'Curie',
				'shipping_country'    => 'PL',
				'shipping_address_1'  => 'ul. Freta 16',
				'shipping_city'       => 'Warszawa',
				'shipping_state'      => '',
				'shipping_postcode'   => '00227',
			) + $form
		);

		self::assertSame( array(), $this->get_errors() );
		$quote = $this->get_quotes()[0];
		self::assertSame( array( '229.77', '-23', '206.77' ), array( \current( $quote->get_items() )->get_total_tax(), \current( $quote->get_fees() )->get_total_tax(), (string) \current( $quote->get_taxes() )->get_tax_total() ) );
		self::assertSame( array( '00-227', '206.77', '1105.77', 'no' ), array( $quote->get_shipping_postcode(), $quote->get_cart_tax(), $quote->get_total(), $quote->get_meta( 'is_vat_exempt' ) ) );
		self::assertSame( array( 'US', '90210' ), array( WC()->customer->get_shipping_country(), WC()->customer->get_shipping_postcode() ) );
	}

	// Such as a VAT number, which the shop's checkout would store too, and an exemption that depends on the country. Without it, a fee that staff add would tax the whole quote.
	public function test_the_quote_keeps_a_plugins_address_field_and_the_tax_exemption(): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		add_filter( 'woocommerce_shipping_fields', static fn ( array $fields ): array => array( 'shipping_vat_id' => array( 'label' => 'VAT number' ) ) + \array_intersect_key( $fields, array( 'shipping_country' => true ) ) );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', 'yes' );
		add_action( 'woocommerce_before_calculate_totals', static fn () => WC()->customer->set_is_vat_exempt( 'AT' === WC()->customer->get_shipping_country() ) );
		$this->add_to_request( $this->create_product( 5 ) );
		$customer = WC()->customer;

		$this->send_form( array( 'shipping_vat_id' => 'ATU12345678', 'shipping_country' => 'AT' ) + $this->get_form( 'send' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One address.

		$quote = $this->get_quotes()[0];
		self::assertSame( array( 'ATU12345678', 'yes', true ), array( $quote->get_meta( '_shipping_vat_id' ), $quote->get_meta( 'is_vat_exempt' ), $quote->get_prices_include_tax() ) );
		self::assertSame( $customer, WC()->customer );
		self::assertFalse( $customer->get_is_vat_exempt() );
	}

	// Each request sends emails and fills the shop's list. Anybody can write into the header in which a proxy names the visitor.
	public function test_a_visitor_sends_one_request_in_ten_seconds(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		$this->add_to_request( $this->create_product( 5 ) );
		$this->send_form( $this->get_form( 'send' ) );
		self::assertEqualsWithDelta( \time() + 10, (int) $GLOBALS['wpdb']->get_var( "SELECT rate_limit_expiry FROM {$GLOBALS['wpdb']->prefix}wc_rate_limits WHERE rate_limit_key LIKE 'tiparna\\_qrwc\\_request\\_%'" ), 3 );
		$key = $this->add_to_request( $this->create_product( 5 ) );

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';
		self::assertNull( $this->send_form( array( 'billing_email' => 'ada@example.com' ) + $this->get_form( 'send' ) ) );
		self::assertSame( array( 'Your request is not sent yet, because another one came from your connection just before. Please send it again in a few seconds.' ), $this->get_errors() );
		self::assertCount( 1, $this->get_quotes() );
		self::assertSame( array( $key => 1 ), self::get_requested() );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
		self::assertNotNull( $this->send_form( $this->get_form( 'send' ) ) );

		// The same connection again, once the time is over.
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->prefix}wc_rate_limits SET rate_limit_expiry = rate_limit_expiry - 11 WHERE rate_limit_key LIKE 'tiparna_qrwc_request%'" );
		wp_cache_flush();
		$this->add_to_request( $this->create_product( 5 ) );
		self::assertNotNull( $this->send_form( $this->get_form( 'send' ) ) );

		// Colleagues with accounts can share a connection, and one of them can have two.
		foreach ( array( array( 'grace', '203.0.113.7', true ), array( 'ada', '203.0.113.7', true ), array( 'ada', '203.0.113.9', false ) ) as list( $name, $address, $is_sent ) ) {
			$_SERVER['REMOTE_ADDR'] = $address;

			$user = get_user_by( 'login', $name )->ID ?? $this->create_user( $name, 'customer' );
			wp_set_current_user( $user );
			$this->add_to_request( $this->create_product( 5 ) );
			self::assertSame( $is_sent, ! \is_null( $this->send_form( $this->get_form( 'send', $user ), $user ) ), "$name $address" );
		}

		self::assertSame( array( 'Your request is not sent yet, because another one came from your connection just before. Please send it again in a few seconds.' ), $this->get_errors() );
	}

	#[DataProvider( 'storages' )]
	public function test_an_order_saved_at_the_same_moment_does_not_undo_a_request( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->add_to_request( $this->create_product( 5 ) );
		$form = $this->get_form( 'send' );

		$url = self::interrupt( 'quote_requests_for_woocommerce/quote/before_request', self::write_an_orders_row_meanwhile(), fn (): ?string => $this->send_form( $form ) );

		self::assertNotNull( $url );
		wp_cache_flush();
		self::assertSame( array( 1 ), \array_map( static fn ( \Tiparna_QRWC_Quote $quote ): int => \count( $quote->get_items() ), $this->get_quotes() ) );
	}

	public static function failures(): array {
		$fail = static fn (): \Closure => static fn () => throw new \TypeError( 'No.' );
		$rows = array(
			'before-the-quote' => array( false, false, 'quote_requests_for_woocommerce/quote/before_request', $fail ),
			'in-the-quote'     => array( false, false, 'woocommerce_before_order_object_save', $fail ),
		);
		foreach ( self::storages() as $storage => $arguments ) {
			$rows[ "in-an-item-$storage" ]      = array( ...$arguments, 'woocommerce_new_order_item', static fn (): \Closure => static fn () => throw new \RuntimeException( 'No.' ) );
			$rows[ "in-the-database-$storage" ] = array( ...$arguments, 'woocommerce_new_order_item', self::roll_back_once( ... ) );
			$rows[ "at-the-end-$storage" ]      = array( ...$arguments, 'query', static fn (): \Closure => static fn ( string $query ): string => 'COMMIT' === $query ? 'COMMIT NOTHING' : $query );
		}

		return $rows;
	}

	// WooCommerce catches an exception of another plugin while it saves, though no error of PHP, and carries on. What the database takes back or refuses it does not notice.
	#[DataProvider( 'failures' )]
	public function test_a_request_that_is_not_stored_whole_is_not_stored_at_all( bool $hpos, bool $sync, string $hook, \Closure $fail ): void {
		$this->use_storage( $hpos, $sync );
		$requested = did_action( 'quote_requests_for_woocommerce/quote/requested' );
		$key       = $this->add_to_request( $this->create_product( 5 ) );
		$form      = $this->get_form( 'send' );
		$before    = $this->orders;

		self::assertNull( self::interrupt( $hook, $fail(), fn (): ?string => $this->send_form( $form ) ) );

		self::assertSame( array(), $this->get_quotes() );
		self::assertSame( 0, self::count_items( ...\array_diff( $this->orders, $before ) ) );
		self::assertSame( array( $key => 1 ), self::get_requested() );
		self::assertSame( array( 'Your request could not be sent. Please try again or contact us.' ), $this->get_errors() );
		self::assertSame( array( 'error' ), \array_values( $this->logged ) );
		self::assertSame( $requested, did_action( 'quote_requests_for_woocommerce/quote/requested' ) );

		self::assertNotNull( $this->send_form( $form ) );
		self::assertSame( array( 1 ), \array_map( static fn ( \Tiparna_QRWC_Quote $quote ): int => \count( $quote->get_items() ), $this->get_quotes() ) );
	}
}
