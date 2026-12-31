<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\MetaBox;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

// The form builds a quote's fields once per request, so each case takes a quote of its own.
#[CoversClass( MetaBox::class )]
final class MetaBoxTest extends TestCase {
	use CreatesQuotesTrait;
	use OpensScreensTrait;
	use RecordsMessagesTrait;
	use RestoresOptionsTrait;

	protected const string FORM = 'tiparna_qrwc_terms';

	protected const array OPTIONS = array( 'tiparna_qrwc_validity_days', 'timezone_string' );

	protected int $sent = 0;

	#[Before]
	protected function prepare_shop(): void {
		update_option( 'tiparna_qrwc_validity_days', '10' );
		update_option( 'timezone_string', 'Europe/Berlin' );
		add_action( 'quote_requests_for_woocommerce/quote/status_changed', array( $this, 'count_sent' ), 10, 2 );
	}

	#[After]
	protected function stop_counting(): void {
		remove_action( 'quote_requests_for_woocommerce/quote/status_changed', array( $this, 'count_sent' ) );
	}

	public function count_sent( \Tiparna_QRWC_Quote $quote, string $status ): void {
		$this->sent += 'quote-waiting' === $status ? 1 : 0;
	}

	#[DataProvider( 'storages' )]
	public function test_the_terms_are_a_box_of_a_quotes_editor_and_not_of_an_orders( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );

		self::assertSame( 'Terms', $this->get_boxes( $this->create_quote() )[ self::FORM ]['title'] ?? null );
		self::assertArrayNotHasKey( self::FORM, $this->get_boxes( $this->create_order() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_box_offers_the_end_dates_a_quote_can_have_now( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$labels = array(
			'default' => '10 days from the day it goes to the customer',
			'none'    => 'No end date',
			'date'    => 'Until the end of this day',
		);

		$new = $this->render_terms( $this->create_quote( 'auto-draft' ) );
		self::assertSame( $labels, self::get_choices( $new ) );
		self::assertSame( 'default', self::get_checked( $new ) );

		// Once it went out, there is no such day to count from.
		$sent = $this->create_quote( 'quote-waiting' );
		$sent->set_date_expiring( new \DateTimeImmutable( '2099-01-15 23:30:00 UTC' ) ); // A time of day, as v1 and other plugins give one.
		$sent->save();
		$box = $this->render_terms( $sent );
		self::assertSame( array( 'none', 'date' ), \array_keys( self::get_choices( $box ) ) );
		self::assertSame( 'date', self::get_checked( $box ) );
		self::assertSame( '2099-01-16', $box->querySelector( 'input[type="date"]' )?->getAttribute( 'value' ) );
		self::assertStringContainsString( 'As saved, the quote ends on January 16, 2099 at 12:30 am.', self::text( $box->body ) );

		$sent->set_date_expiring( new \DateTimeImmutable( '2099-01-15 22:59:59 UTC' ) );
		$sent->save();
		self::assertStringNotContainsString( 'As saved', self::text( $this->render_terms( $sent )->body ) );

		$endless = $this->create_quote();
		$endless->update_meta_data( '_date_expiring', '' );
		$endless->save();
		self::assertSame( 'none', self::get_checked( $this->render_terms( $endless ) ) );

		$box = $this->render_terms( $this->create_quote() );
		self::assertSame( current_datetime()->modify( '+10 days' )->format( 'Y-m-d' ), $box->querySelector( 'input[type="date"]' )?->getAttribute( 'value' ) );
		self::assertSame( '9999-12-30', $box->querySelector( 'input[type="date"]' )?->getAttribute( 'max' ) );

		update_option( 'tiparna_qrwc_validity_days', '0' );
		$box = $this->render_terms( $this->create_quote() );
		self::assertSame( array( 'none', 'date' ), \array_keys( self::get_choices( $box ) ) );
		self::assertSame( 'none', self::get_checked( $box ) );
	}

	public function test_another_plugin_can_lock_the_end_date(): void {
		$lock = static fn ( array $fields ): array => \array_map( static fn ( array $field ): array => '_date_expiring' === $field['id'] ? array( 'custom_attributes' => array( 'disabled' => 'disabled' ) ) + $field : $field, $fields );
		add_filter( 'quote_requests_for_woocommerce/object_form/fields', $lock );

		try {
			$box = $this->render_terms( $this->create_quote() );
			self::assertCount( 0, $box->querySelectorAll( 'input:not([disabled]):not([type="hidden"])' ) );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/object_form/fields', $lock );
		}
	}

	public function test_a_stored_time_of_day_is_named_in_the_sites_language(): void {
		$quote = $this->create_quote();
		$quote->set_date_expiring( new \DateTimeImmutable( '2099-01-15 11:00:00 UTC' ) );
		$quote->save();
		$month                             = $GLOBALS['wp_locale']->month['01'];
		$GLOBALS['wp_locale']->month['01'] = 'janvier';

		try {
			self::assertStringContainsString( 'As saved, the quote ends on janvier 15, 2099 at 12:00 pm.', self::text( $this->render_terms( $quote )->body ) );
		} finally {
			$GLOBALS['wp_locale']->month['01'] = $month;
		}
	}

	#[DataProvider( 'storages' )]
	public function test_the_form_stores_the_choice_and_the_conditions( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$conditions = "Half in advance.\nThe rest \"on delivery\".";

		$dated = $this->submit_terms( $this->create_quote(), 'date', '2099-01-15', $conditions );
		self::assertSame( '2099-01-15 22:59:59', $dated?->get_meta( '_date_expiring' ) );
		self::assertSame( $conditions, $dated->get_conditions() );
		self::assertSame( '2099-07-15 21:59:59', $this->submit_terms( $this->create_quote(), 'date', '2099-07-15' )?->get_meta( '_date_expiring' ) );

		$endless = $this->submit_terms( $this->create_dated(), 'none' );
		self::assertSame( array( true, '' ), array( $endless?->meta_exists( '_date_expiring' ), $endless?->get_meta( '_date_expiring' ) ) );

		$undecided = $this->submit_terms( $this->create_dated(), 'default' );
		self::assertFalse( $undecided?->meta_exists( '_date_expiring' ) );
		self::assertSame( array(), $this->get_messages() );
	}

	// A quote that v1 or another plugin gave a time of day, or whose day has passed, is saved again for other reasons.
	#[DataProvider( 'storages' )]
	public function test_a_day_nobody_changed_keeps_its_time_of_day( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		foreach ( array( '2099-01-15 09:30:00', '2020-01-15 09:30:00' ) as $stored ) {
			$quote = $this->create_quote( 'quote-expired' );
			$quote->update_meta_data( '_date_expiring', $stored );
			$quote->save();

			$quote = $this->submit_terms( $quote, 'date', \substr( $stored, 0, 10 ), 'Changed.' );

			self::assertSame( array( $stored, 'Changed.' ), array( $quote?->get_meta( '_date_expiring' ), $quote?->get_conditions() ) );
		}

		self::assertSame( array(), $this->get_messages() );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_whose_end_date_is_refused_is_saved_but_not_sent( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$yesterday = current_datetime()->modify( '-1 day' )->format( 'Y-m-d' );
		foreach ( array( array( 'date', $yesterday ), array( 'date', '' ), array( 'date', '2099-02-30' ), array( 'date', 'tomorrow' ), array( 'soon', '' ) ) as list( $choice, $day ) ) {
			foreach ( array( $this->create_dated(), $this->create_quote(), $this->create_quote( 'auto-draft' ) ) as $quote ) {
				$date = array( $quote->meta_exists( '_date_expiring' ), $quote->get_meta( '_date_expiring' ) );

				$quote = $this->submit_terms( $quote, $choice, $day, 'Changed.', 'wc-quote-waiting' );

				self::assertSame( array( 'quote-request', 'Changed.', 0 ), array( $quote?->get_status(), $quote?->get_conditions(), $this->sent ), "$choice: $day" );
				self::assertSame( $date, array( $quote->meta_exists( '_date_expiring' ), $quote->get_meta( '_date_expiring' ) ) );
				self::assertCount( 1, $this->get_messages() );
				self::assertStringContainsString( 'Valid until was not saved', $this->get_messages()[0] );
				self::assertStringContainsString( 'Choose today or a later day. The quote did not go to the customer.', $this->get_messages()[0] );
				$this->remove_notices();
			}
		}
	}

	// WooCommerce takes a status without its prefix too, and strips tags from it.
	public function test_a_quote_is_not_sent_with_a_refused_end_date_in_whatever_form_its_status_comes(): void {
		foreach ( array( 'quote-waiting', '<b>wc-quote-waiting</b>' ) as $status ) {
			$quote = $this->submit_terms( $this->create_quote(), 'date', '2020-01-15', 'Changed.', $status );

			self::assertSame( array( 'quote-request', 'Changed.', 0 ), array( $quote?->get_status(), $quote?->get_conditions(), $this->sent ), $status );
		}
	}

	// Sent again as it stands, the quote would get the shop's end date in place of the one the form showed.
	#[DataProvider( 'storages' )]
	public function test_a_quote_whose_day_has_passed_is_sent_again_only_with_another_choice( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quotes = array();
		foreach ( array( 'date', 'default' ) as $choice ) {
			$quote = $this->create_quote( 'quote-expired' );
			$quote->update_meta_data( '_date_expiring', '2020-01-15 22:59:59' );
			$quote->save();

			$quotes[] = $this->submit_terms( $quote, $choice, '2020-01-15', 'Changed.', 'wc-quote-waiting' );
		}

		list( $refused, $sent ) = $quotes;
		self::assertSame( array( 'quote-expired', '2020-01-15 22:59:59', 'Changed.' ), array( $refused?->get_status(), $refused?->get_meta( '_date_expiring' ), $refused?->get_conditions() ) );
		self::assertSame( array( 'quote-waiting', current_datetime()->modify( '+10 days' )->format( 'Y-m-d' ), 'Changed.' ), array( $sent?->get_status(), $sent?->get_date( 'expiring' )?->date( 'Y-m-d' ), $sent?->get_conditions() ) );
		self::assertSame( 1, $this->sent );
		self::assertCount( 1, $this->get_messages() );
		self::assertStringContainsString( 'The quote did not go to the customer.', $this->get_messages()[0] );
	}

	#[DataProvider( 'storages' )]
	public function test_a_refused_end_date_leaves_a_waiting_quote_with_the_customer( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_quote( 'quote-waiting' );
		$date  = $quote->get_meta( '_date_expiring' );

		$quote = $this->submit_terms( $quote, 'date', '2020-01-15', 'Changed.', 'wc-quote-waiting' );

		self::assertSame( array( 'quote-waiting', $date, 'Changed.' ), array( $quote?->get_status(), $quote?->get_meta( '_date_expiring' ), $quote?->get_conditions() ) );
		self::assertStringContainsString( 'Choose today or a later day.', $this->get_messages()[0] ?? '' );
		self::assertStringNotContainsString( 'The quote did not go to the customer.', $this->get_messages()[0] ?? '' );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_goes_out_with_the_end_date_of_the_same_form( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$today = current_datetime()->format( 'Y-m-d' );

		$dated     = $this->submit_terms( $this->create_quote(), 'date', $today, '', 'wc-quote-waiting' );
		$endless   = $this->submit_terms( $this->create_quote(), 'none', '', '', 'wc-quote-waiting' );
		$undecided = $this->submit_terms( $this->create_quote( 'auto-draft' ), 'default', '', '', 'wc-quote-waiting' );

		self::assertSame( \array_fill( 0, 3, 'quote-waiting' ), array( $dated?->get_status(), $endless?->get_status(), $undecided?->get_status() ) );
		self::assertSame( "$today 23:59:59", $dated->get_date( 'expiring' )?->date( 'Y-m-d H:i:s' ) );
		self::assertSame( array( true, '' ), array( $endless->meta_exists( '_date_expiring' ), $endless->get_meta( '_date_expiring' ) ) );
		self::assertSame( current_datetime()->modify( '+10 days' )->format( 'Y-m-d' ) . ' 23:59:59', $undecided->get_date( 'expiring' )?->date( 'Y-m-d H:i:s' ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_terms_of_an_accepted_quote_show_but_no_longer_change( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_quote( 'quote-accepted' );
		$quote->update_meta_data( '_date_expiring', '2099-01-15 22:59:59' );
		$quote->set_conditions( 'Half in advance.' );
		$quote->save();

		$box = $this->render_terms( $quote );
		self::assertSame( 'Half in advance.', self::text( $box->querySelector( 'textarea' ) ) );
		self::assertCount( 0, $box->querySelectorAll( 'input:not([type="hidden"]):not([disabled]), textarea:not([disabled])' ) );
		self::assertStringContainsString( 'This quote is accepted, so its terms no longer change.', self::text( $box->body ) );

		$quote = $this->submit_terms( $quote, 'none', '', 'Changed.' );
		self::assertSame( array( '2099-01-15 22:59:59', 'Half in advance.' ), array( $quote?->get_meta( '_date_expiring' ), $quote?->get_conditions() ) );
	}

	protected function create_dated(): \Tiparna_QRWC_Quote {
		$quote = $this->create_quote();
		$quote->update_meta_data( '_date_expiring', '2099-01-15 22:59:59' );
		$quote->save();

		return $quote;
	}

	protected function render_terms( \Tiparna_QRWC_Quote $quote ): \Dom\HTMLDocument {
		$box = $this->get_boxes( $quote )[ self::FORM ] ?? null;
		self::assertIsArray( $box );

		return $this->render_box( $box['callback'], $quote );
	}

	protected function submit_terms( \Tiparna_QRWC_Quote $quote, string $choice, string $day = '', string $conditions = '', ?string $status = null ): ?\Tiparna_QRWC_Quote {
		$this->submit(
			$quote,
			\array_filter( array( 'order_status' => $status ) ) + array(
				self::FORM            => array(
					'_date_expiring' => array(
						'choice' => $choice,
						'day'    => $day,
					),
					'_conditions'    => $conditions,
				),
				self::FORM . '_nonce' => wp_create_nonce( self::FORM . "_nonce_{$quote->get_id()}" ),
			)
		);

		return tiparna_qrwc_get_quote( $quote->get_id() );
	}

	protected static function get_choices( \Dom\HTMLDocument $box ): array {
		$choices = array();
		foreach ( $box->querySelectorAll( 'input[type="radio"]' ) as $input ) {
			self::assertSame( self::FORM . '[_date_expiring][choice]', $input->getAttribute( 'name' ) );
			$choices[ (string) $input->getAttribute( 'value' ) ] = self::text( $box->querySelector( "label[for=\"{$input->id}\"]" ) );
		}

		return $choices;
	}

	protected static function get_checked( \Dom\HTMLDocument $box ): ?string {
		return $box->querySelector( 'input[type="radio"][checked]' )?->getAttribute( 'value' );
	}
}
