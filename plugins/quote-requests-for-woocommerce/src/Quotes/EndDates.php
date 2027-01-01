<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Quotes;

use Tiparna\QuoteRequests\Emails\QuoteEmails;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\Recurrence;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\ScheduledHook;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\SchedulerInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Looks at the end dates of waiting quotes once an hour, reminds the customers of those that end soon and sets the ended ones to expired.
 *
 * Whether a customer may accept a quote does not depend on it, since that is checked against the end date itself.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class EndDates implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The hook the hourly look runs on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string HOOK = 'quote_requests_for_woocommerce/quotes/check_end_dates';

	/**
	 * The transient that marks the job as ensured within the last hour.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string ENSURED = 'tiparna_qrwc_end_dates_ensured';

	/**
	 * The order meta key that holds the end date a quote's customer needs no other reminder of.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string META_REMINDED = '_tiparna_qrwc_reminder_sent';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   SchedulerInterface $scheduler The plugin's scheduler.
	 * @param   QuoteEmails        $emails    Sends the reminders.
	 * @param   PsrLoggerInterface $logger    The plugin's logger.
	 */
	public function __construct(
		protected SchedulerInterface $scheduler,
		protected QuoteEmails $emails,
		protected PsrLoggerInterface $logger
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( self::HOOK, array( $this, 'check_quotes' ) );
		add_action( 'quote_requests_for_woocommerce/quote/status_changed', array( $this, 'skip_reminder' ), 10, 2 );
		add_action( 'wp_loaded', array( $this, 'repair_schedule' ) );
		add_action( 'action_scheduler_ensure_recurring_actions', array( $this, 'ensure_schedule' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Ensures the job unless a request did so within the last hour.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function repair_schedule(): void {
		if ( false !== get_transient( self::ENSURED ) ) {
			return;
		}

		set_transient( self::ENSURED, 1, \HOUR_IN_SECONDS );
		$this->ensure_schedule();
	}

	/**
	 * Schedules the job unless it runs at its interval already, logging a scheduler that refuses.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function ensure_schedule(): void {
		$ensured = $this->scheduler->ensure_recurring( new ScheduledHook( self::HOOK ), Recurrence::from_interval( \HOUR_IN_SECONDS ) );
		if ( true !== $ensured ) {
			$this->logger->warning(
				'Could not schedule {hook}: {error}',
				array(
					'hook'      => self::HOOK,
					'error'     => $ensured->get_error_message(),
					'exception' => $ensured->get_error_data(),
				)
			);
		}
	}

	/**
	 * Visits each waiting quote that has ended or ends soon, but not where WordPress's environment type marks the site as a copy of a shop, which would write to its customers.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function check_quotes(): void {
		if ( 'production' !== wp_get_environment_type() ) {
			return;
		}

		$quote_ids = wc_get_orders(
			array(
				'type'         => OrderType::NAME,
				'status'       => 'wc-' . OrderType::STATUS_WAITING,
				'limit'        => -1,
				'return'       => 'ids',
				'meta_key'     => OrderType::META_DATES['expiring'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Among the waiting quotes alone.
				'meta_value'   => array( '0001-01-01 00:00:00', \gmdate( 'Y-m-d H:i:s', $this->get_soon() ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The lower bound leaves out the empty date of a quote without an end.
				'meta_compare' => 'BETWEEN',
			)
		);
		foreach ( (array) $quote_ids as $quote_id ) {
			try {
				$this->check_quote( (int) $quote_id ); // @phpstan-ignore cast.int (WooCommerce returns ids, as it was asked.)
			} catch ( \Throwable $exception ) {
				$this->logger->error(
					'The end date of quote {quote} was not checked: {reason}',
					array(
						'quote'     => $quote_id,
						'reason'    => $exception->getMessage(),
						'exception' => $exception,
					)
				);
			}
		}
	}

	/**
	 * Leaves the reminder out for a quote that goes to its customer when it already ends soon, since the email with it names the date.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote  The quote.
	 * @param   string              $status The status it has.
	 *
	 * @return  void
	 */
	public function skip_reminder( \Tiparna_QRWC_Quote $quote, string $status ): void {
		if ( OrderType::STATUS_WAITING === $status && $this->ends_soon( $quote ) ) {
			self::mark_as_reminded( $quote );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the time up to which a quote ends soon.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  int
	 */
	protected function get_soon(): int {
		return \time() + QuoteEmails::get_reminder_days() * \DAY_IN_SECONDS;
	}

	/**
	 * Returns whether a quote has an end date and reaches it soon.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  bool
	 */
	protected function ends_soon( \Tiparna_QRWC_Quote $quote ): bool {
		$date = $quote->get_date( 'expiring' );
		return ! \is_null( $date ) && $date->getTimestamp() <= $this->get_soon();
	}

	/**
	 * Sets a quote to expired once it has ended, and otherwise reminds its customer once of each end date.
	 *
	 * The mark is stored before the email goes out, so a run that dies in between loses one reminder and repeats none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $quote_id The quote's id.
	 *
	 * @return  void
	 */
	protected function check_quote( int $quote_id ): void {
		$quote  = OrderType::get_quote( $quote_id );
		$status = $quote?->get_customer_status();
		if ( OrderType::STATUS_EXPIRED === $status ) {
			Answering::expire( $quote_id );
		} elseif (
			! \is_null( $quote ) && OrderType::STATUS_WAITING === $status && $this->ends_soon( $quote )
			&& $quote->get_meta( self::META_REMINDED ) !== $quote->get_meta( OrderType::META_DATES['expiring'] )
			&& $this->emails->is_enabled( QuoteEmails::QUOTE_REMINDER, $quote )
			&& self::mark_as_reminded( $quote )
		) {
			$this->emails->send( QuoteEmails::QUOTE_REMINDER, $quote );
		}
	}

	/**
	 * Stores that a quote's customer needs no other reminder of its present end date, and returns whether that is stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  bool
	 */
	protected static function mark_as_reminded( \Tiparna_QRWC_Quote $quote ): bool {
		$quote->update_meta_data( self::META_REMINDED, $quote->get_meta( OrderType::META_DATES['expiring'] ) ); // @phpstan-ignore argument.type (The plugin stores the date as a string.)
		$quote->save(); // Saving the metadata alone would not reach the order tables from the posts storage.
		return \is_null( $quote->get_last_save_error() );
	}

	// endregion
}
