<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestButton;
use Tiparna\QuoteRequests\Requests\RequestList;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\ShowsProductsTrait;
use Tiparna\QuoteRequests\Tests\Support\StartsSessionTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( RequestButton::class )]
final class RequestButtonTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;
	use ShowsProductsTrait;
	use StartsSessionTrait;
	use VisitsQuotesTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_request_page',
		'tiparna_qrwc_request_button_text',
		'tiparna_qrwc_disable_purchase',
		'tiparna_qrwc_hide_price',
		'tiparna_qrwc_allow_out_of_stock',
		'woocommerce_cart_redirect_after_add',
	);

	protected const string BUTTON = 'button[name="tiparna_qrwc_request_product"]';

	protected int $page_id = 0;

	#[Before]
	protected function open_requests_to_everyone(): void {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		$this->page_id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Your quote request',
				'post_status' => 'publish',
			)
		);
		update_option( 'tiparna_qrwc_request_page', $this->page_id );
		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
	}

	#[After]
	protected function delete_page(): void {
		wp_delete_post( $this->page_id, true );
		unset( $GLOBALS['product'] );
	}

	// The fields of a product's form with our button, as they reach the server. WooCommerce then looks at the same request for a product to put into the cart.
	protected function press( array $fields, int $user_id = 0 ): void {
		wp_set_current_user( $user_id );
		wc_clear_notices();
		$_POST    = wp_slash( $fields );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification -- The row's own request.
		$this->run_hooked( 'wp_loaded', RequestButton::class );
		\WC_Form_Handler::add_to_cart_action();
	}

	protected static function get_requested(): array {
		return \array_map( static fn ( array $item ): array => array( $item['product_id'], $item['variation_id'], $item['variation'], $item['quantity'] ), \array_values( (array) WC()->session->get( RequestList::SESSION_KEY, array() ) ) );
	}

	protected static function get_notices( string $type ): array {
		return \array_column( wc_get_notices( $type ), 'notice' );
	}

	public static function shops(): array {
		return array(
			'new-shop'                => array( '', '' ),
			'leads-to-the-cart'       => array( 'yes', '' ),
			'theme-leads-to-checkout' => array( '', 'https://example.org/checkout/' ),
		);
	}

	#[DataProvider( 'shops' )]
	public function test_a_press_puts_the_product_on_the_request_and_leaves_the_cart_alone( string $leads_to_cart, string $theme_leads_to ): void {
		'' !== $leads_to_cart && update_option( 'woocommerce_cart_redirect_after_add', $leads_to_cart );
		'' !== $theme_leads_to && add_filter( 'woocommerce_add_to_cart_redirect', static fn (): string => $theme_leads_to, 99 );
		add_filter( 'wp_redirect', static fn ( string $location ) => throw new \UnexpectedValueException( $location ) );
		$product = $this->create_product( 5 );

		$this->press(
			array(
				'quantity'                     => '2',
				'tiparna_qrwc_request_product' => (string) $product->get_id(),
			)
		);

		self::assertSame( array( array( $product->get_id(), 0, array(), 2 ) ), self::get_requested() );
		self::assertSame( array(), WC()->cart->get_cart() );
		self::assertSame( array( '&ldquo;Machine&rdquo; is on your quote request, which is not sent yet. Add more products, or <a class="tiparna-quote-requests-button__link" href="' . get_permalink( $this->page_id ) . '">review and send it</a>.' ), self::get_notices( 'success' ) );

		// WooCommerce's own button works as before.
		if ( '' === $leads_to_cart . $theme_leads_to ) {
			wc_clear_notices();
			$_REQUEST = array( 'add-to-cart' => (string) $product->get_id() );
			\WC_Form_Handler::add_to_cart_action();
			self::assertSame( array( 1 ), \array_column( WC()->cart->get_cart(), 'quantity' ) );
			self::assertStringContainsString( 'added to your cart', self::get_notices( 'success' )[0] );
		}
	}

	// The form of a product with options names it in a field of its own, whichever button sends it.
	public function test_a_variation_needs_its_choice(): void {
		$product   = $this->create_variable_product();
		$variation = $product->get_children()[1];
		$fields    = array(
			'attribute_size'               => '',
			'quantity'                     => '1',
			'add-to-cart'                  => (string) $product->get_id(),
			'product_id'                   => (string) $product->get_id(),
			'variation_id'                 => '0',
			'tiparna_qrwc_request_product' => (string) $product->get_id(),
		);

		$this->press( $fields );
		self::assertSame( array( array(), array() ), array( self::get_requested(), WC()->cart->get_cart() ) );
		self::assertCount( 1, $this->get_errors() );

		$this->press( array( 'attribute_size' => 'L', 'variation_id' => (string) $variation ) + $fields ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One choice.
		self::assertSame( array( array( $product->get_id(), $variation, array( 'attribute_size' => 'L' ), 1 ) ), self::get_requested() );
		self::assertSame( array( array(), array() ), array( $this->get_errors(), WC()->cart->get_cart() ) );

		// It sells out while the page is open, and the other size does not.
		$large = wc_get_product( $variation );
		$large->set_stock_status( 'outofstock' );
		$large->save();
		$this->press( array( 'attribute_size' => 'L', 'variation_id' => (string) $variation ) + $fields ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One choice.
		self::assertSame( array( 'There is not enough of “' . $large->get_name() . '” in stock for your request (0 available).' ), \array_map( 'html_entity_decode', $this->get_errors() ) );
	}

	public static function refusals(): array {
		$cannot = 'A quote for this product cannot be requested.';
		return array(
			'requests-off'           => array( static fn () => update_option( 'tiparna_qrwc_requests_enabled', 'no' ), $cannot ),
			'other-customers-only'   => array( static fn () => update_option( 'tiparna_qrwc_requests_customers', 'logged_in' ), $cannot ),
			'no-page'                => array( static fn () => update_option( 'tiparna_qrwc_request_page', '' ), $cannot ),
			'page-in-the-trash'      => array( static fn () => wp_trash_post( (int) get_option( 'tiparna_qrwc_request_page' ) ), $cannot ),
			'deleted-product'        => array( static fn ( \WC_Product $product ) => $product->delete( true ), $cannot ),
			'out-of-stock'           => array( static fn ( \WC_Product $product ) => wc_update_product_stock( $product, 0 ), $cannot ),
			'more-than-there-is'     => array( static fn ( \WC_Product $product ) => wc_update_product_stock( $product, 1 ), 'There is not enough of “Machine” in stock for your request (1 available).' ),
			'another-plugin-says-no' => array( static fn () => add_filter( 'woocommerce_add_to_cart_validation', '__return_false' ), '' ),
		);
	}

	public static function only_requested(): array {
		return array(
			// What the shop turns on, the product's price and stock, then how many are requested.
			'sold-only-by-quote'       => array( array( 'disable_purchase' ), '20', 5, 2 ),
			'with-a-hidden-price'      => array( array( 'disable_purchase', 'hide_price' ), '20', 5, 2 ),
			'without-a-price'          => array( array(), '', 5, 2 ),
			'not-in-stock'             => array( array( 'allow_out_of_stock' ), '20', 0, 2 ),
			'more-than-there-is'       => array( array( 'allow_out_of_stock' ), '20', 1, 7 ),
			'all-of-it-and-not-priced' => array( array( 'disable_purchase', 'hide_price', 'allow_out_of_stock' ), '', 0, 7 ),
		);
	}

	#[DataProvider( 'only_requested' )]
	public function test_what_cannot_be_bought_can_be_requested_and_never_reaches_the_cart( array $rules, string $price, int $stock, int $quantity ): void {
		foreach ( $rules as $rule ) {
			update_option( "tiparna_qrwc_$rule", 'yes' );
		}

		$product = $this->create_product( $stock );
		$product->set_regular_price( $price );
		$product->save();
		wp_cache_flush(); // WooCommerce keeps the product for as long as a page takes, and the press is the next one.

		$this->press(
			array(
				'quantity'                     => (string) $quantity,
				'tiparna_qrwc_request_product' => (string) $product->get_id(),
			)
		);

		self::assertSame( array( array( array( $product->get_id(), 0, array(), $quantity ) ), array() ), array( self::get_requested(), WC()->cart->get_cart() ) );
		self::assertSame( array(), $this->get_errors() );
	}

	// A cached page can show the button after it has gone. The product must not end up in the cart then, though the form of a product with options names it.
	#[DataProvider( 'refusals' )]
	public function test_what_cannot_be_requested_ends_up_nowhere( \Closure $change, string $message ): void {
		$product = $this->create_product( 5 );
		$id      = (string) $product->get_id();
		$change( $product );
		wp_cache_flush(); // WooCommerce keeps the product for as long as a page takes, and the press is the next one.

		$this->press(
			array(
				'quantity'                     => '2',
				'add-to-cart'                  => $id,
				'tiparna_qrwc_request_product' => $id,
			)
		);

		self::assertSame( array( array(), array() ), array( self::get_requested(), WC()->cart->get_cart() ) );
		self::assertSame( array(), self::get_notices( 'success' ) );
		self::assertSame( '' === $message ? array() : array( $message ), \array_map( 'html_entity_decode', $this->get_errors() ) ); // That plugin gives its own reason.
	}

	// WooCommerce speaks of the cart here and leads to it, which does not hold the product.
	public function test_a_press_too_many_is_refused_without_a_word_of_the_cart(): void {
		$single = $this->create_product( 5 );
		$single->set_sold_individually( true );
		$single->save();
		$messages = array();
		foreach ( array( $single, $this->create_product( 1 ) ) as $product ) {
			$this->press( array( 'tiparna_qrwc_request_product' => (string) $product->get_id() ) );
			$this->press( array( 'tiparna_qrwc_request_product' => (string) $product->get_id() ) );
			\array_push( $messages, ...self::get_notices( 'error' ) );
		}

		self::assertSame( array( 'You can only request one of &ldquo;Machine&rdquo;.', 'There is not enough of &ldquo;Machine&rdquo; in stock for your request (1 available).' ), $messages );
		self::assertSame( array( 1, 1 ), \array_column( self::get_requested(), 3 ) );
	}

	public function test_an_account_requests_what_guests_cannot(): void {
		update_option( 'tiparna_qrwc_requests_customers', 'logged_in' );
		$user    = $this->create_user( 'grace', 'customer' );
		$product = $this->create_product( 5 );

		$this->press( array( 'tiparna_qrwc_request_product' => (string) $product->get_id() ), $user );
		$list = new RequestList(); // The next page asks again.
		$list->open();
		$list->close();

		self::assertSame( array( array( $product->get_id(), 0, array(), 1 ) ), self::get_requested() );
	}

	public static function invalid_products(): array {
		return array(
			'nothing'         => array( '' ),
			'text'            => array( 'table' ),
			'negative'        => array( '-5' ),
			'a-list'          => array( array( '5' ) ),
			'grouped-product' => array( 'grouped' ),
		);
	}

	#[DataProvider( 'invalid_products' )]
	public function test_a_press_that_names_no_product_is_refused( string|array $value ): void {
		if ( 'grouped' === $value ) {
			$grouped = new \WC_Product_Grouped();
			$grouped->set_children( array( $this->create_product( 5 )->get_id() ) );
			$this->products[] = $grouped->save();
			$value            = (string) $grouped->get_id();
		}

		$GLOBALS['product'] = $this->create_product( 5 );
		$this->press( array( 'tiparna_qrwc_request_product' => $value ) );

		self::assertSame( array( array(), array() ), array( self::get_requested(), WC()->cart->get_cart() ) );
		self::assertSame( array( 'A quote for this product cannot be requested.' ), $this->get_errors() );
	}

	public static function places(): array {
		return array(
			'simple-in-the-form'       => array( 'form', 'simple', false ),
			'variable-in-the-form'     => array( 'form', 'variable', false ),
			'simple-in-the-new-form'   => array( 'new-form', 'simple', true ),
			'variable-in-the-new-form' => array( 'new-form', 'variable', true ),
			'simple-in-a-list'         => array( 'list', 'simple', true ),
			'simple-in-a-new-list'     => array( 'new-list', 'simple', true ),
		);
	}

	// Where a script of WooCommerce sends the form, the button belongs to an empty one, since that script puts whatever is sent into the cart.
	#[DataProvider( 'places' )]
	#[IgnoreDeprecations( 'Calling is_a\(\) with a string' )] // PHP 8.6 reports it in WooCommerce's ProductSchema, for the attributes of each variation.
	public function test_each_place_shows_one_button( string $place, string $type, bool $has_own_form ): void {
		$product = 'variable' === $type ? $this->create_variable_product() : $this->create_product( 5 );

		$page    = $this->show( $place, $product );
		$buttons = $page->querySelectorAll( self::BUTTON );

		self::assertCount( 1, $buttons );
		$button = $buttons->item( 0 );
		self::assertSame( array( (string) $product->get_id(), 'Request a quote' ), array( $button?->getAttribute( 'value' ), self::text( $button ) ) );
		self::assertSame( ! \str_contains( $place, 'list' ), $button?->closest( 'form' ) instanceof \Dom\Element );
		if ( $has_own_form ) {
			$form = $page->getElementById( (string) $button?->getAttribute( 'form' ) );
			self::assertSame( array( 'FORM', 'post' ), array( $form?->tagName, $form?->getAttribute( 'method' ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
			self::assertNull( $button?->closest( 'form' )?->getAttribute( 'method' ), 'WooCommerce now loads the page again for its own button.' );
		} else {
			self::assertFalse( $button?->hasAttribute( 'form' ) );
		}
	}

	// Bundles and composites bring the classic form along into the block.
	#[DataProvider( 'older_types' )]
	public function test_the_older_form_inside_the_new_block_shows_one_button_of_its_own( string $type ): void {
		$product = $this->create_product( 5 );
		$class   = new class( $product->get_id() ) extends \WC_Product_Simple {
			public static string $type = '';

			public function get_type(): string {
				return self::$type;
			}
		};

		$class::$type = $type;
		add_filter( 'woocommerce_product_class', static fn (): string => $class::class );
		add_filter( 'woocommerce_product_type_query', static fn (): string => $type );
		add_action( "woocommerce_{$type}_add_to_cart", 'woocommerce_simple_add_to_cart' );
		wp_cache_flush();

		$buttons = $this->show( 'new-form', $class )->querySelectorAll( self::BUTTON );

		self::assertCount( 1, $buttons );
		self::assertSame( 'post', $buttons->item( 0 )?->closest( 'form' )?->getAttribute( 'method' ) );
		self::assertFalse( $buttons->item( 0 )?->hasAttribute( 'form' ) );
		self::assertSame( 'composite' === $type, $buttons->item( 0 )?->classList->contains( 'composite_add_to_cart_button' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	public static function older_types(): array {
		return array(
			'bundle'    => array( 'bundle' ),
			'composite' => array( 'composite' ),
		);
	}

	public static function hidden(): array {
		$off    = static fn () => update_option( 'tiparna_qrwc_requests_enabled', 'no' );
		$others = static fn () => update_option( 'tiparna_qrwc_requests_customers', 'logged_in' );
		return array(
			'form-while-requests-are-off'     => array( 'form', $off ),
			'new-form-while-requests-are-off' => array( 'new-form', $off ),
			'list-while-requests-are-off'     => array( 'list', $off ),
			'form-without-a-page'             => array( 'form', static fn () => update_option( 'tiparna_qrwc_request_page', '' ) ),
			'form-for-other-customers'        => array( 'form', $others ),
			'new-form-for-other-customers'    => array( 'new-form', $others ),
			'list-for-other-customers'        => array( 'list', $others ),
			'new-form-product-out-of-stock'   => array( 'new-form', static fn ( \WC_Product $product ) => wc_update_product_stock( $product, 0 ) ),
			'list-product-out-of-stock'       => array( 'list', static fn ( \WC_Product $product ) => wc_update_product_stock( $product, 0 ) ),
			'list-product-with-choices'       => array( 'list', static fn () => add_filter( 'woocommerce_product_supports', static fn ( bool $supports, string $feature ): bool => 'ajax_add_to_cart' !== $feature && $supports, 10, 2 ) ),
		);
	}

	#[DataProvider( 'hidden' )]
	public function test_no_button_shows_where_a_press_would_lead_nowhere( string $place, \Closure $change ): void {
		$product = $this->create_product( 5 );
		$change( $product );
		$product = wc_get_product( $product->get_id() );
		self::assertInstanceOf( \WC_Product::class, $product );

		$page = $this->show( $place, $product );

		self::assertCount( 0, $page->querySelectorAll( self::BUTTON ) );
		self::assertNotSame( '', self::text( $page->querySelector( 'body' ) ) );
	}

	public function test_a_list_offers_only_the_request_where_a_product_cannot_be_bought(): void {
		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );

		foreach ( array( 'list', 'new-list' ) as $place ) {
			$page = $this->show( $place, $this->create_product( 5 ) );
			self::assertSame( array( 1, 0 ), array( $page->querySelectorAll( self::BUTTON )->length, $page->querySelectorAll( 'a.button, .add_to_cart_button' )->length ), $place );
		}
	}

	// Ten products in a list mean ten buttons, which a screen reader lists without the products around them.
	public function test_a_button_in_a_list_names_its_product(): void {
		$product = $this->create_product( 5 );
		$product->set_name( 'Table "Oak"' );

		self::assertSame( 'Request a quote: “Table "Oak"”', $this->show( 'list', $product )->querySelector( self::BUTTON )?->getAttribute( 'aria-label' ) );
		self::assertFalse( $this->show( 'form', $product )->querySelector( self::BUTTON )?->hasAttribute( 'aria-label' ) );
	}

	public static function lists(): array {
		return array(
			'theme' => array( 'list', 'a' ),
			'block' => array( 'new-list', 'button:not([name])' ),
		);
	}

	public function test_the_button_in_the_new_form_has_the_classes_of_a_wordpress_button(): void {
		self::assertTrue( $this->show( 'new-form', $this->create_product( 5 ) )->querySelector( self::BUTTON )?->matches( '.wp-block-button > .wp-block-button__link' ) );
	}

	// WooCommerce's scripts put a product into the cart at a press on any button of their classes.
	#[DataProvider( 'lists' )]
	public function test_a_button_in_a_list_looks_like_the_one_for_the_cart_and_does_not_act_like_it( string $place, string $cart_button ): void {
		add_filter( 'woocommerce_loop_add_to_cart_args', static fn ( array $args ): array => array( 'class' => $args['class'] . ' acme-round' ) + $args );
		$page   = $this->show( $place, $this->create_product( 5 ) );
		$own    = $page->querySelector( self::BUTTON );
		$theirs = $page->querySelector( $cart_button );

		$classes = \iterator_to_array( $own->classList ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertContains( 'list' === $place ? 'acme-round' : 'wp-block-button__link', $classes );
		self::assertSame( array(), \preg_grep( '/add_to_cart|product_type|interactive/', $classes ) );
		self::assertSame( (string) $theirs?->getAttribute( 'style' ), (string) $own?->getAttribute( 'style' ) );
		self::assertSame( 'new-list' === $place, $own?->closest( '.align-center.has-small-font-size[style="margin-bottom:1rem"]' ) instanceof \Dom\Element );
		self::assertSame( array(), \preg_grep( '/^data-/', $own?->closest( '.tiparna-quote-requests-button' )?->getAttributeNames() ?? array( 'data-none' ) ) );
	}

	public static function texts(): array {
		return array(
			'shop'                => array( 'Ask <us>', '', 'Ask <us>' ),
			'product'             => array( 'Ask us', 'Price & terms', 'Price & terms' ),
			'emptied-by-the-shop' => array( '', '', 'Request a quote' ),
			'only-spaces'         => array( '  ', '', 'Request a quote' ),
		);
	}

	#[DataProvider( 'texts' )]
	public function test_the_shop_and_each_product_can_name_the_button( string $shop, string $own, string $expected ): void {
		$product = $this->create_product( 5 );
		$product->update_meta_data( '_tiparna_qrwc_request_button_text', $own );
		$product->save();
		update_option( 'tiparna_qrwc_request_button_text', $shop );

		self::assertSame( $expected, self::text( $this->show( 'form', $product )->querySelector( self::BUTTON ) ) );
	}

	// The button's script asks for the messages alone, and the next page must not show them again.
	public function test_a_press_in_the_background_answers_with_its_message(): void {
		$product = $this->create_product( 5 );
		$answer  = self::request(
			\sprintf(
				"wc_load_cart();
				add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
				\$_SERVER['HTTP_ACCEPT'] = 'application/json';
				\$_REQUEST = \$_POST = array( 'tiparna_qrwc_request_product' => '%d' );
				ob_start();
				add_action(
					'shutdown',
					static function (): void {
						\$answer = json_decode( (string) ob_get_clean(), true );
						echo wp_json_encode( array( array_keys( \$answer ), str_contains( \$answer['notices'], 'review and send it' ), count( (array) WC()->session->get( 'tiparna_qrwc_request' ) ), wc_notice_count(), WC()->cart->get_cart_contents_count() ) );
						WC()->session->destroy_session();
					},
					0
				);
				do_action( 'wp_loaded' );",
				$product->get_id()
			)
		);

		self::assertSame( '[["notices"],true,1,0,0]', $answer['last'] );
	}
}
