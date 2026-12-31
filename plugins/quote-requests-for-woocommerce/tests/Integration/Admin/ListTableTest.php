<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Admin;

use Automattic\WooCommerce\Internal\Admin\Orders\ListTable as WooCommerceListTable;
use Automattic\WooCommerce\Utilities\OrderUtil;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Admin\ListTable;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( ListTable::class )]
final class ListTableTest extends TestCase {
	use CreatesQuotesTrait;
	use OpensScreensTrait;
	use RestoresOptionsTrait;

	protected const array COLUMNS = array(
		'cb'           => '',
		'order_number' => 'Order',
		'order_status' => 'Status',
		'order_total'  => 'Total',
	);

	protected const array OPTIONS = array( 'tiparna_qrwc_validity_days' );

	#[Before]
	protected function prepare_shop(): void {
		update_option( 'tiparna_qrwc_validity_days', '14' );
	}

	#[DataProvider( 'storages' )]
	public function test_the_end_date_follows_the_status_and_says_when_there_is_none( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$dated = $this->create_quote();
		$dated->set_date_expiring( new \DateTimeImmutable( '2099-01-15 12:00:00' ) );
		$dated->save();
		$endless = $this->create_quote();
		$endless->set_date_expiring( null );
		$endless->save();
		$screen = $this->open_list();

		$columns = apply_filters( "manage_{$screen}_columns", self::COLUMNS );

		self::assertSame( array( 'cb', 'order_number', 'order_status', 'tiparna_qrwc_valid_until', 'order_total' ), \array_keys( $columns ) );
		self::assertSame( 'Valid until', $columns['tiparna_qrwc_valid_until'] );
		self::assertSame( 'January 15, 2099', $this->render_cell( $dated->get_id() ) );
		self::assertSame( 'No end date', $this->render_cell( $endless->get_id() ) );
		self::assertSame( '—Not set yet', $this->render_cell( $this->create_quote()->get_id() ) );
		self::assertSame( '', $this->render_cell( $dated->get_id(), 'acme' ) );
		self::assertSame( array(), apply_filters( 'manage_' . $this->open_editor( $dated ) . '_columns', array() ) );
	}

	// WooCommerce shows its empty state by a count that it keeps with the statuses it knows at that moment.
	public function test_the_list_counts_a_quote_whose_type_was_counted_outside_it(): void {
		$this->use_storage( true, false );
		wp_cache_flush();
		wc_orders_count( 'trash', 'tiparna_shop_quote' );
		$this->create_quote( 'quote-waiting' );

		$this->open_list();

		self::assertSame( 1, OrderUtil::get_count_for_type( 'tiparna_shop_quote' )['wc-quote-waiting'] ?? null );
	}

	// The shop's default counts from the day a quote goes to the customer, so one already there takes none.
	#[DataProvider( 'storages' )]
	public function test_a_quote_that_gets_no_end_date_any_more_is_listed_without_one( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$sent = $this->create_quote( 'quote-waiting' );
		$sent->delete_meta_data( '_date_expiring' );
		$sent->save();
		$request = $this->create_quote();
		$this->open_list();

		self::assertSame( 'No end date', $this->render_cell( $sent->get_id() ) );
		self::assertSame( '—Not set yet', $this->render_cell( $request->get_id() ) );

		update_option( 'tiparna_qrwc_validity_days', '0' );
		self::assertSame( 'No end date', $this->render_cell( $request->get_id() ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_list_of_orders_keeps_its_columns_and_actions( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$screen  = $this->open_list( 'shop_order' );
		$actions = array(
			'processing' => array( 'action' => 'processing' ),
			'complete'   => array( 'action' => 'complete' ),
		);

		self::assertArrayNotHasKey( 'tiparna_qrwc_valid_until', apply_filters( "manage_{$screen}_columns", self::COLUMNS ) );
		self::assertArrayHasKey( 'mark_processing', apply_filters( "bulk_actions-{$screen}", array( 'mark_processing' => 'Processing' ) ) );
		$order = $this->create_order();
		self::assertSame( $actions, \array_intersect_key( apply_filters( 'woocommerce_admin_order_actions', $actions, $order ), $actions ) );
	}

	// v1's checkout could leave a quote pending payment, which no view of its list showed.
	#[DataProvider( 'storages' )]
	public function test_all_lists_the_quotes_of_every_status_and_nothing_else( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$expected = array();
		foreach ( array( 'quote-request', 'quote-waiting', 'quote-expired', 'quote-rejected', 'quote-accepted', 'quote-cancelled' ) as $status ) {
			$expected[] = $this->create_quote( $status )->get_id();
		}

		$expected[] = $this->create_leftover()->get_id();
		$others     = array( $this->create_quote( 'auto-draft' )->get_id(), $this->create_order()->get_id() );
		$trashed    = $this->create_quote();
		$others[]   = $trashed->get_id();
		$trashed->delete();
		$this->open_list();

		$listed = $this->list_quotes();

		self::assertSame( array(), \array_diff( $expected, $listed ) );
		self::assertSame( array(), \array_intersect( $others, $listed ) );
	}

	#[DataProvider( 'storages' )]
	public function test_no_bulk_action_sets_an_orders_status( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$screen  = $this->open_list();
		$actions = array(
			'mark_processing'      => 'Processing',
			'mark_on-hold'         => 'On hold',
			'mark_completed'       => 'Completed',
			'mark_cancelled'       => 'Cancelled',
			'mark_printed'         => 'Mark as printed',
			'mark_quote-cancelled' => 'Change status to cancelled',
			'trash'                => 'Trash',
			'remove_personal_data' => 'Remove personal data',
		);

		self::assertSame( array( 'mark_printed', 'mark_quote-cancelled', 'trash', 'remove_personal_data' ), \array_keys( apply_filters( "bulk_actions-{$screen}", $actions ) ) );
	}

	// WooCommerce fills the preview in an AJAX request, which has no screen.
	#[DataProvider( 'storages' )]
	public function test_the_preview_names_the_status_and_offers_no_orders_status( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		require_once WC_ABSPATH . 'includes/admin/list-tables/class-wc-admin-list-table-orders.php';

		$waiting  = \WC_Admin_List_Table_Orders::order_preview_get_order_details( $this->create_quote( 'quote-waiting' ) );
		$leftover = \WC_Admin_List_Table_Orders::order_preview_get_order_details( $this->create_leftover() );

		self::assertSame( 'Waiting on customer', $waiting['status_name'] );
		self::assertSame( 'Pending payment', $leftover['status_name'] );
		self::assertStringNotContainsString( 'woocommerce_mark_order_status', $leftover['actions_html'] );
		self::assertStringContainsString( 'woocommerce_mark_order_status', \WC_Admin_List_Table_Orders::order_preview_get_order_details( $this->create_order() )['actions_html'] );
	}

	public function test_a_quotes_row_keeps_only_the_actions_of_other_plugins(): void {
		$actions = array(
			'processing' => array( 'action' => 'processing' ),
			'complete'   => array( 'action' => 'complete' ),
			'acme'       => array( 'action' => 'acme' ),
		);

		self::assertSame( array( 'acme' ), \array_keys( apply_filters( 'woocommerce_admin_order_actions', $actions, $this->create_leftover() ) ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_columns_woocommerce_hides_for_orders_are_hidden_for_quotes( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->open_list();

		$hidden = apply_filters( 'default_hidden_columns', array( 'acme' ), get_current_screen() );
		\sort( $hidden );

		self::assertSame( array( 'acme', 'billing_address', 'shipping_address', 'wc_actions' ), $hidden );
	}

	protected function create_leftover(): \Tiparna_QRWC_Quote {
		$quote = $this->create_quote();
		$quote->set_props( array( 'status' => 'pending' ) );
		$quote->save();
		self::assertSame( 'pending', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );

		return $quote;
	}

	protected function list_quotes(): array {
		if ( 'edit-tiparna_shop_quote' === get_current_screen()?->id ) {
			$vars = array(
				'post_type'      => 'tiparna_shop_quote',
				'posts_per_page' => 50,
				'fields'         => 'ids',
			);
			return new \WP_Query( apply_filters( 'request', $vars ) )->posts;
		}

		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$list = new WooCommerceListTable();
		$list->setup( array( 'order_type' => 'tiparna_shop_quote' ) );
		$list->prepare_items();

		return \array_map( static fn ( \WC_Order $quote ): int => $quote->get_id(), $list->items );
	}

	protected function render_cell( int $quote_id, string $column = 'tiparna_qrwc_valid_until' ): string {
		\ob_start();
		if ( 'edit-tiparna_shop_quote' === get_current_screen()?->id ) {
			do_action( 'manage_tiparna_shop_quote_posts_custom_column', $column, $quote_id );
		} else {
			do_action( 'manage_' . get_current_screen()?->id . '_custom_column', $column, wc_get_order( $quote_id ) );
		}

		return self::text( self::parse( (string) \ob_get_clean() )->body );
	}
}
