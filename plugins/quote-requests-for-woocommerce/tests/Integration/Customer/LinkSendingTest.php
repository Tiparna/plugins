<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Customer;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Customer\LinkSending;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( LinkSending::class )]
final class LinkSendingTest extends TestCase {
	use CreatesOffersTrait;
	use RecordsEmailsTrait;
	use VisitsQuotesTrait;

	#[After]
	protected function forget_the_limits(): void {
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}wc_rate_limits WHERE rate_limit_key LIKE 'tiparna%'" );
		wp_cache_flush();
	}

	public static function quotes(): array {
		return array(
			'offer'   => array( 'quote-waiting', 'admin', 'tiparna_qrwc_customer_quote_ready' ),
			'request' => array( 'quote-request', 'checkout', 'tiparna_qrwc_customer_request_received' ),
		);
	}

	#[DataProvider( 'quotes' )]
	public function test_a_visitor_by_number_has_the_link_sent_to_the_address_on_the_quote_once_in_ten_minutes( string $status, string $origin, string $email ): void {
		foreach ( self::storages() as $storage => list( $hpos, $sync ) ) {
			$this->delete_orders_and_restore_storage();
			$this->forget_the_limits();
			$this->use_storage( $hpos, $sync );
			$quote = $this->create_offer( 0, $status );
			$quote->set_created_via( $origin );
			$quote->save();
			$this->take_emails();
			$fields = $this->get_button_fields( $quote );

			self::assertSame( array( $email, 'grace@example.com' ), $this->press( array( 'quote_email' => 'GRACE@example.com' ) + $fields )[0] ?? null, $storage );
			$said = wc_get_notices();
			self::assertCount( 1, $said['success'] ?? array(), $storage );
			self::assertSame( array(), $this->press( $fields ), $storage );
			self::assertSame( $said, wc_get_notices(), $storage );
			$limits = $GLOBALS['wpdb']->get_col( $GLOBALS['wpdb']->prepare( "SELECT rate_limit_expiry FROM {$GLOBALS['wpdb']->prefix}wc_rate_limits WHERE rate_limit_key = %s", 'tiparna_qrwc_link_' . \md5( 'grace@example.com' ) ) );
			self::assertEqualsWithDelta( \time() + 600, (int) ( $limits[0] ?? 0 ), 30, $storage );
		}
	}

	// Anybody can make a quote for anybody's address by sending a request.
	public function test_the_limit_holds_for_all_quotes_of_an_address(): void {
		$first  = $this->create_offer();
		$second = $this->create_offer();
		$this->take_emails();

		self::assertCount( 1, $this->press( $this->get_button_fields( $first ) ) );
		self::assertSame( array(), $this->press( $this->get_button_fields( $second ) ) );
	}

	public function test_nothing_goes_out_for_a_quote_the_visitor_does_not_know_or_must_log_in_for(): void {
		$quote   = $this->create_offer();
		$account = $this->create_offer( 1 );
		$ended   = $this->create_offer( 0, 'quote-rejected' );
		$fields  = $this->get_button_fields( $quote );
		$this->take_emails();

		foreach ( array(
			'other-address' => array( 'quote_email' => 'mallory@example.com' ),
			'no-address'    => array( 'quote_email' => '' ),
			'list'          => array( 'quote_email' => array( 'grace@example.com' ) ),
			'account'       => array( 'quote_id' => (string) $account->get_id() ),
			'declined'      => array( 'quote_id' => (string) $ended->get_id() ),
		) as $row => $change ) {
			self::assertSame( array(), $this->press( $change + $fields ), $row );
		}
	}

	public function test_the_page_offers_no_link_where_its_email_is_switched_off(): void {
		$quote = $this->create_offer();
		add_filter( 'woocommerce_email_enabled_tiparna_qrwc_customer_quote_ready', '__return_false' );
		try {
			self::assertNull( $this->look_up( (string) $quote->get_id(), 'grace@example.com' )->querySelector( 'button[name="tiparna_qrwc_send_link"]' ) );
		} finally {
			remove_filter( 'woocommerce_email_enabled_tiparna_qrwc_customer_quote_ready', '__return_false' );
		}
	}

	protected function get_button_fields( \Tiparna_QRWC_Quote $quote ): array {
		$button = $this->look_up( (string) $quote->get_id(), 'grace@example.com' )->querySelector( 'button[name="tiparna_qrwc_send_link"]' );
		self::assertNotNull( $button );
		self::assertSame( 'post', $button->closest( 'form' )?->getAttribute( 'method' ) );
		return array( 'tiparna_qrwc_send_link' => (string) $button->getAttribute( 'value' ) ) + $this->get_fields( $button->closest( 'form' ) );
	}

	protected function press( array $fields ): array {
		wc_clear_notices();
		$_POST = wp_slash( $fields );
		$this->run_hooked( 'template_redirect', LinkSending::class );
		$_POST = array();
		return $this->take_emails();
	}
}
