<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Admin;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Admin\QuoteSending;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;

#[CoversClass( QuoteSending::class )]
final class QuoteSendingTest extends TestCase {
	use CreatesOffersTrait;
	use InterruptsHooksTrait;
	use OpensScreensTrait;
	use RecordsEmailsTrait;
	use RecordsMessagesTrait;

	#[After]
	protected function end_request(): void {
		$_GET     = array();
		$_REQUEST = array();
	}

	#[DataProvider( 'storages' )]
	public function test_staff_send_a_waiting_quote_again( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote  = $this->create_offer();
		$button = $this->get_button( $quote );
		$this->take_emails();

		self::assertSame( $quote->get_edit_order_url(), $this->follow( $button ) );
		self::assertSame( array( array( 'tiparna_qrwc_customer_quote_ready', 'grace@example.com' ) ), $this->take_emails() );
		self::assertSame( array( 'The quote was sent to the customer again.' ), $this->get_messages() );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}

	public function test_staff_learn_that_a_quote_did_not_go_out(): void {
		$quote = $this->create_offer();
		$quote->set_billing_email( '' );
		$quote->save();
		$this->take_emails();

		$this->follow( $this->get_button( $quote ) );

		self::assertSame( array(), $this->take_emails() );
		self::assertSame( array( 'The quote was not sent. Please check the email address on it and the site&#039;s email settings.' ), $this->get_messages() );
	}

	public function test_staff_learn_that_a_broken_template_kept_a_quote_from_going_out(): void {
		$button = $this->get_button( $this->create_offer() );

		self::interrupt( 'woocommerce_email_header', static fn () => throw new \TypeError( 'A broken theme.' ), fn (): string => $this->follow( $button ) );

		self::assertSame( array( 'The quote was not sent. Please check the email address on it and the site&#039;s email settings.' ), $this->get_messages() );
	}

	public function test_staff_learn_that_the_customer_answered_while_the_editor_was_open(): void {
		$quote  = $this->create_offer();
		$button = $this->get_button( $quote );
		tiparna_qrwc_reject_quote( $quote->get_id() );
		$this->take_emails();

		$this->follow( $button );

		self::assertSame( array(), $this->take_emails() );
		self::assertSame( array( 'The quote was not sent, because it no longer waits for the customer.' ), $this->get_messages() );
	}

	public function test_only_a_quote_that_waits_on_the_customer_can_be_sent_and_only_where_its_email_is_on(): void {
		$ended = $this->create_offer();
		$ended->set_date_expiring( new \DateTimeImmutable( '-1 second' ) );
		$ended->save();
		foreach ( array( $ended, $this->create_offer( 0, 'quote-request' ), $this->create_offer( 0, 'quote-accepted' ), $this->create_order() ) as $order ) {
			self::assertNull( $this->get_button( $order ) );
		}

		$quote = $this->create_offer();
		$other = $this->create_offer();
		$this->leave_screen(); // It puts back the hooks from before the screen, without the filter below.
		$allow = static fn ( bool $enabled, \WC_Order $order ): bool => $enabled && $quote->get_id() !== $order->get_id();
		add_filter( 'woocommerce_email_enabled_tiparna_qrwc_customer_quote_ready', $allow, 10, 2 );
		try {
			self::assertNull( $this->get_button( $quote ) );
			self::assertNotNull( $this->get_button( $other ) );
		} finally {
			remove_filter( 'woocommerce_email_enabled_tiparna_qrwc_customer_quote_ready', $allow );
		}
	}

	public function test_nobody_sends_a_quote_without_its_own_link_or_the_right_to_edit_it(): void {
		$quote  = $this->create_offer();
		$button = $this->get_button( $quote );
		$second = $this->create_offer();
		$other  = $this->get_button( $second );
		self::assertNotNull( $other );
		$other->setAttribute( 'href', \str_replace( "quote_id={$second->get_id()}", "quote_id={$quote->get_id()}", (string) $other->getAttribute( 'href' ) ) );
		$this->take_emails();
		self::assertSame( 'died', $this->follow( $other ) );

		$this->leave_screen(); // It puts back the hooks from before the screen, without the filter below.
		$deny = static fn ( array $capabilities ): array => \array_fill_keys( array( 'edit_others_shop_orders', 'edit_shop_orders', 'edit_published_shop_orders' ), false ) + $capabilities;
		add_filter( 'user_has_cap', $deny );
		try {
			self::assertSame( 'died', $this->follow( $button ) );
		} finally {
			remove_filter( 'user_has_cap', $deny );
		}

		self::assertSame( array(), $this->take_emails() );
	}

	protected function get_button( \WC_Order $order ): ?\Dom\Element {
		$this->open_editor( $order );
		return $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $order )->querySelector( 'a[href*="action=tiparna_qrwc_send_quote"]' );
	}

	// Returns the address the link leads on to. The request ends with exit or a death, which the test replaces with a throw.
	protected function follow( ?\Dom\Element $button ): string {
		self::assertNotNull( $button );
		\parse_str( (string) wp_parse_url( (string) $button->getAttribute( 'href' ), \PHP_URL_QUERY ), $query );
		$_GET     = $query;
		$_REQUEST = $query;
		$leave    = static fn ( string $location ) => throw new \UnexpectedValueException( $location );
		$die      = static fn (): \Closure => static fn () => throw new \UnexpectedValueException( 'died' );
		add_filter( 'wp_redirect', $leave );
		add_filter( 'wp_die_handler', $die );

		try {
			do_action( 'admin_post_tiparna_qrwc_send_quote' );
			self::fail( 'The request went on.' );
		} catch ( \UnexpectedValueException $left ) {
			return $left->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $leave );
			remove_filter( 'wp_die_handler', $die );
		}
	}
}
