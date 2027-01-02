<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Quotes;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( \Tiparna_QRWC_Quote::class )]
final class QuoteTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use InterruptsHooksTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_validity_days', 'tiparna_qrwc_tracking_page', 'woocommerce_myaccount_view-quote_endpoint' );

	protected const array DATES = array( 'accepted', 'rejected', 'expired', 'cancelled' );

	#[DataProvider( 'storages' )]
	public function test_a_quote_saved_without_a_status_reads_back_as_a_new_request( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = new \Tiparna_QRWC_Quote();
		$quote->set_status( 'pending' ); // An order's status, which no quote takes.
		$quote->set_status( '' );
		$quote->set_billing_email( 'grace@example.com' );
		$id             = $quote->save();
		$this->orders[] = $id;

		$quote = tiparna_qrwc_get_quote( $id );

		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		self::assertSame( array( 'tiparna_shop_quote', 'quote-request', 'grace@example.com' ), array( $quote->get_type(), $quote->get_status( 'edit' ), $quote->get_billing_email() ) );
		self::assertFalse( $quote->needs_payment() );
	}

	public function test_a_quote_handed_over_as_an_object_keeps_what_is_not_saved_yet(): void {
		$quote = $this->create_quote();
		$quote->set_conditions( 'Half in advance.' );
		$new = new \Tiparna_QRWC_Quote();

		self::assertSame( $quote, tiparna_qrwc_get_quote( $quote ) );
		self::assertSame( $new, tiparna_qrwc_get_quote( $new ) );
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
			'a-second-prefix'       => array( 'quote-request', 'wc-quote-accepted', false ),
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
			$quote->set_date_expiring( new \DateTimeImmutable( '2099-01-15 23:30:00', new \DateTimeZone( 'America/New_York' ) ) );
			self::assertSame( '2099-01-16 04:30:00', $quote->get_meta( '_date_expiring' ) );
			self::assertSame( '2099-01-16T05:30:00+01:00', $quote->get_date( 'expiring' )?->format( 'c' ) );

			$quote->set_date_expiring( null );
			self::assertSame( array( true, '' ), array( $quote->meta_exists( '_date_expiring' ), $quote->get_meta( '_date_expiring' ) ) );
			self::assertNull( $quote->get_date( 'expiring' ) );
			self::assertFalse( $quote->has_ended() );
		} finally {
			remove_filter( 'pre_option_timezone_string', $timezone );
		}
	}

	// The days count from the day the quote goes to the customer, however long the request lay before.
	#[DataProvider( 'storages' )]
	public function test_a_quote_goes_to_the_customer_with_the_chosen_end_date_or_the_shops( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$default = \gmdate( 'Y-m-d H:i:s', current_datetime()->modify( '+10 days' )->setTime( 23, 59, 59 )->getTimestamp() );
		$rows    = array(
			'undecided'                  => array( '10', null, $default ),
			'undecided-without-default'  => array( '0', null, '' ),
			'no-end'                     => array( '10', '', '' ),
			'day-to-come'                => array( '10', '2099-01-15 22:59:59', '2099-01-15 22:59:59' ),
			'passed-day'                 => array( '10', '2020-01-15 22:59:59', $default ),
			'passed-day-without-default' => array( '0', '2020-01-15 22:59:59', '' ),
		);
		foreach ( $rows as $row => list( $days, $chosen, $expected ) ) {
			update_option( 'tiparna_qrwc_validity_days', $days );
			$quote = $this->create_quote();
			$quote->set_date_created( \time() - 3 * DAY_IN_SECONDS );
			if ( ! \is_null( $chosen ) ) {
				$quote->update_meta_data( '_date_expiring', $chosen );
			}

			$quote->save();

			self::assertSame( ! \is_null( $chosen ), tiparna_qrwc_get_quote( $quote->get_id() )?->meta_exists( '_date_expiring' ), $row );
			self::assertTrue( $quote->update_status( 'quote-waiting' ), $row );
			self::assertFalse( $quote->has_ended(), $row );

			$quote = tiparna_qrwc_get_quote( $quote->get_id() );
			self::assertSame( array( true, $expected ), array( $quote?->meta_exists( '_date_expiring' ), $quote?->get_meta( '_date_expiring' ) ), $row );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_a_waiting_quote_gets_no_end_date_by_being_saved_or_restored( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_quote( 'quote-waiting' );
		$id    = $quote->get_id();
		$quote->delete_meta_data( '_date_expiring' );
		$quote->set_status( 'quote-waiting' );
		$quote->save();
		$quote->delete();
		self::assertTrue( tiparna_qrwc_get_quote( $id )?->untrash() );

		self::assertFalse( tiparna_qrwc_get_quote( $id )?->meta_exists( '_date_expiring' ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_conditions_keep_their_lines_and_can_be_emptied( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_quote();
		self::assertSame( '', $quote->get_conditions() );

		foreach ( array( "Half in advance.\nThe rest on delivery.", '' ) as $conditions ) {
			$quote->set_conditions( $conditions );
			$quote->save();
			self::assertSame( $conditions, tiparna_qrwc_get_quote( $quote->get_id() )?->get_conditions() );
		}
	}

	// A quote is an offer, so a coupon that can be used once is still there for the order.
	#[DataProvider( 'storages' )]
	public function test_a_coupon_on_a_quote_does_not_count_as_used( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$coupon = new \WC_Coupon();
		$coupon->set_code( 'tiparna-qrwc-once' );
		$coupon->set_usage_limit( 1 );
		$coupon->save();
		$uses = static fn (): int => new \WC_Coupon( $coupon->get_id() )->get_usage_count();

		try {
			foreach ( array( 'auto-draft', 'quote-request' ) as $status ) {
				$quote = $this->create_quote( $status );
				self::assertTrue( $quote->apply_coupon( new \WC_Coupon( 'tiparna-qrwc-once' ) ) );
				self::assertSame( array( 'tiparna-qrwc-once' ), tiparna_qrwc_get_quote( $quote->get_id() )?->get_coupon_codes() );
				self::assertSame( 0, $uses() );
				foreach ( array( 'quote-waiting', 'quote-rejected', 'quote-cancelled', 'quote-request' ) as $next ) {
					self::assertTrue( $quote->update_status( $next ) );
					self::assertSame( 0, $uses() );
				}
			}

			$order = $this->create_order();
			self::assertTrue( $order->apply_coupon( new \WC_Coupon( 'tiparna-qrwc-once' ) ) );
			self::assertSame( 1, $uses() );
			self::assertFalse( has_filter( 'woocommerce_update_coupon_usage_invalid_statuses' ) );

			self::assertTrue( $quote->remove_coupon( 'tiparna-qrwc-once' ) );
			self::assertSame( 1, $uses() );
		} finally {
			$coupon->delete( true );
		}
	}

	public static function parts_of_an_offer(): array {
		$item = static fn ( \Closure $change, string $type = 'line_item' ): \Closure => static fn ( \Tiparna_QRWC_Quote $quote ): array => \array_map( $change, $quote->get_items( $type ) );

		return array(
			'quantity'          => array( $item( static fn ( \WC_Order_Item_Product $item ) => $item->set_quantity( 2 ) ), true ),
			'line-total'        => array( $item( static fn ( \WC_Order_Item_Product $item ) => $item->set_total( '250.24' ) ), true ),
			'line-tax'          => array(
				$item(
					static fn ( \WC_Order_Item_Product $item ) => $item->set_taxes(
						array(
							'subtotal' => array( 7 => '57.29' ),
							'total'    => array( 7 => '47.56' ),
						)
					)
				),
				true,
			),
			'line-name'         => array( $item( static fn ( \WC_Order_Item_Product $item ) => $item->set_name( 'Motor' ) ), true ),
			'line-subtotal'     => array( $item( static fn ( \WC_Order_Item_Product $item ) => $item->set_subtotal( '301.6' ) ), true ),
			'line-product'      => array( $item( static fn ( \WC_Order_Item_Product $item ) => $item->set_props( array( 'product_id' => 0 ) ) ), true ),
			'fee'               => array( $item( static fn ( \WC_Order_Item_Fee $item ) => $item->set_total( '21' ), 'fee' ), true ),
			'shipping-method'   => array( $item( static fn ( \WC_Order_Item_Shipping $item ) => $item->set_method_title( 'Pick-up' ), 'shipping' ), true ),
			'coupon'            => array( $item( static fn ( \WC_Order_Item_Coupon $item ) => $item->set_discount( '51.26' ), 'coupon' ), true ),
			'line-meta'         => array( $item( static fn ( \WC_Order_Item_Product $item ) => $item->update_meta_data( 'Colour', 'Red' ) ), true ),
			'new-line'          => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->add_item( new \WC_Order_Item_Fee() ), true ),
			'removed-line'      => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->remove_order_items( 'shipping' ), true ),
			'total'             => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_total( '333.34' ), true ),
			'currency'          => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_currency( 'EUR' ), true ),
			'tax-in-the-prices' => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_prices_include_tax( false ), true ),
			'customer'          => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_customer_id( 1 ), true ),
			'billing-address'   => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_billing_city( 'Berlin' ), true ),
			'shipping-address'  => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_shipping_city( 'Berlin' ), true ),
			'conditions'        => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_conditions( 'All in advance.' ), true ),
			'end-date'          => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_date_expiring( new \DateTimeImmutable( '2099-01-01' ) ), true ),
			'note'              => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->add_order_note( 'Called the customer.', 1 ), false ),
			'other-meta'        => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->update_meta_data( '_acme_seen', '1' ), false ),
			'nothing'           => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_date_modified( \time() + 60 ), false ),
		);
	}

	// What a customer accepts is what the page showed, so each part they agree to changes the hash and nothing else does.
	#[DataProvider( 'parts_of_an_offer' )]
	public function test_the_hash_of_an_offer_changes_with_each_of_its_parts_alone( \Closure $change, bool $expected ): void {
		$this->use_storage( true, false );
		$quote  = $this->create_offer();
		$before = $quote->get_offer_hash();
		self::assertSame( $before, tiparna_qrwc_get_quote( $quote->get_id() )?->get_offer_hash() );

		$change( $quote );
		$quote->save();
		wp_cache_flush();

		self::assertSame( $expected, tiparna_qrwc_get_quote( $quote->get_id() )?->get_offer_hash() !== $before );
	}

	// The form to cancel a request holds it too, and a customer who knew how it is made could try one amount after the other until it fits.
	public function test_the_hash_of_an_offer_cannot_be_made_without_the_sites_secret(): void {
		$quote  = $this->create_offer( 0, 'quote-request' );
		$hash   = $quote->get_offer_hash();
		$secret = static fn (): string => 'another secret';
		add_filter( 'salt', $secret );
		try {
			self::assertNotSame( $hash, $quote->get_offer_hash() );
		} finally {
			remove_filter( 'salt', $secret );
		}
	}

	// Staff can mistype an address, and the link sent there would go on showing the customer's name, address and prices to a stranger.
	#[DataProvider( 'storages' )]
	public function test_a_quotes_link_stops_working_once_its_email_address_changes( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$rows = array(
			'another-address'  => array( 'grace@example.com', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_billing_email( 'hopper@example.com' ), true ),
			'removed-address'  => array( 'grace@example.com', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_billing_email( '' ), true ),
			'first-address'    => array( '', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_billing_email( 'grace@example.com' ), false ),
			'capital-letters'  => array( 'grace@example.com', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_billing_email( 'Grace@Example.com' ), false ),
			'postal-address'   => array( 'grace@example.com', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_billing_city( 'Berlin' ), false ),
			'customer-account' => array( 'grace@example.com', static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_customer_id( 1 ), false ),
		);
		foreach ( $rows as $row => list( $email, $change, $expected ) ) {
			$quote = $this->create_quote( 'quote-waiting' );
			$quote->set_billing_email( $email );
			$quote->save();
			$key = $quote->get_order_key();

			$quote = tiparna_qrwc_get_quote( $quote->get_id() );
			$change( $quote );
			$quote->save();
			wp_cache_flush();

			$stored = tiparna_qrwc_get_quote( $quote->get_id() );
			self::assertSame( array( ! $expected, true ), array( $stored?->key_is_valid( $key ), $stored?->key_is_valid( $quote->get_order_key() ) ), $row );
			self::assertStringStartsWith( 'wc_order_', $quote->get_order_key(), $row );
		}
	}

	// The email about a change of status goes out during the save.
	#[DataProvider( 'storages' )]
	public function test_a_quote_sent_together_with_its_new_email_address_goes_out_with_the_new_link( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote    = $this->create_quote();
		$key      = $quote->get_order_key();
		$urls     = array();
		$listener = static function ( \Tiparna_QRWC_Quote $sent ) use ( &$urls ): void {
			$urls[] = array( $sent->get_view_order_url(), tiparna_qrwc_get_quote( $sent->get_id() )?->get_view_order_url() );
		};
		add_action( 'quote_requests_for_woocommerce/quote/status_changed', $listener );

		try {
			$quote->set_billing_email( 'hopper@example.com' );
			$quote->update_status( 'quote-waiting' );
		} finally {
			remove_action( 'quote_requests_for_woocommerce/quote/status_changed', $listener );
		}

		$url = tiparna_qrwc_get_quote( $quote->get_id() )?->get_view_order_url();
		self::assertSame( array( array( $url, $url ) ), $urls );
		self::assertStringNotContainsString( $key, (string) $url );
	}

	// WooCommerce fills an empty address from the customer's account while it saves.
	public function test_a_quotes_link_stays_where_its_account_gives_back_the_email_address_staff_removed(): void {
		$user  = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_quote( 'quote-waiting' );
		$quote->set_customer_id( $user );
		$quote->set_billing_email( 'grace@example.org' );
		$quote->save();
		$key = $quote->get_order_key();

		$quote->set_billing_email( '' );
		$quote->save();

		self::assertSame( array( 'grace@example.org', $key ), array( $quote->get_billing_email(), $quote->get_order_key() ) );
	}

	public static function quotes_with_a_new_email_address(): array {
		$note = 'The email address changed, so the link sent before no longer works.';
		$sent = 'Email "Quote ready" sent.';

		return array(
			'waiting'                    => array( 'quote-waiting', 0, 0, null, array( "$note Send the quote again.", $sent ) ),
			'declined'                   => array( 'quote-rejected', 0, 0, null, array( $note ) ),
			'not-sent-yet'               => array( 'quote-request', 0, 0, null, array() ),
			'sent-with-the-same-save'    => array( 'quote-rejected', 0, 0, 'quote-waiting', array( $sent, 'Quote status changed from Rejected by customer to Waiting on customer.' ) ),
			'seen-in-the-account-alone'  => array( 'quote-waiting', 1, 1, null, array( $sent ) ),
			'moved-to-an-account'        => array( 'quote-waiting', 0, 1, null, array( "$note Send the quote again.", $sent ) ),
			'account-without-quote-page' => array( 'quote-waiting', 1, 1, null, array( "$note Send the quote again.", $sent ), '' ),
		);
	}

	#[DataProvider( 'quotes_with_a_new_email_address' )]
	public function test_staff_learn_that_a_customers_link_stopped_working( string $status, int $customer_id, int $new_customer_id, ?string $next, array $expected, string $endpoint = 'view-quote' ): void {
		update_option( 'woocommerce_myaccount_view-quote_endpoint', $endpoint );
		$quote = $this->create_quote( $status );
		$quote->set_customer_id( $customer_id );
		$quote->save();

		$quote->set_customer_id( $new_customer_id );
		$quote->set_billing_email( 'hopper@example.com' );
		if ( ! \is_null( $next ) ) {
			$quote->set_status( $next );
		}

		$quote->save();
		$quote->save();

		self::assertSame( $expected, \array_column( wc_get_order_notes( array( 'order_id' => $quote->get_id() ) ), 'content' ) );
	}

	public function test_staff_read_nothing_of_a_new_email_address_that_was_not_stored(): void {
		$quote = $this->create_quote( 'quote-waiting' );
		$quote->set_billing_email( 'hopper@example.com' );

		self::interrupt( 'woocommerce_before_order_object_save', static fn () => throw new \RuntimeException( 'No.' ), static fn (): int => $quote->save() );

		self::assertSame( array( "Error saving order ID {$quote->get_id()}. No.", 'Email "Quote ready" sent.' ), \array_column( wc_get_order_notes( array( 'order_id' => $quote->get_id() ) ), 'content' ) );
	}

	public function test_a_quotes_address_is_the_accounts_page_or_the_shops_page_with_its_key(): void {
		$guest   = $this->create_offer();
		$account = $this->create_offer( 1 );
		$page    = (string) get_permalink( (int) get_option( 'tiparna_qrwc_tracking_page' ) );
		$linked  = static fn ( \Tiparna_QRWC_Quote $quote ): string => add_query_arg(
			array(
				'quote_id'  => $quote->get_id(),
				'quote_key' => $quote->get_order_key(),
			),
			$page
		);
		self::assertNotSame( '', $page );

		self::assertSame( $linked( $guest ), $guest->get_view_order_url() );
		self::assertSame( wc_get_endpoint_url( 'view-quote', (string) $account->get_id(), wc_get_page_permalink( 'myaccount' ) ), $account->get_view_order_url() );

		update_option( 'woocommerce_myaccount_view-quote_endpoint', '' );
		self::assertSame( $linked( $account ), $account->get_view_order_url() );

		update_option( 'tiparna_qrwc_tracking_page', '' );
		self::assertSame( '', $account->get_view_order_url() );
	}

	// WooCommerce moves stock when an order changes its status and when staff change its items.
	#[DataProvider( 'storages' )]
	public function test_no_quote_moves_stock_in_any_status( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '20' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 10 );
		$product->save();
		$stock = static fn (): int|float|null => wc_get_product( $product->get_id() )->get_stock_quantity();
		self::assertTrue( wc_get_product( $product->get_id() )->managing_stock() );

		try {
			$quote   = $this->create_quote();
			$item_id = $quote->add_product( $product, 2 );
			$quote->update_meta_data( '_accepted_order_id', '1' );
			$quote->save();
			foreach ( array( 'quote-request', 'quote-waiting', 'quote-expired', 'quote-waiting', 'quote-rejected', 'quote-cancelled', 'quote-waiting', 'quote-accepted' ) as $step => $status ) {
				$quote = tiparna_qrwc_get_quote( $quote->get_id() );
				self::assertTrue( 'quote-request' === $status || $quote?->update_status( $status ) );
				self::assertSame( 10, $stock(), "$status by its change" );

				wc_save_order_items(
					$quote->get_id(),
					array(
						'order_item_id'  => array( $item_id ),
						'order_item_qty' => array( $item_id => (string) ( 3 + $step ) ),
						'line_total'     => array( $item_id => '60' ),
						'line_subtotal'  => array( $item_id => '60' ),
					)
				);
				self::assertSame( 3 + $step, tiparna_qrwc_get_quote( $quote->get_id() )?->get_item( $item_id )?->get_quantity(), $status );
				self::assertSame( 10, $stock(), "$status by its items" );
			}

			tiparna_qrwc_get_quote( $quote->get_id() )?->delete();
			self::assertSame( 10, $stock() );
		} finally {
			$product->delete( true );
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
		self::assertSame( array( 'Email "Quote ready" sent.', 'Sent by email. Quote status changed from New request to Waiting on customer.' ), \array_column( wc_get_order_notes( array( 'order_id' => $id ) ), 'content' ) );
	}

	public function test_a_filter_that_takes_statuses_away_neither_reopens_an_accepted_quote_nor_leaves_a_new_one_without(): void {
		$accepted = $this->create_quote( 'quote-accepted' );
		add_filter( 'quote_requests_for_woocommerce/quote/statuses', '__return_empty_array' );

		try {
			self::assertFalse( $accepted->update_status( 'quote-request' ) );
			self::assertSame( 'quote-request', $this->create_quote()->get_status() );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote/statuses', '__return_empty_array' );
		}
	}

	// WooCommerce's editor sets the status it read, also where the quote's fields alone changed.
	#[DataProvider( 'storages' )]
	public function test_a_quote_keeps_the_status_of_a_plugin_that_is_gone( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$add = static fn ( array $statuses ): array => $statuses + array( 'wc-quote-workshop' => 'In the workshop' );
		add_filter( 'quote_requests_for_woocommerce/quote/statuses', $add );

		$quote = $this->create_quote( 'quote-workshop' );
		remove_filter( 'quote_requests_for_woocommerce/quote/statuses', $add );

		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		$quote?->set_status( 'wc-quote-workshop', '', true );
		$quote?->save();

		self::assertSame( 'quote-workshop', tiparna_qrwc_get_quote( $quote?->get_id() ?? 0 )?->get_status( 'edit' ) );
	}

	public function test_a_filter_opens_and_closes_a_change(): void {
		$quote  = $this->create_quote();
		$invert = static fn ( bool $can_change, string $status, \Tiparna_QRWC_Quote $changed ): bool => $quote->get_id() === $changed->get_id() && 'quote-expired' === $status;
		add_filter( 'quote_requests_for_woocommerce/quote/can_change_status', $invert, 10, 3 );

		try {
			self::assertFalse( $quote->update_status( 'quote-waiting' ) );
			self::assertTrue( $quote->update_status( 'quote-expired' ) );
			self::assertSame( 'quote-request', $this->create_quote()->get_status() ); // A new quote needs one status to be stored with.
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

	// Another plugin can store the status itself, which records none to restore, and a quote can go to the trash before its first save or with a status of a plugin that is gone.
	public function test_a_quote_in_the_trash_without_a_quotes_status_to_restore_comes_back_as_an_order_does(): void {
		$this->use_storage( true, false );
		$quote   = $this->create_quote( 'quote-waiting' );
		$draft   = $this->create_quote( 'auto-draft' );
		$trashed = array( $quote->get_id(), $draft->get_id() );
		self::assertTrue( $quote->update_status( 'trash' ) );
		$draft->delete();

		foreach ( $trashed as $id ) {
			self::assertTrue( tiparna_qrwc_get_quote( $id )?->untrash() );
			$restored = tiparna_qrwc_get_quote( $id );
			self::assertSame( 'pending', $restored?->get_status() );
			self::assertTrue( $restored->update_status( 'quote-request' ) );
		}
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
		$copy = tiparna_qrwc_get_quote( $quote?->get_id() );
		$this->use_storage( true, true ); // The clean-up deletes the quote from both storages.
		wp_cache_flush();

		return $copy;
	}

	protected function dates( ?\Tiparna_QRWC_Quote $quote ): array {
		return \array_map( static fn ( string $type ): bool => ! \is_null( $quote?->get_date( $type ) ), \array_combine( self::DATES, self::DATES ) );
	}

	protected function only( string $status ): array {
		return \array_map( static fn ( string $type ): bool => "quote-$type" === $status, \array_combine( self::DATES, self::DATES ) );
	}
}
