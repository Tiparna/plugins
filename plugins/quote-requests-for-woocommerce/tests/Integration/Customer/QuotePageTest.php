<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Customer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Customer\Blocks;
use Tiparna\QuoteRequests\Customer\QuotePage;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( Blocks::class )]
#[CoversClass( QuotePage::class )]
final class QuotePageTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;
	use VisitsQuotesTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_end_date_message', 'tiparna_qrwc_tracking_page' );

	protected const string BLOCK = '.wp-block-tiparna-quote-requests-quote-';

	protected const string NOT_FOUND = 'We could not find this quote.';

	protected const string LOG_IN_TO_SEE = 'Please log in to your account to see this quote.';

	protected const string LOG_IN_TO_ANSWER = 'To answer this quote or see its order, please log in to your account.';

	protected const string OPEN_THE_LINK = 'To answer this quote or see its order, open the link we sent to the email address on it.';

	public static function visitors(): array {
		return array(
			'the-account'                         => array( true, 'owner', 'key', true, true, true, null ),
			'key-of-a-guests-quote'               => array( false, 'nobody', 'key', true, true, true, null ),
			'key-of-a-guests-quote-as-a-login'    => array( false, 'other', 'key', true, true, true, null ),
			'key-of-an-accounts-quote'            => array( true, 'nobody', 'key', true, false, false, self::LOG_IN_TO_ANSWER ),
			'key-of-an-accounts-quote-as-other'   => array( true, 'other', 'key', true, false, false, self::LOG_IN_TO_ANSWER ),
			'email-of-a-guests-quote'             => array( false, 'nobody', 'email', true, false, false, self::OPEN_THE_LINK ),
			'email-of-an-accounts-quote'          => array( true, 'nobody', 'email', false, false, false, self::LOG_IN_TO_SEE ),
			'email-of-an-accounts-quote-as-other' => array( true, 'other', 'email', false, false, false, self::LOG_IN_TO_SEE ),
			'wrong-key'                           => array( false, 'nobody', 'wrong-key', false, false, false, self::NOT_FOUND ),
			'no-key'                              => array( false, 'nobody', 'empty-key', false, false, false, self::NOT_FOUND ),
			'another-login-without-the-key'       => array( true, 'other', 'wrong-key', false, false, false, self::NOT_FOUND ),
			'wrong-email'                         => array( false, 'nobody', 'wrong-email', false, false, false, self::NOT_FOUND ),
			'wrong-email-of-an-accounts-quote'    => array( true, 'nobody', 'wrong-email', false, false, false, self::NOT_FOUND ),
		);
	}

	#[DataProvider( 'visitors' )]
	public function test_each_visitor_sees_what_is_theirs( bool $has_account, string $visitor, string $credentials, bool $sees_offer, bool $sees_person, bool $can_answer, ?string $message ): void {
		$owner   = $this->create_user( 'grace', 'customer' );
		$quote   = $this->create_offer( $has_account ? $owner : 0 );
		$user_id = match ( $visitor ) {
			'owner' => $owner,
			'other' => $this->create_user( 'mallory', 'customer' ),
			default => 0,
		};
		$quote->add_order_note( 'We found the part.', 1 );
		$quote->add_order_note( 'Margin is thin.' );

		$page = match ( $credentials ) {
			'email'       => $this->look_up( (string) $quote->get_id(), 'grace@example.com', $user_id ),
			'wrong-email' => $this->look_up( (string) $quote->get_id(), 'mallory@example.org', $user_id ),
			'key'         => $this->visit_with_key( $quote, $user_id ),
			default       => $this->visit(
				array(
					'quote_id'  => $quote->get_id(),
					'quote_key' => 'empty-key' === $credentials ? '' : 'wc_order_another',
				),
				$user_id
			),
		};
		$text = self::text( $page->body );

		foreach ( array( 'Engine', 'Courier', '333.33', 'Half in advance.' ) as $part ) {
			self::assertSame( $sees_offer, \str_contains( $text, $part ), $part );
		}

		foreach ( array( 'Hopper', 'Main Street', 'Aiken', 'Side Street', 'grace@example.com', 'Please call first.', 'We found the part.' ) as $part ) {
			self::assertSame( $sees_person, \str_contains( $text, $part ), $part );
		}

		self::assertStringNotContainsString( 'Margin is thin.', $text );
		self::assertSame( $can_answer ? array( 'accept', 'reject' ) : array(), self::get_offered_answers( $page ) );
		self::assertSame( $can_answer, \str_contains( $page->saveHtml(), $quote->get_order_key() ) );
		foreach ( array( self::NOT_FOUND, self::LOG_IN_TO_SEE, self::LOG_IN_TO_ANSWER, self::OPEN_THE_LINK ) as $part ) {
			self::assertSame( $part === $message, \str_contains( $text, $part ), $part );
		}
	}

	public static function states(): array {
		return array(
			'waiting'                   => array( 'quote-waiting', 'admin', 'Waiting for your answer', true ),
			'expired'                   => array( 'quote-expired', 'admin', 'Expired', true ),
			'rejected'                  => array( 'quote-rejected', 'admin', 'Declined', true ),
			'accepted'                  => array( 'quote-accepted', 'admin', 'Accepted', true ),
			'request-of-the-customer'   => array( 'quote-request', 'checkout', 'Request received', false ),
			'cancelled-of-the-customer' => array( 'quote-cancelled', 'checkout', 'Cancelled', false ),
			'request-of-staff'          => array( 'quote-request', 'admin', null, false ),
			'cancelled-of-staff'        => array( 'quote-cancelled', 'admin', null, false ),
			'request-of-other-code'     => array( 'quote-request', '', null, false ),
		);
	}

	// Staff can still be working on a request, so its amounts are nobody's to see, and a quote they have not sent does not exist for the customer.
	#[DataProvider( 'states' )]
	public function test_a_quote_shows_as_far_as_it_was_sent( string $status, string $created_via, ?string $label, bool $has_amounts ): void {
		$quote = $this->create_offer( 0, $status );
		$quote->set_created_via( $created_via );
		$quote->save();

		$page = $this->visit_with_key( $quote );
		$text = self::text( $page->body );

		self::assertSame( \is_null( $label ), \str_contains( $text, self::NOT_FOUND ) );
		self::assertSame( ! \is_null( $label ), \str_contains( $text, 'Engine' ) );
		self::assertStringContainsString( $label ?? '', self::text( $page->querySelector( self::BLOCK . 'status' ) ) );
		self::assertSame( \is_null( $label ) ? '' : (string) $quote->get_id(), self::text( $page->querySelector( '.order-number' ) ) );
		foreach ( array( '301.50', '333.33', '9.99', '20.00' ) as $amount ) {
			self::assertSame( $has_amounts, \str_contains( $text, $amount ), $amount );
		}

		$answers = match ( true ) {
			'quote-waiting' === $status => array( 'accept', 'reject' ),
			'quote-request' === $status && ! \is_null( $label ) => array( 'cancel' ),
			default => array(),
		};
		self::assertSame( $answers, self::get_offered_answers( $page ) );
	}

	// As a plugin for bundles hides a part.
	public function test_a_hidden_part_stays_off_a_request_and_an_offer(): void {
		$hide = static fn ( bool $is_visible, \WC_Order_Item $item ): bool => $is_visible && 'Gasket' !== $item->get_name();
		add_filter( 'woocommerce_order_item_visible', $hide, 10, 2 );
		try {
			foreach ( array( 'quote-request', 'quote-waiting' ) as $status ) {
				$quote = $this->create_offer( 0, $status );
				$quote->set_created_via( 'checkout' );
				$part = new \WC_Order_Item_Product();
				$part->set_name( 'Gasket' );
				$quote->add_item( $part );
				$quote->save();

				$text = self::text( $this->visit_with_key( $quote )->body );
				self::assertStringContainsString( 'Engine', $text, $status );
				self::assertStringNotContainsString( 'Gasket', $text, $status );
			}
		} finally {
			remove_filter( 'woocommerce_order_item_visible', $hide );
		}
	}

	public function test_a_waiting_quote_whose_end_date_has_passed_shows_as_expired(): void {
		$quote = $this->create_offer();
		$quote->set_date_expiring( new \DateTimeImmutable( '-1 second' ) );
		$quote->save();

		$page = $this->visit_with_key( $quote );

		self::assertStringContainsString( 'Expired', self::text( $page->querySelector( self::BLOCK . 'status' ) ) );
		self::assertSame( array(), self::get_offered_answers( $page ) );
	}

	// The order decides, since a status can be changed without the quote's rules.
	public function test_a_quote_that_names_its_order_shows_as_accepted_and_leads_to_the_payment_or_the_order(): void {
		$quote = $this->create_offer();
		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );
		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );
		$quote->set_props( array( 'status' => 'quote-waiting' ) );
		$quote->save();

		$page = $this->visit_with_key( $quote );
		self::assertStringContainsString( 'Accepted', self::text( $page->querySelector( self::BLOCK . 'status' ) ) );
		self::assertSame( array(), self::get_offered_answers( $page ) );
		self::assertSame( array( $order->get_checkout_payment_url() ), self::get_links( $page, self::BLOCK . 'answer' ) );

		$order->payment_complete();
		self::assertSame( array( $order->get_checkout_order_received_url() ), self::get_links( $this->visit_with_key( $quote ), self::BLOCK . 'answer' ) );

		$page = $this->look_up( (string) $quote->get_id(), 'grace@example.com' );
		self::assertStringNotContainsString( $order->get_order_key(), $page->saveHtml() );

		$order->delete( true );
		$page = $this->visit_with_key( $quote );
		self::assertStringContainsString( 'Accepted', self::text( $page->querySelector( self::BLOCK . 'status' ) ) );
		self::assertSame( array(), self::get_links( $page, self::BLOCK . 'answer' ) );
	}

	public static function account_forms(): array {
		return array(
			'to-see'    => array( false, self::LOG_IN_TO_SEE ),
			'to-answer' => array( true, self::LOG_IN_TO_ANSWER ),
		);
	}

	// A login from the page of an account's quote leads to the quote in the account, where the key would only stay behind in the address.
	#[DataProvider( 'account_forms' )]
	public function test_a_visitor_can_log_in_to_an_accounts_quote_from_its_page( bool $has_key, string $message ): void {
		$quote = $this->create_offer( $this->create_user( 'grace', 'customer' ) );
		$visit = fn ( int $user_id ): \Dom\HTMLDocument => $has_key ? $this->visit_with_key( $quote, $user_id ) : $this->look_up( (string) $quote->get_id(), 'grace@example.com', $user_id );

		$page = $visit( 0 );
		$form = $page->querySelector( '.tiparna-quote-requests form.login' );
		self::assertStringContainsString( $message, self::text( $page->body ) );
		self::assertNotNull( $form );
		self::assertSame( $quote->get_view_order_url(), $this->get_fields( $form )['redirect'] ?? null );
		self::assertNotNull( $form->querySelector( 'input[name="username"]' ) );
		self::assertCount( 1, $page->querySelectorAll( 'form.login' ) );

		$page = $visit( $this->create_user( 'mallory', 'customer' ) );
		self::assertStringContainsString( $message, self::text( $page->body ) );
		self::assertNull( $page->querySelector( 'form.login' ) );
		self::assertNull( $this->look_up( (string) $this->create_offer()->get_id(), 'grace@example.com' )->querySelector( 'form.login' ) );
	}

	public static function ends(): array {
		return array(
			'waiting'   => array( 'quote-waiting', true ),
			'request'   => array( 'quote-request', true ),
			'expired'   => array( 'quote-expired', false ),
			'rejected'  => array( 'quote-rejected', false ),
			'cancelled' => array( 'quote-cancelled', false ),
		);
	}

	#[DataProvider( 'ends' )]
	public function test_only_a_quote_that_still_takes_an_answer_asks_a_visitor_to_log_in( string $status, bool $is_open ): void {
		$quote = $this->create_offer( $this->create_user( 'grace', 'customer' ), $status );
		$quote->set_created_via( 'checkout' );
		$quote->save();

		$page = $this->visit_with_key( $quote );

		self::assertStringContainsString( 'Engine', self::text( $page->body ) );
		self::assertSame( $is_open, \str_contains( self::text( $page->body ), self::LOG_IN_TO_ANSWER ) );
		self::assertSame( $is_open, ! \is_null( $page->querySelector( 'form.login' ) ) );
	}

	public function test_an_accepted_quote_asks_a_visitor_to_log_in_to_see_its_order(): void {
		$quote = $this->create_offer( $this->create_user( 'grace', 'customer' ) );
		$order = tiparna_qrwc_accept_quote( $quote->get_id() );
		self::assertInstanceOf( \WC_Order::class, $order );

		$page = $this->visit_with_key( $quote );

		self::assertStringContainsString( self::LOG_IN_TO_ANSWER, self::text( $page->body ) );
		self::assertStringNotContainsString( $order->get_order_key(), $page->saveHtml() );
	}

	// WordPress runs the shortcodes of a page after its blocks have printed what customers and visitors sent.
	public function test_only_the_shops_own_shortcodes_run(): void {
		$quote = $this->create_offer();
		$quote->set_customer_note( 'Note [qrwc_probe by=note]' );
		$quote->set_conditions( 'Condition [qrwc_probe--by=dashes]' ); // WordPress makes one long dash of them before it runs the shortcodes.
		$quote->set_billing_first_name( '[qrwc_probe by=name]' );
		$quote->save();
		$server = $_SERVER;
		$ran    = array();
		add_shortcode(
			'qrwc_probe',
			static function ( mixed $attributes ) use ( &$ran ): string {
				$ran[] = \is_array( $attributes ) ? $attributes['by'] ?? 'address' : 'address';
				return 'It ran.';
			}
		);
		$account = $this->create_offer( $this->create_user( 'grace', 'customer' ) );
		$content = '<!-- wp:tiparna-quote-requests/quote --><!-- wp:shortcode -->[qrwc_probe by=shop]<!-- /wp:shortcode --><!-- wp:tiparna-quote-requests/quote-items /--><!-- wp:tiparna-quote-requests/quote-conditions /--><!-- wp:tiparna-quote-requests/quote-addresses /--><!-- wp:tiparna-quote-requests/quote-lookup /--><!-- /wp:tiparna-quote-requests/quote -->';

		try {
			wc_add_notice( 'Unknown user [qrwc_probe by=notice]', 'error' );
			$page = $this->visit_with_key( $quote, 0, $content );
			$form = $this->visit( array( 'quote_id' => '[qrwc_probe by=number]' ), 0, $content );

			$_SERVER['REQUEST_URI'] = '/your-quote//[qrwc_probe]/'; // The login form names the page it is on.
			$login                  = $this->look_up( (string) $account->get_id(), 'grace@example.com' )->querySelector( 'form.login' );
		} finally {
			$_SERVER = $server;
			remove_shortcode( 'qrwc_probe' );
			wc_clear_notices();
		}

		self::assertSame( array( 'shop', 'shop' ), $ran );
		self::assertStringContainsString( 'Note [qrwc_probe by=note]', self::text( $page->body ) );
		self::assertStringContainsString( 'Unknown user [qrwc_probe by=notice]', self::text( $page->body ) );
		self::assertSame( '[qrwc_probe by=number]', $this->get_fields( $form->querySelector( 'form' ) )['quote_id'] ?? null );
		self::assertStringContainsString( '[qrwc_probe]', $this->get_fields( $login )['_wp_http_referer'] ?? '' );
	}

	// A captcha prints its script there.
	public function test_the_login_form_keeps_the_scripts_of_other_plugins(): void {
		$quote  = $this->create_offer( $this->create_user( 'grace', 'customer' ) );
		$script = 'var a=["x"],b=a[0],c={"d":[1]};';
		$print  = static fn () => print( "<script>$script</script>" ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The row's own script.
		add_action( 'woocommerce_login_form', $print );

		try {
			$pages = array( $this->visit_with_key( $quote ), $this->look_up( (string) $quote->get_id(), 'grace@example.com' ) );
		} finally {
			remove_action( 'woocommerce_login_form', $print );
		}

		foreach ( $pages as $page ) {
			self::assertSame( $script, $page->querySelector( 'form.login script' )?->textContent );
		}
	}

	public static function addresses(): array {
		return array(
			'a-wrong-link'       => array( '/your-quote/?page_id=5&quote_id=1&quote_key=wrong', '/your-quote/?page_id=5' ),
			'an-old-link'        => array( '/your-quote/?quote_id=1&quote_email=grace%40example.com', '/your-quote/' ),
			'another-hosts-name' => array( '//example.net/your-quote/', '/example.net/your-quote/' ),
			'a-hidden-host'      => array( '/%0a/example.net/your-quote/', '/example.net/your-quote/' ),
		);
	}

	// What a link carried would come back after the look-up, such as on a login that fails.
	#[DataProvider( 'addresses' )]
	public function test_the_form_leaves_the_link_behind_and_stays_on_the_site( string $address, string $expected ): void {
		$server = $_SERVER;

		$_SERVER['REQUEST_URI'] = $address;
		try {
			$form = $this->visit()->querySelector( self::BLOCK . 'lookup' );
		} finally {
			$_SERVER = $server;
		}

		self::assertSame( $expected, $form?->getAttribute( 'action' ) );
	}

	public function test_a_quote_without_blocks_of_its_own_shows_them_all_in_their_order(): void {
		$quote = $this->create_offer();
		$quote->add_order_note( 'We found the part.', 1 );

		self::assertSame( array( 'status', 'items', 'conditions', 'answer', 'pdf', 'messages', 'addresses' ), self::get_blocks( $this->visit_with_key( $quote ) ) );
		self::assertSame( array( 'lookup' ), self::get_blocks( $this->visit() ) );
	}

	// The shop arranges the page in the editor, in columns and synced patterns too, and what it shows to whom stays the plugin's.
	public function test_the_page_shows_the_blocks_the_shop_left_where_the_shop_put_them(): void {
		$quote   = $this->create_offer();
		$pattern = wp_insert_post(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:tiparna-quote-requests/quote-addresses /-->',
			)
		);
		$content = '<!-- wp:tiparna-quote-requests/quote {"backgroundColor":"contrast"} --><!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:tiparna-quote-requests/quote-answer /--></div><!-- /wp:column --></div><!-- /wp:columns --><!-- wp:paragraph --><p>Write to us.</p><!-- /wp:paragraph --><!-- wp:block {"ref":' . $pattern . '} /--><!-- wp:tiparna-quote-requests/quote-items {"textColor":"base"} /--><!-- /wp:tiparna-quote-requests/quote -->';

		try {
			$customer = $this->visit_with_key( $quote, 0, $content );
			$stranger = $this->visit(
				array(
					'quote_id'  => $quote->get_id(),
					'quote_key' => 'wrong',
				),
				0,
				$content
			);
		} finally {
			wp_delete_post( $pattern, true );
		}

		self::assertSame( array( 'answer', 'addresses', 'items' ), self::get_blocks( $customer ) );
		self::assertSame( array( 'accept', 'reject' ), self::get_offered_answers( $customer ) );
		self::assertStringContainsString( 'Arlington', self::text( $customer->body ) );
		self::assertStringNotContainsString( 'Half in advance.', self::text( $customer->body ) );
		self::assertNotNull( $customer->querySelector( '.tiparna-quote-requests.has-contrast-background-color' ) );
		self::assertNotNull( $customer->querySelector( self::BLOCK . 'items.has-base-color' ) );

		self::assertSame( array(), self::get_blocks( $stranger ) );
		self::assertStringContainsString( self::NOT_FOUND, self::text( $stranger->body ) );
		self::assertStringContainsString( 'Write to us.', self::text( $stranger->body ) );
	}

	// Only the block around them knows the quote and what the visitor may see of it.
	public function test_the_blocks_show_nothing_outside_of_a_quote(): void {
		$quote = $this->create_offer();
		$quote->add_order_note( 'We found the part.', 1 );
		$blocks = '';
		foreach ( array( 'status', 'items', 'conditions', 'answer', 'messages', 'addresses', 'lookup' ) as $name ) {
			$blocks .= "<!-- wp:tiparna-quote-requests/quote-$name /-->";
		}

		self::assertSame( '', self::text( $this->visit_with_key( $quote, 0, $blocks )->body ) );
		self::assertSame( array( 'status' ), self::get_blocks( $this->visit_with_key( $quote, 0, "$blocks<!-- wp:tiparna-quote-requests/quote --><!-- wp:tiparna-quote-requests/quote-status /--><!-- /wp:tiparna-quote-requests/quote -->$blocks" ) ) );
	}

	public function test_a_quote_is_found_however_its_email_address_is_written(): void {
		$quote = $this->create_offer();
		$quote->set_billing_email( 'Grace@Example.com' );
		$quote->save();

		self::assertStringContainsString( 'Engine', self::text( $this->look_up( (string) $quote->get_id(), 'grace@example.COM' )->body ) );
	}

	// WordPress's eraser gives each of them the same email address, and the key stays.
	public function test_a_quote_without_its_personal_data_opens_for_nobody(): void {
		$quote = $this->create_offer();
		require_once WC_ABSPATH . 'includes/class-wc-privacy-erasers.php';
		\WC_Privacy_Erasers::remove_order_personal_data( $quote );
		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertInstanceOf( \Tiparna_QRWC_Quote::class, $quote );

		foreach ( array( $this->visit_with_key( $quote ), $this->look_up( (string) $quote->get_id(), $quote->get_billing_email() ) ) as $page ) {
			self::assertStringContainsString( self::NOT_FOUND, self::text( $page->body ) );
			self::assertStringNotContainsString( 'Engine', self::text( $page->body ) );
		}
	}

	public function test_an_order_and_a_quote_that_is_not_there_read_the_same_as_a_wrong_key(): void {
		$quote = $this->create_offer();
		$order = $this->create_order();
		$wrong = array(
			'quote_id'  => $quote->get_id(),
			'quote_key' => 'wrong',
		);

		$expected = self::text( $this->visit( $wrong )->querySelector( '.tiparna-quote-requests' ) );
		self::assertStringContainsString( self::NOT_FOUND, $expected );
		self::assertSame( \str_replace( (string) $quote->get_id(), (string) $order->get_id(), $expected ), self::text( $this->visit_with_key( $order )->querySelector( '.tiparna-quote-requests' ) ) );
		self::assertSame( $expected, self::text( $this->visit( array( 'quote_id' => 999999999 ) + $wrong )->querySelector( '.tiparna-quote-requests' ) ) );
		foreach ( array( $this->create_offer( 0, 'quote-request' ), $this->create_offer( 0, 'quote-cancelled' ) ) as $draft ) {
			self::assertSame( $expected, self::text( $this->visit_with_key( $draft )->querySelector( '.tiparna-quote-requests' ) ) );
		}
	}

	// v1 sent links with the quote's number and the customer's address, which show nothing by themselves.
	public function test_an_old_link_fills_in_the_form(): void {
		$quote = $this->create_offer();

		$page = $this->visit(
			array(
				'quote_id'    => $quote->get_id(),
				'quote_email' => 'grace@example.com"><script>',
			)
		);
		$form = $this->get_fields( $page->querySelector( 'form' ) );

		self::assertSame( array( (string) $quote->get_id(), 'grace@example.com' ), array( $form['quote_id'] ?? null, $form['quote_email'] ?? null ) );
		self::assertStringNotContainsString( 'Engine', self::text( $page->body ) );
		self::assertStringNotContainsString( self::NOT_FOUND, self::text( $page->body ) );
		self::assertNull( $page->querySelector( 'script' ) );
	}

	public function test_requests_with_lists_in_place_of_texts_show_the_form(): void {
		$_GET     = array(
			'quote_id'    => array( '1' ),
			'quote_key'   => array( 'x' ),
			'quote_email' => array( 'y' ),
		);
		$_POST    = $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- The row's own request.
		$_REQUEST = $_GET; // phpcs:ignore WordPress.Security.NonceVerification -- The row's own request.

		self::assertNotNull( self::parse( do_blocks( '<!-- wp:tiparna-quote-requests/quote /-->' ) )->querySelector( 'input[name="quote_email"]' ) );
	}

	// Code that renders the page in wp-admin finds neither WooCommerce's session nor its notices.
	public function test_the_block_shows_the_form_in_wp_admin(): void {
		delete_transient( '_wc_activation_redirect' ); // For 30 seconds after its activation, WooCommerce sends the first request in wp-admin to its setup.
		// The first request in wp-admin of a new shop turns on WooCommerce's cache of products, which this process would read from without the hooks that empty it.
		$not_new = "--exec=WP_CLI::add_wp_hook( 'pre_option_woocommerce_newly_installed', static fn (): string => 'no' );";
		$request = self::request( 'echo wp_json_encode( array( is_null( WC()->session ), function_exists( "wc_print_notices" ), str_contains( do_blocks( "<!-- wp:tiparna-quote-requests/quote /-->" ), "quote_email" ), did_action( "woocommerce_newly_installed" ) ) );', '--context=admin', $not_new );

		self::assertSame( '[true,false,true,0]', $request['last'], $request['output'] );
	}

	public function test_the_old_shortcode_shows_the_same_as_the_block(): void {
		$quote = $this->create_offer();

		$page = $this->visit_with_key( $quote, 0, '[dws_qrwc_quote_tracking]' );

		self::assertSame( self::get_blocks( $this->visit_with_key( $quote ) ), self::get_blocks( $page ) );
		self::assertStringContainsString( 'Engine', self::text( $page->querySelector( self::BLOCK . 'items' ) ) );
	}

	public function test_what_staff_and_customers_wrote_is_shown_as_text(): void {
		$quote = $this->create_offer();
		$quote->set_conditions( "<img src=x onerror=alert(1)>5 < 6\nSecond line." );
		$quote->set_customer_note( '<img src=x onerror=alert(2)>' );
		$quote->set_billing_first_name( '<img src=x onerror=alert(3)>' );
		$item = new \WC_Order_Item_Fee();
		$item->set_name( '<img src=x onerror=alert(4)>' );
		$quote->add_item( $item );
		$quote->save();

		$page = $this->visit_with_key( $quote );

		self::assertNull( $page->querySelector( '[onerror]' ) );
		self::assertStringContainsString( '5 < 6', self::text( $page->querySelector( self::BLOCK . 'conditions' ) ) );
		self::assertNotNull( $page->querySelector( self::BLOCK . 'conditions br' ) );
	}

	public function test_the_text_on_the_end_date_is_the_shops(): void {
		$quote = $this->create_offer();
		$quote->set_date_expiring( new \DateTimeImmutable( '2099-01-02 03:04:05', wp_timezone() ) );
		$quote->save();
		$text = fn (): string => self::text( $this->visit_with_key( $quote )->querySelector( '.tiparna-quote-requests__validity' ) );

		delete_option( 'tiparna_qrwc_end_date_message' );
		self::assertSame( 'This quote is valid until January 2, 2099.', $text() );

		update_option( 'tiparna_qrwc_end_date_message', '<em>Until</em> {expiration_date}, {expiration_time}<script>alert(1)</script>' );
		self::assertStringStartsWith( 'Until January 2, 2099, 3:04 am', $text() );
		$page = $this->visit_with_key( $quote );
		self::assertNotNull( $page->querySelector( '.tiparna-quote-requests__validity em' ) );
		self::assertNull( $page->querySelector( '.tiparna-quote-requests__validity script' ) );

		update_option( 'tiparna_qrwc_end_date_message', '' );
		self::assertNull( $this->visit_with_key( $quote )->querySelector( '.tiparna-quote-requests__validity' ) );

		delete_option( 'tiparna_qrwc_end_date_message' );
		$quote->set_date_expiring( null );
		$quote->save();
		self::assertNull( $this->visit_with_key( $quote )->querySelector( '.tiparna-quote-requests__validity' ) );
	}

	// A cache or a search engine that kept the page would show one customer's quote to the next.
	public function test_the_page_is_kept_out_of_caches_and_search_engines(): void {
		$page    = (int) get_option( 'tiparna_qrwc_tracking_page' );
		$php     = <<<'PHP'
			$run = static function ( int $page ): array {
				$GLOBALS['wp_query']     = new WP_Query( array( 'page_id' => $page ) );
				$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
				foreach ( $GLOBALS['wp_filter']['template_redirect']->callbacks as $callbacks ) {
					foreach ( $callbacks as $callback ) {
						if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof Tiparna\QuoteRequests\Customer\QuotePage ) {
							$callback['function']();
						}
					}
				}

				return array( defined( 'DONOTCACHEPAGE' ), 10 === has_filter( 'wp_robots', 'wp_robots_sensitive_page' ), 10 === has_action( 'wp_head', 'wp_strict_cross_origin_referrer' ) );
			};
			echo wp_json_encode( array( $run( %1$d ), $run( %2$d ) ) );
			PHP;
		$shop    = (int) wc_get_page_id( 'shop' );
		$request = self::request( \sprintf( $php, $shop, $page ) );
		self::assertSame( '[[false,false,false],[true,true,true]]', $request['last'], $request['output'] );

		// A shop can put the block on any page, so the key in the address counts wherever it stands.
		$request = self::request( '$_GET["quote_key"] = "wc_order_x"; ' . \sprintf( $php, $shop, $shop ) );
		self::assertSame( '[[true,true,true],[true,true,true]]', $request['last'], $request['output'] );
	}

	protected static function get_blocks( \Dom\HTMLDocument $page ): array {
		return \array_map( static fn ( \Dom\Element $block ): string => (string) \preg_replace( '/.*\bwp-block-tiparna-quote-requests-quote-(\w+).*/', '$1', (string) $block->getAttribute( 'class' ) ), \iterator_to_array( $page->querySelectorAll( '[class*="wp-block-tiparna-quote-requests-quote-"]' ), false ) );
	}

	protected static function get_offered_answers( \Dom\HTMLDocument $page ): array {
		return \array_map( static fn ( \Dom\Element $button ): string => (string) $button->getAttribute( 'value' ), \iterator_to_array( $page->querySelectorAll( 'button[name="tiparna_qrwc_answer"]' ), false ) );
	}

	protected static function get_links( \Dom\HTMLDocument $page, string $part ): array {
		return \array_map( static fn ( \Dom\Element $link ): string => (string) $link->getAttribute( 'href' ), \iterator_to_array( $page->querySelectorAll( "$part a" ), false ) );
	}
}
