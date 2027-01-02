<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Requests\RequestList;
use Tiparna\QuoteRequests\Requests\RequestPage;
use Tiparna\QuoteRequests\Requests\RequestView;
use Tiparna\QuoteRequests\Tests\Support\CreatesTaxRatesTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\WorksInGermanTrait;

#[CoversClass( RequestPage::class )]
#[CoversClass( RequestView::class )]
final class RequestPageTest extends TestCase {
	use CreatesTaxRatesTrait;
	use VisitsRequestsTrait;
	use WorksInGermanTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_request_page',
		'tiparna_qrwc_price_disclaimer',
		'tiparna_qrwc_requests_ask_address',
		'tiparna_qrwc_disable_purchase',
		'woocommerce_calc_taxes',
		'woocommerce_prices_include_tax',
		'woocommerce_tax_display_cart',
		'woocommerce_tax_total_display',
	);

	public function test_the_page_shows_what_the_visitor_put_on_their_request(): void {
		WC()->cart->add_to_cart( $this->create_product( 5 )->get_id(), 3 );
		$own     = WC()->cart->get_cart_contents_count();
		$product = $this->create_product( 5 );
		$product->set_name( 'Engine "B" <i>2</i>' );
		$product->save();
		$this->add_to_request( $product, 2 );

		$page = $this->open_request();

		$rows = $page->querySelectorAll( '.tiparna-quote-requests__products tbody tr' );
		self::assertCount( 1, $rows );
		self::assertSame( array( 'Engine "B" 2', '$999.00', '$1,998.00' ), \array_map( static fn ( string $column ): string => self::text( $rows[0]->querySelector( ".product-$column" ) ), array( 'name', 'price', 'subtotal' ) ) );
		self::assertSame( array( '2', '0', '5' ), \array_map( static fn ( string $name ): ?string => $rows[0]->querySelector( '.product-quantity input' )?->getAttribute( $name ), array( 'value', 'min', 'max' ) ) );
		self::assertSame( 'Remove “Engine "B" 2” from your quote request', $rows[0]->querySelector( '.product-remove button' )?->getAttribute( 'aria-label' ) );
		self::assertSame( 'Total $1,998.00', self::text( $page->querySelector( '.tiparna-quote-requests__totals' ) ) );
		self::assertSame( $own, WC()->cart->get_cart_contents_count() );
	}

	public static function unpriced(): array {
		return array(
			'hidden' => array( '999', array( '_tiparna_qrwc_hide_price' => 'yes' ), 'Price on request' ),
			'none'   => array( '', array(), '' ),
		);
	}

	// A total of the others would read like that of all.
	#[DataProvider( 'unpriced' )]
	public function test_a_price_that_customers_do_not_see_takes_the_total_from_the_page_and_leaves_the_other_prices( string $price, array $meta, string $text ): void {
		$product = $this->create_unpriced_product( $price, $meta );
		$other   = $this->create_product( 5 );
		$this->add_to_request( $product, 3 );

		$page = $this->open_request();
		self::assertSame( array( array( null, null ) ), self::get_prices( $page ) );
		self::assertNull( $page->querySelector( 'th.product-price, th.product-subtotal, .tiparna-quote-requests__totals dd' ) );
		self::assertSame( 'You get the prices with our quote.', self::text( $page->querySelector( '.tiparna-quote-requests__disclaimer' ) ) );

		$this->add_to_request( $other, 2 );
		$page = $this->open_request();
		self::assertSame( array( array( $text, $text ), array( '$999.00', '$1,998.00' ) ), self::get_prices( $page ) );
		self::assertSame( '', self::text( $page->querySelector( '.tiparna-quote-requests__totals' ) ) );
		self::assertDoesNotMatchRegularExpression( '/2,?997|4,?995/', (string) $page->querySelector( '.tiparna-quote-requests__request' )?->textContent );
		self::assertSame( 'These prices can still change. You get the final ones with our quote.', self::text( $page->querySelector( '.tiparna-quote-requests__disclaimer' ) ) );

		// The fingerprint follows what the customer sees, and tells nothing about a hidden price.
		$hash = self::get_hash( $page );
		$product->set_regular_price( '' === $price ? '' : '555' );
		$product->save();
		self::assertSame( $hash, self::get_hash( $this->open_request() ) );
		$other->set_regular_price( '55' );
		$other->save();
		self::assertNotSame( $hash, self::get_hash( $this->open_request() ) );
	}

	public static function wholes(): array {
		return array(
			'one-fixed-price'     => array( 'no', '', 'Total $1,998.00', array( array( 'Price on request', 'Price on request' ), array( '', '' ), array( '$999.00', '$999.00' ) ) ),
			'prices-of-its-parts' => array( 'yes', 'Price on request', '', array( array( 'Price on request', 'Price on request' ), array( '$555.00', '$555.00' ), array( '$999.00', '$999.00' ) ) ),
		);
	}

	// The plugins for bundles name no price for a part that adds nothing to the whole's.
	#[DataProvider( 'wholes' )]
	public function test_the_hidden_price_of_a_part_takes_the_total_from_the_page_only_where_it_counts( string $adds_up, string $text, string $total, array $other_way_round ): void {
		$bundle  = $this->create_product( 5 );
		$another = $this->create_product( 5 ); // Adds up parts of its own, which says nothing about the first.
		update_post_meta( $bundle->get_id(), 'adds_up', $adds_up );
		update_post_meta( $another->get_id(), 'adds_up', 'yes' );
		$class = new class() extends \WC_Product_Simple {
			public function contains( string $what ): bool {
				return 'priced_individually' === $what && 'yes' === $this->get_meta( 'adds_up' );
			}
		};
		add_filter( 'woocommerce_product_class', static fn ( string $name, string $type, string $variation, int $id ): string => \in_array( $id, array( $bundle->get_id(), $another->get_id() ), true ) ? $class::class : $name, 10, 4 );
		add_filter( 'quote_requests_for_woocommerce/request/is_part', static fn ( bool $is_part, array $item ): bool => isset( $item['part_of'] ), 10, 2 );
		foreach ( array( 'price', 'subtotal' ) as $column ) {
			add_filter( "woocommerce_cart_item_$column", static fn ( string $amount, array $item ): string => 'no' === $adds_up && isset( $item['part_of'] ) ? '' : $amount, 10, 2 );
		}

		$this->add_to_request( $bundle );
		$part = $this->create_unpriced_product( '555', array( '_tiparna_qrwc_hide_price' => 'yes' ) );
		$this->add_to_request( $part, 1, array( 'part_of' => 'bundle' ) );
		$this->add_to_request( $another );

		$page = $this->open_request();

		self::assertSame( array( array( '$999.00', '$999.00' ), array( $text, $text ), array( '$999.00', '$999.00' ) ), self::get_prices( $page ) );
		self::assertSame( $total, self::text( $page->querySelector( '.tiparna-quote-requests__totals' ) ) );

		update_post_meta( $part->get_id(), '_tiparna_qrwc_hide_price', 'no' );
		update_post_meta( $bundle->get_id(), '_tiparna_qrwc_hide_price', 'yes' );
		self::assertSame( $other_way_round, self::get_prices( $this->open_request() ) );
	}

	protected function create_unpriced_product( string $price, array $meta ): \WC_Product {
		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		$product = $this->create_product( 5 );
		$product->set_regular_price( $price );
		foreach ( $meta as $key => $value ) {
			$product->update_meta_data( $key, $value );
		}

		$product->save();
		return $product;
	}

	// The price and the subtotal of each row, or null where it has no such column.
	protected static function get_prices( \Dom\HTMLDocument $page ): array {
		$read = static fn ( ?\Dom\Element $cell ): ?string => \is_null( $cell ) ? null : self::text( $cell );
		return \array_map( static fn ( \Dom\Element $row ): array => array( $read( $row->querySelector( '.product-price' ) ), $read( $row->querySelector( '.product-subtotal' ) ) ), \iterator_to_array( $page->querySelectorAll( '.tiparna-quote-requests__products tbody tr' ), false ) );
	}

	protected static function get_hash( \Dom\HTMLDocument $page ): string {
		$hash = (string) $page->querySelector( '[name="request_hash"]' )?->getAttribute( 'value' );
		self::assertNotSame( '', $hash );

		return $hash;
	}

	// WooCommerce hides a field whose smallest and largest number are the same.
	public function test_the_quantity_shows_for_a_last_piece_and_not_for_what_is_sold_one_by_one(): void {
		$this->add_to_request( $this->create_product( 1 ) );
		$single = $this->create_product( 5 );
		$single->set_sold_individually( true );
		$single->save();
		$this->add_to_request( $single );

		self::assertSame( array( 'number', 'hidden' ), \array_map( static fn ( \Dom\Element $field ): ?string => $field->getAttribute( 'type' ), \iterator_to_array( $this->open_request()->querySelectorAll( '.product-quantity input' ) ) ) );
	}

	// The page takes no turn among the customer's requests, so what it stores could undo what another tab adds meanwhile.
	public function test_a_look_at_the_page_stores_nothing(): void {
		$this->add_to_request( $this->create_product( 5 ), 2 );
		$before = WC()->session->get( RequestList::SESSION_KEY );

		$this->open_request();

		self::assertSame( $before, WC()->session->get( RequestList::SESSION_KEY ) );
	}

	public static function tax_displays(): array {
		return array(
			'without-taxes'      => array( 'excl', 'itemized', 'Packing $10.00 VAT $401.60 Total $2,409.60' ),
			'without-in-one-row' => array( 'excl', 'single', 'Packing $10.00 (boxes) Tax $401.60 (estimated) Total $2,409.60' ),
			'with-taxes'         => array( 'incl', 'itemized', 'Packing $12.00 Total $2,409.60 (includes $401.60 VAT)' ),
		);
	}

	#[DataProvider( 'tax_displays' )]
	public function test_the_amounts_show_taxes_as_the_shops_cart_does( string $cart, string $total, string $expected ): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_cart', $cart );
		update_option( 'woocommerce_tax_total_display', $total );
		$this->create_tax_rate( '20' );
		add_action( 'woocommerce_cart_calculate_fees', static fn ( \WC_Cart $cart ) => $cart->add_fee( 'Packing', 10, true ) );
		'single' === $total && add_filter( 'woocommerce_cart_totals_fee_html', static fn ( string $html ): string => "$html (boxes)" );
		'single' === $total && add_filter( 'woocommerce_cart_totals_taxes_total_html', static fn ( string $html ): string => "$html (estimated)" );
		$this->add_to_request( $this->create_product( 5 ), 2 );

		self::assertSame( $expected, self::text( $this->open_request()->querySelector( '.tiparna-quote-requests__totals' ) ) );
	}

	// WooCommerce's button for browsers without scripts would send the form to the checkout, which leads on to the cart.
	public function test_a_country_changes_with_and_without_a_script_and_without_the_checkout(): void {
		\WC_Frontend_Scripts::load_scripts();
		wp_dequeue_script( 'wc-address-i18n' );
		$this->add_to_request( $this->create_product( 5 ) );
		$this->open_request();
		self::assertNotContains( 'wc-address-i18n', wp_scripts()->queue );
		update_option( 'tiparna_qrwc_requests_ask_address', 'yes' );

		$button = $this->open_request()->querySelector( 'noscript button' );

		self::assertContains( 'wc-address-i18n', wp_scripts()->queue );
		self::assertSame( array( 'tiparna_qrwc_request', 'update', true ), array( $button?->getAttribute( 'name' ), $button?->getAttribute( 'value' ), $button?->hasAttribute( 'formnovalidate' ) ) );
	}

	public function test_an_empty_request_leads_to_the_shop_and_asks_for_nothing(): void {
		$page = $this->open_request();

		self::assertSame( 'There are no products on your quote request. Look for products', self::text( $page->querySelector( '[data-region="items"]' ) ) );
		self::assertNull( $page->querySelector( '[name="billing_email"], [name="tiparna_qrwc_request"], details' ) );
	}

	// A cache in front of the site would keep it with the page and show it to the next visitor.
	public function test_no_other_page_shows_a_request(): void {
		$this->add_to_request( $this->create_product( 5 ) );
		$this->go_to( $this->create_page() );
		self::assertSame( '', self::text( $this->open_request()->body ) );

		delete_option( 'tiparna_qrwc_request_page' );
		self::assertSame( '', self::text( $this->open_request()->body ) );
	}

	public function test_a_part_of_another_product_shows_without_fields_and_a_hidden_one_not_at_all(): void {
		$this->add_to_request( $this->create_product( 5 ), 1, array( 'part_of' => 'nothing to see' ) );
		$part = $this->create_product( 5 );
		$part->set_name( 'Wheel' );
		$part->save();
		$this->add_to_request( $part, 1, array( 'part_of' => 'bundle' ) );
		add_filter( 'quote_requests_for_woocommerce/request/is_part', static fn ( bool $is_part, array $item ): bool => isset( $item['part_of'] ), 10, 2 );
		add_filter( 'woocommerce_cart_item_visible', static fn ( bool $is_visible, array $item ): bool => 'bundle' === $item['part_of'], 10, 2 );

		$rows = $this->open_request()->querySelectorAll( '.tiparna-quote-requests__products tbody tr' );

		self::assertCount( 1, $rows );
		self::assertSame( array( 'Wheel', '× 1' ), array( self::text( $rows[0]->querySelector( '.product-name' ) ), self::text( $rows[0]->querySelector( '.product-quantity' ) ) ) );
		self::assertNull( $rows[0]->querySelector( 'input, button' ) );
	}

	public static function sizes(): array {
		return array(
			'in-the-name'          => array( null, 'Shirt - %s' ),
			'with-many-attributes' => array( static fn () => add_filter( 'woocommerce_product_variation_title_include_attributes', '__return_false' ), 'Shirt Size: %s' ),
			'with-more-behind-it'  => array( static fn () => add_filter( 'woocommerce_cart_item_name', static fn ( string $name ): string => "$name <b>(new)</b>" ), 'Shirt - %s (new)' ),
		);
	}

	// A variation for any size has none in its own name, so nobody who hears the page could tell the fields and buttons of two apart.
	#[DataProvider( 'sizes' )]
	public function test_two_sizes_of_one_variation_have_names_of_their_own( ?\Closure $change, string $expected ): void {
		\is_null( $change ) || $change();
		$shirt = $this->create_variable_product( array( '' ) );
		$list  = new RequestList();
		try {
			$cart = $list->open();
			foreach ( array( 'S', 'L' ) as $size ) {
				$cart->add_to_cart( $shirt->get_id(), 1, \current( $shirt->get_children() ), array( 'attribute_size' => $size ) );
			}
		} finally {
			$list->close();
		}

		$rows = $this->open_request()->querySelectorAll( '.tiparna-quote-requests__products tbody tr' );

		self::assertCount( 2, $rows );
		foreach ( array( 'S', 'L' ) as $row => $size ) {
			$name = \sprintf( $expected, $size );
			$seen = \str_replace( ' - ', ' – ', $name ); // WordPress sets the dash of a text.
			self::assertSame( $seen, self::text( $rows[ $row ]->querySelector( '.product-name' ) ) );
			self::assertSame( "$seen quantity", self::text( $rows[ $row ]->querySelector( '.product-quantity label' ) ) );
			self::assertSame( "Remove “{$name}” from your quote request", $rows[ $row ]->querySelector( '.product-remove button' )?->getAttribute( 'aria-label' ) );
		}
	}

	// A browser presses the form's first button where somebody presses Enter in a field.
	public function test_enter_never_sends_the_request_wherever_the_shop_puts_the_products(): void {
		$this->add_to_request( $this->create_product( 5 ) );

		$form = $this->visit( array(), 0, '<!-- wp:tiparna-quote-requests/request --><!-- wp:tiparna-quote-requests/request-form /--><!-- wp:tiparna-quote-requests/request-items /--><!-- /wp:tiparna-quote-requests/request -->' )->querySelector( '.tiparna-quote-requests__request' );

		self::assertSame( 'billing_first_name', $form?->querySelector( 'input:not([type="hidden"])' )?->getAttribute( 'name' ) );
		$first = $form->querySelector( 'button:not([type="button"]), input[type="submit"]' );
		self::assertSame( array( 'tiparna_qrwc_request', 'update', true ), array( $first?->getAttribute( 'name' ), $first?->getAttribute( 'value' ), $first?->hasAttribute( 'formnovalidate' ) ) );
	}

	public function test_other_plugins_change_a_row_as_in_the_cart(): void {
		$this->add_to_request( $this->create_product( 5 ), 1, array( 'engraving' => 'For Ada' ) );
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
		self::assertSame( 'Remove “MachineFor Ada Engraving: For Ada” from your quote request', $row?->querySelector( '.product-remove button' )?->getAttribute( 'aria-label' ) );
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
		$this->add_to_request( $this->create_product( 5 ) );

		$text = $this->open_request()->querySelector( '.tiparna-quote-requests__disclaimer' );

		self::assertSame( $expected, \is_null( $text ) ? null : self::text( $text ) );
		self::assertNull( $text?->querySelector( 'script' ) );
	}

	// WordPress runs the shortcodes of a page after its blocks have printed.
	public function test_what_a_visitor_types_runs_no_shortcode(): void {
		add_shortcode( 'acme_secret', static fn (): string => 'the secret' );
		$this->add_to_request( $this->create_product( 5 ) );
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
		$this->add_to_request( $this->create_product( 5 ) );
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

	// Plugins for shops in several languages answer this filter with the page in the visitor's language.
	public function test_a_translation_of_the_page_shows_the_request_too(): void {
		$translations = array();
		add_filter(
			'wpml_object_id',
			static function ( int $page, string $type, bool $keeps_original ) use ( &$translations ): ?int {
				return $translations[ "$type $page" ] ?? ( $keeps_original ? $page : null );
			},
			10,
			3
		);
		self::assertSame( get_permalink( $this->page_id ), Options::get_request_page_url() );

		$this->add_to_request( $this->create_product( 5 ) );
		$translation = $this->create_page();

		$translations[ "page $this->page_id" ] = $translation;
		$this->go_to( $translation );

		self::assertSame( 'Machine', self::text( $this->open_request()->querySelector( '.product-name a' ) ) );
		self::assertSame( get_permalink( $translation ), Options::get_request_page_url() );
	}

	#[RunInSeparateProcess]
	public function test_other_pages_stay_in_caches(): void {
		$this->go_to( $this->create_page() );
		$this->run_hooked( 'template_redirect', RequestPage::class );
		self::assertFalse( \defined( 'DONOTCACHEPAGE' ) );
	}

	public function test_saving_the_settings_makes_one_page_and_brings_it_back(): void {
		wp_delete_post( $this->page_id, true );
		delete_option( 'tiparna_qrwc_request_page' );
		self::assertSame( '0', $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'page' AND post_content LIKE '%wp:tiparna-quote-requests/request /%'" ), 'WooCommerce would take over the page that is there, and this row deletes it.' );

		update_option( 'tiparna_qrwc_requests_enabled', 'no' );
		$this->save_settings();
		self::assertFalse( get_option( 'tiparna_qrwc_request_page' ) );

		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		$this->save_settings();
		$this->page_id = (int) get_option( 'tiparna_qrwc_request_page' );
		$this->pages[] = $this->page_id;
		$page          = get_post( $this->page_id );
		self::assertSame( array( 'page', 'publish', 'Your quote request', 'your-quote-request', '<!-- wp:tiparna-quote-requests/request /-->' ), array( $page?->post_type, $page?->post_status, $page?->post_title, $page?->post_name, $page?->post_content ) );

		$this->save_settings();
		self::assertSame( $this->page_id, (int) get_option( 'tiparna_qrwc_request_page' ) );

		wp_trash_post( $this->page_id );
		$this->save_settings();
		self::assertSame( array( $this->page_id, 'publish' ), array( (int) get_option( 'tiparna_qrwc_request_page' ), get_post_status( $this->page_id ) ) );

		wp_delete_post( $this->page_id, true );
		$this->save_settings();
		$next          = (int) get_option( 'tiparna_qrwc_request_page' );
		$this->pages[] = $next;
		self::assertNotSame( $this->page_id, $next );
		self::assertSame( 'publish', get_post_status( $next ) );
	}

	public function test_the_page_is_made_in_the_sites_language(): void {
		wp_delete_post( $this->page_id, true );
		$this->work_in_german( $this->save_settings( ... ) );

		$page          = (int) get_option( 'tiparna_qrwc_request_page' );
		$this->pages[] = $page;
		self::assertSame( 'Your quote request in en_US', get_post_field( 'post_title', $page ) );
	}

	protected function save_settings(): void {
		$this->run_hooked( 'woocommerce_update_options_tiparna-quote-requests_requests', RequestPage::class );
	}
}
