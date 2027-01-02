<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Emails;

use Automattic\WooCommerce\Internal\Admin\EmailPreview\EmailPreview;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Emails\AbstractQuoteEmail;
use Tiparna\QuoteRequests\Emails\AcceptedQuote;
use Tiparna\QuoteRequests\Emails\CancelledRequest;
use Tiparna\QuoteRequests\Emails\CustomerQuoteExpired;
use Tiparna\QuoteRequests\Emails\CustomerQuoteNote;
use Tiparna\QuoteRequests\Emails\CustomerQuoteReady;
use Tiparna\QuoteRequests\Emails\CustomerQuoteReminder;
use Tiparna\QuoteRequests\Emails\CustomerRequestReceived;
use Tiparna\QuoteRequests\Emails\DeclinedQuote;
use Tiparna\QuoteRequests\Emails\NewRequest;
use Tiparna\QuoteRequests\Emails\QuoteEmails;
use Tiparna\QuoteRequests\Tests\Support\ClearsRateLimitsTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\WorksInGermanTrait;

#[CoversClass( QuoteEmails::class )]
#[CoversClass( AbstractQuoteEmail::class )]
#[CoversClass( NewRequest::class )]
#[CoversClass( CancelledRequest::class )]
#[CoversClass( DeclinedQuote::class )]
#[CoversClass( AcceptedQuote::class )]
#[CoversClass( CustomerRequestReceived::class )]
#[CoversClass( CustomerQuoteReady::class )]
#[CoversClass( CustomerQuoteReminder::class )]
#[CoversClass( CustomerQuoteExpired::class )]
#[CoversClass( CustomerQuoteNote::class )]
final class QuoteEmailsTest extends TestCase {
	use ClearsRateLimitsTrait;
	use CreatesOffersTrait;
	use InterruptsHooksTrait;
	use OpensScreensTrait;
	use RecordsEmailsTrait;
	use RecordsMessagesTrait;
	use RestoresOptionsTrait;
	use WorksInGermanTrait;

	protected const array OPTIONS = array( 'woocommerce_email_from_name', 'woocommerce_email_from_address', 'woocommerce_email_reply_to_enabled', 'woocommerce_email_reply_to_name', 'woocommerce_email_reply_to_address' );

	protected const string CUSTOMER = 'grace@example.com';

	// WooCommerce reads an email's settings once per process, so a row sets them on the email itself.
	protected static function get_email( string $id ): \WC_Email {
		$email = WC()->mailer()->get_emails()[ $id ] ?? null;
		self::assertInstanceOf( \WC_Email::class, $email );
		$email->init_settings();
		return $email;
	}

	#[DataProvider( 'storages' )]
	public function test_every_way_into_ready_sends_the_customer_one_email_with_the_offer( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		self::get_email( 'tiparna_qrwc_customer_quote_ready' );
		$ways = array(
			'first-time'     => array( 'quote-request', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->update_status( 'quote-waiting' ) ),
			'after-a-no'     => array( 'quote-rejected', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->update_status( 'quote-waiting' ) ),
			'from-the-trash' => array(
				'quote-request',
				static function ( \Tiparna_QRWC_Quote $quote ): void {
					$id = $quote->get_id(); // Deleting takes it off the quote.
					$quote->delete();
					tiparna_qrwc_get_quote( $id )?->untrash();
					tiparna_qrwc_get_quote( $id )?->update_status( 'quote-waiting' );
				},
			),
			'new-address'    => array(
				'quote-request',
				static function ( \Tiparna_QRWC_Quote $quote ): void {
					$quote->set_billing_email( 'hopper@example.com' );
					$quote->save();
					$quote->set_billing_email( self::CUSTOMER );
					$quote->update_status( 'quote-waiting' );
				},
			),
			'editor'         => array( 'quote-request', fn ( \Tiparna_QRWC_Quote $quote ) => $this->submit( $quote, array( 'order_status' => 'wc-quote-waiting' ) ) ),
		);

		foreach ( $ways as $way => list( $status, $send ) ) {
			$quote = $this->create_offer( 0, $status );
			$id    = $quote->get_id();
			$this->take_emails();

			$send( $quote );

			$email = $this->emails[0] ?? array();
			self::assertSame( array( array( 'tiparna_qrwc_customer_quote_ready', self::CUSTOMER ) ), $this->take_emails(), $way );
			$stored = tiparna_qrwc_get_quote( $id ); // The editor sums the lines up.
			self::assertNotNull( $stored );
			foreach ( array( 'Quote details', 'Engine', $stored->get_total(), 'The rest on delivery.', esc_html( $stored->get_view_order_url() ), wc_format_datetime( $stored->get_date( 'expiring' ) ) ) as $text ) {
				self::assertStringContainsString( $text, $email['message'], $way );
			}

			self::assertStringNotContainsString( 'rder #', $email['message'], $way );
			self::assertSame( array( "quote-{$stored->get_order_number()}.pdf" ), \array_keys( $email['files'] ), $way );
			self::assertStringStartsWith( '%PDF-', \reset( $email['files'] ), $way );
			self::assertFileDoesNotExist( \reset( $email['attachments'] ), $way );
		}
	}

	public static function answers(): array {
		return array(
			'accepted'  => array( 'quote-waiting', static fn ( int $id ) => tiparna_qrwc_accept_quote( $id ), 'tiparna_qrwc_accepted_quote', 'order' ),
			'declined'  => array( 'quote-waiting', static fn ( int $id ) => tiparna_qrwc_reject_quote( $id, array( 'reason' => 'Too <b>expensive</b>.' ) ), 'tiparna_qrwc_declined_quote', 'Too &lt;b&gt;expensive&lt;/b&gt;.' ),
			'cancelled' => array( 'quote-request', static fn ( int $id ) => tiparna_qrwc_cancel_quote( $id ), 'tiparna_qrwc_cancelled_request', 'Engine' ),
		);
	}

	#[DataProvider( 'answers' )]
	public function test_staff_get_one_email_about_a_customers_answer( string $status, \Closure $answer, string $id, string $text ): void {
		foreach ( self::storages() as $storage => list( $hpos, $sync ) ) {
			$this->delete_orders_and_restore_storage();
			$this->use_storage( $hpos, $sync );
			$quote = $this->create_offer( 0, $status );
			$this->take_emails();

			$answer( $quote->get_id() );
			$answer( $quote->get_id() );

			$message = $this->emails[0]['message'] ?? '';
			self::assertStringContainsString( "Reply-to: Grace Hopper <grace@example.com>\r\n", $this->emails[0]['headers'] ?? '', $storage );
			self::assertSame( array( array( $id, get_option( 'admin_email' ) ) ), $this->take_emails(), $storage );
			$order = tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order();
			self::assertStringContainsString( 'order' === $text ? "#{$order?->get_order_number()}" : $text, $message, $storage );
			self::assertStringContainsString( ( $order ?? $quote )->get_edit_order_url(), \html_entity_decode( $message ), $storage );
			self::assertStringContainsString( '333.33', $message, $storage );
		}
	}

	public function test_staff_read_of_the_customer_and_answer_them_where_a_request_has_no_name(): void {
		$quote = $this->create_offer( 0, 'quote-request' );
		$quote->set_billing_first_name( '' );
		$quote->set_billing_last_name( '' );
		$quote->save();

		tiparna_qrwc_cancel_quote( $quote->get_id() );

		self::assertStringContainsString( 'The customer cancelled this request.', $this->emails[0]['message'] ?? '' );
		self::assertStringContainsString( "Reply-to: grace@example.com <grace@example.com>\r\n", $this->emails[0]['headers'] ?? '' );
	}

	public static function formats(): array {
		return array(
			'html'  => array( 'html' ),
			'plain' => array( 'plain' ),
		);
	}

	// Staff can still be working on the amounts of a request.
	#[DataProvider( 'formats' )]
	public function test_a_new_request_reaches_staff_and_without_an_amount_its_customer( string $format ): void {
		$this->clear_rate_limits();
		self::get_email( 'tiparna_qrwc_new_request' )->email_type               = $format;
		self::get_email( 'tiparna_qrwc_customer_request_received' )->email_type = $format;
		$quote = $this->create_offer( 0, 'quote-request' );
		$quote->set_created_via( 'checkout' ); // The customer sees the page of a request they sent themselves.
		$quote->set_billing_first_name( "O'Brien" );
		$quote->set_customer_note( "Please don't call <early> or &#60;9 today." );
		$part = new \WC_Order_Item_Product();
		$part->set_name( 'Gasket' );
		$quote->add_item( $part );
		$hide = static fn ( bool $is_visible, \WC_Order_Item $item ): bool => $is_visible && 'Gasket' !== $item->get_name(); // As a plugin for bundles hides a part.
		add_filter( 'woocommerce_order_item_visible', $hide, 10, 2 );

		try {
			do_action( 'quote_requests_for_woocommerce/quote/requested', $quote );
		} finally {
			remove_filter( 'woocommerce_order_item_visible', $hide );
			self::get_email( 'tiparna_qrwc_new_request' )->email_type               = 'html';
			self::get_email( 'tiparna_qrwc_customer_request_received' )->email_type = 'html';
		}

		self::assertStringContainsString( $quote->get_view_order_url(), \html_entity_decode( \array_column( $this->emails, 'message', 'id' )['tiparna_qrwc_customer_request_received'] ?? '' ) );
		$messages = \array_map( static fn ( string $message ): string => \html_entity_decode( 'html' === $format ? wp_strip_all_tags( $message ) : $message, \ENT_QUOTES ), \array_column( $this->emails, 'message', 'id' ) );
		$headers  = \array_column( $this->emails, 'headers', 'id' );
		self::assertEqualsCanonicalizing( array( array( 'tiparna_qrwc_new_request', get_option( 'admin_email' ) ), array( 'tiparna_qrwc_customer_request_received', self::CUSTOMER ) ), $this->take_emails() );
		self::assertStringContainsString( "Reply-to: O'Brien Hopper <grace@example.com>\r\n", $headers['tiparna_qrwc_new_request'] );
		self::assertStringNotContainsString( self::CUSTOMER, $headers['tiparna_qrwc_customer_request_received'] ); // The customer's answer goes to the shop.
		self::assertStringContainsString( '¥333.33', $messages['tiparna_qrwc_new_request'] );
		self::assertStringContainsString( "O'Brien Hopper asked for a quote.", $messages['tiparna_qrwc_new_request'] );
		self::assertSame( 'plain' === $format, \str_contains( $messages['tiparna_qrwc_new_request'], "==========\n" ) ); // The line WooCommerce draws below the items of a plain text email.
		$received = $messages['tiparna_qrwc_customer_request_received'];
		self::assertStringContainsString( 'Engine', $received );
		self::assertDoesNotMatchRegularExpression( '/333\.33|301\.50|250\.25|¥/', $received );
		self::assertMatchesRegularExpression( '/Please don.t call/u', $messages['tiparna_qrwc_new_request'] );
		foreach ( array( "Hi O'Brien,", "Please don't call <early> or <9 today.", 'Hopper', 'Main Street' ) as $entry ) {
			self::assertStringContainsString( $entry, $received );
		}
		self::assertStringNotContainsString( 'Gasket', $received );
	}

	public function test_a_customers_answer_goes_to_the_address_the_shop_chose_for_it(): void {
		update_option( 'woocommerce_email_from_name', 'Acme' );
		update_option( 'woocommerce_email_from_address', 'shop@example.com' );
		update_option( 'woocommerce_email_reply_to_name', 'Sales' );
		update_option( 'woocommerce_email_reply_to_address', 'sales@example.com' );
		$quote = $this->create_offer( 0, 'quote-request' );
		$quote->set_created_via( 'checkout' );

		foreach ( array(
			'yes' => 'Sales <sales@example.com>',
			'no'  => 'Acme <shop@example.com>',
		) as $is_chosen => $address ) {
			$this->clear_rate_limits();
			$this->emails = array();
			update_option( 'woocommerce_email_reply_to_enabled', $is_chosen );

			do_action( 'quote_requests_for_woocommerce/quote/requested', $quote );

			$headers = \array_column( $this->emails, 'headers', 'id' );
			self::assertCount( 2, $headers );
			self::assertStringContainsString( "Reply-to: $address\r\n", $headers['tiparna_qrwc_customer_request_received'] );
			self::assertStringContainsString( "Reply-to: Grace Hopper <grace@example.com>\r\n", $headers['tiparna_qrwc_new_request'] );
		}
	}

	// A visitor can enter anybody's address, and send as many requests as they like.
	public function test_an_address_gets_one_confirmation_in_ten_minutes_and_staff_every_request(): void {
		$this->clear_rate_limits();
		$sent = array();
		foreach ( array( 'grace@example.com', 'GRACE+shop@example.com', 'ada@example.com' ) as $address ) {
			$quote = $this->create_offer( 0, 'quote-request' );
			$quote->set_created_via( 'checkout' );
			$quote->set_billing_email( $address );
			$quote->save();
			$this->take_emails();
			do_action( 'quote_requests_for_woocommerce/quote/requested', $quote );
			$sent[] = \array_column( $this->take_emails(), 1 );
		}

		$staff = get_option( 'admin_email' );
		self::assertSame( array( array( $staff, 'grace@example.com' ), array( $staff ), array( $staff, 'ada@example.com' ) ), $sent );
		self::assertEqualsWithDelta( \time() + 600, (int) $GLOBALS['wpdb']->get_var( "SELECT MIN( rate_limit_expiry ) FROM {$GLOBALS['wpdb']->prefix}wc_rate_limits WHERE rate_limit_key LIKE 'tiparna_qrwc_confirmation_%'" ), 30 );
	}

	public function test_a_customer_whose_data_the_shop_erased_gets_no_email(): void {
		$quote = $this->create_offer( 0, 'quote-request' );
		$quote->update_meta_data( '_anonymized', 'yes' );
		$quote->update_status( 'quote-waiting' );

		self::assertSame( array(), $this->take_emails() );
	}

	public static function ends(): array {
		return array(
			'with-an-end-date'    => array( '+1 day', array( array( 'tiparna_qrwc_customer_quote_expired', self::CUSTOMER ) ) ),
			'without-an-end-date' => array( null, array() ),
		);
	}

	#[DataProvider( 'ends' )]
	public function test_a_quote_that_expires_tells_its_customer_where_it_had_an_end_date( ?string $end, array $expected ): void {
		$quote = $this->create_offer();
		$quote->set_date_expiring( \is_null( $end ) ? null : new \DateTimeImmutable( $end ) );
		$quote->save();
		$this->take_emails();

		self::assertTrue( $quote->update_status( 'quote-expired' ) );
		self::assertSame( $expected, $this->take_emails() );
	}

	// A theme or a plugin can break what an email prints. A type error is no Exception, which is all WooCommerce catches.
	public function test_an_email_that_fails_stops_neither_the_quote_nor_its_order(): void {
		$quote = $this->create_offer( 0, 'quote-request' );
		$fail  = static fn () => throw new \TypeError( 'A broken theme.' );

		self::assertTrue( self::interrupt( 'woocommerce_email_header', $fail, static fn (): bool => $quote->update_status( 'quote-waiting' ) ) );
		$order = self::interrupt( 'woocommerce_email_header', $fail, static fn () => tiparna_qrwc_accept_quote( $quote->get_id() ) );

		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( array( 'quote-accepted', $order->get_id() ), array( tiparna_qrwc_get_quote( $quote->get_id() )?->get_status(), tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order()?->get_id() ) );
		self::assertSame( array( array(), array( 'error' ) ), array( $this->take_emails(), \array_values( \array_unique( $this->logged ) ) ) );
		self::assertStringContainsString( 'A broken theme.', \implode( "\n", \array_keys( $this->logged ) ) );
	}

	// WooCommerce adds the plain part while WordPress sends, to every email of the request until then.
	public function test_an_email_that_fails_leaves_the_plain_part_of_the_next_one_alone(): void {
		$email = self::get_email( 'tiparna_qrwc_customer_quote_ready' );
		$quote = $this->create_offer( 0, 'quote-request' );
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		$next = new \PHPMailer\PHPMailer\PHPMailer();

		$email->email_type = 'multipart';
		try {
			self::interrupt( 'woocommerce_email_header', static fn () => throw new \TypeError( 'A broken theme.' ), static fn (): bool => $quote->update_status( 'quote-waiting' ) );
			$next->AltBody = 'For another customer.'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's name.
			$email->handle_multipart( $next );
		} finally {
			$email->email_type = 'html';
		}

		self::assertSame( 'For another customer.', $next->AltBody ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's name.
	}

	public function test_a_change_of_status_that_was_not_stored_sends_nothing_until_it_is(): void {
		$quote = $this->create_offer( 0, 'quote-request' );

		self::assertFalse( self::interrupt( 'woocommerce_before_order_object_save', static fn () => throw new \RuntimeException( 'No.' ), static fn (): bool => $quote->update_status( 'quote-waiting' ) ) );
		self::assertSame( array(), $this->take_emails() );

		$quote->save();
		self::assertSame( array( array( 'tiparna_qrwc_customer_quote_ready', self::CUSTOMER ) ), $this->take_emails() );
	}

	// WooCommerce writes the plain part last, while WordPress sends.
	public function test_the_whole_email_is_in_the_sites_language_whatever_language_staff_read(): void {
		$quote   = $this->create_offer( 0, 'quote-request' );
		$locales = array();
		$read    = static function ( mixed $sent ) use ( &$locales ): mixed {
			$locales[] = determine_locale();
			return $sent;
		};
		self::get_email( 'tiparna_qrwc_customer_quote_ready' );
		add_filter( 'pre_wp_mail', $read );

		try {
			$this->work_in_german( static fn () => $quote->update_status( 'quote-waiting' ) );
		} finally {
			remove_filter( 'pre_wp_mail', $read );
		}

		self::assertSame( array( 'en_US' ), $locales );
		self::assertStringContainsString( 'in en_US', $this->emails[0]['subject'] );
		self::assertStringContainsString( 'in en_US', $this->emails[0]['message'] );
		self::assertStringNotContainsString( 'in de_DE', $this->emails[0]['subject'] . $this->emails[0]['message'] );
	}

	public function test_a_pdf_that_fails_leaves_its_email_without_a_file(): void {
		$quote = $this->create_offer( 0, 'quote-request' );

		self::interrupt( 'quote_requests_for_woocommerce/quote_pdf/contents', static fn () => throw new \TypeError( 'A broken library.' ), static fn (): bool => $quote->update_status( 'quote-waiting' ) );

		self::assertSame( array(), $this->emails[0]['attachments'] ?? null );
		self::assertSame( array( array( 'tiparna_qrwc_customer_quote_ready', self::CUSTOMER ) ), $this->take_emails() );
		self::assertSame( array( 'error' ), \array_values( $this->logged ) );
	}

	public function test_a_shop_can_send_the_offer_without_a_pdf(): void {
		self::get_email( 'tiparna_qrwc_customer_quote_ready' )->settings['attach_pdf'] = 'no';

		$this->create_offer();

		self::get_email( 'tiparna_qrwc_customer_quote_ready' );
		self::assertSame( array( array() ), \array_column( $this->emails, 'attachments' ) );
	}

	// WooCommerce's own email speaks of an order and prints its amounts.
	#[DataProvider( 'formats' )]
	public function test_a_note_to_the_customer_goes_out_without_the_items_of_the_quote( string $format ): void {
		$email = self::get_email( 'tiparna_qrwc_customer_quote_note' );
		$order = $this->create_order();
		$order->set_billing_email( self::CUSTOMER );
		$order->save();
		$quote = $this->create_offer();
		$this->take_emails();

		$email->email_type = $format;
		try {
			$quote->add_order_note( "<strong>Blue</strong> or grey? It's up to you. See https://example.com/our--colours", 1 );
		} finally {
			$email->email_type = 'html';
		}

		$message = \html_entity_decode( $this->emails[0]['message'] ?? '', \ENT_QUOTES );
		self::assertSame( array( array( 'tiparna_qrwc_customer_quote_note', self::CUSTOMER ) ), $this->take_emails() );
		self::assertStringContainsString( 'Blue or grey? It’s up to you. See https://example.com/our--colours', wp_strip_all_tags( $message ) );
		self::assertStringContainsString( $quote->get_view_order_url(), $message );
		self::assertStringContainsString( 'View the quote', $message );
		self::assertSame( 'html' === $format, \str_contains( $message, 'href="https://example.com/our--colours"' ) );
		self::assertDoesNotMatchRegularExpression( '/Engine|333\.33|Navy Yard|The rest on delivery/', $message );

		$order->add_order_note( 'Which colour?', 1 );
		self::assertSame( array( array( 'customer_note', self::CUSTOMER ) ), $this->take_emails() );

		$email          = WC()->mailer()->get_emails()['WC_Email_Customer_Note'];
		$email->enabled = 'no';
		try {
			$order->add_order_note( 'Which colour?', 1 );
		} finally {
			$email->enabled = 'yes';
		}
		self::assertSame( array(), $this->take_emails() );
	}

	// The customer cannot open a quote that staff have not sent yet.
	public function test_a_note_that_is_not_for_the_customer_or_on_a_quote_they_do_not_know_sends_no_email(): void {
		$sent   = $this->create_offer();
		$unsent = $this->create_offer( 0, 'quote-request' );
		$this->take_emails();

		$sent->add_order_note( 'He called twice.' );
		$unsent->add_order_note( 'Which colour?', 1 );

		self::assertSame( array(), $this->take_emails() );
	}

	// The migration copies the texts a shop wrote for v1's emails as they are.
	public function test_the_texts_a_shop_wrote_for_v1_fill_in_the_quotes_number_and_date(): void {
		$email                      = self::get_email( 'tiparna_qrwc_customer_quote_ready' );
		$email->settings['subject'] = 'Quote {quote_number} of {quote_date}';

		$quote = $this->create_offer();

		$email->init_settings();
		self::assertSame( "Quote {$quote->get_order_number()} of " . wc_format_datetime( $quote->get_date_created() ), $this->emails[0]['subject'] ?? '' ); // @phpstan-ignore argument.type (The quote was just stored.)
	}

	public function test_each_email_has_a_settings_page_and_a_preview_of_a_sample(): void {
		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		$emails = \array_filter( WC()->mailer()->get_emails(), static fn ( \WC_Email $email ): bool => $email instanceof AbstractQuoteEmail );
		self::assertCount( 9, $emails );

		$preview = wc_get_container()->get( EmailPreview::class );
		foreach ( $emails as $key => $email ) {
			self::assertSame( $email->id, sanitize_title( $key ) );
			\ob_start();
			$email->admin_options();
			$page   = (string) \ob_get_clean();
			$fields = array( 'enabled', 'subject', 'recipient', 'attach_pdf', 'days_before' );
			$own    = match ( $key ) {
				'tiparna_qrwc_customer_quote_ready'    => array( 'attach_pdf' ),
				'tiparna_qrwc_customer_quote_reminder' => array( 'days_before' ),
				default                                => $email->is_customer_email() ? array() : array( 'recipient' ),
			};
			self::assertSame(
				array( 'enabled', 'subject', ...$own ),
				\array_values( \array_filter( $fields, static fn ( string $field ): bool => \str_contains( $page, "name=\"woocommerce_{$email->id}_$field\"" ) ) ),
				$key
			);

			$preview->set_email_type( $email::class );
			$text = self::text( self::parse( $preview->render() )->body );
			self::assertStringContainsString( 'tiparna_qrwc_customer_quote_note' === $key ? 'We can deliver in two weeks.' : 'Product 1', $text, $key );
			self::assertStringNotContainsString( '{', $email->get_subject(), $key );
			self::assertSame( ! \in_array( $key, array( 'tiparna_qrwc_customer_request_received', 'tiparna_qrwc_customer_quote_note' ), true ), \str_contains( $text, '250' ), $key );
			self::assertSame( array(), $email->get_attachments(), $key );
		}
	}
}
