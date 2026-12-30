<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Greeting;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Greeting\AccountDashboardGreeting;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Tests\Support\OrderStorageTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( AccountDashboardGreeting::class )]
final class AccountDashboardGreetingTest extends TestCase {
	use OrderStorageTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_greeting_enabled', 'tiparna_qrwc_greeting', 'tiparna_qrwc_greeting_orders' );

	protected const string TRANSLATION = 'Translated greeting';

	protected int $customer = 0;

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
	}

	public static function decisions(): array {
		return array(
			'switched-off'                    => array( 'no', '1', 1, null, false ),
			'below-the-set-number'            => array( 'yes', '1', 0, null, false ),
			'at-the-set-number'               => array( 'yes', '1', 1, null, true ),
			'set-below-the-fields-minimum'    => array( 'yes', '0', 0, null, false ),
			'held-back-by-a-listener'         => array( 'yes', '1', 1, false, false ),
			'shown-by-a-listener'             => array( 'yes', '1', 0, true, true ),
			'switched-off-despite-a-listener' => array( 'no', '1', 1, true, false ),
			'a-listener-returning-a-non-bool' => array( 'yes', '1', 1, 1, false ),
		);
	}

	#[\Override]
	protected function setUp(): void {
		$customer = wp_insert_user(
			array(
				'user_login' => Plugin::PREFIX . '_customer_' . wp_generate_password( 8, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'customer',
			)
		);
		self::assertIsInt( $customer );
		$this->customer = $customer;
		wp_set_current_user( $customer );
		update_option( 'tiparna_qrwc_greeting_enabled', 'yes' );
	}

	#[After]
	protected function clean_up(): void {
		wp_set_current_user( 0 );
		wp_delete_user( $this->customer );
		wp_dequeue_style( 'quote-requests-for-woocommerce-greeting' );
		wp_deregister_style( 'quote-requests-for-woocommerce-greeting' );
	}

	public function test_the_greeting_hooks_the_account_dashboard_and_its_style(): void {
		$detail = new AccountDashboardGreeting( self::make_assets() );
		$detail->register_hooks();

		self::assertSame( 10, has_action( 'woocommerce_account_dashboard', array( $detail, 'print_greeting' ) ) );
		self::assertSame( 10, has_action( 'wp_enqueue_scripts', array( $detail, 'enqueue_style' ) ) );
		remove_action( 'woocommerce_account_dashboard', array( $detail, 'print_greeting' ) );
		remove_action( 'wp_enqueue_scripts', array( $detail, 'enqueue_style' ) );
	}

	#[DataProvider( 'decisions' )]
	public function test_the_decision_function_and_the_greeting_give_one_answer( string $enabled, string $set, int $paid, mixed $listener, bool $expected ): void {
		update_option( 'tiparna_qrwc_greeting_enabled', $enabled );
		update_option( 'tiparna_qrwc_greeting_orders', $set );
		$this->create_orders( $paid );
		$decide = static fn (): mixed => $listener;
		if ( ! \is_null( $listener ) ) {
			add_filter( 'quote_requests_for_woocommerce/greeting/should_show', $decide );
		}

		try {
			self::assertSame( $expected, tiparna_qrwc_should_show_greeting( $this->customer ) );
			self::assertSame( $expected, '' !== $this->print() );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/greeting/should_show', $decide );
		}
	}

	public function test_a_listener_receives_whether_the_paid_orders_reach_the_set_number_and_the_customer(): void {
		update_option( 'tiparna_qrwc_greeting_orders', '2' );
		$this->create_orders( 1 );
		$received = array();
		$record   = static function ( bool $shown, \WP_User $customer ) use ( &$received ): bool {
			$received[] = array( $shown, $customer->ID );
			return $shown;
		};
		add_filter( 'quote_requests_for_woocommerce/greeting/should_show', $record, 10, 2 );

		try {
			tiparna_qrwc_should_show_greeting( $this->customer );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/greeting/should_show', $record );
		}

		self::assertSame( array( array( false, $this->customer ) ), $received );
	}

	public function test_a_user_id_that_names_no_user_is_never_greeted(): void {
		update_option( 'tiparna_qrwc_greeting_orders', '1' );
		$this->create_orders( 1 );
		$this->create_order( array( 'status' => 'completed' ) );
		wp_delete_user( $this->customer );
		$asked  = 0;
		$listen = static function () use ( &$asked ): bool {
			++$asked;
			return true;
		};
		add_filter( 'quote_requests_for_woocommerce/greeting/should_show', $listen );

		try {
			self::assertFalse( tiparna_qrwc_should_show_greeting( $this->customer ) );
			self::assertFalse( tiparna_qrwc_should_show_greeting( 0 ) );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/greeting/should_show', $listen );
		}

		self::assertSame( 0, $asked );
	}

	public function test_the_decision_answers_no_until_the_plugin_has_booted(): void {
		global $wp_actions;

		update_option( 'tiparna_qrwc_greeting_orders', '1' );
		$this->create_orders( 1 );
		$asked  = 0;
		$listen = static function () use ( &$asked ): bool {
			++$asked;
			return true;
		};
		add_filter( 'quote_requests_for_woocommerce/greeting/should_show', $listen );
		self::assertGreaterThan( 0, did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) );
		$fired = $wp_actions['quote_requests_for_woocommerce/boot/succeeded'];
		unset( $wp_actions['quote_requests_for_woocommerce/boot/succeeded'] );

		try {
			self::assertFalse( tiparna_qrwc_should_show_greeting( $this->customer ) );
		} finally {
			$wp_actions['quote_requests_for_woocommerce/boot/succeeded'] = $fired;
			remove_filter( 'quote_requests_for_woocommerce/greeting/should_show', $listen );
		}

		self::assertSame( 0, $asked );
	}

	public function test_with_woocommerce_inactive_the_decision_answers_no(): void {
		$request = self::request( 'echo (int) tiparna_qrwc_should_show_greeting( ' . $this->customer . ' );', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( '0', $request['last'], $request['output'] );
	}

	public function test_the_greeting_style_loads_on_the_account_dashboard_only(): void {
		new AccountDashboardGreeting( self::make_assets() )->enqueue_style();
		self::assertFalse( wp_style_is( 'quote-requests-for-woocommerce-greeting' ) );

		add_filter( 'woocommerce_is_account_page', '__return_true' );
		try {
			new AccountDashboardGreeting( self::make_assets() )->enqueue_style();
		} finally {
			remove_filter( 'woocommerce_is_account_page', '__return_true' );
		}

		self::assertTrue( wp_style_is( 'quote-requests-for-woocommerce-greeting' ) );
		self::assertSame( plugins_url( 'assets/build/greeting.css', TIPARNA_QRWC_FILE ), wp_styles()->registered['quote-requests-for-woocommerce-greeting']->src );
	}

	public function test_the_greeting_style_skips_the_account_page_endpoints(): void {
		global $wp;

		add_filter( 'woocommerce_is_account_page', '__return_true' );
		$wp->query_vars['orders'] = '';
		try {
			new AccountDashboardGreeting( self::make_assets() )->enqueue_style();
		} finally {
			unset( $wp->query_vars['orders'] );
			remove_filter( 'woocommerce_is_account_page', '__return_true' );
		}

		self::assertFalse( wp_style_is( 'quote-requests-for-woocommerce-greeting' ) );
	}

	public function test_the_greeting_style_skips_logged_out_visitors(): void {
		wp_set_current_user( 0 );
		add_filter( 'woocommerce_is_account_page', '__return_true' );
		try {
			new AccountDashboardGreeting( self::make_assets() )->enqueue_style();
		} finally {
			remove_filter( 'woocommerce_is_account_page', '__return_true' );
		}

		self::assertFalse( wp_style_is( 'quote-requests-for-woocommerce-greeting' ) );
	}

	public function test_the_greeting_style_enqueues_only_a_stylesheet_it_registered(): void {
		wp_register_style( 'quote-requests-for-woocommerce-greeting', 'https://example.org/other.css', array(), '1' );
		add_filter( 'woocommerce_is_account_page', '__return_true' );
		try {
			new AccountDashboardGreeting( self::make_assets() )->enqueue_style();
		} finally {
			remove_filter( 'woocommerce_is_account_page', '__return_true' );
		}

		self::assertFalse( wp_style_is( 'quote-requests-for-woocommerce-greeting' ) );
	}

	public function test_a_customer_whose_orders_reach_the_set_number_is_greeted_as_text(): void {
		update_option( 'tiparna_qrwc_greeting', 'Hi & <b>welcome</b>' );
		update_option( 'tiparna_qrwc_greeting_orders', '2' );
		$this->create_orders( 2 );

		$notice = \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . $this->print() . '</body></html>', \LIBXML_NOERROR )->querySelector( '[role="status"]' );

		self::assertNotNull( $notice );
		self::assertSame( 'greeting', $notice->getAttribute( 'data-quote-requests-for-woocommerce' ) );
		self::assertSame( 'Hi & <b>welcome</b>', \trim( (string) $notice->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	#[DataProvider( 'storages' )]
	public function test_paid_orders_count_towards_the_set_number_on_every_order_storage( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		update_option( 'tiparna_qrwc_greeting_orders', '2' );
		$this->create_orders( 1 );
		$this->create_orders( 1, 'failed' );

		self::assertSame( '', $this->print() );

		$this->create_orders( 1, 'processing' );

		self::assertNotSame( '', $this->print() );
	}

	public function test_an_empty_greeting_prints_its_translated_default(): void {
		update_option( 'tiparna_qrwc_greeting', '' );
		update_option( 'tiparna_qrwc_greeting_orders', '1' );
		$this->create_orders( 1 );
		$translate = static fn (): string => self::TRANSLATION;
		add_filter( 'gettext_' . Plugin::SLUG, $translate );

		try {
			self::assertStringContainsString( self::TRANSLATION, $this->print() );
		} finally {
			remove_filter( 'gettext_' . Plugin::SLUG, $translate );
		}
	}

	protected function create_orders( int $count, string $status = 'completed' ): void {
		for ( $placed = 0; $placed < $count; $placed++ ) {
			$this->create_order(
				array(
					'customer_id' => $this->customer,
					'status'      => $status,
				)
			);
		}
	}

	protected function print(): string {
		\ob_start();
		new AccountDashboardGreeting( self::make_assets() )->print_greeting();

		return (string) \ob_get_clean();
	}

	protected static function make_assets(): Assets {
		return new Assets( new PluginIdentity( TIPARNA_QRWC_FILE, Plugin::SLUG, Plugin::PREFIX ) );
	}
}
