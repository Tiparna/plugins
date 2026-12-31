<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\OrderType;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( OrderType::class )]
final class OrderTypeTest extends TestCase {
	use CreatesQuotesTrait;
	use RunsRequestsTrait;

	#[DataProvider( 'storages' )]
	public function test_quotes_are_found_by_their_type_and_stay_out_of_the_orders( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$id    = $this->create_quote()->get_id();
		$query = array(
			'status' => 'all', // WooCommerce looks for its own statuses by default.
			'return' => 'ids',
			'limit'  => -1,
		);

		self::assertContains( $id, wc_get_orders( array( 'type' => 'tiparna_shop_quote' ) + $query ) );
		self::assertNotContains( $id, wc_get_orders( $query ) );
	}

	// With order tables on, WooCommerce empties the trash and drops abandoned drafts itself, and only of the types its lists of orders show.
	#[DataProvider( 'storages' )]
	public function test_woocommerces_clean_up_deletes_old_trashed_quotes_and_abandoned_drafts( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$ids   = array();
		$types = wc_get_order_types( 'view-orders' );
		foreach ( array( true, false ) as $is_old ) {
			$draft = $this->create_quote( 'auto-draft' );
			$draft->set_date_created( \time() - ( $is_old ? 8 : 6 ) * DAY_IN_SECONDS ); // Both keep a draft for seven days.
			$draft->save();
			$ids[] = $draft->get_id();

			$deleted = \time() - ( EMPTY_TRASH_DAYS + ( $is_old ? 1 : -1 ) ) * DAY_IN_SECONDS;
			$trashed = $this->create_quote();
			$id      = $trashed->get_id();
			$trashed->delete();
			$trashed = tiparna_qrwc_get_quote( $id );
			$trashed?->update_meta_data( '_wp_trash_meta_time', (string) $deleted ); // WordPress goes by this date and WooCommerce by the change.
			$trashed?->set_date_modified( $deleted );
			$trashed?->save();
			$ids[] = $id;
		}

		$cleaned = array();
		$record  = static function ( array $order_types ) use ( &$cleaned ): array {
			$cleaned[] = $order_types;
			return $order_types;
		};
		add_filter( 'wc_order_types', $record, 11 );
		try {
			do_action( 'wp_scheduled_delete' );
			do_action( 'wp_scheduled_auto_draft_delete' );
		} finally {
			remove_filter( 'wc_order_types', $record, 11 );
		}
		wp_cache_flush();

		foreach ( $cleaned as $order_types ) {
			self::assertSame( array(), \array_diff( $types, $order_types ) );
		}

		self::assertSame( array( false, false, true, true ), \array_map( static fn ( int $id ): bool => ! \is_null( tiparna_qrwc_get_quote( $id ) ), $ids ) );
		self::assertSame( $types, wc_get_order_types( 'view-orders' ) );
	}

	public function test_only_a_quote_is_returned_as_one(): void {
		self::assertNull( tiparna_qrwc_get_quote( $this->create_order() ) );
		self::assertNull( tiparna_qrwc_get_quote( \PHP_INT_MAX ) );
	}

	// wc_get_order() reads the global post for false, which on the classic order screen is the quote being edited.
	public function test_false_names_no_quote_on_the_classic_order_screen(): void {
		$this->use_storage( false, false );
		$order               = $GLOBALS['theorder'] ?? null;
		$GLOBALS['theorder'] = $this->create_quote();

		try {
			self::assertInstanceOf( \Tiparna_QRWC_Quote::class, wc_get_order( false ) );
			self::assertNull( tiparna_qrwc_get_quote( false ) );
		} finally {
			$GLOBALS['theorder'] = $order;
		}
	}

	public function test_no_quote_is_found_until_the_plugin_has_booted(): void {
		global $wp_actions;

		$id = $this->create_quote()->get_id();
		self::assertNotNull( tiparna_qrwc_get_quote( $id ) );
		self::assertGreaterThan( 0, did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) );
		$fired = $wp_actions['quote_requests_for_woocommerce/boot/succeeded'];
		unset( $wp_actions['quote_requests_for_woocommerce/boot/succeeded'] );

		try {
			self::assertNull( tiparna_qrwc_get_quote( $id ) );
		} finally {
			$wp_actions['quote_requests_for_woocommerce/boot/succeeded'] = $fired;
		}
	}

	public function test_with_woocommerce_inactive_no_quote_is_found(): void {
		$request = self::request( 'echo wp_json_encode( tiparna_qrwc_get_quote( 1 ) );', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( 'null', $request['last'], $request['output'] );
	}
}
