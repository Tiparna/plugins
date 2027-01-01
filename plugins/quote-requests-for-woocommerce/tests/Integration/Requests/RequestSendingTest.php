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
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsRequestsTrait;

#[CoversClass( RequestSending::class )]
final class RequestSendingTest extends TestCase {
	use CreatesTaxRatesTrait;
	use InterruptsHooksTrait;
	use LosesTransactionsTrait;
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
		$this->add( $product, 2, array( 'engraving' => 'For Ada' ) );
		$shown = self::text( $this->open_request()->querySelector( '.tiparna-quote-requests__totals' ) );

		$this->send_form( $this->get_form( 'send' ) );

		$quotes = $this->get_quotes();
		self::assertCount( 1, $quotes );
		$quote = tiparna_qrwc_get_quote( $quotes[0]->get_id() );
		self::assertSame( 'Packing $10.00 VAT $401.60 Total $2,409.60', $shown );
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
			'not-asked-for' => array( 'no', array( 'Grace', '1 Main Street', 'US' ) ),
		);
	}

	// Without the address of the account, staff would have to ask for what the shop knows already.
	#[DataProvider( 'addresses' )]
	public function test_the_quote_takes_the_accounts_addresses_and_what_the_form_asks_for( string $setting, array $expected ): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', $setting );
		$user    = $this->create_user( 'grace', 'customer' );
		$account = new \WC_Customer( $user );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$account->{"set_{$type}_first_name"}( 'Grace' );
			$account->{"set_{$type}_address_1"}( '1 Main Street' );
			$account->{"set_{$type}_country"}( 'US' );
		}

		$account->save();
		wp_set_current_user( $user );
		$this->add( $this->create_product( 5 ) );

		$this->send_form(
			array(
				'billing_first_name'  => 'Ada',
				'shipping_first_name' => 'Howard',
				'shipping_last_name'  => 'Aiken',
				'shipping_country'    => 'US',
				'shipping_address_1'  => '2 Side Street',
				'shipping_city'       => 'Philadelphia',
				'shipping_state'      => 'PA',
				'shipping_postcode'   => '19103',
			) + $this->get_form( 'send', $user ),
			$user
		);

		$quote = $this->get_quotes()[0];
		self::assertSame( array( 'Ada', '1 Main Street' ), array( $quote->get_billing_first_name(), $quote->get_billing_address_1() ) );
		self::assertSame( $expected, array( $quote->get_shipping_first_name(), $quote->get_shipping_address_1(), $quote->get_shipping_country() ) );
	}

	// The address on the page was the shop's country until now. The postcode reads as WooCommerce's checkout stores it.
	public function test_the_taxes_go_by_the_address_the_customer_enters(): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_based_on', 'shipping' );
		$this->create_tax_rate( '10' );
		$this->create_tax_rate( '23', 'PL' );
		WC()->customer->set_shipping_location( 'US', 'CA', '90210', 'Beverly Hills' );
		$this->add( $this->create_product( 5 ) );
		$form = $this->get_form( 'send' );
		self::assertStringContainsString( 'Total $1,098.90', self::text( $this->open_request()->querySelector( '.tiparna-quote-requests__totals' ) ) );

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
		self::assertSame( array( '00-227', '229.77', '1228.77' ), array( $quote->get_shipping_postcode(), $quote->get_cart_tax(), $quote->get_total() ) );
		self::assertSame( array( 'US', '90210' ), array( WC()->customer->get_shipping_country(), WC()->customer->get_shipping_postcode() ) );
	}

	// Such as a VAT number, which the shop's checkout would store too. Without the exemption, a fee that staff add would tax the whole quote.
	public function test_what_other_plugins_keep_of_a_customer_reaches_the_quote(): void {
		update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		add_filter( 'woocommerce_shipping_fields', static fn (): array => array( 'shipping_vat_id' => array( 'label' => 'VAT number' ) ) );
		WC()->customer->set_is_vat_exempt( true );
		$this->add( $this->create_product( 5 ) );

		$this->send_form( array( 'shipping_vat_id' => 'ATU12345678' ) + $this->get_form( 'send' ) );

		$quote = $this->get_quotes()[0];
		self::assertSame( array( 'ATU12345678', 'yes' ), array( $quote->get_meta( '_shipping_vat_id' ), $quote->get_meta( 'is_vat_exempt' ) ) );
	}

	// Each request sends emails and fills the shop's list. Anybody can write into the header in which a proxy names the visitor.
	public function test_a_visitor_sends_one_request_in_ten_seconds(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		$this->add( $this->create_product( 5 ) );
		$this->send_form( $this->get_form( 'send' ) );
		$key = $this->add( $this->create_product( 5 ) );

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
		$this->add( $this->create_product( 5 ) );
		self::assertNotNull( $this->send_form( $this->get_form( 'send' ) ) );

		// Colleagues with accounts can share a connection.
		foreach ( array( 'grace', 'ada' ) as $name ) {
			$user = $this->create_user( $name, 'customer' );
			wp_set_current_user( $user );
			$this->add( $this->create_product( 5 ) );
			self::assertNotNull( $this->send_form( $this->get_form( 'send', $user ), $user ), $name );
		}
	}

	public function test_an_order_saved_at_the_same_moment_does_not_undo_a_request(): void {
		$this->add( $this->create_product( 5 ) );
		$form = $this->get_form( 'send' );

		$url = self::interrupt( 'quote_requests_for_woocommerce/quote/before_request', self::save_another_order_meanwhile( ... ), fn (): ?string => $this->send_form( $form ) );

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
			$rows[ "in-an-item-$storage" ]      = array( ...$arguments, 'woocommerce_new_order_item', $fail );
			$rows[ "in-the-database-$storage" ] = array( ...$arguments, 'woocommerce_new_order_item', self::end_a_deadlock( ... ) );
		}

		return $rows;
	}

	// WooCommerce catches what another plugin throws while it saves, and carries on. What a database takes back to end a deadlock it does not notice.
	#[DataProvider( 'failures' )]
	public function test_a_request_that_is_not_stored_whole_is_not_stored_at_all( bool $hpos, bool $sync, string $hook, \Closure $fail ): void {
		$this->use_storage( $hpos, $sync );
		$requested = did_action( 'quote_requests_for_woocommerce/quote/requested' );
		$key       = $this->add( $this->create_product( 5 ) );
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
