<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Tests\Support\CreatesUsersTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class DeprecatedApiTest extends TestCase {
	use CreatesUsersTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( 'tiparna_lpmwc_locked_payment_methods', 'tiparna_lpmwc_full_access_user_roles', 'tiparna_lpmwc_unlock_via_user_roles', 'tiparna_lpmwc_unlock_via_user_profiles' );

	public static function hook_tags(): array {
		return array(
			'plugin'              => array( 'dws_lpmwc_get_hook_tag', array( 'check_payment_method_access_for_user' ), 'locked_payment_methods_for_woocommerce/check_payment_method_access_for_user' ),
			'plugin-unsafe'       => array( 'dws_lpmwc_get_hook_tag', array( 'Some Name', array( 'A\\B', '' ) ), 'locked_payment_methods_for_woocommerce/some_name/a_b' ),
			'plugin-bytes'        => array( 'dws_lpmwc_get_hook_tag', array( 'name', array( "ex\x01tra\u{e9}" ) ), 'locked_payment_methods_for_woocommerce/name/extra' ),
			'component'           => array( 'dws_lpmwc_get_component_hook_tag', array( 'lock-manager', 'is_locked_payment_method', array( 'cod' ) ), 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method/cod' ),
			'component-gateway'   => array( 'dws_lpmwc_get_component_hook_tag', array( 'lock-manager', 'is_locked_payment_method', 'My_Gateway' ), 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method/my_gateway' ),
			'component-bytes'     => array( 'dws_lpmwc_get_component_hook_tag', array( 'general-settings', "get_group\x01_fields\u{e9}" ), 'locked_payment_methods_for_woocommerce/general_settings/get_group_fields' ),
			'component-user-meta' => array( 'dws_lpmwc_get_component_hook_tag', array( 'user-meta-strategy', 'name' ), 'locked_payment_methods_for_woocommerce/user_meta_unlock_strategy/name' ),
			'component-user-role' => array( 'dws_lpmwc_get_component_hook_tag', array( 'user-role-strategy', 'name' ), 'locked_payment_methods_for_woocommerce/user_role_unlock_strategy/name' ),
		);
	}

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::create_users( 'lpm-deprecated', 'shop_manager', 'customer' );
	}

	#[Before]
	protected function store_the_settings(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( 'cod' ) );
		update_option( 'tiparna_lpmwc_full_access_user_roles', array( 'shop_manager' ) );
	}

	public function test_the_v1_getters_answer_from_the_plugin_header(): void {
		$header = self::read_header();

		self::assertSame( tiparna_lpmwc_get_plugin_name(), dws_lpmwc_name() );
		self::assertSame( $header['Version'], dws_lpmwc_version() );
		self::assertSame( TIPARNA_LPMWC_FILE, dws_lpmwc_path() );
		self::assertSame( $header['RequiresPHP'], dws_lpmwc_min_php() );
		self::assertSame( $header['RequiresWP'], dws_lpmwc_min_wp() );
		self::assertSame(
			array(
				array( 'dws_lpmwc_name', 'tiparna_lpmwc_get_plugin_name()' ),
				array( 'dws_lpmwc_version', 'tiparna_lpmwc_get_plugin_version()' ),
				array( 'dws_lpmwc_path', 'TIPARNA_LPMWC_FILE' ),
				array( 'dws_lpmwc_min_php', '' ),
				array( 'dws_lpmwc_min_wp', '' ),
			),
			$this->deprecated
		);
	}

	public function test_the_v1_constants_hold_the_plugin_header_without_v1s_whitelabel_prefix(): void {
		$header = self::read_header();

		self::assertSame( 'Locked Payment Methods for WooCommerce', DWS_LPMWC_NAME );
		self::assertSame( $header['Version'], DWS_LPMWC_VERSION );
		self::assertSame( TIPARNA_LPMWC_FILE, DWS_LPMWC_PATH );
		self::assertSame( $header['RequiresPHP'], DWS_LPMWC_MIN_PHP );
		self::assertSame( $header['RequiresWP'], DWS_LPMWC_MIN_WP );
	}

	#[DataProvider( 'hook_tags' )]
	public function test_a_v1_hook_tag_builds_as_v1_built_it( string $shim, array $arguments, string $expected ): void {
		self::assertSame( $expected, $shim( ...$arguments ) );
		self::assertSame( array( array( $shim, '' ) ), $this->deprecated );
	}

	// The v1 hooks fire at the earliest priority, so every v1 listener runs before a v2 listener of any later one.
	public function test_the_v1_boot_hooks_fire_at_the_earliest_priority_with_the_failure(): void {
		$fired = array();
		$spy   = static function ( mixed $error = null ) use ( &$fired ): void {
			$fired[] = array( current_action(), $error );
		};
		add_action( 'dws_lpmwc_initialized', $spy );
		add_action( 'dws_lpmwc_initialization_failure', $spy );
		add_action( 'locked_payment_methods_for_woocommerce/boot/succeeded', $spy, PHP_INT_MIN + 1 );
		add_action( 'locked_payment_methods_for_woocommerce/boot/failed', $spy, PHP_INT_MIN + 1 );
		$error = new \RuntimeException( 'Failed.' );

		try {
			do_action( 'locked_payment_methods_for_woocommerce/boot/succeeded' );
			do_action( 'locked_payment_methods_for_woocommerce/boot/failed', $error );
		} finally {
			remove_action( 'dws_lpmwc_initialized', $spy );
			remove_action( 'dws_lpmwc_initialization_failure', $spy );
			remove_action( 'locked_payment_methods_for_woocommerce/boot/succeeded', $spy, PHP_INT_MIN + 1 );
			remove_action( 'locked_payment_methods_for_woocommerce/boot/failed', $spy, PHP_INT_MIN + 1 );
		}

		self::assertSame(
			array(
				array( 'dws_lpmwc_initialized', null ),
				array( 'locked_payment_methods_for_woocommerce/boot/succeeded', '' ),
				array( 'dws_lpmwc_initialization_failure', $error ),
				array( 'locked_payment_methods_for_woocommerce/boot/failed', $error ),
			),
			$fired
		);
		self::assertSame(
			array(
				array( 'dws_lpmwc_initialized', 'locked_payment_methods_for_woocommerce/boot/succeeded' ),
				array( 'dws_lpmwc_initialization_failure', 'locked_payment_methods_for_woocommerce/boot/failed' ),
			),
			$this->deprecated
		);
		foreach ( array( 'locked_payment_methods_for_woocommerce/boot/succeeded', 'locked_payment_methods_for_woocommerce/boot/failed' ) as $hook ) {
			$relays = \array_filter( $GLOBALS['wp_filter'][ $hook ]->callbacks[ PHP_INT_MIN ] ?? array(), static fn ( array $callback ): bool => $callback['function'] instanceof \Closure && \dirname( TIPARNA_LPMWC_FILE ) . '/src/Plugin.php' === new \ReflectionFunction( $callback['function'] )->getFileName() );
			self::assertCount( 1, $relays, $hook );
		}
	}

	public function test_v1s_access_checks_answer_true_for_locked_from_the_strategies_alone_after_v1s_filter(): void {
		$v1   = 'locked_payment_methods_for_woocommerce/check_payment_method_access_for_user';
		$seen = array();
		$spy  = static function ( mixed ...$args ) use ( &$seen ): mixed {
			$seen[] = $args;
			return $args[0];
		};
		add_filter( $v1, $spy, 10, 3 );

		try {
			self::assertTrue( dws_lpmwc_check_payment_method_access_for_user( 'bacs', self::$users['customer'] ) );
			self::assertFalse( dws_lpmwc_check_payment_method_access_for_user( 'bacs', self::$users['shop_manager'] ) );
		} finally {
			remove_filter( $v1, $spy );
		}

		self::assertSame( array( array( true, 'bacs', self::$users['customer'] ), array( true, 'bacs', self::$users['shop_manager'] ) ), $seen );
		self::assertContains( array( 'dws_lpmwc_check_payment_method_access_for_user', 'tiparna_lpmwc_is_payment_method_locked()' ), $this->deprecated );
		self::assertContains( array( $v1, 'locked_payment_methods_for_woocommerce/payment_method/should_lock' ), $this->deprecated );
	}

	public function test_with_woocommerce_inactive_v1s_role_check_answers_locked_for_a_full_access_user(): void {
		$request = self::request( 'add_filter( "deprecated_function_trigger_error", "__return_false" ); add_filter( "pre_option_tiparna_lpmwc_unlock_via_user_roles", static fn (): string => "yes" ); echo wp_json_encode( dws_lpmwc_check_payment_method_access_via_user_roles( "cod", ' . self::$users['shop_manager'] . ' ) );', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( 'true', $request['last'], $request['output'] );
	}

	public function test_v1s_per_strategy_checks_answer_from_their_strategy_alone_and_true_while_it_is_off(): void {
		update_user_option( self::$users['customer'], 'tiparna_lpmwc_unlocked_payment_methods', array( 'cod' ) );
		$checks = 'add_filter( "deprecated_function_trigger_error", "__return_false" ); echo wp_json_encode( array( dws_lpmwc_check_payment_method_access_via_user_roles( "cod", ' . self::$users['shop_manager'] . ' ), dws_lpmwc_check_payment_method_access_via_user_roles( "cod", ' . self::$users['customer'] . ' ), dws_lpmwc_check_payment_method_access_via_user_meta( "cod", ' . self::$users['shop_manager'] . ' ), dws_lpmwc_check_payment_method_access_via_user_meta( "cod", ' . self::$users['customer'] . ' ) ) );';

		try {
			update_option( 'tiparna_lpmwc_unlock_via_user_roles', 'yes' );
			update_option( 'tiparna_lpmwc_unlock_via_user_profiles', 'yes' );
			$on = self::request( $checks );

			update_option( 'tiparna_lpmwc_unlock_via_user_roles', 'no' );
			update_option( 'tiparna_lpmwc_unlock_via_user_profiles', 'no' );
			$off = self::request( $checks );

			dws_lpmwc_check_payment_method_access_via_user_roles( 'cod', self::$users['customer'] );
		} finally {
			delete_user_option( self::$users['customer'], 'tiparna_lpmwc_unlocked_payment_methods' );
		}

		self::assertSame( '[false,true,true,false]', $on['last'], $on['output'] );
		self::assertSame( '[true,true,true,true]', $off['last'], $off['output'] );
		self::assertContains( array( 'dws_lpmwc_check_payment_method_access_via_user_roles', 'tiparna_lpmwc_is_payment_method_locked()' ), $this->deprecated );
	}

	protected static function read_header(): array {
		return get_file_data(
			TIPARNA_LPMWC_FILE,
			array(
				'Version'     => 'Version',
				'RequiresWP'  => 'Requires at least',
				'RequiresPHP' => 'Requires PHP',
			)
		);
	}
}
