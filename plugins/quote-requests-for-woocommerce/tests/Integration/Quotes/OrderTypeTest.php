<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Quotes;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Quotes\OrderType;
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

		$jobs     = array( 'wp_scheduled_delete', 'wp_scheduled_auto_draft_delete' );
		$counted  = wc_get_order_types( 'order-count' );
		$during   = array();
		$get_both = static function () use ( &$during ): void {
			$during[ current_action() ] = array( wc_get_order_types( 'view-orders' ), wc_get_order_types( 'order-count' ) );
		};
		foreach ( $jobs as $job ) {
			add_action( $job, $get_both );
			do_action( $job );
			remove_action( $job, $get_both );
		}
		wp_cache_flush();

		self::assertSame( \array_fill_keys( $jobs, array( array( ...$types, 'tiparna_shop_quote' ), $counted ) ), $during );
		self::assertSame( array( false, false, true, true ), \array_map( static fn ( int $id ): bool => ! \is_null( tiparna_qrwc_get_quote( $id ) ), $ids ) );
		self::assertSame( $types, wc_get_order_types( 'view-orders' ) );
	}

	// v1 could mark the stock of a quote's line as taken, and WooCommerce gives such stock back where staff delete or change the line.
	#[DataProvider( 'storages' )]
	public function test_the_lines_of_a_quote_move_no_stock_where_staff_edit_them( bool $hpos, bool $sync ): void {
		require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		$this->use_storage( $hpos, $sync );
		$product = new \WC_Product_Simple();
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 5 );
		$product->save();

		try {
			$stocks = array();
			foreach ( array( $this->create_quote(), $this->create_order() ) as $order ) {
				$item = $order->get_item( $order->add_product( $product, 3 ) );
				$item->update_meta_data( '_reduced_stock', '3' );
				$item->save();
				wc_maybe_adjust_line_item_product_stock( $item, 0 );
				$stocks[] = wc_get_product( $product->get_id() )->get_stock_quantity();
			}
		} finally {
			$product->delete( true );
		}

		self::assertSame( array( 5, 8 ), $stocks );
	}

	// WordPress prints these three for screen readers alone, and speaks of posts where a type has none.
	public function test_the_hidden_headings_of_the_posts_list_speak_of_quotes(): void {
		$labels = get_post_type_object( 'tiparna_shop_quote' )->labels ?? null;

		self::assertSame( array( 'Filter quotes', 'Quotes navigation', 'Quotes list' ), array( $labels?->filter_items_list, $labels?->items_list_navigation, $labels?->items_list ) );
	}

	// WordPress prints a status's count into its label with sprintf().
	public function test_a_statuss_label_can_hold_a_percent_sign(): void {
		$add = static fn ( array $statuses ): array => $statuses + array( 'wc-quote-deposit' => '50% deposit' );
		add_filter( 'quote_requests_for_woocommerce/quote/statuses', $add );

		try {
			$status = apply_filters( 'woocommerce_register_shop_order_post_statuses', array() )['wc-quote-deposit'];
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote/statuses', $add );
		}

		self::assertSame( '50% deposit <span class="count">(2)</span>', \sprintf( translate_nooped_plural( $status['label_count'], 2 ), 2 ) );
	}

	// WooCommerce goes by the shipping method, which a request does not have yet.
	public function test_only_a_quote_shows_its_shipping_address_before_it_has_a_shipping_method(): void {
		$quote = new \Tiparna_QRWC_Quote();
		$order = new \WC_Order();
		self::assertFalse( $quote->needs_shipping_address() );

		$quote->set_shipping_address_1( '2 Side Street' );
		$order->set_shipping_address_1( '2 Side Street' );

		self::assertSame( array( true, false ), array( $quote->needs_shipping_address(), $order->needs_shipping_address() ) );
	}

	public function test_only_a_quote_is_returned_as_one(): void {
		self::assertNull( tiparna_qrwc_get_quote( $this->create_order() ) );
		self::assertNull( tiparna_qrwc_get_quote( \PHP_INT_MAX ) );
	}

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
