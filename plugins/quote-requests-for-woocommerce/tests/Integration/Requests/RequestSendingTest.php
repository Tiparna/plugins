<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestSending;
use Tiparna\QuoteRequests\Tests\Support\CreatesShippingZonesTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesTaxRatesTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\LosesTransactionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsRequestsTrait;

#[CoversClass( RequestSending::class )]
final class RequestSendingTest extends TestCase {
	use CreatesShippingZonesTrait;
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
		'tiparna_qrwc_requests_ask_address',
		'woocommerce_calc_taxes',
		'woocommerce_prices_include_tax',
		'woocommerce_tax_based_on',
		'woocommerce_ship_to_countries',
		'woocommerce_ship_to_destination',
		'woocommerce_checkout_address_2_field',
		'woocommerce_checkout_company_field',
	);

	protected const array BILLING = array(
		'billing_first_name' => 'Howard',
		'billing_last_name'  => 'Aiken',
		'billing_country'    => 'US',
		'billing_address_1'  => '2 Side Street',
		'billing_address_2'  => 'Apartment 4',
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
		$this->create_zone()->add_shipping_method( 'flat_rate' );
		add_filter( 'woocommerce_package_rates', static fn (): array => array( 'courier' => new \WC_Shipping_Rate( 'courier', 'Courier', '5' ) ) );
		$product = $this->create_product( 5 );
		WC()->cart->add_to_cart( $product->get_id(), 1, 0, array(), array( 'engraving' => 'For Grace' ) );
		self::assertSame( '5', WC()->cart->get_shipping_total() );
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
		self::assertSame( array(), $quote->get_shipping_methods() ); // The courier is the one of the customer's own cart.
		self::assertSame( 5, wc_get_product( $product->get_id() )->get_stock_quantity() );
	}

	public static function addresses(): array {
		return array(
			'asked-for'                      => array( 'yes', 'billing', '', array( '2 Side Street', 'Apartment 4' ), array( '2 Side Street', 'Apartment 4' ) ),
			'of-the-account'                 => array( 'no', 'billing', '', array( '1 Main Street', 'Apartment 8' ), array( '3 Back Street', 'Apartment 8' ) ),
			'delivered-to-the-billing-alone' => array( 'no', 'billing_only', '', array( '1 Main Street', 'Apartment 8' ), array( '1 Main Street', 'Apartment 8' ) ),
			'in-a-shop-without-shipping'     => array( 'no', 'billing', 'disabled', array( '1 Main Street', 'Apartment 8' ), array( '', '' ) ),
			'asked-for-without-shipping'     => array( 'yes', 'billing', 'disabled', array( '2 Side Street', 'Apartment 4' ), array( '', '' ) ),
		);
	}

	// Without the address of the account, staff would have to ask for what the shop knows already.
	#[DataProvider( 'addresses' )]
	public function test_the_quote_takes_the_address_the_form_asks_for_or_else_the_accounts( string $is_asked, string $destination, string $ships_to, array $billing, array $shipping ): void {
		update_option( 'tiparna_qrwc_requests_ask_address', $is_asked );
		update_option( 'woocommerce_ship_to_destination', $destination );
		update_option( 'woocommerce_ship_to_countries', $ships_to );
		update_option( 'woocommerce_checkout_company_field', 'optional' );
		$user = $this->create_customer();
		$this->add_to_request( $this->create_product( 5 ) );
		$form = $this->get_form( 'send', $user );
		self::assertSame( 'yes' === $is_asked ? '1 Main Street' : null, $form['billing_address_1'] ?? null );

		$this->send_form( array( 'billing_first_name' => 'Ada', 'billing_company' => 'Analytical Engines' ) + self::BILLING + $form, $user ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One customer.

		$quote = $this->get_quotes()[0];
		self::assertSame( array( 'Ada', 'Analytical Engines' ), array( $quote->get_billing_first_name(), $quote->get_billing_company() ) );
		self::assertSame( $billing, array( $quote->get_billing_address_1(), $quote->get_billing_address_2() ) );
		self::assertSame( $shipping, array( $quote->get_shipping_address_1(), $quote->get_shipping_address_2() ) );

		// The quote's page and both emails show where it goes, although nobody has chosen a shipping method yet.
		$is_shown = 'billing' === $destination && '' !== $shipping[0];
		$page     = $this->visit_with_key( $quote, $user );
		self::assertSame( $is_shown, \str_contains( self::text( $page->querySelector( '.woocommerce-column--shipping-address' ) ), $shipping[0] ?: 'Shipping' ) );
		$shown = array( self::text( $page->body ), ...$this->read_emails() );
		self::assertCount( 3, $shown );
		foreach ( $shown as $text ) {
			self::assertStringContainsString( $billing[0], $text );
			self::assertSame( $is_shown, \str_contains( $text, 'Shipping address' ) );
			$is_shown && self::assertStringContainsString( $shipping[0], $text );
		}
	}

	public static function taxed_addresses(): array {
		return array(
			'billing'                      => array( 'billing', 'no', array( 'billing', 'shipping' ), '79.92' ),
			'shipping'                     => array( 'shipping', 'no', array( 'billing', 'shipping' ), '119.88' ),
			'billing-for-want-of-shipping' => array( 'shipping', 'no', array( 'billing' ), '79.92' ),
			'entered'                      => array( 'billing', 'yes', array( 'billing', 'shipping' ), '229.77' ),
			'entered-to-ship-to'           => array( 'shipping', 'yes', array( 'billing', 'shipping' ), '229.77' ),
			'the-shops-for-want-of-any'    => array( 'shipping', 'no', array(), '99.9' ),
		);
	}

	// Staff who work out the totals again get the same taxes, whatever addresses the customer's own cart goes by.
	#[DataProvider( 'taxed_addresses' )]
	public function test_the_taxes_go_by_the_addresses_on_the_quote( string $based_on, string $is_asked, array $stored, string $tax ): void {
		update_option( 'tiparna_qrwc_requests_ask_address', $is_asked );
		$this->tax_by( $based_on );
		$user = array() === $stored ? 0 : $this->create_customer( $stored );
		WC()->customer->set_billing_location( 'US', 'CA', '90210', 'Beverly Hills' );
		WC()->customer->set_shipping_location( 'US', 'CA', '90210', 'Beverly Hills' );
		$this->add_to_request( $this->create_product( 5 ) );

		$this->send_form( ( 'yes' === $is_asked ? self::BILLING : array() ) + $this->get_form( 'send', $user ), $user );

		$quote = $this->get_quotes()[0];
		self::assertSame( $tax, $quote->get_cart_tax() );
		$quote->calculate_totals();
		self::assertSame( $tax, $quote->get_cart_tax() );
		self::assertSame( array( '90210', '90210' ), array( WC()->customer->get_billing_postcode(), WC()->customer->get_shipping_postcode() ) );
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

	// Where the shop hides these fields, the form cannot empty them, and what is stored would end up on another street.
	public function test_no_line_of_an_old_address_is_left_on_a_new_one(): void {
		update_option( 'tiparna_qrwc_requests_ask_address', 'yes' );
		update_option( 'woocommerce_checkout_address_2_field', 'hidden' );
		update_option( 'woocommerce_checkout_company_field', 'hidden' );
		$user = $this->create_customer();
		$this->add_to_request( $this->create_product( 5 ) );

		$this->send_form( self::BILLING + $this->get_form( 'send', $user ), $user );

		$quote = $this->get_quotes()[0];
		self::assertSame( array( '2 Side Street', '', '' ), array( $quote->get_billing_address_1(), $quote->get_billing_address_2(), $quote->get_billing_company() ) );
		self::assertSame( array( '2 Side Street', '', '' ), array( $quote->get_shipping_address_1(), $quote->get_shipping_address_2(), $quote->get_shipping_company() ) );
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
		update_option( 'tiparna_qrwc_requests_ask_address', 'yes' );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_based_on', 'shipping' );
		$this->create_tax_rate( '10' );
		$this->create_tax_rate( '5', 'US', '90210' );
		$this->create_tax_rate( '23', 'PL', '00-227' );
		WC()->customer->set_shipping_location( 'US', 'CA', '90210', 'Beverly Hills' );
		WC()->cart->add_to_cart( $this->create_product( 5 )->get_id() );
		WC()->session->set( 'chosen_shipping_methods', array( 'local_pickup:1' ) ); // For the cart, whose products are taxed where the shop is.
		WC()->session->set( 'previous_shipping_methods', array( array( 'local_pickup:1' ) ) );
		$this->add_to_request( $this->create_product( 5 ) );
		add_action( 'woocommerce_cart_calculate_fees', static fn ( \WC_Cart $cart ) => $cart->add_fee( 'Discount', -100 ) );
		$form = $this->get_form( 'send' );
		self::assertStringContainsString( 'Total $943.95', self::text( $this->open_request()->querySelector( '.tiparna-quote-requests__totals' ) ) );

		$taxed = did_action( 'woocommerce_order_before_calculate_taxes' );
		$this->send_form(
			array(
				'billing_first_name' => 'Maria',
				'billing_last_name'  => 'Curie',
				'billing_country'    => 'PL',
				'billing_address_1'  => 'ul. Freta 16',
				'billing_city'       => 'Warszawa',
				'billing_state'      => '',
				'billing_postcode'   => '00227',
			) + $form
		);

		self::assertSame( array(), $this->get_errors() );
		self::assertSame( $taxed + 1, did_action( 'woocommerce_order_before_calculate_taxes' ) ); // A second time saves the quote once more, and nothing checks that save.
		$quote = $this->get_quotes()[0];
		self::assertSame( array( '229.77', '-23', '206.77' ), array( \current( $quote->get_items() )->get_total_tax(), \current( $quote->get_fees() )->get_total_tax(), (string) \current( $quote->get_taxes() )->get_tax_total() ) );
		self::assertSame( array( '00-227', '206.77', '1105.77', 'no' ), array( $quote->get_shipping_postcode(), $quote->get_cart_tax(), $quote->get_total(), $quote->get_meta( 'is_vat_exempt' ) ) );
		self::assertSame( array( 'US', '90210' ), array( WC()->customer->get_shipping_country(), WC()->customer->get_shipping_postcode() ) );
	}

	// Such as a VAT number, which the shop's checkout would store too, and the exemption that came with it there. Without it, a fee that staff add would tax the whole quote.
	public function test_the_quote_keeps_a_plugins_field_and_the_tax_exemption(): void {
		add_filter( 'woocommerce_billing_fields', static fn ( array $fields ): array => array( 'billing_vat_id' => array( 'label' => 'VAT number' ) ) + $fields );
		update_option( 'tiparna_qrwc_requests_ask_address', 'yes' );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', 'yes' );
		$this->create_tax_rate( '20' );
		WC()->customer->set_is_vat_exempt( true );
		$this->add_to_request( $this->create_product( 5 ) );

		$form = $this->get_form( 'send' );
		self::assertArrayHasKey( 'billing_vat_id', $form );

		$this->send_form( array( 'billing_vat_id' => 'ATU12345678' ) + self::BILLING + $form );

		$quote = $this->get_quotes()[0];
		self::assertSame( array( 'ATU12345678', 'yes', true ), array( $quote->get_meta( '_billing_vat_id' ), $quote->get_meta( 'is_vat_exempt' ), $quote->get_prices_include_tax() ) );
		self::assertSame( array( '832.50', '0' ), array( $quote->get_total(), $quote->get_cart_tax() ) );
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
		// The next save would store the tax, and forget that there was an error.
		$once = static function (): \Closure {
			$has_failed = false;
			return static function ( \WC_Order_Item $item ) use ( &$has_failed ): void {
				if ( $item instanceof \WC_Order_Item_Tax && ! $has_failed ) {
					$has_failed = true;
					throw new \RuntimeException( 'No.' );
				}
			};
		};
		$rows = array(
			'before-the-quote' => array( false, false, 'quote_requests_for_woocommerce/quote/before_request', $fail ),
			'in-the-quote'     => array( false, false, 'woocommerce_before_order_object_save', $fail ),
			'in-a-tax'         => array( false, false, 'woocommerce_before_order_item_object_save', $once ),
			'with-its-total'   => array( false, false, 'woocommerce_before_order_object_save', static fn (): \Closure => static fn ( \WC_Order $quote ) => 0 < (float) $quote->get_total() ? throw new \RuntimeException( 'No.' ) : null ),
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
		update_option( 'woocommerce_calc_taxes', 'yes' );
		$this->create_tax_rate( '20' );
		$requested = did_action( 'quote_requests_for_woocommerce/quote/requested' );
		$key       = $this->add_to_request( $this->create_product( 5 ) );
		$form      = $this->get_form( 'send' );
		$before    = $this->orders;

		\set_error_handler( static fn ( int $level, string $message, string $file ): bool => \str_ends_with( $file, '/MetaToMetaTableMigrator.php' ), \E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- WooCommerce copies an order to its other storage without looking whether the database still has it.
		try {
			self::assertNull( self::interrupt( $hook, $fail(), fn (): ?string => $this->send_form( $form ) ) );
		} finally {
			\restore_error_handler();
		}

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
