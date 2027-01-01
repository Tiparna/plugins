<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Quotes;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Quotes\Answering;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\LosesTransactionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( Answering::class )]
final class AnsweringTest extends TestCase {
	use CreatesOffersTrait;
	use InterruptsHooksTrait;
	use LosesTransactionsTrait;
	use RecordsMessagesTrait;
	use RunsRequestsTrait;

	// Answers a quote at a given moment, slowly enough for another answer to begin meanwhile.
	protected const string ANSWER_AT = <<<'PHP'
		tiparna_qrwc_get_quote( %1$d )->get_items();
		add_action( 'woocommerce_before_order_object_save', static fn () => usleep( 500000 ) );
		echo microtime( true ) < %2$F ? '' : 'late ';
		usleep( (int) max( 0, 1000000 * ( %2$F - microtime( true ) ) ) );
		$answer = %3$s( %1$d );
		echo is_wp_error( $answer ) ? $answer->get_error_code() : ( true === $answer ? 'true' : $answer->get_id() );
		PHP;

	// The shop has another currency and another tax setting by now, and the product costs 999.
	#[DataProvider( 'storages' )]
	public function test_the_order_takes_every_amount_and_all_data_of_the_accepted_quote( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote   = $this->create_offer( 1 );
		$amounts = self::get_amounts( $quote );
		$seen    = array();
		$listen  = static function ( \WC_Order $order, \Tiparna_QRWC_Quote $quote ) use ( &$seen ): void {
			$seen[] = array( $order->get_id(), $quote->get_id(), $quote->get_status() );
		};
		$yes     = static fn (): string => 'yes';
		add_action( 'quote_requests_for_woocommerce/order_from_quote/created', $listen, 10, 2 );
		add_filter( 'pre_option_woocommerce_calc_taxes', $yes );

		try {
			$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		} finally {
			remove_action( 'quote_requests_for_woocommerce/order_from_quote/created', $listen );
			remove_filter( 'pre_option_woocommerce_calc_taxes', $yes );
		}

		self::assertInstanceOf( \WC_Order::class, $order );
		wp_cache_flush();
		$order = wc_get_order( $order->get_id() );
		self::assertSame( array( 'shop_order', 'pending', 'quote', 1 ), array( $order->get_type(), $order->get_status(), $order->get_created_via(), $order->get_customer_id() ) );
		self::assertSame( $amounts, self::get_amounts( $order ) );
		self::assertSame( array( 'JPY', '333.33', '49.45', '51.25' ), array( $order->get_currency(), $order->get_total(), $order->get_total_tax(), $order->get_discount_total() ) );
		self::assertSame( array( $quote->get_address( 'billing' ), $quote->get_address( 'shipping' ), 'Please call first.' ), array( $order->get_address( 'billing' ), $order->get_address( 'shipping' ), $order->get_customer_note() ) );
		self::assertSame( array( '1 Main Street', 'grace@example.com', '2 Side Street' ), array( $order->get_billing_address_1(), $order->get_billing_email(), $order->get_shipping_address_1() ) );
		self::assertSame( array( 'yes', 'PO-77', (string) $quote->get_id() ), array( $order->get_meta( 'is_vat_exempt' ), $order->get_meta( '_wc_other/acme/reference' ), (string) $order->get_meta( '_origin_quote_id' ) ) );
		self::assertSame( array( $order->get_id() => (string) $quote->get_id() ), \array_filter( $this->origins ) );

		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( array( 'quote-accepted', $order->get_id() ), array( $quote?->get_status(), $quote?->get_accepted_order()?->get_id() ) );
		self::assertNotNull( $quote?->get_date( 'accepted' ) );
		self::assertSame( $amounts, self::get_amounts( $quote ) );
		self::assertSame( array( array( $order->get_id(), $quote->get_id(), 'quote-accepted' ) ), $seen );
		self::assertSame( array(), $this->logged );
	}

	#[DataProvider( 'storages' )]
	public function test_accepting_again_answers_with_the_same_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$first = tiparna_qrwc_accept_quote( $quote->get_id() );
		$fired = did_action( 'quote_requests_for_woocommerce/order_from_quote/created' );

		$again = tiparna_qrwc_accept_quote( $quote->get_id(), array( 'offer_hash' => 'of-the-page-before' ) );

		self::assertInstanceOf( \WC_Order::class, $first );
		self::assertInstanceOf( \WC_Order::class, $again );
		self::assertSame( $first->get_id(), $again->get_id() );
		self::assertCount( 1, self::get_orders_from( $quote ) );
		self::assertSame( $fired, did_action( 'quote_requests_for_woocommerce/order_from_quote/created' ) );
	}

	public static function rivals(): array {
		return array(
			'accept-twice-posts'         => array( false, 'tiparna_qrwc_accept_quote' ),
			'accept-twice-hpos'          => array( true, 'tiparna_qrwc_accept_quote' ),
			'accept-against-reject-post' => array( false, 'tiparna_qrwc_reject_quote' ),
			'accept-against-reject-hpos' => array( true, 'tiparna_qrwc_reject_quote' ),
			'accept-against-cancel-hpos' => array( true, 'tiparna_qrwc_cancel_quote' ),
		);
	}

	// Each request loads the quote, waits for the same moment and then takes half a second to store what it changes, so that without the lock both would find the quote waiting.
	#[DataProvider( 'rivals' )]
	public function test_of_two_answers_at_once_one_counts( bool $hpos, string $rival ): void {
		$this->use_storage( $hpos, false );
		$quote = $this->create_offer();
		$start = \microtime( true ) + 5;
		$files = array();
		foreach ( array( 'tiparna_qrwc_accept_quote', $rival ) as $function ) {
			$file    = (string) \tempnam( \sys_get_temp_dir(), 'answer' );
			$files[] = $file;
			$php     = $this->on_this_storage( \sprintf( self::ANSWER_AT, $quote->get_id(), $start, $function ) );
			\exec( self::command( $php ) . ' > ' . \escapeshellarg( $file ) . ' 2>/dev/null &' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Two requests have to answer at the same moment.
		}

		$answers = \array_map( self::wait_for( ... ), $files );

		wp_cache_flush();
		$orders = self::get_orders_from( $quote );
		foreach ( $orders as $order ) {
			$this->orders[] = $order->get_id();
		}

		$stored = tiparna_qrwc_get_quote( $quote->get_id() );
		if ( 'tiparna_qrwc_accept_quote' === $rival ) {
			self::assertCount( 1, $orders );
			self::assertSame( array( (string) $orders[0]->get_id(), (string) $orders[0]->get_id() ), $answers );
			return;
		}

		self::assertCount( 1, \array_keys( $answers, 'tiparna_qrwc_answer_refused', true ), \implode( ', ', $answers ) );
		if ( 'true' === $answers[1] ) {
			self::assertSame( array( array(), 'tiparna_qrwc_reject_quote' === $rival ? 'quote-rejected' : 'quote-cancelled' ), array( $orders, $stored?->get_status() ) );
			return;
		}

		self::assertCount( 1, $orders );
		self::assertSame( array( (string) $orders[0]->get_id(), 'quote-accepted', $orders[0]->get_id() ), array( $answers[0], $stored?->get_status(), $stored?->get_accepted_order()?->get_id() ) );
	}

	// PHP can end at any line, by a time limit or a restart, and the customer then clicks again. A site can switch off the transactions of WooCommerce's own checkout.
	#[DataProvider( 'storages' )]
	public function test_a_request_that_dies_between_the_order_and_the_quote_leaves_no_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote   = $this->create_offer();
		$request = self::request( $this->on_this_storage( \sprintf( 'Automattic\Jetpack\Constants::set_constant( "WC_USE_TRANSACTIONS", false ); add_action( "quote_requests_for_woocommerce/order_from_quote/before_save", static function (): void { add_action( "woocommerce_after_order_object_save", static function ( $order ): void { echo $order->get_id(); exit( 3 ); } ); } ); tiparna_qrwc_accept_quote( %d );', $quote->get_id() ) ) );

		self::assertSame( 3, $request['status'], $request['output'] );
		self::assertGreaterThan( $quote->get_id(), (int) $request['last'] );
		wp_cache_flush();
		self::assertSame( array(), self::get_orders_from( $quote ) );
		self::assertFalse( wc_get_order( (int) $request['last'] ) );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );

		delete_option( self::get_lock_name( $quote ) ); // The dead request's lock ends by itself after a minute.
		self::assertInstanceOf( \WC_Order::class, tiparna_qrwc_accept_quote( $quote->get_id() ) );
		self::assertCount( 1, self::get_orders_from( $quote ) );
	}

	public static function failures(): array {
		$rows = array();
		foreach ( self::storages() as $storage => $arguments ) {
			$rows[ "order-$storage" ] = array( ...$arguments, false );
			$rows[ "quote-$storage" ] = array( ...$arguments, true );
		}

		return $rows;
	}

	// WooCommerce catches what another plugin throws while it saves, and carries on.
	#[DataProvider( 'failures' )]
	public function test_an_answer_that_is_not_stored_whole_is_not_stored_at_all( bool $hpos, bool $sync, bool $is_quote ): void {
		$this->use_storage( $hpos, $sync );
		$quote  = $this->create_offer();
		$before = $this->orders;
		$fired  = did_action( 'quote_requests_for_woocommerce/quote/status_changed' );
		$fail   = static fn ( \WC_Data $data ) => $is_quote === $data instanceof \Tiparna_QRWC_Quote ? throw new \RuntimeException( 'No.' ) : null;

		$result = self::interrupt( 'woocommerce_before_order_object_save', $fail, static fn (): \WC_Order|\WP_Error => tiparna_qrwc_accept_quote( $quote->get_id() ) );

		self::assertSame( 'tiparna_qrwc_answer_not_stored', $this->get_error_code( $result ) );
		self::assertSame( array( 'error' ), \array_values( \array_unique( $this->logged ) ) );
		self::assertSame( $fired, did_action( 'quote_requests_for_woocommerce/quote/status_changed' ) );
		self::assertSame( array( 'quote-waiting', null ), array( tiparna_qrwc_get_quote( $quote->get_id() )?->get_status(), tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order() ) );
		self::assertSame( array(), \array_filter( \array_diff( $this->orders, $before ), 'wc_get_order' ) );

		self::assertInstanceOf( \WC_Order::class, tiparna_qrwc_accept_quote( $quote->get_id() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_an_order_saved_at_the_same_moment_does_not_undo_an_answer( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();

		$order = self::interrupt( 'quote_requests_for_woocommerce/order_from_quote/before_save', self::save_another_order_meanwhile( ... ), static fn (): \WC_Order|\WP_Error => tiparna_qrwc_accept_quote( $quote->get_id() ) );

		self::assertInstanceOf( \WC_Order::class, $order );
		wp_cache_flush();
		self::assertSame( self::get_amounts( $quote ), self::get_amounts( wc_get_order( $order->get_id() ) ) );
		self::assertSame( $order->get_id(), tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order()?->get_id() );
	}

	// The quote would otherwise stand as accepted and name an order that does not exist.
	#[DataProvider( 'storages' )]
	public function test_an_answer_the_database_takes_back_is_not_stored_at_all( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote  = $this->create_offer();
		$before = $this->orders;
		$notes  = \count( wc_get_order_notes( array( 'order_id' => $quote->get_id() ) ) );

		$result = self::interrupt( 'woocommerce_new_order_item', self::end_a_deadlock(), static fn (): \WC_Order|\WP_Error => tiparna_qrwc_accept_quote( $quote->get_id() ) );

		self::assertSame( 'tiparna_qrwc_answer_not_stored', $this->get_error_code( $result ) );
		self::assertSame( array( 'error' ), \array_values( $this->logged ) );
		self::assertSame( array( 'quote-waiting', null ), array( tiparna_qrwc_get_quote( $quote->get_id() )?->get_status(), tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order() ) );
		self::assertCount( $notes, wc_get_order_notes( array( 'order_id' => $quote->get_id() ) ) );
		self::assertSame( 0, self::count_items( ...\array_diff( $this->orders, $before ) ) );

		self::assertInstanceOf( \WC_Order::class, tiparna_qrwc_accept_quote( $quote->get_id() ) );
		self::assertSame( '1', $GLOBALS['wpdb']->get_var( 'SELECT @@autocommit' ) );
	}

	// No job has marked the quote as expired.
	#[DataProvider( 'storages' )]
	public function test_a_quote_whose_end_date_has_passed_is_not_accepted( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$quote->set_date_expiring( new \DateTimeImmutable( '-1 second' ) );
		$quote->save();

		self::assertSame( 'tiparna_qrwc_answer_refused', $this->get_error_code( tiparna_qrwc_accept_quote( $quote->get_id() ) ) );
		self::assertSame( array(), self::get_orders_from( $quote ) );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}

	public static function answers(): array {
		return array(
			'accept' => array( 'tiparna_qrwc_accept_quote' ),
			'reject' => array( 'tiparna_qrwc_reject_quote' ),
			'cancel' => array( 'tiparna_qrwc_cancel_quote' ),
		);
	}

	#[DataProvider( 'answers' )]
	public function test_an_answer_to_another_offer_than_the_quote_holds_now_is_refused( string $answer ): void {
		$quote = $this->create_offer();
		$shown = $quote->get_offer_hash();
		$quote->set_conditions( 'All in advance.' );
		$quote->save();

		self::assertSame( 'tiparna_qrwc_quote_changed', $this->get_error_code( $answer( $quote->get_id(), array( 'offer_hash' => $shown ) ) ) );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( array(), self::get_orders_from( $quote ) );

		$taken = $answer( $quote->get_id(), array( 'offer_hash' => tiparna_qrwc_get_quote( $quote->get_id() )?->get_offer_hash() ) );
		self::assertNull( $this->get_error_code( $taken ) );
	}

	// This request holds the quote as it was before another one changed it.
	#[DataProvider( 'storages' )]
	public function test_an_answer_goes_by_the_quote_as_it_is_stored_now( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$shown = tiparna_qrwc_get_quote( $quote->get_id() )?->get_offer_hash();
		$other = self::request( $this->on_this_storage( \sprintf( '$quote = tiparna_qrwc_get_quote( %d ); $quote->set_conditions( "All in advance." ); $quote->save(); echo $quote->get_conditions();', $quote->get_id() ) ) );
		self::assertSame( 'All in advance.', $other['last'], $other['output'] );

		self::assertSame( 'tiparna_qrwc_quote_changed', $this->get_error_code( tiparna_qrwc_accept_quote( $quote->get_id(), array( 'offer_hash' => $shown ) ) ) );

		$quote = $this->create_offer(); // This request keeps the lock on the first one.
		tiparna_qrwc_get_quote( $quote->get_id() );
		$other = self::request( $this->on_this_storage( \sprintf( 'echo wp_json_encode( tiparna_qrwc_reject_quote( %d ) );', $quote->get_id() ) ) );
		self::assertSame( 'true', $other['last'], $other['output'] );
		self::assertSame( 'tiparna_qrwc_answer_refused', $this->get_error_code( tiparna_qrwc_accept_quote( $quote->get_id() ) ) );
		self::assertSame( array(), self::get_orders_from( $quote ) );
	}

	// WooCommerce can keep orders in its cache from one request to the next.
	public function test_an_answer_goes_by_the_quote_as_it_is_stored_now_where_woocommerce_caches_orders(): void {
		$this->use_storage( true, false );
		$yes = static fn (): string => 'yes';
		add_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $yes );

		try {
			$quote = $this->create_offer();
			$shown = tiparna_qrwc_get_quote( $quote->get_id() )?->get_offer_hash();
			self::assertSame( 'tiparna_qrwc_quote_changed', $this->get_error_code( tiparna_qrwc_accept_quote( $quote->get_id(), array( 'offer_hash' => 'another' ) ) ) );
			$other = self::request( $this->on_this_storage( \sprintf( '$quote = tiparna_qrwc_get_quote( %d ); $quote->set_conditions( "All in advance." ); $quote->save(); echo $quote->get_conditions();', $quote->get_id() ) ) );
			self::assertSame( 'All in advance.', $other['last'], $other['output'] );

			self::assertSame( 'tiparna_qrwc_quote_changed', $this->get_error_code( tiparna_qrwc_accept_quote( $quote->get_id(), array( 'offer_hash' => $shown ) ) ) );
		} finally {
			remove_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $yes );
		}
	}

	public function test_an_answer_waits_for_another_one_to_the_same_quote_alone(): void {
		$quote = $this->create_offer();
		$other = $this->create_offer();
		add_option( self::get_lock_name( $quote ), \number_format( \microtime( true ) + 60, 6, '.', '' ), '', false ); // As another request holds it.

		$started = \microtime( true );
		try {
			self::assertTrue( tiparna_qrwc_reject_quote( $other->get_id() ) );
			self::assertLessThan( 9, \microtime( true ) - $started );
			$started = \microtime( true );
			self::assertSame( 'tiparna_qrwc_answering_busy', $this->get_error_code( tiparna_qrwc_reject_quote( $quote->get_id() ) ) );
			self::assertGreaterThanOrEqual( 10, \microtime( true ) - $started );
		} finally {
			delete_option( self::get_lock_name( $quote ) );
		}

		self::assertTrue( tiparna_qrwc_reject_quote( $quote->get_id() ) );
	}

	// The status can be changed without the quote's rules, and the named order still decides.
	#[DataProvider( 'storages' )]
	public function test_a_quote_whose_order_is_gone_gets_no_second_one( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		$order->delete( true );

		foreach ( array( 'quote-accepted', 'quote-waiting' ) as $status ) {
			$quote = tiparna_qrwc_get_quote( $quote->get_id() ) ?? $quote;
			$quote->set_props( array( 'status' => $status ) );
			$quote->save();
			self::assertSame( 'tiparna_qrwc_missing_order', $this->get_error_code( tiparna_qrwc_accept_quote( $quote->get_id() ) ) );
			self::assertSame( 'tiparna_qrwc_answer_refused', $this->get_error_code( tiparna_qrwc_reject_quote( $quote->get_id() ) ) );
		}

		self::assertSame( array(), self::get_orders_from( $quote ) );
		self::assertNull( tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order() );
	}

	public function test_the_order_of_a_quote_with_nothing_to_pay_counts_as_paid(): void {
		$quote = $this->create_quote( 'quote-waiting' );
		$quote->remove_order_items();
		$quote->calculate_totals();

		$order = tiparna_qrwc_accept_quote( $quote->get_id() );

		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( array( '0.00', false ), array( $order->get_total(), $order->needs_payment() ) );
		self::assertNotNull( wc_get_order( $order->get_id() )->get_date_paid() );
	}

	// A shop that sends invoices can tell WooCommerce that no order is to be paid on its pages.
	public function test_an_order_with_an_amount_never_counts_as_paid_by_itself(): void {
		add_filter( 'woocommerce_order_needs_payment', '__return_false' );

		try {
			$order = tiparna_qrwc_accept_quote( $this->create_offer()->get_id() );
		} finally {
			remove_filter( 'woocommerce_order_needs_payment', '__return_false' );
		}

		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( array( 'pending', null ), array( $order->get_status(), $order->get_date_paid() ) );
		self::assertSame( 5, wc_get_product( $this->products[0] )->get_stock_quantity() );
	}

	// The quote's own line says that its stock is taken, as v1 could store it, which would keep the order from taking any.
	#[DataProvider( 'storages' )]
	public function test_the_stock_goes_down_once_when_the_order_is_paid_and_back_up_when_it_is_cancelled( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		foreach ( $quote->get_items() as $item ) {
			$item->update_meta_data( '_reduced_stock', '3' );
			$item->save();
		}
		$product = $this->products[0];

		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( 5, wc_get_product( $product )->get_stock_quantity() );
		$marks = static fn ( ?\WC_Order $order ): array => \array_map( static fn ( \WC_Order_Item $item ): mixed => $item->get_meta( '_reduced_stock' ), \array_values( $order?->get_items() ?? array() ) );
		wp_cache_flush();
		self::assertSame( array( array( '3' ), array( '' ) ), array( $marks( tiparna_qrwc_get_quote( $quote->get_id() ) ), $marks( wc_get_order( $order->get_id() ) ) ) );

		$order->payment_complete();
		tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertSame( 2, wc_get_product( $product )->get_stock_quantity() );

		wc_get_order( $order->get_id() )->update_status( 'cancelled' );
		self::assertSame( 5, wc_get_product( $product )->get_stock_quantity() );
		self::assertSame( 'quote-accepted', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}

	public function test_a_refund_of_the_order_leaves_the_quote_accepted(): void {
		$quote = $this->create_offer();
		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		$order->payment_complete();
		$lines = array();
		foreach ( $order->get_items() as $id => $item ) {
			$lines[ $id ] = array(
				'qty'          => 3,
				'refund_total' => 250.25,
				'refund_tax'   => array( 7 => 47.55 ),
			);
		}

		$refund = wc_create_refund(
			array(
				'order_id'      => $order->get_id(),
				'amount'        => '333.33',
				'line_items'    => $lines,
				'restock_items' => true,
			)
		);

		self::assertInstanceOf( \WC_Order_Refund::class, $refund );
		self::assertSame( array( 'refunded', '47.55' ), array( wc_get_order( $order->get_id() )->get_status(), wc_format_decimal( wc_get_order( $order->get_id() )->get_total_tax_refunded(), 2 ) ) );
		self::assertSame( 5, wc_get_product( $this->products[0] )->get_stock_quantity() );
		self::assertSame( 'quote-accepted', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		$again = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertSame( $order->get_id(), $again instanceof \WC_Order ? $again->get_id() : null );
	}

	// WooCommerce counts a coupon's use when its order is paid, as for an order from the checkout.
	public function test_the_paid_order_uses_the_quotes_coupon_once(): void {
		$coupon = new \WC_Coupon();
		$coupon->set_code( 'spring' );
		$coupon->save();
		$quote = $this->create_offer();

		try {
			$order = tiparna_qrwc_accept_quote( $quote->get_id() );
			self::assertInstanceOf( \WC_Order::class, $order );
			self::assertSame( 0, new \WC_Coupon( 'spring' )->get_usage_count() );

			$order->payment_complete();
			tiparna_qrwc_accept_quote( $quote->get_id() );
			self::assertSame( 1, new \WC_Coupon( 'spring' )->get_usage_count() );
		} finally {
			$coupon->delete( true );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_the_order_takes_the_address_fields_of_other_plugins_which_can_add_more( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$quote->update_meta_data( '_billing_vat_number', 'DE123456789' );
		$quote->update_meta_data( '_shipping_floor', '3' );
		$quote->update_meta_data( '_acme_margin', '12' );
		$quote->save();
		$add = static fn ( \WC_Data $order ) => $order instanceof \Tiparna_QRWC_Quote ? null : $order->update_meta_data( '_billing_score', 'A' );

		$order = self::interrupt( 'woocommerce_before_order_object_save', $add, static fn (): \WC_Order|\WP_Error => tiparna_qrwc_accept_quote( $quote->get_id() ) );

		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( array( 'DE123456789', '3', 'A', '' ), array( $order->get_meta( '_billing_vat_number' ), $order->get_meta( '_shipping_floor' ), $order->get_meta( '_billing_score' ), $order->get_meta( '_acme_margin' ) ) );
	}

	public function test_other_code_adds_to_the_order_before_it_is_stored(): void {
		$quote = $this->create_offer();
		$add   = static function ( \WC_Order $order, \Tiparna_QRWC_Quote $source ): void {
			$order->update_meta_data( '_acme_source', $source->get_id() );
			$order->set_payment_method_title( 'Invoice' );
		};
		add_action( 'quote_requests_for_woocommerce/order_from_quote/before_save', $add, 10, 2 );

		try {
			$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		} finally {
			remove_action( 'quote_requests_for_woocommerce/order_from_quote/before_save', $add );
		}

		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( array( (string) $quote->get_id(), 'Invoice' ), array( (string) wc_get_order( $order->get_id() )->get_meta( '_acme_source' ), wc_get_order( $order->get_id() )->get_payment_method_title() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_rejected_quote_carries_the_reason_in_its_note( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote  = $this->create_offer();
		$seen   = array();
		$listen = static function ( \Tiparna_QRWC_Quote $quote, string $reason ) use ( &$seen ): void {
			$seen[] = array( $quote->get_id(), $quote->get_status(), $reason );
		};
		add_action( 'quote_requests_for_woocommerce/quote/rejected', $listen, 10, 2 );

		try {
			$result = tiparna_qrwc_reject_quote( $quote->get_id(), array( 'reason' => 'Too expensive.' ) );
			$again  = tiparna_qrwc_reject_quote( $quote->get_id(), array( 'reason' => 'Too expensive.' ) );
		} finally {
			remove_action( 'quote_requests_for_woocommerce/quote/rejected', $listen );
		}

		self::assertSame( array( true, true ), array( $result, $again ) );
		self::assertSame( 'quote-rejected', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertNotNull( tiparna_qrwc_get_quote( $quote->get_id() )?->get_date( 'rejected' ) );
		self::assertCount( 1, \array_filter( \array_column( wc_get_order_notes( array( 'order_id' => $quote->get_id() ) ), 'content' ), static fn ( string $note ): bool => \str_contains( $note, 'Too expensive.' ) ) );
		self::assertSame( array( array( $quote->get_id(), 'quote-rejected', 'Too expensive.' ) ), $seen );
	}

	public function test_a_request_can_only_be_cancelled_and_an_accepted_quote_takes_no_other_answer(): void {
		$request  = $this->create_quote( 'quote-request' );
		$accepted = $this->create_offer();
		self::assertInstanceOf( \WC_Order::class, tiparna_qrwc_accept_quote( $accepted->get_id() ) );

		self::assertSame( 'tiparna_qrwc_answer_refused', $this->get_error_code( tiparna_qrwc_accept_quote( $request->get_id() ) ) );
		self::assertSame( 'tiparna_qrwc_answer_refused', $this->get_error_code( tiparna_qrwc_reject_quote( $request->get_id() ) ) );
		self::assertSame( 'tiparna_qrwc_answer_refused', $this->get_error_code( tiparna_qrwc_reject_quote( $accepted->get_id() ) ) );
		self::assertSame( 'tiparna_qrwc_answer_refused', $this->get_error_code( tiparna_qrwc_cancel_quote( $accepted->get_id() ) ) );
		self::assertTrue( tiparna_qrwc_cancel_quote( $request->get_id() ) );
		self::assertSame( 'quote-cancelled', tiparna_qrwc_get_quote( $request->get_id() )?->get_status() );
	}

	#[DataProvider( 'answers' )]
	public function test_only_a_quote_takes_an_answer( string $answer ): void {
		$order = $this->create_order();

		self::assertSame( 'tiparna_qrwc_missing_quote', $this->get_error_code( $answer( $order->get_id() ) ) );
		self::assertSame( 'tiparna_qrwc_missing_quote', $this->get_error_code( $answer( \PHP_INT_MAX ) ) );
		self::assertSame( 'pending', wc_get_order( $order->get_id() )->get_status() );
	}

	public function test_with_woocommerce_inactive_no_answer_is_taken(): void {
		$request = self::request( 'echo wp_json_encode( array( tiparna_qrwc_accept_quote( 1 )->get_error_code(), tiparna_qrwc_reject_quote( 1 )->get_error_code(), tiparna_qrwc_cancel_quote( 1 )->get_error_code() ) );', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( '["tiparna_qrwc_not_booted","tiparna_qrwc_not_booted","tiparna_qrwc_not_booted"]', $request['last'], $request['output'] );
	}

	protected function on_this_storage( string $php ): string {
		foreach ( $this->storage_filters as $hook => $filter ) {
			$php = \sprintf( 'add_filter( "%s", static fn (): string => "%s" ); ', $hook, $filter() ) . $php;
		}

		return $php;
	}

	protected static function wait_for( string $file ): string {
		$tries = 0;
		do {
			\usleep( 100000 );
			$answer = \trim( (string) \file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads another request's output from a local file.
		} while ( '' === $answer && $tries++ < 300 );
		\unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The row's own temporary file.

		return $answer;
	}

	protected static function get_lock_name( \Tiparna_QRWC_Quote $quote ): string {
		return "wc_store_api_order_lock_{$quote->get_id()}";
	}
}
