<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;

#[CoversClass( \Tiparna_QRWC_Quote::class )]
final class QuoteTest extends TestCase {
	use CreatesQuotesTrait;

	protected const array DATES = array( 'accepted', 'rejected', 'expired', 'cancelled' );

	#[DataProvider( 'storages' )]
	public function test_a_quote_saved_without_a_status_reads_back_as_a_new_request( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = new \Tiparna_QRWC_Quote();
		$quote->set_status( 'pending' ); // An order's status, which no quote takes.
		$quote->set_billing_email( 'grace@example.com' );
		$id             = $quote->save();
		$this->orders[] = $id;

		$quote = tiparna_qrwc_get_quote( $id );

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		self::assertSame( array( 'tiparna_shop_quote', 'quote-request', 'grace@example.com' ), array( $quote->get_type(), $quote->get_status( 'edit' ), $quote->get_billing_email() ) );
		self::assertFalse( $quote->needs_payment() );
	}

	// Saving another order through the model would store it as a quote.
	#[DataProvider( 'storages' )]
	public function test_no_quote_is_made_of_an_order_of_another_type( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$id = $this->create_order()->get_id();

		$this->expectExceptionObject( new \InvalidArgumentException( 'The order is not a quote.' ) );
		new \Tiparna_QRWC_Quote( $id );
	}

	public static function changes(): array {
		return array(
			'request-to-waiting'    => array( 'quote-request', 'quote-waiting', true ),
			'waiting-to-request'    => array( 'quote-waiting', 'quote-request', true ),
			'waiting-to-rejected'   => array( 'quote-waiting', 'quote-rejected', true ),
			'waiting-to-expired'    => array( 'quote-waiting', 'quote-expired', true ),
			'waiting-to-accepted'   => array( 'quote-waiting', 'quote-accepted', true ),
			'request-to-accepted'   => array( 'quote-request', 'quote-accepted', false ),
			'request-to-rejected'   => array( 'quote-request', 'quote-rejected', false ),
			'request-to-expired'    => array( 'quote-request', 'quote-expired', false ),
			'expired-to-accepted'   => array( 'quote-expired', 'quote-accepted', false ),
			'expired-to-waiting'    => array( 'quote-expired', 'quote-waiting', true ),
			'request-to-cancelled'  => array( 'quote-request', 'quote-cancelled', true ),
			'accepted-to-waiting'   => array( 'quote-accepted', 'quote-waiting', false ),
			'accepted-to-cancelled' => array( 'quote-accepted', 'quote-cancelled', false ),
			'waiting-to-processing' => array( 'quote-waiting', 'processing', false ),
			'accepted-to-draft'     => array( 'quote-accepted', 'auto-draft', false ),
			'draft-to-request'      => array( 'auto-draft', 'quote-request', true ),
		);
	}

	#[DataProvider( 'changes' )]
	public function test_a_quote_takes_or_quietly_refuses_a_status_with_its_date( string $from, string $to, bool $expected ): void {
		$quote  = $this->create_quote( $from );
		$before = $this->dates( $quote );
		$quote->update_meta_data( '_accepted_order_id', '1' );

		self::assertSame( $expected, $quote->can_change_status_to( $to ) );
		self::assertSame( $expected, $quote->update_status( "wc-$to" ) );

		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( $expected ? $to : $from, $quote?->get_status() );
		self::assertSame( $expected ? $this->only( $to ) : $before, $this->dates( $quote ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_keeps_its_date_while_it_is_read_and_saved_with_the_status_it_has( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		foreach ( self::DATES as $type ) {
			$quote = $this->create_quote( "quote-$type" );
			$quote->update_meta_data( "_date_$type", '2026-01-02 03:04:05' );
			$quote->save();

			$quote = tiparna_qrwc_get_quote( $quote->get_id() );
			self::assertSame(
				array(
					'from' => "quote-$type",
					'to'   => "quote-$type",
				),
				$quote?->set_status( "wc-quote-$type" )
			);
			$quote->save();

			self::assertSame( '2026-01-02 03:04:05', tiparna_qrwc_get_quote( $quote->get_id() )?->get_meta( "_date_$type" ) );
		}
	}

	public static function copies(): array {
		return array(
			'new-copy-of-an-accepted-quote' => array( false, 'accepted' ),
			'old-copy-of-an-accepted-quote' => array( true, 'accepted' ),
			'old-copy-of-a-rejected-quote'  => array( true, 'rejected' ),
		);
	}

	// A shop turns the sync on before it goes back to storing orders as posts, and WooCommerce then copies each order the posts lack or hold in an older state.
	#[DataProvider( 'copies' )]
	public function test_woocommerce_copies_a_quote_to_the_posts_with_the_status_and_date_it_has( bool $has_old_copy, string $type ): void {
		$this->use_storage( true, $has_old_copy );
		$quote = $this->create_quote();
		$this->use_storage( true, false );
		$quote->update_status( 'quote-waiting' );
		$quote->update_meta_data( '_accepted_order_id', '1' );
		self::assertTrue( $quote->update_status( "quote-$type" ) );
		$quote->update_meta_data( "_date_$type", '2026-01-02 03:04:05' );
		$quote->save();

		$copy = $this->copy_to_posts( $quote );

		self::assertSame( "quote-$type", $copy?->get_status() );
		self::assertSame( '2026-01-02 03:04:05', $copy->get_meta( "_date_$type" ) );
	}

	public function test_woocommerce_copies_a_quote_that_left_the_trash_over_one_in_the_trash(): void {
		$this->use_storage( true, true );
		$quote = $this->create_quote( 'quote-waiting' );
		$id    = $quote->get_id();
		$quote->delete();
		$this->use_storage( true, false );
		self::assertTrue( tiparna_qrwc_get_quote( $id )?->untrash() );

		self::assertSame( 'quote-waiting', $this->copy_to_posts( tiparna_qrwc_get_quote( $id ) )?->get_status() );
	}

	public function test_a_quote_has_nothing_to_refund(): void {
		$refund = wc_create_refund(
			array(
				'order_id' => $this->create_quote( 'quote-accepted' )->get_id(),
				'amount'   => 5,
			)
		);

		self::assertInstanceOf( \WP_Error::class, $refund );
	}

	public function test_a_quote_is_accepted_only_once_it_names_its_order_and_before_its_end_date(): void {
		$quote = $this->create_quote( 'quote-waiting' );
		self::assertFalse( $quote->update_status( 'quote-accepted' ) );

		$quote->update_meta_data( '_accepted_order_id', '1' );
		$quote->set_date_expiring( new \DateTimeImmutable( '-1 second' ) );
		self::assertTrue( $quote->has_ended() );
		self::assertFalse( $quote->update_status( 'quote-accepted' ) );

		$quote->set_date_expiring( new \DateTimeImmutable( '+1 hour' ) );
		self::assertFalse( $quote->has_ended() );
		self::assertTrue( $quote->update_status( 'quote-accepted' ) );
	}

	public function test_the_end_date_is_stored_in_utc_and_reads_in_the_sites_time_zone(): void {
		$timezone = static fn (): string => 'Europe/Berlin';
		add_filter( 'pre_option_timezone_string', $timezone );

		try {
			$quote = $this->create_quote();
			$quote->set_date_expiring( new \DateTimeImmutable( '2031-01-15 23:30:00', new \DateTimeZone( 'America/New_York' ) ) );
			self::assertSame( '2031-01-16 04:30:00', $quote->get_meta( '_date_expiring' ) );
			self::assertSame( '2031-01-16T05:30:00+01:00', $quote->get_date( 'expiring' )?->format( 'c' ) );

			$quote->update_meta_data( '_date_expiring', 'soon' );
			self::assertNull( $quote->get_date( 'expiring' ) );

			$quote->set_date_expiring( null );
			self::assertFalse( $quote->meta_exists( '_date_expiring' ) );
			self::assertFalse( $quote->has_ended() );
		} finally {
			remove_filter( 'pre_option_timezone_string', $timezone );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_each_stored_change_of_status_is_announced_once_and_noted_by_its_labels( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$changes  = array();
		$listener = static function ( \Tiparna_QRWC_Quote $quote, string $status, string $previous ) use ( &$changes ): void {
			$changes[] = array( $status, $previous, tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		};
		add_action( 'quote_requests_for_woocommerce/quote/status_changed', $listener, 10, 3 );

		try {
			$quote = $this->create_quote();
			$id    = $quote->get_id();
			$quote->set_status( 'quote-cancelled' );
			$quote->set_status( 'quote-waiting', 'Sent by email.' );
			$quote->save();
			$quote->save();
			self::assertFalse( $quote->update_status( 'quote-accepted' ) );
			$quote->delete();
			self::assertTrue( tiparna_qrwc_get_quote( $id )?->untrash() );
		} finally {
			remove_action( 'quote_requests_for_woocommerce/quote/status_changed', $listener );
		}

		self::assertSame( array( array( 'quote-request', '', 'quote-request' ), array( 'quote-waiting', 'quote-request', 'quote-waiting' ) ), $changes );
		self::assertSame( array( 'Sent by email. Quote status changed from New request to Waiting on customer.' ), \array_column( wc_get_order_notes( array( 'order_id' => $id ) ), 'content' ) );
	}

	public function test_a_change_that_could_not_be_stored_is_not_announced(): void {
		$quote = $this->create_quote();
		$fail  = static fn () => throw new \RuntimeException( 'The disk is full.' );
		$fired = did_action( 'quote_requests_for_woocommerce/quote/status_changed' );
		add_action( 'woocommerce_before_order_object_save', $fail );

		try {
			$quote->update_status( 'quote-waiting' );
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}

		self::assertSame( 'quote-request', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( $fired, did_action( 'quote_requests_for_woocommerce/quote/status_changed' ) );
	}

	public function test_a_filter_opens_and_closes_a_change(): void {
		$quote  = $this->create_quote();
		$invert = static fn ( bool $can_change, string $status, \Tiparna_QRWC_Quote $changed ): bool => $quote->get_id() === $changed->get_id() && 'quote-expired' === $status;
		add_filter( 'quote_requests_for_woocommerce/quote/can_change_status', $invert, 10, 3 );

		try {
			self::assertFalse( $quote->update_status( 'quote-waiting' ) );
			self::assertTrue( $quote->update_status( 'quote-expired' ) );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote/can_change_status', $invert );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_comes_back_from_the_trash_with_its_status_and_date( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		foreach ( array( 'quote-waiting', 'quote-accepted' ) as $status ) {
			$quote = $this->create_quote( $status );
			$id    = $quote->get_id();
			$quote->update_meta_data( '_date_accepted', '2026-01-02 03:04:05' );
			$quote->save();
			self::assertTrue( $quote->can_change_status_to( 'trash' ) );
			$quote->delete();
			$quote = tiparna_qrwc_get_quote( $id );
			self::assertSame( 'trash', $quote?->get_status() );
			self::assertFalse( $quote->update_status( 'quote-request' ) );

			self::assertTrue( $quote->untrash() );

			$quote = tiparna_qrwc_get_quote( $id );
			self::assertSame( $status, $quote?->get_status() );
			self::assertSame( '2026-01-02 03:04:05', $quote->get_meta( '_date_accepted' ) );
		}

		self::assertArrayNotHasKey( 'wc-quote-waiting', wc_get_order_statuses() );
	}

	public function test_only_a_request_or_a_rejected_quote_is_edited(): void {
		$editable = \array_filter( array( 'quote-request', 'quote-waiting', 'quote-accepted', 'quote-rejected', 'quote-expired', 'quote-cancelled', 'auto-draft' ), fn ( string $status ): bool => $this->create_quote( $status )->is_editable() );

		self::assertSame( array( 'quote-request', 'quote-rejected', 'auto-draft' ), \array_values( $editable ) );
	}

	protected function copy_to_posts( ?\Tiparna_QRWC_Quote $quote ): ?\Tiparna_QRWC_Quote {
		$this->use_storage( true, true );
		wc_get_container()->get( DataSynchronizer::class )->process_batch( array( $quote?->get_id() ) );
		$this->use_storage( false, false );
		wp_cache_flush();

		return tiparna_qrwc_get_quote( $quote?->get_id() );
	}

	protected function dates( ?\Tiparna_QRWC_Quote $quote ): array {
		return \array_map( static fn ( string $type ): bool => ! \is_null( $quote?->get_date( $type ) ), \array_combine( self::DATES, self::DATES ) );
	}

	protected function only( string $status ): array {
		return \array_map( static fn ( string $type ): bool => "quote-$type" === $status, \array_combine( self::DATES, self::DATES ) );
	}
}
