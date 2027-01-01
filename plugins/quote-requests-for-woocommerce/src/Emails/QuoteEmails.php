<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

use Tiparna\QuoteRequests\Customer\QuotePreview;
use Tiparna\QuoteRequests\Pdf\QuotePdf;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the emails about quotes to WooCommerce's and sends them.
 *
 * Those that show an offer go out at once, as the quote was saved. The news of an answer or a request goes the way of WooCommerce's own emails, which a shop can defer until after the request.
 *
 * The ids stand here and not in the emails' classes, because WooCommerce loads the class they extend only once something asks for its emails.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuoteEmails implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The id of the email that tells the shop of a customer's request.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string NEW_REQUEST = 'tiparna_qrwc_new_request';

	/**
	 * The id of the email that tells the shop of a request its customer cancelled.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string CANCELLED_REQUEST = 'tiparna_qrwc_cancelled_request';

	/**
	 * The id of the email that tells the shop of a quote its customer declined.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string DECLINED_QUOTE = 'tiparna_qrwc_declined_quote';

	/**
	 * The id of the email that tells the shop of a quote that became an order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string ACCEPTED_QUOTE = 'tiparna_qrwc_accepted_quote';

	/**
	 * The id of the email that confirms a request to its customer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string REQUEST_RECEIVED = 'tiparna_qrwc_customer_request_received';

	/**
	 * The id of the email that brings a customer their quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string QUOTE_READY = 'tiparna_qrwc_customer_quote_ready';

	/**
	 * The id of the email that reminds a customer of a quote's end date.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string QUOTE_REMINDER = 'tiparna_qrwc_customer_quote_reminder';

	/**
	 * The id of the email that tells a customer of a quote's end.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string QUOTE_EXPIRED = 'tiparna_qrwc_customer_quote_expired';

	/**
	 * The id of the email that brings a customer a note on their quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string QUOTE_NOTE = 'tiparna_qrwc_customer_quote_note';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   QuotePdf           $pdf    The PDF that goes out with a quote.
	 * @param   PsrLoggerInterface $logger The plugin's logger.
	 */
	public function __construct(
		protected QuotePdf $pdf,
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
		add_filter( 'woocommerce_email_classes', array( $this, 'add_emails' ) );
		add_filter( 'woocommerce_email_actions', array( $this, 'add_events' ) );
		add_action( 'quote_requests_for_woocommerce/quote/requested_notification', array( $this, 'announce_request' ) );
		add_action( 'quote_requests_for_woocommerce/quote/cancelled_notification', array( $this, 'announce_cancellation' ) );
		add_action( 'quote_requests_for_woocommerce/quote/rejected_notification', array( $this, 'announce_rejection' ), 10, 2 );
		add_action( 'quote_requests_for_woocommerce/order_from_quote/created_notification', array( $this, 'announce_order' ), 10, 2 );
		add_action( 'quote_requests_for_woocommerce/quote/status_changed', array( $this, 'follow_status' ), 10, 2 );

		add_action( 'woocommerce_new_customer_note_notification', array( $this, 'pass_on_note' ) );
		add_filter( 'woocommerce_email_enabled_customer_note', array( $this, 'silence_note' ), 10, 2 );
		add_filter( 'woocommerce_email_display_order_number', array( $this, 'hide_order_number' ), 10, 2 );
		add_filter( 'woocommerce_email_order_details_heading', array( $this, 'rename_heading' ), 10, 2 );
		add_filter( 'woocommerce_email_preview_dummy_order', array( $this, 'replace_preview' ), 10, 2 );
	}

	// endregion

	// region METHODS

	/**
	 * Sends an email about a quote and returns whether it went out, which an email that is switched off or fails does not.
	 *
	 * Whatever is thrown in between, by a theme's template or another plugin, stays here, because the quote is stored already.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string              $id      The email's id.
	 * @param   \Tiparna_QRWC_Quote $quote   The quote.
	 * @param   string              $message The reason a customer gave, as plain text, or the note staff wrote, as HTML.
	 *
	 * @return  bool
	 */
	public function send( string $id, \Tiparna_QRWC_Quote $quote, string $message = '' ): bool {
		$level = \ob_get_level();
		try {
			return self::get_email( $id )?->trigger( $quote, $message ) ?? false;
		} catch ( \Throwable $exception ) {
			while ( \ob_get_level() > $level ) { // A template that stops halfway leaves its text behind, which would show on the page.
				\ob_end_clean();
			}

			$this->logger->error(
				'The email {email} about quote {quote} was not sent: {reason}',
				array(
					'email'     => $id,
					'quote'     => $quote->get_id(),
					'reason'    => $exception->getMessage(),
					'exception' => $exception,
				)
			);
			return false;
		}
	}

	/**
	 * Sends an email that a visitor set off, once in ten minutes for its purpose and address, because a visitor can enter anybody's address, and as often as they like.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string              $id      The email's id.
	 * @param   \Tiparna_QRWC_Quote $quote   The quote, whose email address counts.
	 * @param   string              $purpose What the email is for, which has a limit of its own.
	 *
	 * @return  bool
	 */
	public function send_to_visitor( string $id, \Tiparna_QRWC_Quote $quote, string $purpose ): bool {
		$address = (string) \preg_replace( '/\+[^@]*(?=@)/', '', \strtolower( $quote->get_billing_email() ) ); // Many providers put what comes after the plus into the same mailbox.
		$limit   = "tiparna_qrwc_{$purpose}_" . \md5( $address );
		if ( \WC_Rate_Limiter::retried_too_soon( $limit ) ) {
			return false;
		}

		\WC_Rate_Limiter::set_rate_limit( $limit, 10 * \MINUTE_IN_SECONDS );

		return $this->send( $id, $quote );
	}

	/**
	 * Returns whether the shop sends an email about a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string              $id    The email's id.
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  bool
	 */
	public function is_enabled( string $id, \Tiparna_QRWC_Quote $quote ): bool {
		$email = self::get_email( $id );
		$email?->set_object( $quote );
		return true === $email?->is_enabled();
	}

	/**
	 * Returns how many days before a quote's end its customer is reminded, from the stored setting, since each change of status asks and most need no emails loaded.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  int
	 */
	public static function get_reminder_days(): int {
		$settings = get_option( 'woocommerce_' . self::QUOTE_REMINDER . '_settings' );
		$days     = \filter_var( \is_array( $settings ) ? $settings['days_before'] ?? null : null, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE );
		return \min( \max( $days ?? 3, 1 ), 365 );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the plugin's emails under their ids, since WooCommerce finds the settings of an email by the key it is added with.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, \WC_Email> $emails The emails.
	 *
	 * @return  array<string, \WC_Email>
	 */
	public function add_emails( array $emails ): array {
		return \array_merge(
			$emails,
			array(
				self::NEW_REQUEST       => new NewRequest(),
				self::CANCELLED_REQUEST => new CancelledRequest(),
				self::DECLINED_QUOTE    => new DeclinedQuote(),
				self::ACCEPTED_QUOTE    => new AcceptedQuote(),
				self::REQUEST_RECEIVED  => new CustomerRequestReceived(),
				self::QUOTE_READY       => new CustomerQuoteReady( $this->pdf ),
				self::QUOTE_REMINDER    => new CustomerQuoteReminder(),
				self::QUOTE_EXPIRED     => new CustomerQuoteExpired(),
				self::QUOTE_NOTE        => new CustomerQuoteNote(),
			)
		);
	}

	/**
	 * Adds the events whose emails take WooCommerce's way, which fires each of them again with the suffix _notification.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<string> $events The hooks.
	 *
	 * @return  list<string>
	 */
	public function add_events( array $events ): array {
		return array(
			...$events,
			'quote_requests_for_woocommerce/quote/requested',
			'quote_requests_for_woocommerce/quote/cancelled',
			'quote_requests_for_woocommerce/quote/rejected',
			'quote_requests_for_woocommerce/order_from_quote/created',
		);
	}

	/**
	 * Tells the shop of a request and confirms it to the customer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  void
	 */
	public function announce_request( \Tiparna_QRWC_Quote $quote ): void {
		$this->send( self::NEW_REQUEST, $quote );
		$this->send_to_visitor( self::REQUEST_RECEIVED, $quote, 'confirmation' );
	}

	/**
	 * Tells the shop of a request its customer cancelled.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  void
	 */
	public function announce_cancellation( \Tiparna_QRWC_Quote $quote ): void {
		$this->send( self::CANCELLED_REQUEST, $quote );
	}

	/**
	 * Tells the shop of a quote its customer declined, and why.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote  The quote.
	 * @param   string              $reason The reason as plain text, or an empty string where none was given.
	 *
	 * @return  void
	 */
	public function announce_rejection( \Tiparna_QRWC_Quote $quote, string $reason ): void {
		$this->send( self::DECLINED_QUOTE, $quote, $reason );
	}

	/**
	 * Tells the shop of a quote that became an order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order           $order The order.
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  void
	 */
	public function announce_order( \WC_Order $order, \Tiparna_QRWC_Quote $quote ): void {
		$this->send( self::ACCEPTED_QUOTE, $quote );
	}

	/**
	 * Brings the customer a quote whenever it starts to wait for them, and tells them when one with an end date has expired.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote  The quote.
	 * @param   string              $status The status it has.
	 *
	 * @return  void
	 */
	public function follow_status( \Tiparna_QRWC_Quote $quote, string $status ): void {
		if ( OrderType::STATUS_WAITING === $status ) {
			$this->send( self::QUOTE_READY, $quote );
		} elseif ( OrderType::STATUS_EXPIRED === $status && ! \is_null( $quote->get_date( 'expiring' ) ) ) {
			$this->send( self::QUOTE_EXPIRED, $quote );
		}
	}

	/**
	 * Brings the customer a note that staff added to a quote for them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array{order_id: int, customer_note: string} $note The id of the order the note belongs to, and the note as HTML.
	 *
	 * @return  void
	 */
	public function pass_on_note( array $note ): void {
		$quote = OrderType::get_quote( $note['order_id'] );
		if ( ! \is_null( $quote ) ) {
			$this->send( self::QUOTE_NOTE, $quote, $note['customer_note'] );
		}
	}

	/**
	 * Keeps WooCommerce's email on a note to the customer from quotes, since it speaks of an order and shows the amounts of a request, which nobody has offered yet.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool  $enabled Whether the email goes out.
	 * @param   mixed $order   The order the note belongs to.
	 *
	 * @return  bool
	 */
	public function silence_note( bool $enabled, mixed $order ): bool {
		return $enabled && ! $order instanceof \Tiparna_QRWC_Quote;
	}

	/**
	 * Takes the line with the order's number, which calls it an order, off the items of a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool      $display Whether the line shows.
	 * @param   \WC_Order $order   The order.
	 *
	 * @return  bool
	 */
	public function hide_order_number( bool $display, \WC_Order $order ): bool {
		return $display && ! $order instanceof \Tiparna_QRWC_Quote;
	}

	/**
	 * Gives the items of a quote a heading of their own where WooCommerce prints one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string    $heading The heading.
	 * @param   \WC_Order $order   The order.
	 *
	 * @return  string
	 */
	public function rename_heading( string $heading, \WC_Order $order ): string {
		return $order instanceof \Tiparna_QRWC_Quote ? __( 'Quote details', 'quote-requests-for-woocommerce' ) : $heading;
	}

	/**
	 * Shows a sample quote in place of WooCommerce's sample order in the preview of the plugin's emails.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The sample order.
	 * @param   string    $type  The class of the email.
	 *
	 * @return  \WC_Order
	 */
	public function replace_preview( \WC_Order $order, string $type ): \WC_Order {
		if ( ! \is_subclass_of( $type, AbstractQuoteEmail::class ) ) {
			return $order;
		}

		return QuotePreview::create_sample(
			match ( $type ) {
				NewRequest::class, CustomerRequestReceived::class => OrderType::STATUS_REQUEST,
				CancelledRequest::class => OrderType::STATUS_CANCELLED,
				DeclinedQuote::class => OrderType::STATUS_REJECTED,
				AcceptedQuote::class => OrderType::STATUS_ACCEPTED,
				CustomerQuoteExpired::class => OrderType::STATUS_EXPIRED,
				default => OrderType::STATUS_WAITING,
			}
		);
	}

	// endregion

	// region HELPERS

	/**
	 * Returns one of the plugin's emails, or null where another plugin has removed it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $id The email's id.
	 *
	 * @return  AbstractQuoteEmail|null
	 */
	protected static function get_email( string $id ): ?AbstractQuoteEmail {
		$email = WC()->mailer()->get_emails()[ $id ] ?? null;
		return $email instanceof AbstractQuoteEmail ? $email : null;
	}

	// endregion
}
