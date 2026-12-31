<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\PersonalData;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( PersonalData::class )]
final class PersonalDataTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'woocommerce_erasure_request_removes_order_data' );

	#[DataProvider( 'storages' )]
	public function test_the_export_holds_a_customers_quotes_in_any_status_and_no_orders( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$user  = $this->create_user( 'grace', 'customer' );
		$guest = $this->create_offer( 0, 'quote-request' );
		$own   = $this->create_offer( $user, 'quote-expired' );
		$guest->set_billing_email( 'grace@example.org' ); // The account's own quote names another address.
		$guest->save();
		$trashed = $this->create_offer( $user )->get_id();
		tiparna_qrwc_get_quote( $trashed )?->delete();
		$this->create_offer();
		$this->create_order( array( 'customer_id' => $user ) );

		$export = $this->use_tool( 'exporter', 'grace@example.org' );

		self::assertTrue( $export['done'] );
		self::assertEqualsCanonicalizing( array( "order-{$guest->get_id()}", "order-{$own->get_id()}", "order-$trashed" ), \array_column( $export['data'], 'item_id' ) );
		self::assertSame( array( 'Quotes' ), \array_values( \array_unique( \array_column( $export['data'], 'group_label' ) ) ) );
		foreach ( $export['data'] as $item ) {
			$values = \implode( ' ', \array_column( $item['data'], 'value' ) );
			foreach ( array( 'Arlington', 'Engine', 'Half in advance.' ) as $part ) {
				self::assertStringContainsString( $part, $values );
			}
		}
	}

	// Another plugin can keep something of its own under the same key.
	public function test_the_export_of_an_order_leaves_its_meta_alone(): void {
		require_once WC_ABSPATH . 'includes/class-wc-privacy-exporters.php';
		$order = $this->create_order();
		$order->set_billing_email( 'barbara@example.com' );
		$order->update_meta_data( '_conditions', 'Margin is thin.' );
		$order->save();

		$export = \WC_Privacy_Exporters::order_data_exporter( 'barbara@example.com', 1 );

		self::assertSame( array( "order-{$order->get_id()}" ), \array_column( $export['data'], 'item_id' ) );
		self::assertNotContains( 'Margin is thin.', \array_column( $export['data'][0]['data'], 'value' ) );
	}

	// Staff can bring a quote back from the trash.
	#[DataProvider( 'storages' )]
	public function test_the_eraser_reaches_a_quote_in_the_trash( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( 'woocommerce_erasure_request_removes_order_data', 'yes' );
		$id = $this->create_offer()->get_id();
		self::assertTrue( tiparna_qrwc_reject_quote( $id, array( 'reason' => 'I moved to Boston.' ) ) );
		tiparna_qrwc_get_quote( $id )?->delete();

		self::assertTrue( $this->use_tool( 'eraser', 'grace@example.com' )['items_removed'] );

		wp_cache_flush();
		self::assertSame( array( 'trash', '[deleted]', '' ), array( tiparna_qrwc_get_quote( $id )?->get_status(), tiparna_qrwc_get_quote( $id )?->get_billing_first_name(), tiparna_qrwc_get_quote( $id )?->get_conditions() ) );
		self::assertTrue( tiparna_qrwc_get_quote( $id )?->untrash() );
		self::assertSame( 'quote-rejected', tiparna_qrwc_get_quote( $id )?->get_status() );
		self::assertStringNotContainsString( 'Boston', \implode( "\n", \array_column( wc_get_order_notes( array( 'order_id' => $id ) ), 'content' ) ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_eraser_removes_who_a_quote_was_for_and_its_conditions( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( 'woocommerce_erasure_request_removes_order_data', 'yes' );
		$quote = $this->create_offer( 0, 'quote-rejected' );
		$user  = $this->create_user( 'grace', 'customer' );
		$own   = $this->create_offer( $user );
		$own->set_billing_email( 'hopper@example.com' );
		$own->save();
		$other = $this->create_offer();
		$other->set_billing_email( 'mallory@example.com' );
		$other->save();

		$result = $this->use_tool( 'eraser', 'grace@example.com' );

		self::assertSame( array( true, false, true ), array( $result['items_removed'], $result['items_retained'], $result['done'] ) );
		wp_cache_flush();
		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( array( '[deleted]', 'deleted@site.invalid', '', 'quote-rejected', '333.33' ), array( $quote?->get_billing_first_name(), $quote?->get_billing_email(), $quote?->get_conditions(), $quote?->get_status(), $quote?->get_total() ) );
		self::assertNotSame( 'Please call first.', $quote->get_customer_note() );

		self::assertSame( $user, tiparna_qrwc_get_quote( $own->get_id() )?->get_customer_id() );
		self::assertTrue( $this->use_tool( 'eraser', 'grace@example.org' )['items_removed'] );
		wp_cache_flush();
		self::assertSame( array( 0, '[deleted]', '' ), array( tiparna_qrwc_get_quote( $own->get_id() )?->get_customer_id(), tiparna_qrwc_get_quote( $own->get_id() )?->get_billing_first_name(), tiparna_qrwc_get_quote( $own->get_id() )?->get_conditions() ) );
		self::assertSame( array( 'Grace', "Half in advance.\nThe rest on delivery." ), array( tiparna_qrwc_get_quote( $other->get_id() )?->get_billing_first_name(), tiparna_qrwc_get_quote( $other->get_id() )?->get_conditions() ) );
	}

	// WordPress asks for one page after the other, and what the first page erased no longer counts towards the second.
	public function test_the_eraser_reaches_every_quote_of_a_customer_who_has_many(): void {
		update_option( 'woocommerce_erasure_request_removes_order_data', 'yes' );
		$ids = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$ids[] = $this->create_quote()->get_id();
		}

		$page = 1;
		while ( ! $this->use_tool( 'eraser', 'grace@example.com', $page )['done'] && $page < 5 ) {
			++$page;
		}

		self::assertSame( array( 'deleted@site.invalid' ), \array_values( \array_unique( \array_map( static fn ( int $id ): ?string => tiparna_qrwc_get_quote( $id )?->get_billing_email(), $ids ) ) ) );
		self::assertLessThan( 5, $page );
	}

	public function test_quotes_stay_whole_where_the_shop_keeps_the_data_of_orders(): void {
		update_option( 'woocommerce_erasure_request_removes_order_data', 'no' );
		$quote = $this->create_offer();
		for ( $i = 0; $i < 11; $i++ ) {
			$this->create_quote();
		}

		$page   = 1;
		$result = $this->use_tool( 'eraser', 'grace@example.com', $page );
		while ( ! $result['done'] && $page < 5 ) {
			$result = $this->use_tool( 'eraser', 'grace@example.com', ++$page );
		}

		self::assertLessThan( 5, $page );
		self::assertSame( array( false, true ), array( $result['items_removed'], $result['items_retained'] ) );
		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( array( 'grace@example.com', 'Please call first.', "Half in advance.\nThe rest on delivery." ), array( $quote?->get_billing_email(), $quote?->get_customer_note(), $quote?->get_conditions() ) );
	}

	public function test_an_empty_address_names_no_customer(): void {
		update_option( 'woocommerce_erasure_request_removes_order_data', 'yes' );
		$quote = $this->create_offer();
		$quote->set_billing_email( '' );
		$quote->save();

		self::assertSame( array(), $this->use_tool( 'exporter', '' )['data'] );
		self::assertFalse( $this->use_tool( 'eraser', '' )['items_removed'] );
		self::assertSame( 'Grace', tiparna_qrwc_get_quote( $quote->get_id() )?->get_billing_first_name() );
	}

	protected function use_tool( string $tool, string $email, int $page = 1 ): array {
		require_once WC_ABSPATH . 'includes/class-wc-privacy-exporters.php';
		require_once WC_ABSPATH . 'includes/class-wc-privacy-erasers.php';

		return apply_filters( "wp_privacy_personal_data_{$tool}s", array() )['quote-requests-for-woocommerce']['callback']( $email, $page );
	}
}
