<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestPage;
use Tiparna\QuoteRequests\Requests\RequestView;
use Tiparna\QuoteRequests\Tests\Support\VisitsRequestsTrait;

#[CoversClass( RequestPage::class )]
#[CoversClass( RequestView::class )]
final class RequestPageTest extends TestCase {
	use VisitsRequestsTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_request_page',
		'tiparna_qrwc_price_disclaimer',
	);

	public function test_the_page_shows_what_the_visitor_put_on_their_request(): void {
		WC()->cart->add_to_cart( $this->create_product( 5 )->get_id(), 3 );
		$own     = WC()->cart->get_cart_contents_count();
		$product = $this->create_product( 5 );
		$product->set_name( 'Engine "B" <i>2</i>' );
		$product->save();
		$this->add( $product, 2 );

		$page = $this->open_request();

		$rows = $page->querySelectorAll( '.tiparna-quote-requests__products tbody tr' );
		self::assertCount( 1, $rows );
		self::assertSame( array( 'Engine "B" 2', '$999.00', '$1,998.00' ), \array_map( static fn ( string $column ): string => self::text( $rows[0]->querySelector( ".product-$column" ) ), array( 'name', 'price', 'subtotal' ) ) );
		self::assertSame( array( '2', '1', '5' ), \array_map( static fn ( string $name ): ?string => $rows[0]->querySelector( '.product-quantity input' )?->getAttribute( $name ), array( 'value', 'min', 'max' ) ) );
		self::assertSame( 'Remove “Engine "B" 2” from your quote request', $rows[0]->querySelector( '.product-remove button' )?->getAttribute( 'aria-label' ) );
		self::assertSame( 'Total $1,998.00', self::text( $page->querySelector( '.tiparna-quote-requests__totals' ) ) );
		self::assertSame( $own, WC()->cart->get_cart_contents_count() );
	}

	public function test_an_empty_request_leads_to_the_shop_and_asks_for_nothing(): void {
		$page = $this->open_request();

		self::assertSame( 'There are no products on your quote request. Look for products', self::text( $page->querySelector( '[data-region="items"]' ) ) );
		self::assertNull( $page->querySelector( '[name="billing_email"], [name="tiparna_qrwc_request"], details' ) );
	}

	// A cache in front of the site would keep it with the page and show it to the next visitor.
	public function test_no_other_page_shows_a_request(): void {
		$this->add( $this->create_product( 5 ) );
		$this->go_to( 0 );

		self::assertSame( '', self::text( $this->open_request() ) );
	}

	public function test_a_part_of_another_product_shows_without_fields_and_a_hidden_one_not_at_all(): void {
		$this->add( $this->create_product( 5 ), 1, array( 'part_of' => 'bundle' ) );
		$this->add( $this->create_product( 5 ), 1, array( 'part_of' => 'nothing to see' ) );
		add_filter( 'quote_requests_for_woocommerce/request/is_part', static fn ( bool $is_part, array $item ): bool => isset( $item['part_of'] ), 10, 2 );
		add_filter( 'woocommerce_cart_item_visible', static fn ( bool $is_visible, array $item ): bool => 'bundle' === $item['part_of'], 10, 2 );

		$rows = $this->open_request()->querySelectorAll( '.tiparna-quote-requests__products tbody tr' );

		self::assertCount( 1, $rows );
		self::assertSame( '× 1', self::text( $rows[0]->querySelector( '.product-quantity' ) ) );
		self::assertNull( $rows[0]->querySelector( 'input, button' ) );
	}

	public function test_other_plugins_change_a_row_as_in_the_cart(): void {
		$this->add( $this->create_product( 5 ), 1, array( 'engraving' => 'For Ada' ) );
		foreach ( array( 'class', 'permalink', 'thumbnail', 'price', 'subtotal' ) as $column ) {
			add_filter( "woocommerce_cart_item_$column", static fn ( string $value, array $item ): string => "$column-{$item['engraving']}", 10, 2 );
		}

		add_filter( 'woocommerce_cart_item_name', static fn ( string $name, array $item ): string => "$name<em>{$item['engraving']}</em>", 10, 2 );
		add_filter( 'woocommerce_cart_item_quantity', static fn ( string $input, string $key, array $item ): string => "{$item['engraving']}, $key", 10, 3 );
		add_filter( 'woocommerce_get_item_data', static fn ( array $data, array $item ): array => array( ...$data, array( 'name' => 'Engraving', 'value' => $item['engraving'] ) ), 10, 2 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One pair.
		$key = \array_key_first( self::get_requested() );

		$row = $this->open_request()->querySelector( '.tiparna-quote-requests__products tbody tr' );

		self::assertStringEndsWith( 'class-For Ada', (string) $row?->getAttribute( 'class' ) );
		self::assertSame( array( 'thumbnail-For Ada', 'MachineFor Ada Engraving: For Ada', 'price-For Ada', "For Ada, $key", 'subtotal-For Ada' ), \array_map( static fn ( string $column ): string => self::text( $row?->querySelector( ".product-$column" ) ), array( 'thumbnail', 'name', 'price', 'quantity', 'subtotal' ) ) );
		self::assertStringContainsString( 'permalink-For%20Ada', (string) $row?->querySelector( '.product-name a' )?->getAttribute( 'href' ) );
	}

	public static function disclaimers(): array {
		return array(
			'new-shop'   => array( null, 'These prices can still change. You get the final ones with our quote.' ),
			'own-text'   => array( '<b>Net</b> prices <script>alert( 1 )</script>', 'Net prices' ),
			'wants-none' => array( '', null ),
		);
	}

	#[DataProvider( 'disclaimers' )]
	public function test_the_text_below_the_prices_is_the_shops( ?string $stored, ?string $expected ): void {
		\is_null( $stored ) || update_option( 'tiparna_qrwc_price_disclaimer', $stored );
		$this->add( $this->create_product( 5 ) );

		$text = $this->open_request()->querySelector( '.tiparna-quote-requests__disclaimer' );

		self::assertSame( $expected, \is_null( $text ) ? null : self::text( $text ) );
		self::assertNull( $text?->querySelector( 'script' ) );
	}

	// WordPress runs the shortcodes of a page after its blocks have printed.
	public function test_what_a_visitor_types_runs_no_shortcode(): void {
		add_shortcode( 'acme_secret', static fn (): string => 'the secret' );
		$this->add( $this->create_product( 5 ) );
		$form = array(
			'billing_first_name' => '[acme_secret]',
			'billing_email'      => '',
			'order_comments'     => '[acme_secret]',
		) + $this->get_form( 'send' );
		$this->send_form( $form );
		$_POST = wp_slash( $form );

		$html = (string) $this->open_request()->saveHtml();
		remove_shortcode( 'acme_secret' );

		self::assertStringNotContainsString( 'the secret', $html );
		self::assertSame( 2, \substr_count( $html, '[acme_secret]' ) );
	}

	public function test_a_guest_can_log_in_from_the_page_and_an_account_is_not_asked_to(): void {
		$this->add( $this->create_product( 5 ) );
		self::assertSame( get_permalink( $this->page_id ), $this->open_request()->querySelector( 'details input[name="redirect"]' )?->getAttribute( 'value' ) );

		$user = $this->create_user( 'grace', 'customer' );
		wp_set_current_user( $user );
		self::assertNull( $this->open_request( $user )->querySelector( 'details' ) );
	}

	#[RunInSeparateProcess]
	public function test_the_page_is_kept_out_of_caches_and_search_engines(): void {
		$this->run_hooked( 'template_redirect', RequestPage::class );
		self::assertTrue( \defined( 'DONOTCACHEPAGE' ) && \DONOTCACHEPAGE );
		self::assertSame( 10, has_filter( 'wp_robots', 'wp_robots_sensitive_page' ) );
	}

	#[RunInSeparateProcess]
	public function test_other_pages_stay_in_caches(): void {
		$this->go_to( 0 );
		$this->run_hooked( 'template_redirect', RequestPage::class );
		self::assertFalse( \defined( 'DONOTCACHEPAGE' ) );
	}

	public function test_saving_the_settings_makes_one_page_and_brings_it_back(): void {
		wp_delete_post( $this->page_id, true );
		delete_option( 'tiparna_qrwc_request_page' );

		update_option( 'tiparna_qrwc_requests_enabled', 'no' );
		$this->save_settings();
		self::assertFalse( get_option( 'tiparna_qrwc_request_page' ) );

		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		$this->save_settings();
		$this->page_id = (int) get_option( 'tiparna_qrwc_request_page' );
		$page          = get_post( $this->page_id );
		self::assertSame( array( 'page', 'publish', 'Your quote request', 'your-quote-request', '<!-- wp:tiparna-quote-requests/request /-->' ), array( $page?->post_type, $page?->post_status, $page?->post_title, $page?->post_name, $page?->post_content ) );

		$this->save_settings();
		self::assertSame( $this->page_id, (int) get_option( 'tiparna_qrwc_request_page' ) );

		wp_trash_post( $this->page_id );
		$this->save_settings();
		self::assertSame( array( $this->page_id, 'publish' ), array( (int) get_option( 'tiparna_qrwc_request_page' ), get_post_status( $this->page_id ) ) );

		wp_delete_post( $this->page_id, true );
		$this->save_settings();
		$next = (int) get_option( 'tiparna_qrwc_request_page' );
		self::assertNotSame( $this->page_id, $next );
		self::assertSame( 'publish', get_post_status( $next ) );
		$this->page_id = $next;
	}

	protected function save_settings(): void {
		$this->run_hooked( 'woocommerce_update_options_tiparna-quote-requests_requests', RequestPage::class );
	}
}
