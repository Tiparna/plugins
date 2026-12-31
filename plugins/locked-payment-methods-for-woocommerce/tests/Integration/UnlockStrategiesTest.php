<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Scoped\Psr\Log\AbstractLogger as PsrAbstractLogger;
use Tiparna\LockedPaymentMethods\Tests\Support\CreatesUsersTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RunsRequestsTrait;
use Tiparna\LockedPaymentMethods\UnlockStrategies;
use Tiparna\LockedPaymentMethods\UnlockStrategies\GroupsStrategy;

#[CoversClass( UnlockStrategies::class )]
#[RunTestsInSeparateProcesses] // A registered strategy stays registered until the process ends.
final class UnlockStrategiesTest extends TestCase {
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( 'tiparna_lpmwc_locked_payment_methods', 'tiparna_lpmwc_unlock_via_user_roles', 'tiparna_lpmwc_unlock_via_user_profiles', 'tiparna_lpmwc_unlock_via_orders', 'tiparna_lpmwc_unlock_via_groups', 'tiparna_lpmwc_unlock_via_wc_memberships', 'tiparna_lpmwc_full_access_user_roles' );

	protected array $wrong = array();

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::create_users( 'lpm-strategies', 'shop_manager', 'customer' );
	}

	#[Before]
	protected function prepare_the_row(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( 'cod', 'bacs' ) );
		update_option( 'tiparna_lpmwc_full_access_user_roles', array( 'shop_manager' ) );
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

	// WooCommerce Memberships defines its functions only after the plugin's boot, so each request declares its loader alone.
	public function test_each_built_in_strategy_registers_under_its_id_once_the_plugin_boots_with_its_own_switch_on(): void {
		$switches = array(
			'user_role'      => 'tiparna_lpmwc_unlock_via_user_roles',
			'user_profile'   => 'tiparna_lpmwc_unlock_via_user_profiles',
			'order'          => 'tiparna_lpmwc_unlock_via_orders',
			'groups'         => 'tiparna_lpmwc_unlock_via_groups',
			'wc_memberships' => 'tiparna_lpmwc_unlock_via_wc_memberships',
		);
		if ( ! GroupsStrategy::is_available() ) {
			unset( $switches['groups'] ); // The monorepo's shared site runs without Groups, whose own rows require it.
		}

		foreach ( $switches as $id => $switch ) {
			foreach ( $switches as $other ) {
				update_option( $other, $switch === $other ? 'yes' : 'no' );
			}

			$request = self::request( 'echo wp_json_encode( array_keys( tiparna_lpmwc_get_unlock_strategies() ) );', '--require=' . \dirname( __DIR__ ) . '/Support/memberships-loader.php' );
			self::assertSame( array( $id ), \json_decode( $request['last'], true ), $request['output'] );
		}
	}

	public function test_an_integration_whose_plugin_is_switched_off_registers_nothing_while_its_own_switch_is_on(): void {
		update_option( 'tiparna_lpmwc_unlock_via_groups', 'yes' );
		update_option( 'tiparna_lpmwc_unlock_via_wc_memberships', 'yes' );

		$request = self::request( 'echo wp_json_encode( array_keys( tiparna_lpmwc_get_unlock_strategies() ) );', '--skip-plugins=groups' );

		self::assertSame( array( 'user_role', 'user_profile' ), \json_decode( $request['last'], true ), $request['output'] );
	}

	public function test_without_the_boot_no_strategy_registers_and_every_locked_method_stays_locked(): void {
		$request = self::request( 'echo wp_json_encode( array( tiparna_lpmwc_get_unlock_strategies(), tiparna_lpmwc_get_unlock_strategy( "user_role" ), tiparna_lpmwc_is_payment_method_locked( "cod", ' . self::$users['shop_manager'] . ' ) ) );', '--skip-plugins=woocommerce' );

		self::assertSame( array( array(), null, true ), \json_decode( $request['last'], true ) );
	}

	public function test_after_a_failed_boot_a_registered_strategy_is_not_answered_and_nothing_unlocks(): void {
		$register = 'tiparna_lpmwc_register_unlock_strategy( new class() implements Tiparna_LPMWC_Unlock_Strategy { public function get_id(): string { return "acme"; } public function get_label(): string { return "Acme"; } public function unlocks( string $gateway_id, int $user_id, int $order_id ): bool { return true; } } );';

		$request = self::request( $register . ' add_filter( "locked_payment_methods_for_woocommerce/payment_method/should_lock", "__return_false" ); echo wp_json_encode( array( did_action( "locked_payment_methods_for_woocommerce/boot/failed" ), tiparna_lpmwc_get_unlock_strategies(), tiparna_lpmwc_get_unlock_strategy( "acme" ), tiparna_lpmwc_is_payment_method_locked( "cod", 0 ) ) );', '--require=' . \dirname( __DIR__ ) . '/Support/fails-the-boot.php' );

		self::assertSame( array( 1, array(), null, true ), \json_decode( $request['last'], true ), $request['output'] );
	}

	public function test_a_payment_method_is_locked_for_a_user_when_it_is_listed_and_no_strategy_unlocks_it(): void {
		self::assertTrue( tiparna_lpmwc_is_payment_method_locked( 'cod', self::$users['customer'] ) );
		self::assertFalse( tiparna_lpmwc_is_payment_method_locked( 'cod', self::$users['shop_manager'] ) );
		self::assertFalse( tiparna_lpmwc_is_payment_method_locked( 'cheque', self::$users['customer'] ) );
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

			public function log( mixed $level, string|\Stringable $message, array $context = array() ): void {
				$this->records[] = $context;
			}
		};
		$throwing   = self::strategy( 'acme_broken', 'cod', self::$users['customer'], new \RuntimeException( 'The credit check is down.' ) );
		$strategies = new UnlockStrategies( $logger );
		self::assertTrue( tiparna_lpmwc_register_unlock_strategy( $throwing ) );

		self::assertTrue( $strategies->apply_strategies( true, 'cod', self::$users['customer'], 0 ) );
		self::assertCount( 1, $logger->records );
		self::assertInstanceOf( \RuntimeException::class, $logger->records[0]['exception'] ?? null );
		self::assertSame( 'acme_broken', $logger->records[0]['strategy'] ?? null );
		self::assertSame( 'The credit check is down.', $logger->records[0]['message'] ?? null );
		self::assertFalse( $strategies->apply_strategies( true, 'cod', self::$users['shop_manager'], 0 ) );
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
