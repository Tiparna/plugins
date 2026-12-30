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
