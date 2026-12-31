<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Tests\Support\OrderStorageTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class SafeguardsTest extends TestCase {
	use OrderStorageTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( 'tiparna_lpmwc_locked_payment_methods', self::V1_KEY );

	protected const string FILTER = 'locked_payment_methods_for_woocommerce/payment_method/should_lock';

	protected const string V1_KEY = 'dws-wc-lpm_general_locked-payment-methods';

	public static function relaxations(): array {
		return array(
			'null'       => array( null, 10, false ),
			'false'      => array( false, 10, true ),
			'early-null' => array( null, 5, false ),
		);
	}

	public static function order_keys(): array {
		return array(
			'missing' => array( null ),
			'wrong'   => array( 'wc_order_wrong' ),
		);
	}

	public static function floors(): array {
		return array(
			'at-the-floors'     => array( null, '[1,true]' ),
			'below-php'         => array( 'Requires PHP', '[0,false]' ),
			'below-woocommerce' => array( 'WC requires at least', '[0,false]' ),
		);
	}

	#[Before]
	protected function lock_cod(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( 'cod' ) );
	}

	#[After]
	protected function reset_the_request(): void {
		remove_filter( 'woocommerce_is_checkout', '__return_true' );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		unset( $GLOBALS['wp']->query_vars['order-pay'], $_GET['key'] );
		set_query_var( 'order-pay', '' );
		wp_set_current_user( 0 );
	}

	public function test_the_lock_removes_the_methods_the_plugins_option_lists(): void {
		$available = self::available();

		self::assertArrayNotHasKey( 'cod', $available );
		self::assertArrayHasKey( 'bacs', $available );
	}

	// Priority 5 runs before the strategies, whose decision keeps what an earlier callback returned.
	#[DataProvider( 'relaxations' )]
	public function test_only_an_explicit_false_from_should_lock_unlocks_a_locked_method( mixed $value, int $priority, bool $relaxed ): void {
		$relaxation = static fn (): mixed => $value;
		add_filter( self::FILTER, $relaxation, $priority );

		try {
			self::assertSame( $relaxed, \array_key_exists( 'cod', self::available() ) );
		} finally {
			remove_filter( self::FILTER, $relaxation, $priority );
		}
	}

	// A callback that returns nothing hands on null, which WooCommerce reads as an empty list.
	public function test_the_lock_takes_null_from_another_plugins_callback_as_an_empty_list(): void {
		self::assertSame( array(), apply_filters( 'woocommerce_available_payment_gateways', null ) );
	}

	public function test_the_lock_reads_v1s_list_while_the_plugin_has_stored_none(): void {
		delete_option( 'tiparna_lpmwc_locked_payment_methods' );
		update_option( self::V1_KEY, array( 'bacs' ) );

		$available = self::available();

		self::assertArrayNotHasKey( 'bacs', $available );
		self::assertArrayHasKey( 'cod', $available );
	}

	public function test_v1s_list_stops_counting_once_the_plugin_stores_its_own_even_an_empty_one(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', array() );
		update_option( self::V1_KEY, array( 'bacs' ) );

		$available = self::available();

		self::assertArrayHasKey( 'bacs', $available );
		self::assertArrayHasKey( 'cod', $available );
	}

	// v1 locked the gateway a list stored as one string names, so the lock fails closed on it.
	public function test_a_list_stored_as_one_string_locks_the_method_it_names(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', 'bacs' );
		$available = self::available();
		self::assertArrayNotHasKey( 'bacs', $available );
		self::assertArrayHasKey( 'cod', $available );

		delete_option( 'tiparna_lpmwc_locked_payment_methods' );
		update_option( self::V1_KEY, 'cod' );
		$available = self::available();
		self::assertArrayNotHasKey( 'cod', $available );
		self::assertArrayHasKey( 'bacs', $available );
	}

	public function test_the_locked_ids_filter_locks_more_methods_but_cannot_unlock_the_stored_ones(): void {
		$replace = static fn (): array => array( 'bacs' );
		add_filter( 'locked_payment_methods_for_woocommerce/payment_method/locked_ids', $replace );

		try {
			$available = self::available();
		} finally {
			remove_filter( 'locked_payment_methods_for_woocommerce/payment_method/locked_ids', $replace );
		}

		self::assertArrayNotHasKey( 'cod', $available );
		self::assertArrayNotHasKey( 'bacs', $available );
	}

	public function test_the_global_locked_list_is_the_one_the_lock_check_reads(): void {
		delete_option( 'tiparna_lpmwc_locked_payment_methods' );
		update_option( self::V1_KEY, array( 'bacs' ) );
		$add = static fn ( array $ids ): array => array( ...$ids, 'cheque' );
		add_filter( 'locked_payment_methods_for_woocommerce/payment_method/locked_ids', $add );

		try {
			self::assertSame( array( 'bacs', 'cheque' ), tiparna_lpmwc_get_locked_payment_method_ids() );
			self::assertTrue( tiparna_lpmwc_is_payment_method_locked( 'bacs', 0 ) );
			self::assertTrue( tiparna_lpmwc_is_payment_method_locked( 'cheque', 0 ) );
			self::assertFalse( tiparna_lpmwc_is_payment_method_locked( 'cod', 0 ) );
		} finally {
			remove_filter( 'locked_payment_methods_for_woocommerce/payment_method/locked_ids', $add );
		}
	}

	public function test_the_locked_ids_filter_follows_v1s_value_filter_and_v1s_list_filter_follows_it_at_checkout(): void {
		$seen     = array();
		$gateways = WC()->payment_gateways()->payment_gateways();
		$hooks    = array(
			'locked_payment_methods_for_woocommerce/general_settings/get_validated_option_value' => 'first',
			'locked_payment_methods_for_woocommerce/payment_method/locked_ids' => 'second',
			'locked_payment_methods_for_woocommerce/lock_manager/locked_payment_methods' => 'third',
		);
		$adders   = array();
		foreach ( $hooks as $hook => $id ) {
			$adders[ $hook ] = static function ( array $ids, mixed $context = null ) use ( &$seen, $hook, $id ): array {
				$seen[] = array( $hook, $ids, \is_array( $context ) ? \array_keys( $context ) : $context );
				return array( ...$ids, $id );
			};
			add_filter( $hook, $adders[ $hook ], 10, 2 );
		}

		try {
			self::available();
		} finally {
			foreach ( $adders as $hook => $adder ) {
				remove_filter( $hook, $adder );
			}
		}

		$hooks = \array_keys( $hooks );
		self::assertSame(
			array(
				array( $hooks[0], array( 'cod' ), 'locked-payment-methods' ),
				array( $hooks[1], array( 'cod', 'first' ), null ),
				array( $hooks[2], array( 'cod', 'first', 'second' ), \array_keys( $gateways ) ),
			),
			$seen
		);
		self::assertSame( array( array( $hooks[0], $hooks[1] ), array( $hooks[2], $hooks[1] ) ), $this->deprecated );
	}

	public function test_v1s_lock_filters_fire_as_deprecated_before_should_lock_under_v1s_safe_id(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( 'WooCommerce Payments' ) );
		$seen         = array();
		$v1           = 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method';
		$v1_safe      = "$v1/woocommerce_payments";
		$record       = static function ( mixed ...$args ) use ( &$seen ): mixed {
			$seen[] = $args;
			return $args[0];
		};
		$returns_null = static function ( mixed $lock ) use ( &$seen ): mixed {
			$seen[] = array( $lock );
			return null;
		};
		add_filter( $v1, $record, 10, 2 );
		add_filter( $v1_safe, $returns_null );
		add_filter( self::FILTER, $record, 0, 4 );

		try {
			$available = self::available( array( 'WooCommerce Payments' => new \stdClass() ) );
		} finally {
			remove_filter( $v1, $record );
			remove_filter( $v1_safe, $returns_null );
			remove_filter( self::FILTER, $record, 0 );
		}

		self::assertSame( array( array( true, 'WooCommerce Payments' ), array( true ), array( true, 'WooCommerce Payments', 0, 0 ) ), $seen );
		self::assertArrayNotHasKey( 'WooCommerce Payments', $available );
		self::assertSame( array( array( $v1, self::FILTER ), array( $v1_safe, self::FILTER ) ), $this->deprecated );
	}

	public function test_a_v1_callback_that_returns_false_still_unlocks_once_the_plugin_booted(): void {
		$v1 = 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method';
		add_filter( $v1, '__return_false' );

		try {
			self::assertArrayHasKey( 'cod', self::available() );
		} finally {
			remove_filter( $v1, '__return_false' );
		}
	}

	public function test_should_lock_judges_the_current_user_and_no_order_off_the_order_pay_page(): void {
		wp_set_current_user( 1 );

		self::assertSame( array( true, 'cod', 1, 0 ), self::should_lock_arguments() );
	}

	public function test_should_lock_judges_the_order_its_order_pay_page_pays_given_the_orders_key(): void {
		$order = $this->create_order();
		self::visit_order_pay( $order->get_id(), $order->get_order_key() );

		self::assertSame( array( true, 'cod', 0, $order->get_id() ), self::should_lock_arguments() );
	}

	public function test_should_lock_judges_no_order_in_an_ajax_checkout_that_names_an_order_and_its_key(): void {
		$order = $this->create_order();
		self::visit_order_pay( $order->get_id(), $order->get_order_key() );
		add_filter( 'wp_doing_ajax', '__return_true' );

		self::assertSame( array( true, 'cod', 0, 0 ), self::should_lock_arguments() );
	}

	#[RunInSeparateProcess]
	public function test_should_lock_judges_no_order_in_a_rest_checkout_that_names_an_order_and_its_key(): void {
		\define( 'REST_REQUEST', true );
		$order = $this->create_order();
		self::visit_order_pay( $order->get_id(), $order->get_order_key() );

		self::assertSame( array( true, 'cod', 0, 0 ), self::should_lock_arguments() );
	}

	#[DataProvider( 'order_keys' )]
	public function test_should_lock_judges_no_order_on_an_order_pay_page_without_the_orders_key( ?string $key ): void {
		self::visit_order_pay( $this->create_order()->get_id(), $key );

		self::assertSame( array( true, 'cod', 0, 0 ), self::should_lock_arguments() );
	}

	// A payment link outlives its order, and a customer who follows it still sees the checkout.
	public function test_should_lock_judges_no_order_on_the_order_pay_page_of_a_deleted_order(): void {
		$order = $this->create_order();
		self::visit_order_pay( $order->get_id(), $order->get_order_key() );
		$order->delete( true );

		self::assertSame( array( true, 'cod', 0, 0 ), self::should_lock_arguments() );
	}

	#[DataProvider( 'floors' )]
	#[Group( 'changes-files' )]
	public function test_the_lock_holds_and_nothing_relaxes_it_while_the_plugin_cannot_boot( ?string $header, string $expected ): void {
		$source = (string) \file_get_contents( TIPARNA_LPMWC_FILE );
		if ( ! \is_null( $header ) ) {
			\file_put_contents( TIPARNA_LPMWC_FILE, (string) \preg_replace( '/^(\s*\*\s*' . \preg_quote( $header, '/' ) . ':\s*).*$/m', '${1}99.0', $source ) );
		}

		try {
			$request = self::request( 'add_filter( "locked_payment_methods_for_woocommerce/payment_method/should_lock", "__return_false" ); echo wp_json_encode( array( did_action( "locked_payment_methods_for_woocommerce/boot/succeeded" ), array_key_exists( "cod", apply_filters( "woocommerce_available_payment_gateways", WC()->payment_gateways()->payment_gateways() ) ) ) );' );
		} finally {
			\file_put_contents( TIPARNA_LPMWC_FILE, $source );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( $expected, $request['last'] );
	}

	protected static function available( array $gateways = array() ): array {
		return apply_filters( 'woocommerce_available_payment_gateways', $gateways + WC()->payment_gateways()->payment_gateways() );
	}

	protected static function should_lock_arguments(): array {
		$seen   = array();
		$record = static function ( mixed ...$args ) use ( &$seen ): mixed {
			if ( 'cod' === $args[1] ) {
				$seen = $args;
			}

			return $args[0];
		};
		add_filter( self::FILTER, $record, 0, 4 );

		try {
			self::available();
		} finally {
			remove_filter( self::FILTER, $record, 0 );
		}

		return $seen;
	}

	protected static function visit_order_pay( int $order_id, ?string $key ): void {
		$GLOBALS['wp']->query_vars['order-pay'] = (string) $order_id;
		set_query_var( 'order-pay', (string) $order_id );
		add_filter( 'woocommerce_is_checkout', '__return_true' );
		if ( ! \is_null( $key ) ) {
			$_GET['key'] = $key;
		}
	}
}
