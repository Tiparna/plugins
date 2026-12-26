<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration\UnlockStrategies;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Tests\Support\CreatesUsersTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use Tiparna\LockedPaymentMethods\UnlockStrategies\UserRoleStrategy;

#[CoversClass( UserRoleStrategy::class )]
final class UserRoleStrategyTest extends TestCase {
	use CreatesUsersTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const string V1_HOOK = 'locked_payment_methods_for_woocommerce/general_settings/get_validated_option_value';

	protected const array OPTIONS = array( 'tiparna_lpmwc_locked_payment_methods', 'tiparna_lpmwc_unlock_via_user_roles', 'tiparna_lpmwc_full_access_user_roles' );

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::create_users( 'lpm-roles', 'shop_manager', 'customer' );
	}

	#[Before]
	protected function grant_shop_managers_every_method(): void {
		update_option( 'tiparna_lpmwc_full_access_user_roles', array( 'shop_manager' ) );
	}

	#[After]
	protected function log_out(): void {
		wp_set_current_user( 0 );
	}

	public function test_the_strategy_loads_while_its_switch_is_on_as_v1s_did_by_default(): void {
		delete_option( 'tiparna_lpmwc_unlock_via_user_roles' );
		self::assertTrue( UserRoleStrategy::should_load() );

		update_option( 'tiparna_lpmwc_unlock_via_user_roles', 'no' );
		self::assertFalse( UserRoleStrategy::should_load() );

		update_option( 'tiparna_lpmwc_unlock_via_user_roles', 'yes' );
		self::assertTrue( UserRoleStrategy::should_load() );
	}

	public function test_only_a_user_with_a_full_access_role_is_unlocked(): void {
		$strategy = new UserRoleStrategy();

		self::assertTrue( $strategy->unlocks( 'cod', self::$users['shop_manager'], 0 ) );
		self::assertFalse( $strategy->unlocks( 'cod', self::$users['customer'], 0 ) );
		self::assertFalse( $strategy->unlocks( 'cod', 0, 0 ) );
	}

	public function test_an_empty_roles_list_unlocks_no_one(): void {
		update_option( 'tiparna_lpmwc_full_access_user_roles', array() );

		self::assertFalse( new UserRoleStrategy()->unlocks( 'cod', self::$users['shop_manager'], 0 ) );
	}

	public function test_at_checkout_the_lock_opens_for_a_full_access_user_only(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( 'cod' ) );

		wp_set_current_user( self::$users['shop_manager'] );
		self::assertArrayHasKey( 'cod', apply_filters( 'woocommerce_available_payment_gateways', WC()->payment_gateways()->payment_gateways() ) );

		wp_set_current_user( self::$users['customer'] );
		self::assertArrayNotHasKey( 'cod', apply_filters( 'woocommerce_available_payment_gateways', WC()->payment_gateways()->payment_gateways() ) );
	}

	// A plugin can add a role to the current user's object alone, while WordPress reads a user it is asked about by id from the database.
	public function test_a_role_added_to_the_current_user_at_run_time_unlocks_for_that_user_only(): void {
		wp_set_current_user( self::$users['customer'] );
		wp_get_current_user()->roles[] = 'shop_manager';
		$strategy                      = new UserRoleStrategy();

		self::assertTrue( $strategy->unlocks( 'cod', self::$users['customer'], 0 ) );

		wp_set_current_user( self::$users['shop_manager'] );
		self::assertFalse( $strategy->unlocks( 'cod', self::$users['customer'], 0 ) );
	}

	public function test_v1s_value_filter_on_the_roles_fires_as_deprecated_and_counts(): void {
		$seen    = array();
		$replace = static function ( mixed $value, string $field_id ) use ( &$seen ): array {
			$seen[] = array( $value, $field_id );
			return array( 'customer' );
		};
		add_filter( self::V1_HOOK, $replace, 10, 2 );

		try {
			$unlocked = new UserRoleStrategy()->unlocks( 'cod', self::$users['customer'], 0 );
		} finally {
			remove_filter( self::V1_HOOK, $replace );
		}

		self::assertTrue( $unlocked );
		self::assertSame( array( array( array( 'shop_manager' ), 'full-access-user-roles' ) ), $seen );
		self::assertSame( array( array( self::V1_HOOK, 'option_tiparna_lpmwc_full_access_user_roles' ) ), $this->deprecated );
	}
}
