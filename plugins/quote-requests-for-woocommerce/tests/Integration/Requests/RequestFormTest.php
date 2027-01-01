<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Requests\RequestForm;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsRequestsTrait;

#[CoversClass( RequestForm::class )]
final class RequestFormTest extends TestCase {
	use RecordsEmailsTrait;
	use RunsRequestsTrait;
	use VisitsRequestsTrait;

	protected const array OPTIONS = array(
		'tiparna_qrwc_requests_enabled',
		'tiparna_qrwc_requests_customers',
		'tiparna_qrwc_requests_products',
		'tiparna_qrwc_request_page',
		'tiparna_qrwc_requests_ask_shipping_address',
		'woocommerce_checkout_phone_field',
		'woocommerce_checkout_company_field',
	);

	public static function visitors(): array {
		return array(
			'guest'   => array( false ),
			'account' => array( true ),
		);
	}

	#[DataProvider( 'visitors' )]
	public function test_a_request_becomes_a_quote_and_its_customer_is_led_there( bool $has_account ): void {
		$user = $has_account ? $this->create_user( 'grace', 'customer' ) : 0;
		wp_set_current_user( $user );
		$key = $this->add( $this->create_product( 5 ), 2 );
		WC()->cart->add_to_cart( $this->create_product( 5 )->get_id() );
		$own = WC()->cart->get_cart_contents();
		$this->take_emails();

		$url = $this->send_form( array( 'order_comments' => "First line\r\nO'Brien & \\co" ) + $this->get_form( 'send', $user ), $user );

		$quotes = $this->get_quotes();
		self::assertCount( 1, $quotes );
		$quote = $quotes[0];
		self::assertSame( $quote->get_view_order_url(), $url );
		self::assertSame( array( 'quote-request', $user, 'Grace', 'grace@example.com', "First line\nO'Brien & \\co", '1998.00' ), array( $quote->get_status(), $quote->get_customer_id(), $quote->get_billing_first_name(), $quote->get_billing_email(), $quote->get_customer_note(), $quote->get_total() ) );
		self::assertSame( array( array( 'tiparna_qrwc_new_request', get_option( 'admin_email' ) ), array( 'tiparna_qrwc_customer_request_received', 'grace@example.com' ) ), $this->take_emails() );
		self::assertCount( 1, wc_get_notices( 'success' ) );
		self::assertSame( array(), self::get_requested(), $key );
		self::assertSame( $own, WC()->cart->get_cart_contents() );
	}

	// A browser shows the answer to the second press of a double click alone.
	public function test_sending_the_same_request_twice_makes_one_quote_and_leads_to_it_both_times(): void {
		$product = $this->create_product( 5 );
		$this->add( $product );
		$form = $this->get_form( 'send' );

		$first  = $this->send_form( $form );
		$second = $this->send_form( $form );

		self::assertCount( 1, $this->get_quotes() );
		self::assertNotNull( $first );
		self::assertSame( $first, $second );

		$this->add( $product, 2 );
		$other = $this->get_form( 'send' );
		$this->send_form( $this->get_form( 'remove-' . \array_key_first( self::get_requested() ) ) );
		self::assertNull( $this->send_form( $other ) );
	}

	public function test_a_quantity_changes_and_a_product_leaves(): void {
		$engine = $this->add( $this->create_product( 5 ) );
		$wheel  = $this->add( $this->create_product( 5 ) );

		self::assertNull( $this->send_form( array( "cart[$engine][qty]" => '3' ) + $this->get_form( 'update' ) ) );
		self::assertSame( array( 3, 1 ), \array_values( self::get_requested() ) );
		self::assertNull( $this->send_form( $this->get_form( "remove-$wheel" ) ) );
		self::assertSame( array( $engine => 3 ), self::get_requested() );
		self::assertNull( $this->send_form( array( "cart[$engine][qty]" => '0' ) + $this->get_form( 'update' ) ) );
		self::assertSame( array(), self::get_requested() );
		self::assertSame( array(), $this->get_errors() );
	}

	public static function refused_quantities(): array {
		return array(
			'more-than-in-stock'   => array( '6', false, false, 1 ),
			'sold-individually'    => array( '2', true, false, 1 ),
			'refused-by-a-plugin'  => array( '2', false, true, 0 ),
			'words'                => array( 'two', false, false, 0 ),
			'less-than-none'       => array( '-4', false, false, null ),
			'more-digits-than-int' => array( '99999999999999999999', false, false, 1 ),
		);
	}

	#[DataProvider( 'refused_quantities' )]
	public function test_a_quantity_the_shop_does_not_allow_leaves_the_product_as_it_was( string $quantity, bool $is_sold_individually, bool $is_refused, ?int $errors ): void {
		$product = $this->create_product( 5 );
		$product->set_sold_individually( $is_sold_individually );
		$product->save();
		$key = $this->add( $product );
		$is_refused && add_filter( 'woocommerce_update_cart_validation', '__return_false' );

		$this->send_form( array( "cart[$key][qty]" => $quantity ) + $this->get_form( 'update' ) );

		self::assertSame( \is_null( $errors ) ? array() : array( $key => 1 ), self::get_requested() );
		self::assertCount( $errors ?? 0, $this->get_errors() );
	}

	// The plugins for bundles say which quantities of a part go with the product it belongs to.
	public function test_a_part_of_another_product_changes_as_its_plugin_allows_and_stays_with_that_product(): void {
		$key = $this->add( $this->create_product( 5 ), 1, array( 'part_of' => 'bundle' ) );
		add_filter( 'quote_requests_for_woocommerce/request/is_part', static fn ( bool $is_part, array $item ): bool => isset( $item['part_of'] ), 10, 2 );
		add_filter( 'woocommerce_update_cart_validation', static fn ( bool $is_fine, string $key, array $item, int $quantity ): bool => $quantity < 4, 10, 4 );
		$form = $this->get_form( 'update' );

		foreach ( array( 3, 4 ) as $quantity ) {
			$this->send_form( array( "cart[$key][qty]" => (string) $quantity ) + $form );
			self::assertSame( array( $key => 3 ), self::get_requested() );
		}

		$this->send_form( array( 'tiparna_qrwc_request' => "remove-$key" ) + $form );
		self::assertSame( array( $key => 3 ), self::get_requested() );
	}

	public static function strangers(): array {
		return array(
			'without-a-nonce'      => array( array( '_wpnonce' => '' ), 'POST', true ),
			'another-nonce'        => array( array( '_wpnonce' => 'abcdef1234' ), 'POST', true ),
			'list-for-a-nonce'     => array( array( '_wpnonce' => array( 'x' ) ), 'POST', true ),
			'by-a-link'            => array( array(), 'GET', true ),
			'on-another-page'      => array( array(), 'POST', false ),
			'list-for-the-button'  => array( array( 'tiparna_qrwc_request' => array( 'send' ) ), 'POST', true ),
			'another-button-value' => array( array( 'tiparna_qrwc_request' => 'sent' ), 'POST', true ),
		);
	}

	#[DataProvider( 'strangers' )]
	public function test_only_the_pages_own_form_changes_or_sends( array $change, string $method, bool $is_on_page ): void {
		$key  = $this->add( $this->create_product( 5 ) );
		$form = $change + $this->get_form( 'send' );
		$is_on_page || $this->go_to( 0 );

		self::assertNull( $this->send_form( $form, 0, $method ) );
		self::assertSame( array(), $this->get_quotes() );
		self::assertSame( array( $key => 1 ), self::get_requested() );
	}

	// WordPress binds a nonce to an account alone, so every guest would have the same one.
	public function test_the_form_of_one_guest_is_none_of_another(): void {
		$this->add( $this->create_product( 5 ) );
		$form  = $this->get_form( 'send' );
		$guest = new \ReflectionProperty( \WC_Session::class, '_customer_id' );
		$mine  = $guest->getValue( WC()->session );
		$guest->setValue( WC()->session, 't_another' );
		try {
			self::assertNull( $this->send_form( $form ) );
		} finally {
			$guest->setValue( WC()->session, $mine );
		}

		self::assertSame( array(), $this->get_quotes() );
	}

	public static function incomplete_forms(): array {
		return array(
			'no-name'           => array( array( 'billing_last_name' => ' ' ), 'billing_last_name', 'Last name is a required field.' ),
			'no-address'        => array( array( 'billing_email' => '' ), 'billing_email', 'Email address is a required field.' ),
			'no-email-address'  => array( array( 'billing_email' => 'grace@example' ), 'billing_email', 'Email address is not valid. Please check it.' ),
			'no-phone-number'   => array( array( 'billing_phone' => 'call me' ), 'billing_phone', 'Phone is not valid. Please check it.' ),
			'long-name'         => array( array( 'billing_first_name' => \str_repeat( 'é', 101 ) ), 'billing_first_name', 'First name can have at most 100 characters.' ),
			'long-message'      => array( array( 'order_comments' => \str_repeat( 'a', 5001 ) ), 'order_comments', 'Your message can have at most 5000 characters.' ),
			'list-for-an-email' => array( array( 'billing_email' => array( 'grace@example.com' ) ), 'billing_email', 'Email address is a required field.' ),
			'no-country'        => array( array( 'shipping_country' => 'XX' ), 'shipping_country', 'Shipping address: Country / Region is not valid. Please check it.' ),
			'no-postcode'       => array( array( 'shipping_postcode' => '1' ), 'shipping_postcode', 'Shipping address: ZIP Code is not valid. Please check it.' ),
			'no-state'          => array( array( 'shipping_state' => 'Nowhere' ), 'shipping_state', 'Shipping address: State is not valid. Please check it.' ),
		);
	}

	#[DataProvider( 'incomplete_forms' )]
	public function test_a_form_that_is_not_right_is_not_sent_and_says_where( array $change, string $field, string $message ): void {
		\str_starts_with( $field, 'shipping_' ) && update_option( 'tiparna_qrwc_requests_ask_shipping_address', 'yes' );
		$key      = $this->add( $this->create_product( 5 ) );
		$shipping = \str_starts_with( $field, 'shipping_' ) ? array(
			'shipping_first_name' => 'Howard',
			'shipping_last_name'  => 'Aiken',
			'shipping_country'    => 'US',
			'shipping_address_1'  => '2 Side Street',
			'shipping_city'       => 'Philadelphia',
			'shipping_state'      => 'PA',
			'shipping_postcode'   => '19103',
		) : array();
		$form     = $change + $shipping + array( 'order_comments' => 'Kept "as" typed' ) + $this->get_form( 'send' );

		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array( $message ), $this->get_errors() );
		self::assertSame( $field, wc_get_notices( 'error' )[0]['data']['id'] ?? null );
		self::assertSame( array(), $this->get_quotes() );
		self::assertSame( array( $key => 1 ), self::get_requested() );

		$_POST = wp_slash( $form );
		$page  = $this->open_request();
		self::assertSame( 'true', $page->getElementById( $field )?->getAttribute( 'aria-invalid' ) );
		'order_comments' !== $field && self::assertSame( 'Kept "as" typed', self::text( $page->getElementById( 'order_comments' ) ) );
	}

	public static function changes(): array {
		return array(
			'price'    => array( 'price' ),
			'quantity' => array( 'quantity' ),
			'stock'    => array( 'stock' ),
			'rules'    => array( 'rules' ),
			'plugin'   => array( 'plugin' ),
		);
	}

	#[DataProvider( 'changes' )]
	public function test_a_request_that_is_no_longer_what_the_customer_saw_is_not_sent( string $change ): void {
		$product = $this->create_product( 5 );
		$key     = $this->add( $product, 3 );
		$form    = $this->get_form( 'send' );
		match ( $change ) {
			'price'    => $product->set_regular_price( '1100' ),
			'quantity' => $form = array( "cart[$key][qty]" => '4' ) + $form,
			'stock'    => $product->set_stock_quantity( 2 ),
			'rules'    => $product->update_meta_data( '_tiparna_qrwc_requestable', 'no' ),
			'plugin'   => add_action( 'woocommerce_check_cart_items', static fn () => wc_add_notice( 'Two at least.', 'error' ) ),
		};
		$product->save();

		self::assertNull( $this->send_form( $form ) );
		self::assertCount( 1, wc_get_notices( 'error' ) + wc_get_notices( 'notice' ) );
		self::assertSame( array(), $this->get_quotes() );
	}

	public function test_a_shop_adds_a_field_and_a_check_of_its_own(): void {
		$seen = array();
		add_filter( 'quote_requests_for_woocommerce/request_form/fields', static fn ( array $fields ): array => $fields + array( 'acme_deadline' => array( 'label' => 'Needed by' ) ) );
		add_action( 'quote_requests_for_woocommerce/request_form/errors', static fn ( \WP_Error $errors, array $values ) => '2027-02-01' === $values['acme_deadline'] ? null : $errors->add( 'acme', 'Please tell us <b>when</b>.<script>' ), 10, 2 );
		add_action(
			'quote_requests_for_woocommerce/quote/before_request',
			static function ( \Tiparna_QRWC_Quote $quote, array $values ) use ( &$seen ): void {
				$seen = array( $quote->get_id(), $values['acme_deadline'] );
			},
			10,
			2
		);
		$this->add( $this->create_product( 5 ) );
		$form = $this->get_form( 'send' );
		self::assertArrayHasKey( 'acme_deadline', $form );

		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array( 'Please tell us <b>when</b>.' ), \array_column( wc_get_notices( 'error' ), 'notice' ) );
		self::assertNotNull( $this->send_form( array( 'acme_deadline' => '2027-02-01' ) + $form ) );
		self::assertSame( array( 0, '2027-02-01' ), $seen );
	}

	// Whether a shop asks for them is a setting of WooCommerce's checkout.
	public function test_the_form_asks_for_what_the_shops_checkout_asks_for(): void {
		$this->add( $this->create_product( 5 ) );
		update_option( 'woocommerce_checkout_phone_field', 'hidden' );
		update_option( 'woocommerce_checkout_company_field', 'required' );

		$fields = \array_keys( $this->get_fields( $this->open_request()->querySelector( '.tiparna-quote-requests__request' ) ) );

		self::assertSame( array( 'billing_first_name', 'billing_last_name', 'billing_email', 'billing_company', 'order_comments' ), \array_values( \array_filter( $fields, static fn ( string $field ): bool => \str_starts_with( $field, 'billing_' ) || 'order_comments' === $field ) ) );
		self::assertNull( $this->send_form( $this->get_form( 'send' ) ) );
		self::assertSame( array( 'Company name is a required field.' ), $this->get_errors() );
	}

	public function test_an_account_finds_its_own_details_filled_in(): void {
		$user     = $this->create_user( 'grace', 'customer' );
		$customer = new \WC_Customer( $user );
		$customer->set_billing_first_name( 'Grace' );
		$customer->set_billing_phone( '555-0100' );
		$customer->save();
		wp_set_current_user( $user );
		$this->add( $this->create_product( 5 ) );

		$page = $this->open_request( $user );

		self::assertSame( array( 'Grace', '555-0100', 'grace@example.org' ), \array_map( static fn ( string $id ): ?string => $page->getElementById( $id )?->getAttribute( 'value' ), array( 'billing_first_name', 'billing_phone', 'billing_email' ) ) );
	}

	// Some themes print the messages of a page elsewhere, where the page's script would not find them.
	public function test_the_script_gets_the_products_and_the_messages_alone(): void {
		$answer = self::request(
			\sprintf(
				"wc_load_cart();
				add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
				\$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => %d ) );
				\$list = new Tiparna\QuoteRequests\Requests\RequestList();
				\$key = \$list->open()->add_to_cart( %d );
				\$list->close();
				\$_SERVER['HTTP_ACCEPT'] = 'application/json';
				\$_POST = array( 'tiparna_qrwc_request' => 'update', '_wpnonce' => wp_create_nonce( 'woocommerce-tiparna-qrwc-request' ), 'cart' => array( \$key => array( 'qty' => '6' ) ) );
				ob_start();
				add_action(
					'shutdown',
					static function (): void {
						\$answer = json_decode( (string) ob_get_clean(), true );
						echo wp_json_encode( array( array_keys( \$answer ), substr_count( \$answer['html'], 'data-region=' ), substr_count( \$answer['html'], 'role=\"alert\"' ), substr_count( \$answer['html'], 'value=\"1\"' ), wc_notice_count() ) );
						WC()->session->destroy_session();
					},
					0
				);
				do_action( 'template_redirect' );",
				$this->page_id,
				$this->create_product( 5 )->get_id()
			)
		);

		self::assertSame( '[["html"],2,1,1,0]', $answer['last'], $answer['output'] );
	}
}
