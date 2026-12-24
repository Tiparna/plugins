<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Grants;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Safeguards;
use Tiparna\LockedPaymentMethods\Scoped\Psr\Log\AbstractLogger as PsrAbstractLogger;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Storage\Lock;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Storage\LockClaim;
use Tiparna\LockedPaymentMethods\Tests\Support\CreatesUsersTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RunsRequestsTrait;
use Tiparna\LockedPaymentMethods\UnlockStrategies;
use Tiparna\LockedPaymentMethods\UnlockStrategies\GroupsStrategy;

#[CoversClass( UnlockStrategies::class )]
#[RunTestsInSeparateProcesses] // A registered strategy stays registered until the process ends.
final class UnlockStrategiesTest extends TestCase {
	use CreatesUsersTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( Options::LOCKED_METHODS, Options::UNLOCK_VIA_USER_ROLES, Options::UNLOCK_VIA_USER_PROFILES, Options::UNLOCK_VIA_ORDERS, Options::UNLOCK_VIA_GROUPS, Options::UNLOCK_VIA_WC_MEMBERSHIPS, Options::FULL_ACCESS_ROLES, 'wc_memberships_version', 'tiparna_lpmwc_revision', 'dws-wc-lpm_general_locked-payment-methods', 'dws-wc-lpm_general_unlock-via-user-meta', 'dws-wc-lpm_general_full-access-user-roles' );

	protected array $wrong = array();

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::create_users( 'lpm-strategies', 'shop_manager', 'customer' );
	}

	#[Before]
	protected function prepare_the_row(): void {
		update_option( Options::LOCKED_METHODS, array( 'cod', 'bacs' ) );
		update_option( Options::FULL_ACCESS_ROLES, array( 'shop_manager' ) );
		add_action( 'doing_it_wrong_run', array( $this, 'record_doing_it_wrong' ) );
		add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
	}

	#[After]
	protected function clean_up(): void {
		remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
		remove_action( 'doing_it_wrong_run', array( $this, 'record_doing_it_wrong' ) );
		wp_set_current_user( 0 );
	}

	public function record_doing_it_wrong( string $function_name ): void {
		$this->wrong[] = $function_name;
	}

	// WooCommerce Memberships defines its functions only after the plugin's boot, so the request declares its loader alone.
	public function test_each_built_in_strategy_whose_switch_is_on_registers_under_its_id_once_the_plugin_boots(): void {
		foreach ( array( Options::UNLOCK_VIA_USER_ROLES, Options::UNLOCK_VIA_USER_PROFILES, Options::UNLOCK_VIA_ORDERS, Options::UNLOCK_VIA_GROUPS, Options::UNLOCK_VIA_WC_MEMBERSHIPS ) as $switch ) {
			update_option( $switch, 'yes' );
		}

		update_option( 'wc_memberships_version', '1.27.0' );
		$list = 'echo wp_json_encode( array_map( static fn ( Tiparna_LPMWC_Unlock_Strategy $strategy ): string => $strategy->get_id(), tiparna_lpmwc_get_unlock_strategies() ) );';

		$expected = array(
			'user_role'      => 'user_role',
			'user_profile'   => 'user_profile',
			'order'          => 'order',
			'groups'         => 'groups',
			'wc_memberships' => 'wc_memberships',
		);
		if ( ! GroupsStrategy::is_available() ) {
			unset( $expected['groups'] ); // The monorepo's shared site runs without Groups, whose own rows require it.
		}

		$request = self::request( $list, '--require=' . \dirname( __DIR__ ) . '/Support/memberships-loader.php' );
		self::assertSame( $expected, \json_decode( $request['last'], true ), $request['output'] );

		foreach ( array( Options::UNLOCK_VIA_USER_ROLES, Options::UNLOCK_VIA_USER_PROFILES, Options::UNLOCK_VIA_ORDERS, Options::UNLOCK_VIA_GROUPS, Options::UNLOCK_VIA_WC_MEMBERSHIPS ) as $switch ) {
			update_option( $switch, 'no' );
		}

		self::assertSame( '[]', self::request( $list )['last'] );
	}

	public function test_without_the_boot_no_strategy_registers_and_every_locked_method_stays_locked(): void {
		$request = self::request( 'echo wp_json_encode( array( tiparna_lpmwc_get_unlock_strategies(), tiparna_lpmwc_get_unlock_strategy( "user_role" ), tiparna_lpmwc_is_payment_method_locked( "cod", ' . self::$users['shop_manager'] . ' ) ) );', '--skip-plugins=woocommerce' );

		self::assertSame( array( array(), null, true ), \json_decode( $request['last'], true ) );
	}

	public function test_after_a_failed_boot_a_registered_strategy_is_not_answered(): void {
		$register = 'tiparna_lpmwc_register_unlock_strategy( new class() implements Tiparna_LPMWC_Unlock_Strategy { public function get_id(): string { return "acme"; } public function get_label(): string { return "Acme"; } public function unlocks( string $gateway_id, int $user_id, int $order_id ): bool { return true; } } );';

		$request = self::request( $register . ' echo wp_json_encode( array( did_action( "locked_payment_methods_for_woocommerce/boot/failed" ), tiparna_lpmwc_get_unlock_strategies(), tiparna_lpmwc_get_unlock_strategy( "acme" ) ) );', '--require=' . \dirname( __DIR__ ) . '/Support/fails-the-boot.php' );

		self::assertSame( array( 1, array(), null ), \json_decode( $request['last'], true ), $request['output'] );
	}

	// The defaults unlock every method for shop managers and any method for a user who holds a grant, which another site of the network can have moved here already. Two requests can meet the update at once: one holds the migration's lock while the other goes on to the checkout.
	public function test_the_update_unlocks_nothing_by_a_default_that_v1_had_changed(): void {
		$lock = new Lock( new PluginIdentity( TIPARNA_LPMWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'revision_lock', 600 );
		$code = \sprintf(
			'echo wp_json_encode( array( array_keys( tiparna_lpmwc_get_unlock_strategies() ), tiparna_lpmwc_is_payment_method_locked( "cod", %d ), tiparna_lpmwc_is_payment_method_locked( "cod", %d ) ) );',
			self::$users['customer'],
			self::$users['shop_manager']
		);
		\array_map( 'delete_option', array( Options::LOCKED_METHODS, Options::UNLOCK_VIA_USER_ROLES, Options::UNLOCK_VIA_USER_PROFILES, Options::FULL_ACCESS_ROLES ) );
		update_option( 'dws-wc-lpm_general_locked-payment-methods', array( 'cod' ) ); // The only sign of v1 where its installer never ran, as on a network's other sites.
		update_option( 'dws-wc-lpm_general_unlock-via-user-meta', 'no' );
		update_option( 'dws-wc-lpm_general_full-access-user-roles', array( 'customer' ) );
		update_option( 'tiparna_lpmwc_revision', 1 );
		update_user_meta( self::$users['shop_manager'], Grants::get_user_key(), array( 'cod' ) );

		try {
			self::assertSame( LockClaim::Acquired, $lock->acquire( 'another request' ) );
			$beside = self::request( $code );
			$lock->release( 'another request' );
			$during = self::request( $code );
			$after  = self::request( $code );
		} finally {
			$lock->release( 'another request' );
			delete_user_meta( self::$users['shop_manager'], Grants::get_user_key() );
			wp_cache_flush();
		}

		self::assertSame( array( '[[],true,true]', '[[],true,true]', '[["user_role"],false,true]' ), array( $beside['last'], $during['last'], $after['last'] ), $beside['output'] . $during['output'] . $after['output'] );
	}

	public function test_a_payment_method_is_locked_for_a_user_when_it_is_listed_and_no_strategy_unlocks_it(): void {
		self::assertTrue( tiparna_lpmwc_is_payment_method_locked( 'cod', self::$users['customer'] ) );
		self::assertFalse( tiparna_lpmwc_is_payment_method_locked( 'cod', self::$users['shop_manager'] ) );
		self::assertFalse( tiparna_lpmwc_is_payment_method_locked( 'cheque', self::$users['customer'] ) );
		self::assertSame( array(), $this->deprecated );
	}

	public function test_a_strategy_registered_once_the_plugin_has_booted_unlocks_at_checkout_and_in_the_lock_check(): void {
		self::assertTrue( tiparna_lpmwc_register_unlock_strategy( self::strategy( 'acme_credit_check', 'cod', self::$users['customer'] ) ) );

		wp_set_current_user( self::$users['customer'] );
		$offered = apply_filters( 'woocommerce_available_payment_gateways', WC()->payment_gateways()->payment_gateways() );
		self::assertArrayHasKey( 'cod', $offered );
		self::assertArrayNotHasKey( 'bacs', $offered );
		self::assertFalse( tiparna_lpmwc_is_payment_method_locked( 'cod', self::$users['customer'] ) );
		self::assertTrue( tiparna_lpmwc_is_payment_method_locked( 'bacs', self::$users['customer'] ) );
		self::assertTrue( tiparna_lpmwc_is_payment_method_locked( 'cod', 0 ) );
		self::assertSame( 'acme_credit_check', tiparna_lpmwc_get_unlock_strategy( 'acme_credit_check' )?->get_id() );
		self::assertArrayHasKey( 'acme_credit_check', tiparna_lpmwc_get_unlock_strategies() );
	}

	public function test_a_second_strategy_under_a_registered_id_is_refused_and_the_first_one_kept(): void {
		$first = self::strategy( 'acme_credit_check', 'cod', self::$users['customer'] );

		self::assertTrue( tiparna_lpmwc_register_unlock_strategy( $first ) );
		self::assertFalse( tiparna_lpmwc_register_unlock_strategy( self::strategy( 'acme_credit_check', 'bacs', self::$users['customer'] ) ) );
		self::assertSame( $first, tiparna_lpmwc_get_unlock_strategy( 'acme_credit_check' ) );
		self::assertCount( 1, $this->wrong );
	}

	public function test_a_strategy_that_throws_is_logged_and_unlocks_nothing(): void {
		$logger     = new class() extends PsrAbstractLogger {
			public array $records = array();

			public function log( $level, string|\Stringable $message, array $context = array() ): void {
				$this->records[] = array( $level, $context['exception'] ?? null );
			}
		};
		$throwing   = self::strategy( 'acme_broken', 'cod', self::$users['customer'], new \RuntimeException( 'The credit check is down.' ) );
		$strategies = new UnlockStrategies( $logger );
		self::assertTrue( tiparna_lpmwc_register_unlock_strategy( $throwing ) );

		self::assertTrue( $strategies->apply_strategies( true, 'cod', self::$users['customer'], 0 ) );
		self::assertCount( 1, $logger->records );
		self::assertInstanceOf( \RuntimeException::class, $logger->records[0][1] );
		self::assertFalse( $strategies->apply_strategies( true, 'cod', self::$users['shop_manager'], 0 ) );
	}

	public function test_v1s_lock_filters_reach_the_lock_check_as_they_reach_the_checkout(): void {
		$unlock_cod = static fn ( mixed $locked, string $id ): mixed => 'cod' === $id ? false : $locked;
		add_filter( 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method', $unlock_cod, 10, 2 );
		add_filter( 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method/bacs', '__return_false' );

		try {
			self::assertFalse( tiparna_lpmwc_is_payment_method_locked( 'cod', self::$users['customer'] ) );
			self::assertFalse( Safeguards::should_lock( true, 'bacs', self::$users['customer'], 0 ) );
		} finally {
			remove_filter( 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method/bacs', '__return_false' );
			remove_filter( 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method', $unlock_cod );
		}

		self::assertContains( array( 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method', 'locked_payment_methods_for_woocommerce/payment_method/should_lock' ), $this->deprecated );
		self::assertContains( array( 'locked_payment_methods_for_woocommerce/lock_manager/is_locked_payment_method/bacs', 'locked_payment_methods_for_woocommerce/payment_method/should_lock' ), $this->deprecated );
		self::assertTrue( tiparna_lpmwc_is_payment_method_locked( 'cod', self::$users['customer'] ) );
	}

	protected static function strategy( string $id, string $gateway_id, int $user_id, ?\Throwable $error = null ): \Tiparna_LPMWC_Unlock_Strategy {
		return new class( $id, $gateway_id, $user_id, $error ) implements \Tiparna_LPMWC_Unlock_Strategy {
			public function __construct( protected string $id, protected string $gateway_id, protected int $user_id, protected ?\Throwable $error ) {}

			public function get_id(): string {
				return $this->id;
			}

			public function get_label(): string {
				return 'Acme credit check';
			}

			public function unlocks( string $gateway_id, int $user_id, int $order_id ): bool {
				if ( $this->error instanceof \Throwable ) {
					throw $this->error;
				}

				return $this->gateway_id === $gateway_id && $this->user_id === $user_id;
			}
		};
	}
}
