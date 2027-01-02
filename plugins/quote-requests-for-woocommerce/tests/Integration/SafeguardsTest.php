<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use Automattic\WooCommerce\Internal\ProductFilters\FilterDataProvider;
use Automattic\WooCommerce\Internal\ProductFilters\QueryClauses;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\StartsSessionTrait;

#[CoversClass( Safeguards::class )]
final class SafeguardsTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use LoadsAdminScreensTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;
	use StartsSessionTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_requests_terms_product_cat',
		'tiparna_qrwc_disable_purchase',
		'tiparna_qrwc_hide_price',
	);

	protected const array HIDDEN = array(
		'_tiparna_qrwc_disable_purchase' => 'yes',
		'_tiparna_qrwc_hide_price'       => 'yes',
	);

	protected const string FILTER = 'quote_requests_for_woocommerce/price/should_hide';

	protected int $category = 0;

	#[Before]
	protected function open_requests_to_everyone(): void {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
		wp_set_current_user( 0 );
	}

	#[After]
	protected function leave_the_admin_area(): void {
		wp_delete_term( $this->category, 'product_cat' );
		unset( $GLOBALS['current_screen'], $_REQUEST['action'] );
		wp_set_current_user( 0 );
	}

	protected function hide( \WC_Product $product, string $price, array $meta = self::HIDDEN ): \WC_Product {
		foreach ( $meta as $key => $value ) {
			$product->update_meta_data( $key, $value );
		}

		$product->save();
		foreach ( $product->is_type( 'variable' ) ? $product->get_children() : array( $product->get_id() ) as $id ) {
			$priced = wc_get_product( $id );
			self::assertInstanceOf( \WC_Product::class, $priced );
			$priced->set_regular_price( (string) ( (float) $price + 100 ) );
			$priced->set_sale_price( $price );
			$priced->save();
		}

		return $this->read( $product );
	}

	protected function read( \WC_Product $product ): \WC_Product {
		$product = wc_get_product( $product->get_id() );
		self::assertInstanceOf( \WC_Product::class, $product );

		return $product;
	}

	protected static function ask_store_api( string $route, array $params = array() ): mixed {
		$request = new \WP_REST_Request( 'GET', "/wc/store/v1/$route" );
		$request->set_query_params( $params );
		return \json_decode( (string) wp_json_encode( rest_do_request( $request )->get_data() ), true );
	}

	// The row's own products that a visitor finds, in the order the shop gives them.
	protected function find( array $params ): array {
		return \array_values( \array_intersect( \array_column( self::ask_store_api( 'products', array( 'per_page' => 100 ) + $params ), 'id' ), $this->products ) );
	}

	protected static function get_range( array $ids ): ?array {
		$range = self::ask_store_api(
			'products/collection-data',
			array(
				'calculate_price_range' => true,
				'include'               => $ids,
			)
		)['price_range'];
		return null === $range ? null : array( $range['min_price'], $range['max_price'] );
	}

	public static function products(): array {
		return array(
			'simple'          => array( 'simple' ),
			'variable'        => array( 'variable' ),
			'part-of-a-group' => array( 'grouped' ),
		);
	}

	#[DataProvider( 'products' )]
	#[IgnoreDeprecations( 'Calling is_a\(\) with a string' )] // PHP 8.6 reports it in WooCommerce's ProductSchema, for the attributes of each variation.
	public function test_no_visitor_learns_a_hidden_price( string $type ): void {
		$product = $this->hide( 'variable' === $type ? $this->create_variable_product() : $this->create_product( 5 ), '98765', array() );
		$seen    = $product;
		if ( 'grouped' === $type ) {
			$seen = new \WC_Product_Grouped();
			$seen->set_children( array( $product->get_id() ) );
			$this->products[] = $seen->save();
		}

		$look = function () use ( $seen ): string {
			$product = $this->read( $seen );
			$ids     = array( $product->get_id(), ...( $product->is_type( 'variable' ) ? $product->get_children() : array() ) );
			$data    = new \WC_Structured_Data();
			$data->generate_product_data( $product );
			$answers = array(
				$product->get_price(),
				$product->get_regular_price(),
				$product->get_sale_price(),
				$product->get_price_html(),
				$data->get_data(),
				$product instanceof \WC_Product_Variable ? array( $product->get_variation_prices( true ), $product->get_available_variations() ) : null,
				\array_map( static fn ( int $id ): mixed => self::ask_store_api( "products/$id" ), $ids ),
			);
			return (string) wp_json_encode( $answers );
		};
		self::assertMatchesRegularExpression( '/98765.*98865/', $look() );

		$this->hide( $product, '98765' );

		self::assertDoesNotMatchRegularExpression( '/98,?[78]65/', $look() );
		self::assertSame( '98765', $this->read( $product->is_type( 'variable' ) ? $this->read( wc_get_product( $product->get_children()[0] ) ) : $product )->get_price( 'edit' ) );
	}

	public static function rules(): array {
		$off  = '_tiparna_qrwc_disable_purchase';
		$hide = '_tiparna_qrwc_hide_price';
		return array(
			// What the shop has turned on, the product's own fields, whether it is in the chosen category, then whether its price is hidden.
			'by-the-product'               => array( array(), self::HIDDEN, null, true ),
			'by-the-shop'                  => array( array( 'disable_purchase', 'hide_price' ), array(), null, true ),
			'by-both'                      => array( array( 'disable_purchase' ), array( $hide => 'yes' ), null, true ),
			'while-it-can-be-bought'       => array( array( 'hide_price' ), array(), null, false ),
			'the-product-can-be-bought'    => array( array( 'disable_purchase', 'hide_price' ), array( $off => 'no' ), null, false ),
			'the-product-shows-its-price'  => array( array( 'disable_purchase', 'hide_price' ), array( $hide => 'no' ), null, false ),
			'a-product-that-follows'       => array( array( 'disable_purchase', 'hide_price' ), array( $off => '', $hide => '' ), null, true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One choice.
			'in-the-chosen-category'       => array( array( 'disable_purchase', 'hide_price' ), array(), true, true ),
			'in-another-category'          => array( array( 'disable_purchase', 'hide_price' ), array(), false, false ),
			'an-exception-to-the-category' => array( array( 'disable_purchase', 'hide_price' ), array( '_tiparna_qrwc_requestable' => 'yes' ), false, true ),
			'it-cannot-be-requested'       => array( array(), self::HIDDEN + array( '_tiparna_qrwc_requestable' => 'no' ), null, false ),
		);
	}

	// WooCommerce filters and sorts in the database, so the rules stand there a second time.
	#[DataProvider( 'rules' )]
	public function test_filters_and_sorting_by_price_go_by_the_same_rules_as_the_price( array $shop, array $meta, ?bool $is_in_category, bool $is_hidden ): void {
		foreach ( $shop as $rule ) {
			update_option( "tiparna_qrwc_$rule", 'yes' );
		}

		$products = array(
			'hidden' => $this->hide( $this->create_product( 5 ), '500', $meta )->get_id(),
			'cheap'  => $this->hide( $this->create_product( 5 ), '200', array( '_tiparna_qrwc_requestable' => 'no' ) )->get_id(),
			'dear'   => $this->hide( $this->create_product( 5 ), '900', array( '_tiparna_qrwc_requestable' => 'no' ) )->get_id(),
		);
		if ( null !== $is_in_category ) {
			$above          = wp_insert_term( 'Machines', 'product_cat' );
			$this->category = $above['term_id'];
			$below          = wp_insert_term( 'Presses', 'product_cat', array( 'parent' => $this->category ) );
			wp_set_object_terms( $products['hidden'], $is_in_category ? $below['term_id'] : array(), 'product_cat' );
			update_option( 'tiparna_qrwc_requests_products', 'groups' );
			update_option( 'tiparna_qrwc_requests_terms_product_cat', array( (string) $this->category ) );
		}

		self::assertSame( $is_hidden ? '' : '500', $this->read( wc_get_product( $products['hidden'] ) )->get_price() );

		$between = array(
			'min_price' => '49900',
			'max_price' => '50100',
		);
		self::assertSame( $is_hidden ? array() : array( $products['hidden'] ), $this->find( $between ) );
		self::assertSame( $is_hidden ? null : array( '50000', '50000' ), self::get_range( array( $products['hidden'] ) ) );
		self::assertSame( array( '20000', '90000' ), self::get_range( \array_values( $products ) ) );

		$sorted = array( $products['cheap'], $products['hidden'], $products['dear'] );
		self::assertSame( $is_hidden ? array( $products['cheap'], $products['dear'], $products['hidden'] ) : $sorted, $this->find( array( 'orderby' => 'price', 'order' => 'asc' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One order.
		self::assertSame( $is_hidden ? array( $products['dear'], $products['cheap'], $products['hidden'] ) : \array_reverse( $sorted ), $this->find( array( 'orderby' => 'price', 'order' => 'desc' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One order.
	}

	// WPML and Polylang answer these two filters, and each translation of a category is a term of its own.
	public function test_a_chosen_category_stands_for_its_translations(): void {
		$product        = $this->hide( $this->create_product( 5 ), '500' );
		$chosen         = wp_insert_term( 'Machines', 'product_cat' );
		$this->category = $chosen['term_id'];
		$translation    = wp_insert_term( 'Maschinen', 'product_cat' );
		wp_set_object_terms( $product->get_id(), $translation['term_id'], 'product_cat' );
		update_option( 'tiparna_qrwc_requests_products', 'groups' );
		update_option( 'tiparna_qrwc_requests_terms_product_cat', array( (string) $this->category ) );
		$around = array(
			'min_price' => '49900',
			'max_price' => '50100',
		);
		self::assertSame( array( '500', array( $product->get_id() ) ), array( $this->read( $product )->get_price(), $this->find( $around ) ) );

		add_filter( 'wpml_active_languages', static fn (): array => \array_fill_keys( array( 'en', 'de' ), array() ) );
		add_filter( 'wpml_object_id', static fn ( int $id, string $type, bool $or_original, string $language ): int => array( $chosen['term_id'], 'product_cat', 'de' ) === array( $id, $type, $language ) ? $translation['term_id'] : $id, 10, 4 );

		self::assertSame( array( '', array() ), array( $this->read( $product )->get_price(), $this->find( $around ) ) );
		wp_delete_term( $translation['term_id'], 'product_cat' );
	}

	// Each is a query of its own in WooCommerce, with the same words. The widget's spans the whole shop.
	public function test_the_block_and_the_widget_for_prices_leave_a_hidden_one_out(): void {
		$hidden = $this->hide( $this->create_product( 5 ), '98765', array() );
		$shown  = $this->hide( $this->create_product( 5 ), '4', array() );
		$query  = array(
			'post_type' => 'product',
			'post__in'  => array( $hidden->get_id(), $shown->get_id() ),
		);
		$main   = new \ReflectionProperty( \WC_Query::class, 'product_query' );
		$before = $main->getValue();
		$look   = static fn (): array => array(
			(float) ( (array) wc_get_container()->get( FilterDataProvider::class )->with( wc_get_container()->get( QueryClauses::class ) )->get_filtered_price( $query ) )['max_price'],
			(float) ( (array) new \ReflectionMethod( \WC_Widget_Price_Filter::class, 'get_filtered_price' )->invoke( new \WC_Widget_Price_Filter() ) )['max_price'],
		);
		$main->setValue( null, new \WP_Query( $query ) );

		try {
			self::assertSame( array( 98765.0, 98765.0 ), $look() );
			$this->hide( $hidden, '98765' );
			list( $block, $widget ) = $look();
		} finally {
			$main->setValue( null, $before );
		}

		self::assertSame( 4.0, $block );
		self::assertLessThan( 98765.0, $widget );
	}

	public function test_a_list_that_woocommerce_kept_from_before_shows_no_hidden_price(): void {
		$this->hide( $this->create_product( 5 ), '98765', array() );
		$show = static function (): string {
			\ob_start();
			the_widget( \WC_Widget_Products::class, array( 'number' => 50 ), array( 'widget_id' => 'acme-products' ) );
			return (string) \ob_get_clean();
		};
		self::assertStringContainsString( '98,765.00', $show() );

		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		update_option( 'tiparna_qrwc_hide_price', 'yes' );

		self::assertStringContainsString( 'Machine', $show() );
		self::assertStringNotContainsString( '98,765', $show() );
	}

	public function test_a_group_leaves_the_price_filter_while_the_shop_hides_a_price(): void {
		$part  = $this->hide( $this->create_product( 5 ), '500', array() );
		$group = new \WC_Product_Grouped();
		$group->set_children( array( $part->get_id() ) );
		$this->products[] = $group->save();
		$group->get_data_store()->sync_price( $group );
		$around = array(
			'min_price' => '49900',
			'max_price' => '50100',
			'orderby'   => 'id',
			'order'     => 'asc',
		);
		self::assertSame( array( $part->get_id(), $group->get_id() ), $this->find( $around ) );

		$this->hide( $part, '500' );
		self::assertSame( array(), $this->find( $around ) );
	}

	public static function workplaces(): array {
		$admin = static fn () => set_current_screen( 'edit-product' );
		$ajax  = static function ( string $action ): \Closure {
			return static function () use ( $action ): void {
				set_current_screen( 'edit-product' );
				add_filter( 'wp_doing_ajax', '__return_true' );
				$_REQUEST['action'] = $action;
			};
		};
		return array(
			'a-page-of-the-website'         => array( static fn () => null, '' ),
			'the-admin-area'                => array( $admin, '500' ),
			'adding-to-an-order'            => array( $ajax( 'woocommerce_add_order_item' ), '500' ),
			'the-quick-edit-of-a-product'   => array( $ajax( 'inline-save' ), '500' ),
			'another-plugins-feed'          => array( $ajax( 'acme_make_feed' ), '' ),
			'a-job-with-the-login-of-staff' => array( $admin, '', 'action_scheduler_run_queue' ),
			'an-email-that-stock-is-back'   => array( $admin, '', 'woocommerce_email_stock_notification_product' ),
			'a-block-of-an-email'           => array( $admin, '', 'render_block' ),
		);
	}

	#[DataProvider( 'workplaces' )]
	public function test_staff_see_hidden_prices_where_they_work_and_customers_nowhere( \Closure $go, string $expected, string $hook = 'acme_page' ): void {
		$product = $this->hide( $this->create_product( 5 ), '500' );
		$go();

		$prices = array();
		remove_all_filters( $hook );
		add_action(
			$hook,
			static function () use ( $product, &$prices ): void {
				$prices[] = $product->get_price();
			}
		);
		foreach ( array( $this->create_user( 'howard', 'shop_manager' ), $this->create_user( 'grace', 'customer' ) ) as $user ) {
			wp_set_current_user( $user );
			do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The row's own.
		}

		self::assertSame( array( $expected, '' ), $prices );
	}

	public function test_staff_see_hidden_prices_over_woocommerces_api_and_not_in_what_they_show_customers(): void {
		$product = $this->hide( $this->create_product( 5 ), '500' );
		$staff   = $this->create_user( 'howard', 'shop_manager' );
		$ask     = static fn ( string $route ): array => self::request( "define( 'REST_REQUEST', true ); wp_set_current_user( $staff ); \$GLOBALS['wp']->query_vars['rest_route'] = '$route'; echo wp_json_encode( wc_get_product( {$product->get_id()} )->get_price() );" );

		self::assertSame( array( '"500"', '"500"', '""', '""', '""' ), \array_map( static fn ( string $route ): string => $ask( $route )['last'], array( '/wc/v3/products', '/wc-analytics/products', '/wc/store/v1/products', '/wp/v2/block-renderer/woocommerce/product-on-sale', '/acme/v1/feeds/7/generate' ) ) );
	}

	public function test_a_product_sold_only_by_quote_reaches_no_cart(): void {
		$product   = $this->hide( $this->create_product( 5 ), '500', array( '_tiparna_qrwc_disable_purchase' => 'yes' ) );
		$variable  = $this->hide( $this->create_variable_product(), '20', array( '_tiparna_qrwc_disable_purchase' => 'yes' ) );
		$variation = $this->read( wc_get_product( $variable->get_children()[0] ) );

		self::assertSame( array( false, false, false ), \array_map( static fn ( \WC_Product $product ): bool => $product->is_purchasable(), array( $product, $variable, $variation ) ) );
		self::assertSame( '500', $product->get_price() );
		self::assertFalse( WC()->cart->add_to_cart( $product->get_id() ) );
		wc_clear_notices();

		update_option( 'tiparna_qrwc_requests_enabled', 'no' );
		self::assertTrue( $this->read( $product )->is_purchasable() );
	}

	public function test_both_rules_hold_while_the_plugin_has_not_booted_whatever_others_say(): void {
		$hidden = $this->hide( $this->create_product( 5 ), '500' )->get_id();
		$shown  = $this->hide( $this->create_product( 5 ), '200', array( '_tiparna_qrwc_disable_purchase' => 'yes' ) )->get_id();
		$probe  = "add_filter( '" . self::FILTER . "', '__return_false' ); foreach ( array( $hidden, $shown ) as \$id ) { \$product = wc_get_product( \$id ); \$answers[] = array( \$product->get_price(), \$product->is_purchasable() ); } echo wp_json_encode( array( did_action( 'quote_requests_for_woocommerce/boot/succeeded' ), \$answers ) );";

		$request = self::request( $probe, "--exec=WP_CLI::add_wp_hook( 'plugins_loaded', static fn () => remove_all_actions( 'plugins_loaded', 15 ), 1 );" );

		self::assertSame( '[0,[["",false],["200",false]]]', $request['last'], $request['output'] );
	}

	public function test_another_plugin_can_show_the_price_to_some(): void {
		$product = $this->hide( $this->create_product( 5 ), '500' );
		add_filter( self::FILTER, static fn ( bool $should_hide, \WC_Product $product ): bool => 'Machine' !== $product->get_name(), 10, 2 );

		self::assertSame( array( '500', false ), array( $product->get_price(), $product->is_purchasable() ) );
	}
}
