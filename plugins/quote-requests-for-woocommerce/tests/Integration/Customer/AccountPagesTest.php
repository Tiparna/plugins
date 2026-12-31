<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Customer;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Customer\AccountPages;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( AccountPages::class )]
final class AccountPagesTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use VisitsQuotesTrait;

	protected const string LIST = 'woocommerce_myaccount_quotes_endpoint';

	protected const string VIEW = 'woocommerce_myaccount_view-quote_endpoint';

	protected const array OPTIONS = array( self::LIST, self::VIEW, 'tiparna_qrwc_tracking_page' );

	protected const string LAYOUT = '<!-- wp:paragraph --><p>Welcome.</p><!-- /wp:paragraph --><!-- wp:tiparna-quote-requests/quote --><!-- wp:heading --><h2 class="wp-block-heading">Our offer</h2><!-- /wp:heading --><!-- wp:tiparna-quote-requests/quote-items /--><!-- wp:tiparna-quote-requests/quote-status /--><!-- wp:tiparna-quote-requests/quote-lookup /--><!-- /wp:tiparna-quote-requests/quote -->';

	protected ?int $page_id = null;

	#[After]
	protected function leave_the_account(): void {
		unset( $GLOBALS['wp']->query_vars['quotes'], $GLOBALS['wp']->query_vars['view-quote'] );
	}

	#[After]
	protected function delete_the_page(): void {
		if ( ! \is_null( $this->page_id ) ) {
			wp_delete_post( $this->page_id, true );
			$this->page_id = null;
		}
	}

	#[DataProvider( 'storages' )]
	public function test_the_list_holds_a_customers_own_quotes_that_were_sent( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$owner   = $this->create_user( 'grace', 'customer' );
		$waiting = $this->create_offer( $owner );
		$ended   = $this->create_offer( $owner );
		$ended->set_date_expiring( new \DateTimeImmutable( '2026-01-02 12:00', wp_timezone() ) );
		$ended->save();
		$requested = $this->create_offer( $owner, 'quote-request' );
		$requested->set_created_via( 'checkout' );
		$requested->save();
		$this->create_offer( $owner, 'quote-request' );
		$this->create_offer( $owner, 'quote-cancelled' );
		$this->create_offer( $this->create_user( 'mallory', 'customer' ) );
		$this->create_offer();
		$this->create_order( array( 'customer_id' => $owner ) );

		$page = $this->open( 'quotes', '', $owner );
		$rows = \iterator_to_array( $page->querySelectorAll( 'tbody tr' ), false );

		self::assertSame( array( "#{$requested->get_id()}", "#{$ended->get_id()}", "#{$waiting->get_id()}" ), \array_map( static fn ( \Dom\Element $row ): string => self::text( $row->querySelector( 'th a' ) ), $rows ) );
		self::assertSame( array( 'Request received', 'Expired', 'Waiting for your answer' ), \array_map( static fn ( \Dom\Element $row ): string => self::text( $row->querySelector( '[data-title="Status"]' ) ), $rows ) );
		self::assertStringContainsString( 'January 2, 2026', self::text( $rows[1]->querySelector( '[data-title="Valid until"]' ) ) );
		self::assertStringContainsString( '333.33', self::text( $rows[2]->querySelector( '[data-title="Total"]' ) ) );
		self::assertStringNotContainsString( '333.33', self::text( $rows[0] ) );
		self::assertSame( $waiting->get_view_order_url(), $rows[2]->querySelector( 'th a' )?->getAttribute( 'href' ) );
	}

	public function test_the_list_goes_on_over_several_pages(): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$ids   = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$ids[] = $this->create_offer( $owner )->get_id();
			$this->create_offer( $owner, 'quote-request' );
		}

		$two = static fn (): int => 2;
		add_filter( 'pre_option_posts_per_page', $two );
		try {
			$pages = array( $this->open( 'quotes', '', $owner ), $this->open( 'quotes', '2', $owner ) );
		} finally {
			remove_filter( 'pre_option_posts_per_page', $two );
		}

		self::assertSame(
			array( array( "#{$ids[2]}", "#{$ids[1]}" ), array( "#{$ids[0]}" ) ),
			\array_map( static fn ( \Dom\HTMLDocument $page ): array => \array_map( self::text( ... ), \iterator_to_array( $page->querySelectorAll( 'tbody th a' ), false ) ), $pages )
		);
		self::assertStringEndsWith( '/quotes/2/', (string) $pages[0]->querySelector( '.woocommerce-button--next' )?->getAttribute( 'href' ) );
		self::assertNull( $pages[0]->querySelector( '.woocommerce-button--previous' ) );
		self::assertNull( $pages[1]->querySelector( '.woocommerce-button--next' ) );
		self::assertNotNull( $pages[1]->querySelector( '.woocommerce-button--previous' ) );
	}

	public function test_a_customer_without_quotes_reads_that_there_are_none(): void {
		$page = $this->open( 'quotes', '', $this->create_user( 'grace', 'customer' ) );

		self::assertNull( $page->querySelector( 'table' ) );
		self::assertStringContainsString( 'There are no quotes yet.', self::text( $page->body ) );
	}

	// Every guest's quote belongs to the customer 0, which is also who a logged-out visitor is.
	public function test_a_logged_out_visitor_gets_no_list(): void {
		$this->create_offer();

		self::assertSame( '', self::text( $this->open( 'quotes', '', 0 )->body ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_customer_opens_only_their_own_quotes( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$owner = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_offer( $owner );
		$guest = $this->create_offer();
		$draft = $this->create_offer( $owner, 'quote-request' );
		$order = $this->create_order( array( 'customer_id' => $owner ) );

		$page = $this->open( 'view-quote', (string) $quote->get_id(), $owner );
		self::assertStringContainsString( 'Engine', self::text( $page->body ) );
		self::assertStringContainsString( 'Arlington', self::text( $page->body ) );
		self::assertCount( 2, $page->querySelectorAll( 'button[name="tiparna_qrwc_answer"]' ) );

		$refused = self::text( $this->open( 'view-quote', (string) $quote->get_id(), $this->create_user( 'mallory', 'customer' ) )->body );
		self::assertStringContainsString( 'We could not find this quote.', $refused );
		self::assertStringNotContainsString( 'Engine', $refused );
		foreach ( array( $guest->get_id(), $draft->get_id(), $order->get_id(), '', 'abc', "{$quote->get_id()}abc" ) as $id ) {
			self::assertSame( $refused, self::text( $this->open( 'view-quote', (string) $id, $owner )->body ), (string) $id );
		}

		$_GET['quote_key'] = $guest->get_order_key(); // The account shows what belongs to the account.
		self::assertSame( $refused, self::text( $this->open( 'view-quote', (string) $guest->get_id(), $owner )->body ) );
	}

	public static function pages(): array {
		return array(
			'published'       => array( array(), true ),
			'draft'           => array( array( 'post_status' => 'draft' ), false ),
			'with-a-password' => array( array( 'post_password' => 'secret' ), false ),
			'without-a-quote' => array( array( 'post_content' => '<!-- wp:paragraph --><p>Welcome.</p><!-- /wp:paragraph -->' ), false ),
			'deleted'         => array( null, false ),
		);
	}

	// Visitors may not see what a draft or a page with a password holds, so a customer gets the plugin's own order of blocks there.
	#[DataProvider( 'pages' )]
	public function test_a_quote_shows_as_the_shop_arranged_it_on_its_page( ?array $page, bool $is_arranged ): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_offer( $owner );
		if ( ! \is_null( $page ) ) {
			$this->page_id = wp_insert_post(
				$page + array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_content' => self::LAYOUT,
				)
			);
		}
		update_option( 'tiparna_qrwc_tracking_page', $this->page_id ?? 999999999 );

		$text = self::text( $this->open( 'view-quote', (string) $quote->get_id(), $owner )->body );

		self::assertStringContainsString( 'Engine', $text );
		self::assertStringNotContainsString( 'Welcome.', $text );
		self::assertStringNotContainsString( 'Quote number', $text );
		self::assertSame( $is_arranged, \str_starts_with( $text, 'Our offer Quote details' ) );
		self::assertSame( ! $is_arranged, \str_contains( $text, 'Half in advance.' ) );

		$refused = self::text( $this->open( 'view-quote', (string) $quote->get_id(), $this->create_user( 'mallory', 'customer' ) )->body );
		self::assertStringContainsString( 'We could not find this quote.', $refused );
		self::assertStringNotContainsString( 'Quote number', $refused );
		self::assertStringNotContainsString( 'Engine', $refused );
	}

	// WooCommerce prints the account from a shortcode, whose output WordPress does not look through for others.
	public function test_the_shops_shortcodes_run_in_the_account_and_a_customers_do_not(): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_offer( $owner );
		$quote->set_customer_note( '[qrwc_probe]' );
		$quote->save();
		$this->page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:tiparna-quote-requests/quote --><!-- wp:shortcode -->[qrwc_probe]<!-- /wp:shortcode --><!-- wp:tiparna-quote-requests/quote-items /--><!-- /wp:tiparna-quote-requests/quote -->',
			)
		);
		update_option( 'tiparna_qrwc_tracking_page', $this->page_id );
		add_shortcode( 'qrwc_probe', static fn (): string => '<div class="qrwc-probe">It ran.</div>' );

		try {
			$page = $this->open( 'view-quote', (string) $quote->get_id(), $owner );
		} finally {
			remove_shortcode( 'qrwc_probe' );
		}

		self::assertCount( 1, $page->querySelectorAll( '.qrwc-probe' ) );
		self::assertCount( 1, $page->querySelectorAll( '.tiparna-quote-requests > .qrwc-probe:first-child' ) );
		self::assertStringContainsString( '[qrwc_probe]', self::text( $page->body ) );
	}

	// WooCommerce puts what lies in this class side by side in the account of some themes.
	public function test_only_the_page_carries_woocommerces_class(): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_offer( $owner );
		self::assertNotNull( self::parse( do_blocks( '<!-- wp:tiparna-quote-requests/quote /-->' ) )->querySelector( '.woocommerce.tiparna-quote-requests' ) );

		add_filter( 'woocommerce_is_account_page', '__return_true' );
		try {
			$page = $this->open( 'view-quote', (string) $quote->get_id(), $owner );
		} finally {
			remove_filter( 'woocommerce_is_account_page', '__return_true' );
		}

		self::assertNotNull( $page->querySelector( '.tiparna-quote-requests' ) );
		self::assertNull( $page->querySelector( '.woocommerce' ) );
	}

	public function test_the_menu_shows_the_list_after_the_orders_while_it_has_an_address(): void {
		self::assertSame( array( 'dashboard', 'orders', 'quotes' ), \array_slice( \array_keys( wc_get_account_menu_items() ), 0, 3 ) );
		self::assertSame( 'Quotes', wc_get_account_menu_items()['quotes'] );
		self::assertStringEndsWith( '/quotes/', wc_get_account_endpoint_url( 'quotes' ) );

		$GLOBALS['wp']->query_vars['view-quote'] = '1';
		self::assertStringContainsString( 'is-active', wc_get_account_menu_item_classes( 'quotes' ) );
		self::assertStringNotContainsString( 'is-active', wc_get_account_menu_item_classes( 'downloads' ) );

		update_option( self::LIST, '' );
		self::assertArrayNotHasKey( 'quotes', wc_get_account_menu_items() );
	}

	public function test_the_addresses_are_the_ones_the_shop_set(): void {
		self::assertSame( array( 'quotes', 'view-quote' ), array( WC()->query->get_query_vars()['quotes'] ?? null, WC()->query->get_query_vars()['view-quote'] ?? null ) );

		update_option( self::LIST, 'angebote' );
		update_option( self::VIEW, 'angebot' );

		self::assertSame( array( 'angebote', 'angebot' ), array( WC()->query->get_query_vars()['quotes'] ?? null, WC()->query->get_query_vars()['view-quote'] ?? null ) );
		self::assertStringEndsWith( '/angebot/12/', wc_get_endpoint_url( 'view-quote', '12', wc_get_page_permalink( 'myaccount' ) ) );
	}

	public function test_the_list_is_titled_by_its_page_and_only_the_customers_quote_by_its_number(): void {
		$owner = $this->create_user( 'grace', 'customer' );
		$quote = $this->create_offer( $owner );
		$guest = $this->create_offer();
		wp_set_current_user( $owner );

		self::assertSame( 'Quotes', WC()->query->get_endpoint_title( 'quotes' ) );
		$GLOBALS['wp']->query_vars['quotes'] = '2';
		self::assertSame( 'Quotes (page 2)', WC()->query->get_endpoint_title( 'quotes' ) );
		$GLOBALS['wp']->query_vars['view-quote'] = (string) $quote->get_id();
		self::assertSame( "Quote #{$quote->get_id()}", WC()->query->get_endpoint_title( 'view-quote' ) );
		foreach ( array( (string) $guest->get_id(), '999999999' ) as $id ) {
			$GLOBALS['wp']->query_vars['view-quote'] = $id;
			self::assertSame( 'Quote', WC()->query->get_endpoint_title( 'view-quote' ) );
		}
	}

	public function test_other_code_adds_a_column_and_an_action(): void {
		$owner   = $this->create_user( 'grace', 'customer' );
		$quote   = $this->create_offer( $owner );
		$columns = static fn ( array $columns ): array => array( 'acme' => 'Branch' ) + $columns;
		$column  = static function ( string $column, \Tiparna_QRWC_Quote $quote ): void {
			echo 'acme' === $column ? esc_html( "Branch of {$quote->get_id()}" ) : '';
		};
		$actions = static fn ( array $actions, \Tiparna_QRWC_Quote $quote ): array => $actions + array(
			'pdf' => array(
				'url'  => "https://example.org/{$quote->get_id()}.pdf",
				'name' => 'PDF',
			),
		);
		add_filter( 'quote_requests_for_woocommerce/account/columns', $columns );
		add_action( 'quote_requests_for_woocommerce/account/render_column', $column, 10, 2 );
		add_filter( 'quote_requests_for_woocommerce/account/actions', $actions, 10, 2 );

		try {
			$row = $this->open( 'quotes', '', $owner )->querySelector( 'tbody tr' );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/account/columns', $columns );
			remove_action( 'quote_requests_for_woocommerce/account/render_column', $column );
			remove_filter( 'quote_requests_for_woocommerce/account/actions', $actions );
		}

		self::assertSame( "Branch of {$quote->get_id()}", self::text( $row?->querySelector( '[data-title="Branch"]' ) ) );
		self::assertSame( array( $quote->get_view_order_url(), "https://example.org/{$quote->get_id()}.pdf" ), \array_map( static fn ( \Dom\Element $link ): ?string => $link->getAttribute( 'href' ), \iterator_to_array( $row->querySelectorAll( '[data-title="Actions"] a' ), false ) ) );
	}

	protected function open( string $endpoint, string $value, int $user_id ): \Dom\HTMLDocument {
		wp_set_current_user( $user_id );
		$GLOBALS['wp']->query_vars[ $endpoint ] = $value;
		\ob_start();
		do_action( "woocommerce_account_{$endpoint}_endpoint", $value );

		return self::parse( (string) \ob_get_clean() );
	}
}
