<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Admin;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Admin\PostsListTable;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;

// WooCommerce's list on the order tables serves every order type, so only the posts storage needs the class.
#[CoversClass( PostsListTable::class )]
final class PostsListTableTest extends TestCase {
	use CreatesQuotesTrait;
	use OpensScreensTrait;

	#[After]
	protected function clear_request(): void {
		unset( $_GET['s'], $_GET['_customer_user'] );
		wp_reset_query(); // phpcs:ignore WordPress.WP.DiscouragedFunctions.wp_reset_query_wp_reset_query -- The search replaces the main query.
		$GLOBALS['pagenow'] = 'index.php';
	}

	public function test_the_list_has_woocommerces_columns_in_place_of_the_posts(): void {
		$this->use_storage( false, false );
		$this->open_list();
		$columns = array(
			'cb'       => '<input type="checkbox" />',
			'title'    => 'Title',
			'comments' => 'Comments',
			'date'     => 'Date',
		);

		$columns  = apply_filters( 'manage_tiparna_shop_quote_posts_columns', $columns );
		$sortable = apply_filters( 'manage_edit-tiparna_shop_quote_sortable_columns', array() );

		self::assertSame( array( 'cb', 'order_number', 'order_date', 'order_status', 'billing_address', 'shipping_address', 'order_total', 'wc_actions' ), \array_keys( $columns ) );
		self::assertSame( 'Quote', $columns['order_number'] );
		self::assertSame( array( 'order_number', 'order_total', 'order_date' ), \array_keys( $sortable ) );
	}

	public function test_a_cell_shows_the_quotes_customer_and_opens_its_editor(): void {
		$this->use_storage( false, false );
		$quote = $this->create_customers_quote( 'Lovelace' );
		$this->open_list();
		$GLOBALS['post'] = get_post( $quote->get_id() );

		\ob_start();
		do_action( 'manage_tiparna_shop_quote_posts_custom_column', 'order_number', $quote->get_id() );
		$link = self::parse( (string) \ob_get_clean() )->querySelector( 'a.order-view' );

		self::assertSame( "#{$quote->get_id()} Ada Lovelace", self::text( $link ) );
		self::assertSame( $quote->get_edit_order_url(), $link?->getAttribute( 'href' ) );
	}

	public function test_a_search_finds_quotes_by_their_customer_and_names_what_was_searched(): void {
		$this->use_storage( false, false );
		$quote = $this->create_customers_quote( 'Lovelace-Quote' );
		$this->create_customers_quote( 'Hopper' );
		$this->open_list();
		$GLOBALS['pagenow'] = 'edit.php';
		$_GET['s']          = 'Lovelace-Quote';

		$GLOBALS['wp_query'] = new \WP_Query( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The list's own query, which the label reads.
			apply_filters(
				'request',
				array(
					'post_type' => 'tiparna_shop_quote',
					'fields'    => 'ids',
					's'         => 'Lovelace-Quote',
				)
			)
		);

		self::assertSame( array( $quote->get_id() ), $GLOBALS['wp_query']->posts );
		self::assertSame( 'Lovelace-Quote', apply_filters( 'get_search_query', '' ) );
	}

	public function test_the_filter_by_customer_and_the_preview_serve_the_list(): void {
		$this->use_storage( false, false );
		$quote = $this->create_quote();
		$quote->set_customer_id( 1 );
		$quote->save();
		$this->create_quote();
		$this->open_list();
		$_GET['_customer_user'] = '1';

		$found = new \WP_Query(
			apply_filters(
				'request',
				array(
					'post_type' => 'tiparna_shop_quote',
					'fields'    => 'ids',
				)
			)
		)->posts;
		\ob_start();
		do_action( 'restrict_manage_posts', 'tiparna_shop_quote', 'top' );
		$filters = self::parse( (string) \ob_get_clean() );

		self::assertSame( array( $quote->get_id() ), $found );
		self::assertNotNull( $filters->querySelector( 'select[name="_customer_user"]' ) );

		\ob_start();
		do_action( 'admin_footer' );
		self::assertStringContainsString( 'id="tmpl-wc-modal-view-order"', (string) \ob_get_clean() );
	}

	protected function create_customers_quote( string $last_name ): \Tiparna_QRWC_Quote {
		$quote = $this->create_quote();
		$quote->set_billing_first_name( 'Ada' );
		$quote->set_billing_last_name( $last_name );
		$quote->save();

		return $quote;
	}
}
