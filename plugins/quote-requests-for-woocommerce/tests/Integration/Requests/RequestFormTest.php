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
		'tiparna_qrwc_requests_ask_address',
		'tiparna_qrwc_disable_purchase',
		'tiparna_qrwc_hide_price',
		'tiparna_qrwc_allow_out_of_stock',
		'woocommerce_checkout_phone_field',
		'woocommerce_checkout_company_field',
		'woocommerce_ship_to_countries',
		'woocommerce_ship_to_destination',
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
		$key = $this->add_to_request( $this->create_product( 5 ), 2 );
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
		$page = $this->visit_with_key( $quote, $user );
		self::assertSame( 'grace@example.com', self::text( $page->querySelector( '.woocommerce-customer-details--email' ) ) );
		self::assertNull( $page->querySelector( '.woocommerce-column--shipping-address' ) ); // Nobody has asked for an address, so none is missing.
	}

	public function test_staff_get_the_amounts_of_a_request_that_its_customer_never_saw(): void {
		foreach ( array( 'disable_purchase', 'hide_price', 'allow_out_of_stock' ) as $rule ) {
			update_option( "tiparna_qrwc_$rule", 'yes' );
		}

		$unpriced = $this->create_product( 0 );
		$unpriced->set_regular_price( '' );
		$unpriced->save();
		$this->add_to_request( $this->create_product( 0 ), 2 );
		$this->add_to_request( $unpriced, 3 );
		$sent = array();
		add_filter(
			'wp_mail',
			static function ( array $email ) use ( &$sent ): array {
				$sent[ $email['to'] ] = $email['message'];
				return $email;
			}
		);

		$this->send_form( $this->get_form( 'send' ) );

		$quotes = $this->get_quotes();
		self::assertCount( 1, $quotes );
		self::assertSame( array( '1998.00', array( '1998', '0' ) ), array( $quotes[0]->get_total(), \array_column( \array_map( static fn ( \WC_Order_Item $item ): array => $item->get_data(), $quotes[0]->get_items() ), 'total' ) ) );
		self::assertSame( array( true, false ), \array_map( static fn ( string $to ): bool => \str_contains( $sent[ $to ], '1,998.00' ), array( get_option( 'admin_email' ), 'grace@example.com' ) ) );
		self::assertDoesNotMatchRegularExpression( '/(?:999|1,?998)\.00/', (string) $this->visit_with_key( $quotes[0] )->querySelector( 'body' )?->innerHTML ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	// The page shows a total where the price of a part does not count, and the part still reaches staff with all it has.
	public function test_staff_get_the_price_of_a_part_that_its_customer_never_saw(): void {
		update_option( 'tiparna_qrwc_disable_purchase', 'yes' );
		$part = $this->create_product( 5 );
		$part->update_meta_data( '_tiparna_qrwc_hide_price', 'yes' );
		$part->save();
		$this->add_to_request( $this->create_product( 5 ) );
		$this->add_to_request( $part, 1, array( 'part_of' => 'bundle' ) );
		add_filter( 'quote_requests_for_woocommerce/request/is_part', static fn ( bool $is_part, array $item ): bool => isset( $item['part_of'] ), 10, 2 );
		add_filter( 'woocommerce_cart_item_price', static fn ( string $price, array $item ): string => isset( $item['part_of'] ) ? '' : $price, 10, 2 );
		self::assertSame( 'Total $999.00', self::text( $this->open_request()->querySelector( '.tiparna-quote-requests__totals' ) ) );

		$this->send_form( $this->get_form( 'send' ) );

		self::assertSame( '1998.00', $this->get_quotes()[0]->get_total() );
	}

	// Such callbacks often run once per page, so that no discount is taken twice.
	public function test_a_discount_that_a_plugin_works_out_once_reaches_the_quote(): void {
		$this->add_to_request( $this->create_product( 5 ) );
		$is_new_page = true;
		add_action(
			'woocommerce_before_calculate_totals',
			static function ( \WC_Cart $cart ) use ( &$is_new_page ): void {
				foreach ( $is_new_page ? $cart->get_cart() : array() as $item ) {
					$item['data']->set_price( 900 );
				}

				$is_new_page = false;
			}
		);
		$form        = $this->get_form( 'send' );
		$is_new_page = true;

		self::assertNotNull( $this->send_form( $form ) );
		self::assertSame( '900.00', $this->get_quotes()[0]->get_total() );
	}

	// A browser shows the answer to the second press of a double click alone.
	public function test_sending_the_same_request_twice_makes_one_quote_and_leads_to_it_both_times(): void {
		$product = $this->create_product( 5 );
		$this->add_to_request( $product );
		$form = $this->get_form( 'send' );

		$first  = $this->send_form( $form );
		$second = $this->send_form( $form );

		self::assertCount( 1, $this->get_quotes() );
		self::assertNotNull( $first );
		self::assertSame( $first, $second );

		// The shop gives the quote to somebody else, whose link the first sender must not get.
		$quote = $this->get_quotes()[0];
		$quote->set_billing_email( 'ada@example.com' );
		$quote->save();
		self::assertSame( $first, $this->send_form( $form ) );
		self::assertNotSame( $first, $quote->get_view_order_url() );

		// Another tab, which shows an older request.
		self::assertNull( $this->send_form( array( 'request_hash' => 'another' ) + $form ) );

		// The same once more, which the shop takes out of its offer before the customer sends it.
		$this->add_to_request( $product );
		$other = $this->get_form( 'send' );
		$product->update_meta_data( '_tiparna_qrwc_requestable', 'no' );
		$product->save();
		self::assertNull( $this->send_form( $other ) );
		self::assertSame( array(), self::get_requested() );
	}

	public function test_a_quantity_changes_and_a_product_leaves(): void {
		$engine = $this->add_to_request( $this->create_product( 5 ) );
		$wheel  = $this->add_to_request( $this->create_product( 5 ) );

		self::assertNull( $this->send_form( array( "cart[$engine][qty]" => '3' ) + $this->get_form( 'update' ) ) );
		self::assertSame( array( 3, 1 ), \array_values( self::get_requested() ) );
		self::assertNull( $this->send_form( array( "cart[$engine][qty]" => '', "cart[$wheel][qty]" => '2' ) + $this->get_form( 'update' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The quantities.
		self::assertSame( array( 3, 2 ), \array_values( self::get_requested() ) );
		self::assertNull( $this->send_form( $this->get_form( "remove-$wheel" ) ) );
		self::assertSame( array( $engine => 3 ), self::get_requested() );
		self::assertNull( $this->send_form( array( "cart[$engine][qty]" => '0' ) + $this->get_form( 'update' ) ) );
		self::assertSame( array(), self::get_requested() );
		self::assertSame( array(), $this->get_errors() );
	}

	public static function refused_quantities(): array {
		return array(
			'more-than-in-stock'   => array( '6', false, 'Sorry, we do not have enough "Machine" in stock to fulfill your order (5 available). We apologize for any inconvenience caused.' ),
			'sold-individually'    => array( '2', true, 'You can only request one of &ldquo;Machine&rdquo;.' ),
			'more-digits-than-int' => array( '99999999999999999999', false, 'Sorry, we do not have enough "Machine" in stock to fulfill your order (5 available). We apologize for any inconvenience caused.' ),
		);
	}

	#[DataProvider( 'refused_quantities' )]
	public function test_a_quantity_the_shop_does_not_allow_leaves_the_product_as_it_was( string $quantity, bool $is_sold_individually, string $message ): void {
		$product = $this->create_product( 5 );
		$product->set_sold_individually( $is_sold_individually );
		$product->save();
		$key = $this->add_to_request( $product );

		// What the customer saw before fits again, and yet the request must not go out with it.
		foreach ( array( 'update', 'send' ) as $button ) {
			self::assertNull( $this->send_form( array( "cart[$key][qty]" => $quantity ) + $this->get_form( $button ) ) );
			self::assertSame( array( $key => 1 ), self::get_requested() );
			self::assertSame( $message, $this->get_errors()[0] ?? null );
			self::assertCount( 'send' === $button ? 2 : 1, $this->get_errors() );
			self::assertSame( array(), $this->get_quotes() );
		}
	}

	public function test_each_quantity_a_plugin_refuses_has_one_reason(): void {
		$reasons = array(
			'Engine' => 'Engines come in threes.',
			'Wheel'  => 'The quantity of &ldquo;Wheel&rdquo; could not be changed.',
		);
		$form    = array();
		$keys    = array();
		foreach ( $reasons as $name => $reason ) {
			$product = $this->create_product( 5 );
			$product->set_name( $name );
			$product->save();
			$keys[ $name ] = $this->add_to_request( $product );

			$form[ $name ] = array( "cart[$keys[$name]][qty]" => '2' );
		}

		add_filter(
			'woocommerce_update_cart_validation',
			static function ( bool $is_fine, string $key ) use ( $keys, $reasons ): bool {
				$keys['Engine'] === $key && wc_add_notice( $reasons['Engine'], 'error' );
				return false;
			},
			10,
			2
		);

		$this->send_form( $form['Engine'] + $form['Wheel'] + $this->get_form( 'update' ) );
		self::assertSame( \array_values( $reasons ), $this->get_errors() );
		self::assertSame( array( 1, 1 ), \array_values( self::get_requested() ) );

		// What the customer saw before fits again, and yet the request must not go out with it.
		foreach ( $reasons as $name => $reason ) {
			self::assertNull( $this->send_form( $form[ $name ] + $this->get_form( 'send' ) ) );
			self::assertSame( $reason, $this->get_errors()[0] );
			self::assertCount( 2, $this->get_errors() );
			self::assertSame( array(), $this->get_quotes() );
		}
	}

	// A plugin can sell by the half. Its whole numbers are decimals for PHP as well, and WooCommerce takes a product out at a whole zero alone.
	public function test_a_plugin_changes_what_is_entered_as_it_does_in_the_cart(): void {
		$key    = $this->add_to_request( $this->create_product( 50 ) );
		$single = $this->create_product( 5 );
		$single->set_sold_individually( true );
		$single->save();
		$other = $this->add_to_request( $single );
		remove_filter( 'woocommerce_stock_amount', 'intval' );
		add_filter( 'woocommerce_stock_amount', 'floatval' );
		add_filter( 'woocommerce_stock_amount_cart_item', static fn ( float $quantity, string $item ): float => $key === $item ? \ceil( $quantity * 2 ) / 2 : $quantity, 10, 2 );

		$this->send_form( array( "cart[$key][qty]" => '1.3', "cart[$other][qty]" => '1' ) + $this->get_form( 'update' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The quantities.

		// The other product keeps its whole one: as a change, 1.0 would be refused.
		self::assertSame( array( array( $key => 1.5, $other => 1 ), array() ), array( self::get_requested(), $this->get_errors() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The quantities.
		$this->send_form( array( "cart[$other][qty]" => '0' ) + $this->get_form( 'update' ) );
		self::assertSame( array( $key => 1.5 ), self::get_requested() );

		$this->send_form( $this->get_form( 'send' ) );
		self::assertSame( array( 1.5 ), \array_map( static fn ( \WC_Order_Item $item ): int|float => $item->get_quantity(), \array_values( $this->get_quotes()[0]->get_items() ) ) );
	}

	// A request can lie there for days while others buy.
	public function test_a_quantity_goes_down_while_more_than_one_product_is_short(): void {
		$engine = $this->create_product( 5 );
		$wheel  = $this->create_product( 5 );
		$first  = $this->add_to_request( $engine, 4 );
		$second = $this->add_to_request( $wheel, 4 );
		wc_update_product_stock( $engine, 2 );
		wc_update_product_stock( $wheel, 1 );

		$this->send_form( array( "cart[$first][qty]" => '2' ) + $this->get_form( 'update' ) );
		self::assertSame( array( array( $first => 2, $second => 4 ), array() ), array( self::get_requested(), $this->get_errors() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The quantities.
		$this->send_form( array( "cart[$first][qty]" => '0' ) + $this->get_form( 'update' ) );
		self::assertSame( array( array( $second => 4 ), array() ), array( self::get_requested(), $this->get_errors() ) );
	}

	// The plugins for bundles say which quantities of a part go with the product it belongs to.
	public function test_a_part_of_another_product_changes_as_its_plugin_allows_and_stays_with_that_product(): void {
		$key = $this->add_to_request( $this->create_product( 5 ), 1, array( 'part_of' => 'bundle' ) );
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

	// The plugins for bundles take the parts out with the product.
	public function test_a_product_leaves_with_its_parts_whatever_was_entered_for_them(): void {
		$key   = $this->add_to_request( $this->create_product( 5 ) );
		$part  = $this->add_to_request( $this->create_product( 5 ), 1, array( 'part_of' => $key ) );
		$other = $this->add_to_request( $this->create_product( 5 ) );
		$form  = array( "cart[$part][qty]" => '2', "cart[$other][qty]" => '3' ) + $this->get_form( "remove-$key" ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The quantities.
		add_action(
			'woocommerce_cart_item_removed',
			static function ( string $removed, \WC_Cart $cart ) use ( $key, $part ): void {
				$removed === $key && $cart->remove_cart_item( $part );
			},
			10,
			2
		);

		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array( $other => 3 ), self::get_requested() );
	}

	public static function invalid_submissions(): array {
		return array(
			'without-a-nonce'      => array( array( '_wpnonce' => '' ), 'POST', true ),
			'removal-by-another'   => array( array( '_wpnonce' => 'abcdef1234' ), 'POST', true, 'remove-' ),
			'list-for-a-nonce'     => array( array( '_wpnonce' => array( 'x' ) ), 'POST', true ),
			'by-a-link'            => array( array(), 'GET', true ),
			'on-another-page'      => array( array(), 'POST', false ),
			'list-for-the-button'  => array( array( 'tiparna_qrwc_request' => array( 'send' ) ), 'POST', true ),
			'another-button-value' => array( array( 'tiparna_qrwc_request' => 'sent' ), 'POST', true ),
		);
	}

	#[DataProvider( 'invalid_submissions' )]
	public function test_only_the_pages_own_form_changes_or_sends( array $change, string $method, bool $is_on_page, string $button = 'send' ): void {
		$key  = $this->add_to_request( $this->create_product( 5 ) );
		$form = $change + $this->get_form( 'send' === $button ? $button : $button . $key );
		$is_on_page || $this->go_to( $this->create_page() );

		self::assertNull( $this->send_form( $form, 0, $method ) );
		self::assertSame( isset( $change['_wpnonce'] ) ? array( 'Nothing was changed or sent because the page was open for too long. Please try again.' ) : array(), $this->get_errors() );
		self::assertSame( array(), $this->get_quotes() );
		self::assertSame( array( $key => 1 ), self::get_requested() );
	}

	// WordPress binds a nonce to an account alone, so every guest would have the same one.
	public function test_a_guests_form_works_in_no_other_session(): void {
		$product = $this->create_product( 5 );
		$this->add_to_request( $product );
		$form = $this->get_form( 'send' );
		WC()->session->destroy_session(); // WooCommerce then takes the visitor for another one.
		$this->add_to_request( $product );

		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array(), $this->get_quotes() );
		self::assertNotNull( $this->send_form( $this->get_form( 'send' ) ) );
	}

	public static function incomplete_forms(): array {
		return array(
			'missing-name'      => array( array( 'billing_last_name' => ' ' ), 'billing_last_name', 'Last name is a required field.' ),
			'missing-email'     => array( array( 'billing_email' => '' ), 'billing_email', 'Email address is a required field.' ),
			'invalid-email'     => array( array( 'billing_email' => 'grace@example' ), 'billing_email', 'Email address is not a valid email address.' ),
			'invalid-phone'     => array( array( 'billing_phone' => 'call me' ), 'billing_phone', 'Phone is not a valid phone number.' ),
			'list-for-an-email' => array( array( 'billing_email' => array( 'grace@example.com' ) ), 'billing_email', 'Email address is a required field.' ),
			'invalid-postcode'  => array( array( 'billing_postcode' => '1' ), 'billing_postcode', 'Billing ZIP Code is not a valid postcode / ZIP.', 'yes' ),
			'missing-postcode'  => array( array( 'billing_country' => 'GB', 'billing_state' => '', 'billing_postcode' => '' ), 'billing_postcode', 'Billing Postcode is a required field.', 'yes' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One address, whose country calls it so.
			'missing-state'     => array( array( 'billing_state' => '' ), 'billing_state', 'Billing State is a required field.', 'yes' ),
		);
	}

	#[DataProvider( 'incomplete_forms' )]
	public function test_an_invalid_field_keeps_the_request_from_being_sent_and_is_marked( array $change, string $field, string $message, string $is_asked = 'no' ): void {
		update_option( 'tiparna_qrwc_requests_ask_address', $is_asked );
		$key     = $this->add_to_request( $this->create_product( 5 ) );
		$address = 'yes' === $is_asked ? array(
			'billing_country'   => 'US',
			'billing_address_1' => '2 Side Street',
			'billing_city'      => 'Philadelphia',
			'billing_state'     => 'PA',
			'billing_postcode'  => '19103',
		) : array();
		$form    = $change + $address + array( 'order_comments' => 'Kept "as" typed' ) + $this->get_form( 'send' );

		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array( $message ), $this->get_errors() );
		self::assertSame( $field, wc_get_notices( 'error' )[0]['data']['id'] ?? null );
		self::assertSame( array(), $this->get_quotes() );
		self::assertSame( array( $key => 1 ), self::get_requested() );

		$_POST = wp_slash( $form );
		$page  = $this->open_request();
		self::assertSame( array( $field ), \array_map( static fn ( \Dom\Element $invalid ): string => $invalid->id, \iterator_to_array( $page->querySelectorAll( '[aria-invalid="true"]' ) ) ) );
		self::assertSame( 'Kept "as" typed', self::text( $page->getElementById( 'order_comments' ) ) );
	}

	public static function changes(): array {
		$changed = 'Your request is not sent yet, because its products or prices have changed since you saw them. Please check them and send it again.';
		return array(
			'price'      => array( 'price', $changed ),
			'currency'   => array( 'currency', $changed ),
			'quantities' => array( 'quantities', $changed ),
			'product'    => array( 'product', $changed ),
			'rules'      => array( 'rules', $changed ),
			'stock'      => array( 'stock', 'Sorry, we do not have enough "Machine" in stock to fulfill your order (2 available). We apologize for any inconvenience caused.' ),
			'plugin'     => array( 'plugin', 'Two at least.' ),
			'field'      => array( 'field', 'No such VAT number.' ),
		);
	}

	#[DataProvider( 'changes' )]
	public function test_a_request_that_is_no_longer_what_the_customer_saw_is_not_sent( string $change, string $message ): void {
		$product = $this->create_product( 5 );
		$key     = $this->add_to_request( $product, 3 );
		$second  = $this->create_product( 5 );
		$other   = $this->add_to_request( $second );
		$form    = $this->get_form( 'send' );
		match ( $change ) {
			'price'      => $product->set_regular_price( '1100' ),
			'currency'   => add_filter( 'woocommerce_currency', static fn (): string => 'EUR' ),
			'quantities' => $form = array( "cart[$key][qty]" => '1', "cart[$other][qty]" => '3' ) + $form, // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- The total stays the same.
			'product'    => array( $this->send_form( array( 'tiparna_qrwc_request' => "remove-$other" ) + $form ), $this->add_to_request( $second, 1, array( 'engraving' => 'For Ada' ) ) ), // In another tab, and at the same price.
			'stock'      => $product->set_stock_quantity( 2 ),
			'rules'      => $product->update_meta_data( '_tiparna_qrwc_requestable', 'no' ),
			'plugin'     => add_action( 'woocommerce_check_cart_items', static fn () => wc_add_notice( 'Two at least.', 'error' ) ),
			'field'      => add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'refuse_vat_number' ) ),
		};
		$product->save();

		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array( $message ), $this->get_errors() );
		self::assertSame( array(), $this->get_quotes() );

		// The page shows what has changed, and the customer sends that.
		\in_array( $change, array( 'stock', 'plugin', 'field' ), true ) || self::assertNotNull( $this->send_form( $this->get_form( 'send' ) ) );
	}

	// As some plugins do it at the checkout, in place of an error in WooCommerce's list.
	public static function refuse_vat_number( array $data ): array {
		wc_add_notice( 'No such VAT number.', 'error' );

		return $data;
	}

	// As WooCommerce leaves one when it takes a product out of the customer's own cart.
	public function test_an_error_from_before_the_checks_keeps_no_request_back(): void {
		$this->add_to_request( $this->create_product( 5 ) );
		$form = $this->get_form( 'send' );
		add_action( 'woocommerce_before_calculate_totals', static fn () => wc_add_notice( 'Your cart has changed.', 'error' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'refuse_vat_number' ) );
		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array(), $this->get_quotes() );
		remove_filter( 'woocommerce_checkout_posted_data', array( self::class, 'refuse_vat_number' ) );

		self::assertNotNull( $this->send_form( $form ) );
		self::assertContains( 'Your cart has changed.', $this->get_errors() );
	}

	// Some themes show what is in stock themselves and keep WooCommerce's message back.
	public function test_a_product_that_ran_short_keeps_the_request_from_being_sent_without_a_message_too(): void {
		$product = $this->create_product( 5 );
		$this->add_to_request( $product, 4 );
		$form = $this->get_form( 'send' );
		wc_update_product_stock( $product, 2 );
		add_filter( 'woocommerce_add_error', '__return_empty_string' );

		self::assertNull( $this->send_form( $form ) );
		self::assertSame( array( array(), array() ), array( $this->get_errors(), $this->get_quotes() ) );
	}

	public function test_a_shop_adds_a_field_and_a_check_of_its_own(): void {
		$seen = array();
		add_filter(
			'quote_requests_for_woocommerce/request_form/fields',
			static fn ( array $fields ): array => $fields + array(
				'acme_deadline' => array(
					'label'   => 'Needed by',
					'default' => '2027-01-15',
				),
				'acme_invoice'  => array(
					'type'  => 'checkbox',
					'label' => 'Send an invoice',
				),
				'acme_branch'   => array(
					'type'     => 'hidden',
					'label'    => 'Branch',
					'required' => true,
					'hidden'   => true,
				),
			)
		);
		add_action( 'quote_requests_for_woocommerce/request_form/errors', static fn ( \WP_Error $errors, array $values ) => array( '', '' ) !== array( $values['acme_deadline'], $values['acme_invoice'] ) ? null : $errors->add( 'acme', 'Please tell us <b>when</b>.<script>' ), 10, 2 );
		add_action(
			'quote_requests_for_woocommerce/quote/before_request',
			static function ( \Tiparna_QRWC_Quote $quote, array $values ) use ( &$seen ): void {
				$seen = array( $quote->get_id(), $values['acme_deadline'], $values['acme_invoice'], isset( $values['payment_method'] ) );
			},
			10,
			2
		);
		$this->add_to_request( $this->create_product( 5 ) );
		$form = $this->get_form( 'send' );
		self::assertSame( array( '2027-01-15', null ), array( $form['acme_deadline'] ?? null, $form['acme_invoice'] ?? null ) );

		self::assertNull( $this->send_form( array( 'acme_deadline' => '' ) + $form ) );
		self::assertSame( array( 'Please tell us <b>when</b>.' ), \array_column( wc_get_notices( 'error' ), 'notice' ) );
		add_filter( 'woocommerce_add_error', '__return_empty_string' );
		self::assertNull( $this->send_form( array( 'acme_deadline' => '' ) + $form ) );
		remove_filter( 'woocommerce_add_error', '__return_empty_string' );
		$_POST = array( 'acme_deadline' => '', 'acme_invoice' => '1' ) + $form; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One form.
		$form  = $this->get_form( 'send' );
		self::assertSame( array( '', '1' ), array( $form['acme_deadline'], $form['acme_invoice'] ?? null ) );
		self::assertNotNull( $this->send_form( array( 'acme_deadline' => '2027-02-01' ) + $form ) );
		self::assertSame( array( 0, '2027-02-01', '1', false ), $seen );
	}

	// What a shop asks for is a setting of WooCommerce's checkout, or up to a plugin that changes its fields.
	public function test_the_fields_follow_the_checkouts(): void {
		$this->add_to_request( $this->create_product( 5 ) );
		add_filter(
			'woocommerce_checkout_fields',
			static function ( array $fields ): array {
				$fields['billing']['billing_last_name']['required'] = false;
				return $fields;
			}
		);
		update_option( 'woocommerce_checkout_phone_field', 'hidden' );
		update_option( 'woocommerce_checkout_company_field', 'required' );

		$fields = \array_keys( $this->get_fields( $this->open_request()->querySelector( '.tiparna-quote-requests__request' ) ) );

		self::assertSame( array( 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_email', 'order_comments' ), \array_values( \array_filter( $fields, static fn ( string $field ): bool => \str_starts_with( $field, 'billing_' ) || 'order_comments' === $field ) ) );
		self::assertNull( $this->send_form( array( 'billing_last_name' => '' ) + $this->get_form( 'send' ) ) );
		self::assertSame( array( 'Company name is a required field.' ), $this->get_errors() );
	}

	public static function deliveries(): array {
		return array(
			'to-another-address'     => array( 'yes', 'billing', '', true ),
			'without-asking-for-one' => array( 'no', 'billing', '', false ),
			'to-the-billing-alone'   => array( 'yes', 'billing_only', '', false ),
			'in-a-shop-without-any'  => array( 'yes', 'billing', 'disabled', false ),
		);
	}

	// The form has fields for one address alone.
	#[DataProvider( 'deliveries' )]
	public function test_the_message_field_asks_for_another_address_where_the_shop_would_deliver_there( string $is_asked, string $destination, string $ships_to, bool $is_named ): void {
		update_option( 'tiparna_qrwc_requests_ask_address', $is_asked );
		update_option( 'woocommerce_ship_to_destination', $destination );
		update_option( 'woocommerce_ship_to_countries', $ships_to );
		$this->add_to_request( $this->create_product( 5 ) );

		self::assertSame( $is_named, \str_contains( (string) $this->open_request()->getElementById( 'order_comments' )?->getAttribute( 'placeholder' ), 'delivery address' ) );
	}

	// Such as one that joins the street and the house number, which a second pass would join again.
	public function test_the_form_keeps_what_was_typed_and_the_quote_takes_what_a_plugin_makes_of_it(): void {
		add_filter( 'woocommerce_checkout_fields', static fn ( array $fields ): array => \array_replace_recursive( $fields, array( 'billing' => array( 'billing_company' => array( 'class' => 'form-row-wide' ) ) ) ) );
		add_filter( 'woocommerce_checkout_posted_data', static fn ( array $data ): array => array( 'billing_last_name' => $data['billing_last_name'] . ' 12' ) + $data );
		update_option( 'woocommerce_checkout_company_field', 'required' );
		$user = $this->create_user( 'grace', 'customer' );
		update_user_meta( $user, 'billing_company', 'Navy Yard' );
		$this->add_to_request( $this->create_product( 5 ) );
		$form = array( 'billing_company' => '' ) + $this->get_form( 'send', $user );

		self::assertNull( $this->send_form( $form, $user ) );
		self::assertSame( array( 'Company name is a required field.' ), $this->get_errors() );
		$_POST = $form;
		$again = $this->get_answer( $this->open_request( $user ), 'send' );
		self::assertSame( array( 'Hopper', '' ), array( $again['billing_last_name'], $again['billing_company'] ) );

		self::assertNotNull( $this->send_form( array( 'billing_company' => 'Eckert' ) + $again, $user ) );
		self::assertSame( array( 'Hopper 12', 'Eckert' ), array( $this->get_quotes()[0]->get_billing_last_name(), $this->get_quotes()[0]->get_billing_company() ) );
	}

	public function test_an_account_finds_its_own_details_filled_in(): void {
		$user     = $this->create_user( 'grace', 'customer' );
		$customer = new \WC_Customer( $user );
		$customer->set_billing_first_name( 'Grace' );
		$customer->set_billing_phone( '555-0100' );
		$customer->save();
		wp_set_current_user( $user );
		$this->add_to_request( $this->create_product( 5 ) );

		$page = $this->open_request( $user );

		self::assertSame( array( 'Grace', '555-0100', 'grace@example.org' ), \array_map( static fn ( string $id ): ?string => $page->getElementById( $id )?->getAttribute( 'value' ), array( 'billing_first_name', 'billing_phone', 'billing_email' ) ) );
	}

	// Some themes print the messages of a page elsewhere, where the page's script would not find them.
	public function test_the_script_gets_the_request_together_with_its_messages(): void {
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
						echo wp_json_encode( \$answer + array( 'left' => wc_notice_count() ) );
						WC()->session->destroy_session();
					},
					0
				);
				do_action( 'template_redirect' );",
				$this->page_id,
				$this->create_product( 5 )->get_id()
			)
		);

		$sent = \json_decode( $answer['last'], true );
		self::assertSame( array( 'html', 'left' ), \array_keys( (array) $sent ), $answer['output'] );
		self::assertSame( 0, $sent['left'] );
		$page = self::parse( $sent['html'] );
		self::assertStringContainsString( 'in stock', self::text( $page->querySelector( '[data-region="notices"] [role="alert"]' ) ) );
		self::assertSame( '1', $page->querySelector( '[data-region="items"] input[name$="[qty]"]' )?->getAttribute( 'value' ) );
	}
}
