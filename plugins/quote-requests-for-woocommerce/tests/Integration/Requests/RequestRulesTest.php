<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestRules;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( RequestRules::class )]
final class RequestRulesTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_roles',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_requests_terms_product_cat',
		'tiparna_qrwc_requests_terms_product_tag',
		'tiparna_qrwc_requests_terms_acme_line',
		'tiparna_qrwc_disable_purchase',
	);

	// The terms a row made, by taxonomy.
	protected array $terms = array();

	#[Before]
	protected function open_requests_to_everyone(): void {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}

		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
	}

	#[After]
	protected function delete_terms(): void {
		foreach ( $this->terms as list( $term, $taxonomy ) ) {
			wp_delete_term( $term, $taxonomy );
		}

		$this->terms = array();
		unregister_taxonomy( 'acme_line' );
	}

	protected function create_term( string $name, string $taxonomy, int $parent_id = 0 ): int {
		$term = wp_insert_term( $name, $taxonomy, array( 'parent' => $parent_id ) );
		self::assertIsArray( $term );
		$this->terms[] = array( $term['term_id'], $taxonomy );

		return $term['term_id'];
	}

	protected function create_product_with( array $meta ): \WC_Product {
		$product = $this->create_product( 5 );
		foreach ( $meta as $key => $value ) {
			$product->update_meta_data( $key, $value );
		}

		$product->save();
		return $product;
	}

	public static function customers(): array {
		$choice = '_tiparna_qrwc_request_customers';
		$roles  = '_tiparna_qrwc_request_roles';
		return array(
			// The shop's choice and roles, the product's own fields, then who may: a visitor without a login, a customer, a subscriber.
			'nothing-stored'                  => array( null, null, array(), array( true, true, true ) ),
			'guests'                          => array( 'guests', null, array(), array( true, false, false ) ),
			'logged-in'                       => array( 'logged_in', null, array(), array( false, true, true ) ),
			'one-role'                        => array( 'roles', array( 'customer' ), array(), array( false, true, false ) ),
			'no-role'                         => array( 'roles', null, array(), array( false, false, false ) ),
			'a-product-with-a-choice'         => array( 'guests', null, array( $choice => 'logged_in' ), array( false, true, true ) ),
			'a-product-that-follows-the-shop' => array( 'guests', null, array( $choice => '' ), array( true, false, false ) ),
			'a-product-with-its-own-roles'    => array(
				'roles',
				array( 'customer' ),
				array(
					$choice => 'roles',
					$roles  => array( 'subscriber' ),
				),
				array( false, false, true ),
			),
			'a-product-without-a-role'        => array( 'roles', array( 'customer' ), array( $choice => 'roles' ), array( false, false, false ) ),
			'an-exception-for-the-product'    => array( 'roles', null, array( '_tiparna_qrwc_requestable' => 'yes' ), array( false, false, false ) ),
			'roles-a-product-no-longer-uses'  => array( 'all', null, array( $roles => array( 'subscriber' ) ), array( true, true, true ) ),
		);
	}

	#[DataProvider( 'customers' )]
	public function test_the_product_or_else_the_shop_says_who_may_request( ?string $choice, ?array $roles, array $meta, array $expected ): void {
		null !== $choice && update_option( 'tiparna_qrwc_requests_customers', $choice );
		null !== $roles && update_option( 'tiparna_qrwc_requests_roles', $roles );
		$product = $this->create_product_with( $meta );
		$users   = array( 0, $this->create_user( 'grace', 'customer' ), $this->create_user( 'howard', 'subscriber' ) );

		self::assertSame( $expected, \array_map( static fn ( int $user ): bool => tiparna_qrwc_can_request_product( $product, $user ), $users ) );

		// Without a user, it is about the visitor.
		wp_set_current_user( $users[1] );
		try {
			self::assertSame( $expected[1], tiparna_qrwc_can_request_product( $product->get_id() ) );
		} finally {
			wp_set_current_user( 0 );
		}
	}

	// Such as a plugin for wholesale prices, which stores no role with the account.
	public function test_a_role_that_a_plugin_gives_the_visitor_for_this_page_counts(): void {
		update_option( 'tiparna_qrwc_requests_customers', 'roles' );
		update_option( 'tiparna_qrwc_requests_roles', array( 'acme_wholesale' ) );
		$product = $this->create_product( 5 );
		wp_set_current_user( $this->create_user( 'grace', 'customer' ) );

		try {
			self::assertFalse( tiparna_qrwc_can_request_product( $product ) );
			wp_get_current_user()->roles[] = 'acme_wholesale';
			self::assertTrue( tiparna_qrwc_can_request_product( $product ) );
		} finally {
			wp_set_current_user( 0 );
		}
	}

	public function test_a_product_qualifies_through_any_chosen_group_also_one_another_plugin_adds(): void {
		register_taxonomy( 'acme_line', 'product', array( 'show_ui' => true ) );
		$furniture = $this->create_term( 'Furniture', 'product_cat' );
		$seats     = $this->create_term( 'Seats', 'product_cat', $furniture );
		$chairs    = $this->create_term( 'Chairs', 'product_cat', $seats );
		$office    = $this->create_term( 'Office', 'product_cat' );
		$lamps     = $this->create_term( 'Lamps', 'product_cat' );
		$oak       = $this->create_term( 'Oak', 'product_tag' );
		$classic   = $this->create_term( 'Classic', 'acme_line' );
		$product   = $this->create_product( 5 );
		wp_set_object_terms( $product->get_id(), array( $chairs, $office ), 'product_cat' );
		wp_set_object_terms( $product->get_id(), $oak, 'product_tag' );
		wp_set_object_terms( $product->get_id(), $classic, 'acme_line' );
		update_option( 'tiparna_qrwc_requests_products', 'groups' );

		$choices = array(
			'nothing'        => array( array(), false ),
			'its category'   => array( array( 'product_cat' => array( (string) $chairs ) ), true ),
			'its second one' => array( array( 'product_cat' => array( (string) $office ) ), true ),
			'the one above'  => array( array( 'product_cat' => array( (string) $seats ) ), true ),
			'the topmost'    => array( array( 'product_cat' => array( (string) $lamps, (string) $furniture ) ), true ),
			'another one'    => array( array( 'product_cat' => array( (string) $lamps ) ), false ),
			'its tag'        => array(
				array(
					'product_cat' => array( (string) $lamps ),
					'product_tag' => array( (string) $oak ),
				),
				true,
			),
			'its own group'  => array( array( 'acme_line' => array( (string) $classic ) ), true ),
			'another\'s tag' => array( array( 'product_tag' => array( (string) $chairs ) ), false ),
		);
		foreach ( $choices as $choice => list( $terms, $expected ) ) {
			foreach ( array( 'product_cat', 'product_tag', 'acme_line' ) as $taxonomy ) {
				update_option( "tiparna_qrwc_requests_terms_$taxonomy", $terms[ $taxonomy ] ?? array() );
			}

			self::assertSame( $expected, tiparna_qrwc_can_request_product( $product ), $choice );
		}
	}

	public function test_a_product_can_make_an_exception_from_the_shops_choice_of_products(): void {
		$refused = $this->create_product_with( array( '_tiparna_qrwc_requestable' => 'no' ) );
		$allowed = $this->create_product_with( array( '_tiparna_qrwc_requestable' => 'yes' ) );
		$neither = $this->create_product_with( array( '_tiparna_qrwc_requestable' => '' ) );

		self::assertSame( array( false, true, true ), \array_map( 'tiparna_qrwc_can_request_product', array( $refused, $allowed, $neither ) ) );

		update_option( 'tiparna_qrwc_requests_products', 'groups' );
		self::assertSame( array( false, true, false ), \array_map( 'tiparna_qrwc_can_request_product', array( $refused, $allowed, $neither ) ) );
	}

	public function test_a_variation_follows_its_product(): void {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->update_meta_data( '_tiparna_qrwc_requestable', 'no' );
		$this->products[] = $parent->save();
		$variation        = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '20' );
		$variation->save();

		self::assertFalse( tiparna_qrwc_can_request_product( $variation ) );

		$parent->delete_meta_data( '_tiparna_qrwc_requestable' );
		$parent->save();
		self::assertTrue( tiparna_qrwc_can_request_product( $variation->get_id() ) );
	}

	public function test_a_product_without_a_price_can_be_requested_unless_the_shop_has_withdrawn_it(): void {
		$product = $this->create_product( 5 );
		$product->set_regular_price( '' );
		$product->save();
		$parent    = $this->create_variable_product();
		$variation = wc_get_product( $parent->get_children()[0] );
		$variation->set_regular_price( '' );
		$variation->save();
		self::assertSame( array( true, true ), \array_map( 'tiparna_qrwc_can_request_product', array( $product, $variation ) ) );

		foreach ( array( $product, $parent ) as $withdrawn ) {
			$withdrawn->set_status( 'draft' );
			$withdrawn->save();
		}

		self::assertSame( array( false, false ), \array_map( 'tiparna_qrwc_can_request_product', array( $product, $variation ) ) );
	}

	// As the plugins for bundles and composites do, whose price can also come from the parts alone.
	public function test_a_product_that_keeps_its_first_answer_can_be_requested_where_it_is_sold_only_by_quote(): void {
		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		$id     = $this->create_product( 5 )->get_id();
		$bundle = new class( $id ) extends \WC_Product_Simple {
			protected ?bool $answer = null;

			public function get_type(): string {
				return 'bundle';
			}

			public function is_purchasable(): bool {
				return $this->answer ??= parent::is_purchasable();
			}

			public function contains( string $what ): bool {
				return 'priced_individually' === $what;
			}
		};
		self::assertFalse( $bundle->is_purchasable() );

		self::assertTrue( RequestRules::can_request_product( $bundle, 0 ) );

		$bundle->set_regular_price( '' );
		$bundle->set_price( '' );
		self::assertTrue( RequestRules::shows_price( $bundle ) );
	}

	public function test_wpml_and_polylang_copy_each_rule_of_a_product_to_its_translations(): void {
		$rules  = \array_filter( new \ReflectionClass( RequestRules::class )->getConstants(), static fn ( string $name ): bool => \str_starts_with( $name, 'META_' ), \ARRAY_FILTER_USE_KEY );
		$config = \simplexml_load_file( \dirname( TIPARNA_QRWC_FILE ) . '/wpml-config.xml' );
		$copied = \array_map( 'strval', $config->xpath( 'custom-fields/custom-field[@action="copy"]' ) );

		self::assertEqualsCanonicalizing( \array_values( $rules ), $copied );
	}

	public function test_what_another_shop_sells_or_is_no_product_cannot_be_requested(): void {
		$external = new \WC_Product_External();
		$external->set_regular_price( '20' );
		$this->products[] = $external->save();
		$subscription     = $this->create_product( 5 )->get_id();
		$type             = new class() extends \WC_Product_Simple {
			public function get_type(): string {
				return 'subscription';
			}
		};
		$subscribe        = static fn ( string $found, string $name, string $post_type, int $id ): string => $id === $subscription ? $type::class : $found;
		add_filter( 'woocommerce_product_class', $subscribe, 10, 4 );
		wp_cache_flush(); // WooCommerce keeps the product as it was saved.

		try {
			self::assertSame( array( 'subscription', true ), array( wc_get_product( $subscription )->get_type(), wc_get_product( $subscription )->is_purchasable() ) );
			self::assertSame( array( false, false, false ), \array_map( 'tiparna_qrwc_can_request_product', array( $external, $subscription, 0 ) ) );
		} finally {
			remove_filter( 'woocommerce_product_class', $subscribe );
		}
	}

	public function test_another_plugin_has_the_last_word_while_requests_are_on(): void {
		$product = $this->create_product_with( array( '_tiparna_qrwc_requestable' => 'no' ) );
		$asked   = array();
		$allow   = static function ( bool $can, \WC_Product $product, int $user_id ) use ( &$asked ): bool {
			$asked[] = array( $can, $product->get_id(), $user_id );
			return true;
		};
		add_filter( 'quote_requests_for_woocommerce/request/can_request_product', $allow, 10, 3 );

		try {
			self::assertTrue( tiparna_qrwc_can_request_product( $product, 7 ) );
			self::assertSame( array( array( false, $product->get_id(), 7 ) ), $asked );

			update_option( 'tiparna_qrwc_requests_enabled', 'no' );
			self::assertFalse( tiparna_qrwc_can_request_product( $product, 7 ) );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/request/can_request_product', $allow );
		}
	}

	public function test_no_product_can_be_requested_while_the_plugin_has_not_booted(): void {
		$request = self::request( 'echo wp_json_encode( tiparna_qrwc_can_request_product( 1 ) );', '--skip-plugins=woocommerce' );

		self::assertSame( array( 0, 'false' ), array( $request['status'], $request['last'] ), $request['output'] );
	}
}
