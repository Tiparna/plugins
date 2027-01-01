<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Quotes;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Quotes\Answering;
use Tiparna\QuoteRequests\Quotes\EndDates;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( EndDates::class )]
#[CoversClass( Answering::class )]
final class EndDatesTest extends TestCase {
	use CreatesOffersTrait;
	use InterruptsHooksTrait;
	use RecordsEmailsTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const string JOB = 'quote_requests_for_woocommerce/quotes/check_end_dates';

	protected const array OPTIONS = array( 'woocommerce_tiparna_qrwc_customer_quote_reminder_settings' );

	protected const array REMINDER = array( 'tiparna_qrwc_customer_quote_reminder', 'grace@example.com' );

	#[DataProvider( 'storages' )]
	public function test_a_customer_is_reminded_once_of_each_end_date( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$this->set_end( $quote, '+4 days' );
		self::assertSame( array(), $this->run_job( 2 ) );

		$this->set_end( $quote, '+2 days' );
		self::assertSame( array( self::REMINDER ), $this->run_job( 2 ) );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );

		$this->set_end( $quote, '+1 day' );
		self::assertSame( array( self::REMINDER ), $this->run_job( 2 ) );
	}

	public static function reminder_days(): array {
		return array(
			'chosen-by-the-shop' => array( '10', '+9 days', array( self::REMINDER ) ),
			'left-empty'         => array( '', '+60 hours', array( self::REMINDER ) ),
			'left-empty-early'   => array( '', '+4 days', array() ),
			'none'               => array( '0', '+20 hours', array( self::REMINDER ) ),
			'over-a-year'        => array( '9999', '+367 days', array() ),
		);
	}

	#[DataProvider( 'reminder_days' )]
	public function test_the_shop_chooses_how_many_days_before_the_end_the_reminder_goes_out( string $days, string $end, array $expected ): void {
		update_option( self::OPTIONS[0], array( 'days_before' => $days ) );
		$quote = $this->create_offer();
		$this->set_end( $quote, $end );

		self::assertSame( $expected, $this->run_job( 1 ) );
	}

	public function test_no_reminder_goes_out_before_its_mark_is_stored(): void {
		$quote = $this->create_offer();
		$this->set_end( $quote, '+2 days' );

		self::assertSame( array(), self::interrupt( 'woocommerce_before_order_object_save', static fn () => throw new \RuntimeException( 'No.' ), fn (): array => $this->run_job( 1 ) ) );
		self::assertSame( array( self::REMINDER ), $this->run_job( 2 ) );
	}

	// The shop has its orders copied from one storage to the other before it switches.
	public function test_no_second_reminder_follows_once_the_shop_switches_its_order_storage(): void {
		$this->use_storage( false, true );
		$quote = $this->create_offer();
		$this->set_end( $quote, '+2 days' );
		self::assertSame( array( self::REMINDER ), $this->run_job( 1 ) );

		$this->use_storage( true, true );
		self::assertSame( array(), $this->run_job( 1 ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_expires_once_its_end_date_has_passed( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$this->set_end( $quote, '-1 second' );

		self::assertSame( array( array( 'tiparna_qrwc_customer_quote_expired', 'grace@example.com' ) ), $this->run_job( 2 ) );
		$stored = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( 'quote-expired', $stored?->get_status() );
		self::assertNotNull( $stored->get_date( 'expired' ) );
	}

	public static function quotes_left_alone(): array {
		return array(
			'without-an-end-date'      => array( 'quote-waiting', null, null ),
			'declined'                 => array( 'quote-rejected', '-1 second', null ),
			'refused-by-the-shop'      => array( 'quote-waiting', '-1 second', static fn ( int $id ) => add_filter( 'quote_requests_for_woocommerce/quote/can_change_status', '__return_false' ) ),
			'being-answered'           => array( 'quote-waiting', '-1 second', static fn ( int $id ) => add_option( "wc_store_api_order_lock_$id", \number_format( \microtime( true ) + 60, 6, '.', '' ), '', false ) ),
			'reminder-switched-off'    => array( 'quote-waiting', '+1 day', static fn ( int $id ) => add_filter( 'woocommerce_email_enabled_tiparna_qrwc_customer_quote_reminder', '__return_false' ) ),
			'extended-in-the-meantime' => array( 'quote-waiting', '+1 day', static fn ( int $id ) => self::change_during_the_run( static fn () => self::extend( $id ) ) ),
			'answered-in-the-meantime' => array( 'quote-waiting', '-1 second', static fn ( int $id ) => self::change_during_the_run( static fn () => tiparna_qrwc_reject_quote( $id ) ) ),
		);
	}

	#[DataProvider( 'quotes_left_alone' )]
	public function test_the_job_leaves_a_quote_alone( string $status, ?string $end, ?\Closure $prepare ): void {
		$quote = $this->create_offer( 0, $status );
		$this->set_end( $quote, $end );
		$id = $quote->get_id();

		try {
			\is_null( $prepare ) || $prepare( $id );
			$emails = \array_column( $this->run_job( 2 ), 0 );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote/can_change_status', '__return_false' );
			remove_filter( 'woocommerce_email_enabled_tiparna_qrwc_customer_quote_reminder', '__return_false' );
			remove_filter( 'woocommerce_order_query', $GLOBALS['tiparna_qrwc_change'] ?? '' );
			delete_option( "wc_store_api_order_lock_$id" );
			unset( $GLOBALS['tiparna_qrwc_change'] );
		}

		$stored = tiparna_qrwc_get_quote( $id );
		self::assertSame( array(), \array_diff( $emails, array( 'tiparna_qrwc_declined_quote' ) ) );
		self::assertNotSame( 'quote-expired', $stored?->get_status() );
		self::assertSame( '', $stored?->get_meta( '_tiparna_qrwc_reminder_sent' ) );
	}

	// The email with the offer already names the date.
	public function test_no_reminder_follows_a_quote_that_goes_out_shortly_before_its_end(): void {
		$quote = $this->create_offer( 0, 'quote-request' );
		$quote->set_date_expiring( new \DateTimeImmutable( '+2 days' ) );
		$quote->update_status( 'quote-waiting' );

		self::assertSame( array( array( 'tiparna_qrwc_customer_quote_ready', 'grace@example.com' ) ), $this->run_job( 2 ) );
	}

	public function test_one_quote_that_fails_does_not_keep_the_job_from_the_others(): void {
		$quotes = array( $this->create_offer(), $this->create_offer() );
		foreach ( $quotes as $quote ) {
			$this->set_end( $quote, '-1 second' );
		}

		$ran  = 0;
		$fail = static function () use ( &$ran ): void {
			if ( 1 === ++$ran ) {
				throw new \TypeError( 'A broken plugin.' );
			}
		};
		add_action( 'quote_requests_for_woocommerce/quote/status_changed', $fail, 1 );
		try {
			$this->run_job( 1 );
		} finally {
			remove_action( 'quote_requests_for_woocommerce/quote/status_changed', $fail, 1 );
		}

		self::assertSame( array( 'quote-expired', 'quote-expired' ), \array_map( static fn ( \Tiparna_QRWC_Quote $quote ): ?string => tiparna_qrwc_get_quote( $quote->get_id() )?->get_status(), $quotes ) );
	}

	public static function environments(): array {
		return array(
			'copy' => array( 'staging', 'quote-waiting' ),
			'shop' => array( 'production', 'quote-expired' ),
		);
	}

	#[DataProvider( 'environments' )]
	public function test_the_job_runs_on_the_shop_alone_and_not_on_a_copy_of_it( string $environment, string $expected ): void {
		$quote = $this->create_offer();
		$this->set_end( $quote, '-1 second' );

		$other = self::request( \sprintf( 'do_action( "%s" ); echo tiparna_qrwc_get_quote( %d )?->get_status();', self::JOB, $quote->get_id() ), "--exec=putenv( 'WP_ENVIRONMENT_TYPE=$environment' );" );

		self::assertSame( $expected, $other['last'], $other['output'] );
	}

	// Action Scheduler asks for lost jobs once a day, whatever the plugin itself looked at within the hour.
	public function test_the_job_is_scheduled(): void {
		delete_transient( EndDates::ENSURED );

		foreach ( array( 'wp_loaded', 'action_scheduler_ensure_recurring_actions' ) as $hook ) {
			tiparna_qrwc_plugin()->scheduler->unschedule_hook( self::JOB );

			foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					\is_array( $callback['function'] ) && $callback['function'][0] instanceof EndDates && \call_user_func( $callback['function'] );
				}
			}

			$jobs = as_get_scheduled_actions(
				array(
					'hook'   => self::JOB,
					'status' => \ActionScheduler_Store::STATUS_PENDING,
				)
			);
			self::assertSame( array( \HOUR_IN_SECONDS ), \array_map( static fn ( \ActionScheduler_Action $job ): mixed => $job->get_schedule()->get_recurrence(), \array_values( $jobs ) ), $hook );
		}
	}

	// Runs between the job's search for quotes and its look at each of them.
	protected static function change_during_the_run( \Closure $change ): void {
		$GLOBALS['tiparna_qrwc_change'] = static fn ( array $ids ): array => array( $change(), $ids )[1];
		add_filter( 'woocommerce_order_query', $GLOBALS['tiparna_qrwc_change'] );
	}

	protected static function extend( int $quote_id ): void {
		$quote = tiparna_qrwc_get_quote( $quote_id );
		$quote?->set_date_expiring( new \DateTimeImmutable( '+30 days' ) );
		$quote?->save();
	}

	protected function set_end( \Tiparna_QRWC_Quote $quote, ?string $end ): void {
		$quote->set_date_expiring( \is_null( $end ) ? null : new \DateTimeImmutable( $end ) );
		$quote->save();
		$this->take_emails();
	}

	protected function run_job( int $times ): array {
		for ( $i = 0; $i < $times; $i++ ) {
			wp_cache_flush(); // Each run is a request of its own.
			do_action( self::JOB );
		}

		return $this->take_emails();
	}
}
