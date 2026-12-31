<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\QuoteCreation;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( QuoteCreation::class )]
final class QuoteCreationTest extends TestCase {
	use CreatesQuotesTrait;
	use InterruptsHooksTrait;
	use OpensScreensTrait;
	use RecordsMessagesTrait;
	use RunsRequestsTrait;

	protected const string ACTION = 'tiparna_qrwc_create_quote';

	protected const array ITEMS = array( 'line_item', 'fee' );

	protected array $created = array();

	#[Before]
	protected function prepare_request(): void {
		add_action( 'quote_requests_for_woocommerce/quote_from_order/created', array( $this, 'record_quote' ), 10, 2 );
	}

	// WooCommerce runs an order action once per request.
	#[After]
	protected function end_request(): void {
		remove_action( 'quote_requests_for_woocommerce/quote_from_order/created', array( $this, 'record_quote' ) );
		unset( $GLOBALS['wp_actions'][ 'woocommerce_order_action_' . self::ACTION ] );
	}

	public function record_quote( \Tiparna_QRWC_Quote $quote, \WC_Order $order ): void {
		$this->orders[]  = $quote->get_id();
		$this->created[] = array( $quote->get_id(), $order->get_id() );
	}

	#[DataProvider( 'storages' )]
	public function test_the_button_is_part_of_a_stored_orders_actions( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$button = function ( \WC_Order $order ): ?\Dom\Element {
			$this->open_editor( $order );
			return $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $order )->querySelector( 'button[value="' . self::ACTION . '"]' );
		};

		$shown = $button( $this->create_order( array( 'status' => 'completed' ) ) );
		self::assertSame( 'Create quote', self::text( $shown ) );
		self::assertSame( array( 'submit', 'wc_order_action' ), array( $shown?->getAttribute( 'type' ), $shown?->getAttribute( 'name' ) ) );

		self::assertNull( $button( $this->create_order( array( 'status' => 'auto-draft' ) ) ) );
		self::assertNull( $button( $this->create_quote() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_button_is_only_for_who_may_create_orders( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_customers_order();
		$deny  = static fn ( array $capabilities ): array => array(
			'publish_shop_orders' => false,
			'manage_woocommerce'  => false,
		) + $capabilities;
		add_filter( 'user_has_cap', $deny );

		try {
			$this->open_editor( $order );
			$box = $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $order );
			$this->submit( $order, array( 'wc_order_action' => self::ACTION ) );
		} finally {
			remove_filter( 'user_has_cap', $deny );
		}

		self::assertNotNull( $box->querySelector( '.save_order' ) );
		self::assertNull( $box->querySelector( 'button[value="' . self::ACTION . '"]' ) );
		self::assertSame( array(), $this->created );
	}

	// The form's own changes are stored first, so the quote carries them.
	#[DataProvider( 'storages' )]
	public function test_the_button_makes_a_quote_for_the_orders_customer_and_opens_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_customers_order();

		$this->submit(
			$order,
			array(
				'wc_order_action'    => self::ACTION,
				'_billing_last_name' => 'King',
			)
		);
		$location = $hpos ? apply_filters( 'woocommerce_redirect_order_location', 'order', $order->get_id(), $order ) : apply_filters( 'redirect_post_location', 'order', $order->get_id() );

		self::assertCount( 1, $this->created );
		$quote = tiparna_qrwc_get_quote( $this->created[0][0] );
		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		self::assertSame( array( 'quote-request', 1, 'JPY', 'admin', array() ), array( $quote->get_status(), $quote->get_customer_id(), $quote->get_currency(), $quote->get_created_via(), $quote->get_items( self::ITEMS ) ) );
		self::assertCount( 2, wc_get_order( $order->get_id() )->get_items( self::ITEMS ) );
		self::assertSame( array( 'King', 'ada@example.com', 'London' ), array( $quote->get_billing_last_name(), $quote->get_billing_email(), $quote->get_shipping_city() ) );
		self::assertFalse( $quote->meta_exists( '_date_expiring' ) );
		self::assertSame( $quote->get_edit_order_url(), $location );
		self::assertContains( "Quote created from order #{$order->get_id()}.", $this->get_note_texts( $quote ) );
		self::assertContains( "Quote #{$quote->get_id()} created from this order.", $this->get_note_texts( $order ) );
		self::assertSame( array( array(), array() ), array( $this->get_messages(), $this->logged ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_that_could_not_be_made_leaves_the_order_open_with_the_reason( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order  = $this->create_customers_order();
		$stored = self::get_stored_quotes();
		$fail   = static function ( \WC_Data $data ): void {
			if ( $data instanceof \Tiparna_QRWC_Quote ) {
				throw new \RuntimeException( 'The disk is full.' );
			}
		};

		self::interrupt( 'woocommerce_before_order_object_save', $fail, fn () => $this->submit( $order, array( 'wc_order_action' => self::ACTION ) ) );

		self::assertSame( 'order', $hpos ? apply_filters( 'woocommerce_redirect_order_location', 'order', $order->get_id(), $order ) : apply_filters( 'redirect_post_location', 'order', $order->get_id() ) );
		self::assertSame( array(), $this->created );
		self::assertCount( 1, $this->get_messages() );
		self::assertSame( 'No quote was created from this order: The disk is full.', $this->get_messages()[0] );
		self::assertSame( array( "No quote was created from order {$order->get_id()}: The disk is full." => 'error' ), $this->logged );
		self::assertSame( $stored, self::get_stored_quotes() );
		self::assertSame( array(), $this->get_note_texts( $order ) );
	}

	// WooCommerce reports an exception from the hook as a failed save, although the quote is stored by then, and a second try would make another.
	#[DataProvider( 'storages' )]
	public function test_a_stored_quote_is_returned_whatever_other_code_throws_after_that( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_customers_order();
		$fail  = static fn () => throw new \RuntimeException( 'The webhook failed.' );
		$fired = did_action( 'quote_requests_for_woocommerce/quote/status_changed' );

		$quote = self::interrupt( 'woocommerce_new_order', $fail, static fn (): \Tiparna_QRWC_Quote|\WP_Error => tiparna_qrwc_create_quote_from_order( $order->get_id(), array( 'customer_note' => 'Please call.' ) ) );

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		self::assertSame( array( array( $quote->get_id(), $order->get_id() ) ), $this->created );
		self::assertSame( $fired + 1, did_action( 'quote_requests_for_woocommerce/quote/status_changed' ) );
		wp_cache_flush();
		self::assertSame( array( 'quote-request', 'Please call.' ), array( tiparna_qrwc_get_quote( $quote->get_id() )?->get_status(), tiparna_qrwc_get_quote( $quote->get_id() )?->get_customer_note() ) );
	}

	public function test_a_stored_quote_is_kept_whatever_status_other_code_sets_before_and_after(): void {
		$send = static fn ( \WC_Data $quote ) => $quote->set_status( 'quote-waiting' );
		$back = static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_status( 'quote-request' );
		add_action( 'woocommerce_before_order_object_save', $send );
		add_action( 'quote_requests_for_woocommerce/quote/status_changed', $back );

		try {
			$quote = tiparna_qrwc_create_quote();
		} finally {
			remove_action( 'quote_requests_for_woocommerce/quote/status_changed', $back );
			remove_action( 'woocommerce_before_order_object_save', $send );
		}

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		$this->orders[] = $quote->get_id();
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}

	public function test_a_filter_on_the_status_other_code_shows_does_not_keep_a_quote_from_being_made(): void {
		$show = static fn (): string => 'pending';
		add_filter( 'woocommerce_order_get_status', $show );

		try {
			$quote = tiparna_qrwc_create_quote();
		} finally {
			remove_filter( 'woocommerce_order_get_status', $show );
		}

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		$this->orders[] = $quote->get_id();
		self::assertSame( 'quote-request', $quote->get_status() );
	}

	// The order tables take a quote in several rows, and a second try would make another beside a half-stored one.
	public function test_a_quote_stored_only_in_part_is_not_kept(): void {
		foreach ( array( false, true ) as $sync ) {
			$this->use_storage( true, $sync );
			$stored = self::get_stored_quotes();
			$fail   = static fn ( string $query ): string => \str_starts_with( $query, 'INSERT' ) && \str_contains( $query, OrdersTableDataStore::get_addresses_table_name() ) ? '' : $query;

			$result = self::interrupt( 'query', $fail, static fn (): \Tiparna_QRWC_Quote|\WP_Error => tiparna_qrwc_create_quote( array( 'billing' => array( 'first_name' => 'Ada' ) ) ) );

			self::assertSame( 'tiparna_qrwc_quote_not_stored', $this->get_error_code( $result ) );
			self::assertSame( $stored, self::get_stored_quotes() );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_other_code_makes_a_quote_from_an_order_and_changes_what_it_takes( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_customers_order();
		$note  = static fn ( array $args, \WC_Order $source ): array => array( 'customer_note' => "From {$source->get_id()}" ) + $args;
		add_filter( 'quote_requests_for_woocommerce/quote_from_order/creation_args', $note, 10, 2 );

		try {
			$quote = tiparna_qrwc_create_quote_from_order( $order->get_id(), array( 'status' => 'quote-waiting' ) );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote_from_order/creation_args', $note );
		}

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( array( 'quote-waiting', "From {$order->get_id()}", 'London' ), array( $quote?->get_status(), $quote?->get_customer_note(), $quote?->get_shipping_city() ) );
		self::assertSame( array( array( $quote->get_id(), $order->get_id() ) ), $this->created );
	}

	public function test_a_quote_is_made_only_from_an_order(): void {
		foreach ( array( \PHP_INT_MAX, $this->create_quote()->get_id() ) as $id ) {
			self::assertSame( 'tiparna_qrwc_missing_order', $this->get_error_code( tiparna_qrwc_create_quote_from_order( $id ) ) );
		}

		self::assertSame( array(), $this->created );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_takes_the_shops_currency_and_tax_setting_and_the_given_arguments( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$yes = static fn (): string => 'yes';
		add_filter( 'pre_option_woocommerce_calc_taxes', $yes );
		add_filter( 'pre_option_woocommerce_prices_include_tax', $yes );

		try {
			$default = tiparna_qrwc_create_quote();
			$given   = tiparna_qrwc_create_quote(
				array(
					'status'        => 'quote-waiting',
					'customer_id'   => 1,
					'customer_note' => 'Please call first.',
					'created_via'   => 'acme',
					'currency'      => 'JPY',
				)
			);
		} finally {
			remove_filter( 'pre_option_woocommerce_calc_taxes', $yes );
			remove_filter( 'pre_option_woocommerce_prices_include_tax', $yes );
		}

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $default );
		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $given );
		\array_push( $this->orders, $default->get_id(), $given->get_id() );
		$default = tiparna_qrwc_get_quote( $default->get_id() );
		$given   = tiparna_qrwc_get_quote( $given->get_id() );
		self::assertSame( array( 'quote-request', 0, get_woocommerce_currency(), true ), array( $default?->get_status(), $default?->get_customer_id(), $default?->get_currency(), $default?->get_prices_include_tax() ) );
		self::assertSame( array( 'quote-waiting', 1, 'Please call first.', 'acme', 'JPY' ), array( $given?->get_status(), $given?->get_customer_id(), $given?->get_customer_note(), $given?->get_created_via(), $given?->get_currency() ) );
	}

	// An accepted quote names the order it became, which a new one cannot.
	public function test_no_quote_is_made_with_a_status_it_cannot_take_or_that_could_not_be_stored(): void {
		$fail   = static function ( \WC_Data $quote ): never {
			$quote->set_status( 'quote-waiting' );
			throw new \RuntimeException( 'The disk is full.' );
		};
		$stored = self::get_stored_quotes();
		foreach ( array( 'processing', 'pending', 'auto-draft', 'trash', 'quote-accepted' ) as $status ) {
			self::assertSame( 'tiparna_qrwc_invalid_status', $this->get_error_code( tiparna_qrwc_create_quote( array( 'status' => $status ) ) ), $status );
		}

		// WooCommerce's own errors.
		self::assertSame( 'order_invalid_currency', $this->get_error_code( tiparna_qrwc_create_quote( array( 'currency' => 'Taler' ) ) ) );
		self::assertSame( 'order_invalid_billing_email', $this->get_error_code( tiparna_qrwc_create_quote( array( 'billing' => array( 'email' => 'grace' ) ) ) ) );

		self::assertSame( $stored, self::get_stored_quotes() );

		self::assertSame( 'tiparna_qrwc_quote_not_stored', $this->get_error_code( self::interrupt( 'woocommerce_before_order_object_save', $fail, tiparna_qrwc_create_quote( ... ) ) ) );
	}

	public function test_with_woocommerce_inactive_no_quote_is_made(): void {
		$request = self::request( 'echo wp_json_encode( array( tiparna_qrwc_create_quote()->get_error_code(), tiparna_qrwc_create_quote_from_order( 1 )->get_error_code() ) );', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( '["tiparna_qrwc_not_booted","tiparna_qrwc_not_booted"]', $request['last'], $request['output'] );
	}

	protected function create_customers_order(): \WC_Order {
		$order = $this->create_order( array( 'customer_id' => 1 ) );
		$order->set_currency( 'JPY' );
		$order->set_billing_first_name( 'Ada' );
		$order->set_billing_last_name( 'Lovelace' );
		$order->set_billing_email( 'ada@example.com' );
		$order->set_shipping_city( 'London' );
		$order->add_item( new \WC_Order_Item_Product() );
		$order->add_item( new \WC_Order_Item_Fee() );
		$order->save();

		return $order;
	}

	protected static function get_stored_quotes(): array {
		return wc_get_orders(
			array(
				'type'   => 'tiparna_shop_quote',
				'status' => 'all',
				'return' => 'ids',
				'limit'  => -1,
			)
		);
	}

	protected function get_error_code( mixed $result ): string|int|null {
		return is_wp_error( $result ) ? $result->get_error_code() : null;
	}

	protected function get_note_texts( \WC_Order $order ): array {
		return \array_column( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' );
	}
}
