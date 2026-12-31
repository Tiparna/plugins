<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\CustomerAnswers;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( CustomerAnswers::class )]
final class CustomerAnswersTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;
	use VisitsQuotesTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_require_decline_reason' );

	protected const string BUTTON = 'tiparna_qrwc_answer';

	#[DataProvider( 'storages' )]
	public function test_accepting_with_the_link_leads_to_the_payment_of_the_new_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote  = $this->create_offer();
		$fields = $this->get_answer( $this->visit_with_key( $quote ), 'accept' );

		$location = $this->send( $fields );

		$order = tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order();
		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( $order->get_checkout_payment_url(), $location );
		self::assertSame( $location, $this->send( $fields ) ); // A second click.
		self::assertCount( 1, self::get_orders_from( $quote ) );
	}

	public function test_accepting_a_quote_with_nothing_to_pay_leads_to_the_received_order(): void {
		$quote = $this->create_quote( 'quote-waiting' );
		$quote->remove_order_items();
		$quote->calculate_totals();

		$location = $this->send( $this->get_answer( $this->visit_with_key( $quote ), 'accept' ) );

		$order = tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order();
		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( $order->get_checkout_order_received_url(), $location );
	}

	// WooCommerce does not load its notices there.
	public function test_the_form_sent_to_an_admin_page_breaks_no_request(): void {
		$answer = self::request( 'echo did_action( "wp_loaded" );', '--context=admin', '--exec=$_POST = array( "tiparna_qrwc_answer" => "accept", "quote_id" => "1" );' );

		self::assertSame( array( 0, '1' ), array( $answer['status'], $answer['last'] ), $answer['output'] );
	}

	public static function forgeries(): array {
		return array(
			'no-nonce'                  => array( false, 'nobody', '_wpnonce', null ),
			'wrong-nonce'               => array( false, 'nobody', '_wpnonce', 'wrong' ),
			'wrong-key'                 => array( false, 'nobody', 'quote_key', 'wc_order_another' ),
			'no-key'                    => array( false, 'nobody', 'quote_key', null ),
			'empty-key'                 => array( false, 'nobody', 'quote_key', '' ),
			'no-offer'                  => array( false, 'nobody', 'offer_hash', null ),
			'empty-offer'               => array( false, 'nobody', 'offer_hash', '' ),
			'account-without-its-login' => array( true, 'nobody', '', null ),
			'account-as-another-login'  => array( true, 'other', '', null ),
		);
	}

	// Each row starts from a complete form and changes one thing, with a nonce of the visitor's own where the nonce is not the point.
	#[DataProvider( 'forgeries' )]
	public function test_an_answer_needs_the_key_the_login_the_nonce_and_the_offer( bool $has_account, string $visitor, string $field, ?string $value ): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$other = $this->create_user( 'mallory', 'customer' );
		$user  = 'other' === $visitor ? $other : 0;

		foreach ( array( 'accept', 'reject', 'cancel' ) as $answer ) {
			$status = 'cancel' === $answer ? 'quote-request' : 'quote-waiting';
			$quote  = $this->create_offer( $has_account ? $owner : 0, $status );
			$quote->set_created_via( 'cancel' === $answer ? 'checkout' : 'admin' );
			$quote->save();
			$fields = $this->get_answer( $this->visit_with_key( $quote, $has_account ? $owner : 0 ), $answer );
			wp_set_current_user( $user );
			$fields['_wpnonce'] = wp_create_nonce( "tiparna-qrwc-answer-{$quote->get_id()}" );
			if ( '' !== $field ) {
				$fields[ $field ] = $value;
			}

			self::assertNull( $this->send( \array_filter( $fields, 'is_string' ), $user ) );
			self::assertCount( 1, $this->get_errors(), $answer );
			self::assertSame( $status, tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
			self::assertSame( array(), self::get_orders_from( $quote ) );
		}
	}

	public function test_an_account_answers_its_own_quote(): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_offer( $owner );

		$location = $this->send( $this->get_answer( $this->visit_with_key( $quote, $owner ), 'reject' ), $owner );

		self::assertSame( 'quote-rejected', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( $quote->get_view_order_url(), $location );
	}

	// Mail scanners and previews open links, and nothing they open may answer.
	public function test_opening_a_link_answers_nothing(): void {
		$quote  = $this->create_offer();
		$fields = $this->get_answer( $this->visit_with_key( $quote ), 'accept' );

		self::assertNull( $this->send( $fields, 0, 'GET' ) );
		self::assertSame( array(), $this->get_errors() );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}

	public function test_a_customer_who_saw_other_amounts_is_shown_the_new_ones_and_accepts_those(): void {
		$quote  = $this->create_offer();
		$fields = $this->get_answer( $this->visit_with_key( $quote ), 'accept' );
		$quote->set_total( '444.44' );
		$quote->save();

		self::assertNull( $this->send( $fields ) );
		self::assertSame( array( 'This quote has changed since you opened it. Please check it again.' ), $this->get_errors() );
		self::assertSame( array(), self::get_orders_from( $quote ) );

		$page = $this->visit_with_key( $quote );
		self::assertStringContainsString( 'This quote has changed since you opened it.', self::text( $page->body ) );
		self::assertStringContainsString( '444.44', self::text( $page->body ) );
		self::assertNotNull( $this->send( $this->get_answer( $page, 'accept' ) ) );
		self::assertSame( '444.44', tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order()?->get_total() );
	}

	public function test_declining_takes_a_reason_and_needs_one_where_the_shop_says_so(): void {
		update_option( 'tiparna_qrwc_require_decline_reason', 'yes' );
		$quote  = $this->create_offer();
		$page   = $this->visit_with_key( $quote );
		$fields = $this->get_answer( $page, 'reject' );
		self::assertTrue( $page->querySelector( 'textarea[name="reason"]' )?->hasAttribute( 'required' ) );

		self::assertNull( $this->send( array( 'reason' => " \n " ) + $fields ) );
		self::assertSame( array( 'Please tell us why you decline this quote.' ), $this->get_errors() );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );

		self::assertSame( $quote->get_view_order_url(), $this->send( array( 'reason' => "It's too <b>much</b>." ) + $fields ) );
		self::assertSame( 'quote-rejected', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertStringContainsString( 'Reason given: It&#039;s too much.', \implode( ' ', \array_column( wc_get_order_notes( array( 'order_id' => $quote->get_id() ) ), 'content' ) ) );

		update_option( 'tiparna_qrwc_require_decline_reason', 'no' );
		$quote = $this->create_offer();
		$page  = $this->visit_with_key( $quote );
		self::assertFalse( $page->querySelector( 'textarea[name="reason"]' )?->hasAttribute( 'required' ) );
		self::assertNotNull( $this->send( $this->get_answer( $page, 'reject' ) ) );
	}

	public function test_a_customer_cancels_only_a_request_of_their_own_that_is_still_one(): void {
		$request = $this->create_offer( 0, 'quote-request' );
		$request->set_created_via( 'checkout' );
		$request->save();
		$fields = $this->get_answer( $this->visit_with_key( $request ), 'cancel' );

		$waiting                = $this->create_offer();
		$forged                 = $this->get_answer( $this->visit_with_key( $waiting ), 'accept' );
		$forged[ self::BUTTON ] = 'cancel';
		self::assertNull( $this->send( $forged ) );
		self::assertCount( 1, $this->get_errors() );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $waiting->get_id() )?->get_status() );

		self::assertSame( $request->get_view_order_url(), $this->send( $fields ) );
		self::assertSame( 'quote-cancelled', tiparna_qrwc_get_quote( $request->get_id() )?->get_status() );
	}

	public function test_an_unknown_answer_changes_nothing(): void {
		$quote                  = $this->create_offer();
		$fields                 = $this->get_answer( $this->visit_with_key( $quote ), 'accept' );
		$fields[ self::BUTTON ] = 'delete';

		self::assertNull( $this->send( $fields ) );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}

	// A quote that was never sent reads as one that is not there, also to who has its key.
	public function test_a_quote_the_customer_cannot_see_takes_no_answer(): void {
		$quote  = $this->create_offer();
		$fields = $this->get_answer( $this->visit_with_key( $quote ), 'reject' );
		$quote->update_status( 'quote-request' );

		foreach ( array( 'reject', 'cancel' ) as $answer ) {
			self::assertNull( $this->send( array( self::BUTTON => $answer ) + $fields ) );
			self::assertStringStartsWith( 'We could not find this quote.', $this->get_errors()[0] ?? '' );
			self::assertSame( 'quote-request', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		}
	}
}
