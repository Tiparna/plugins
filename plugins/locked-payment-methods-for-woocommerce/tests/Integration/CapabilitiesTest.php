<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Capabilities;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Storage\Lock;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Storage\LockClaim;
use Tiparna\LockedPaymentMethods\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class CapabilitiesTest extends TestCase {
	use RunsRequestsTrait;

	protected const array EVERY = array(
		'unlock_tiparna_lpm_via_user_profiles',
		'unlock_tiparna_lpm_via_orders',
		'unlock_tiparna_lpm_via_groups',
		'unlock_tiparna_lpm_via_wc_memberships',
	);

	public function test_the_capabilities_keep_their_names(): void {
		self::assertSame( self::EVERY, array( Capabilities::UNLOCK_VIA_USER_PROFILES, Capabilities::UNLOCK_VIA_ORDERS, Capabilities::UNLOCK_VIA_GROUPS, Capabilities::UNLOCK_VIA_WC_MEMBERSHIPS ) );
	}

	public function test_each_role_receives_the_capabilities_v1_granted_it(): void {
		self::assertSame(
			array(
				'administrator' => self::EVERY,
				'shop_manager'  => array( Capabilities::UNLOCK_VIA_USER_PROFILES, Capabilities::UNLOCK_VIA_ORDERS ),
			),
			Capabilities::GRANTS
		);
		foreach ( Capabilities::GRANTS as $role => $capabilities ) {
			foreach ( $capabilities as $capability ) {
				self::assertTrue( get_role( $role )?->has_cap( $capability ), "The $role role lacks $capability." );
			}
		}
		self::assertFalse( get_role( 'shop_manager' )?->has_cap( Capabilities::UNLOCK_VIA_GROUPS ) );
		self::assertFalse( get_role( 'customer' )?->has_cap( Capabilities::UNLOCK_VIA_USER_PROFILES ) );
	}

	public static function v1_states(): array {
		return array(
			'denied'        => array( array( 'unlock_dws_lpm_via_user_profiles' => false ), array( 'unlock_dws_lpm_via_user_profiles' ), array( '"absent"', 'false', 'false' ) ),
			'removed'       => array( array(), array( 'unlock_dws_lpm_via_user_profiles' ), array( '"absent"', '"absent"', '"absent"' ) ),
			'never-granted' => array( array(), array( 'unlock_dws_lpm_via_orders' ), array( '"absent"', '"absent"', 'true' ) ),
		);
	}

	// v1 recorded the capabilities it granted, so one a role lacks was taken from it. Two requests can meet the update at once: one holds the migration's lock while the other goes on to the grants.
	#[DataProvider( 'v1_states' )]
	public function test_the_update_grants_a_role_only_what_v1_never_did( array $held_in_v1, array $recorded, array $expected ): void {
		$lock = new Lock( new PluginIdentity( TIPARNA_LPMWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'revision_lock', 600 );
		$held = 'echo wp_json_encode( get_role( "shop_manager" )->capabilities["unlock_tiparna_lpm_via_user_profiles"] ?? "absent" );';
		wp_cache_flush(); // The uninstall tests change the roles in processes of their own, and this test stores back the copy it reads.
		wp_roles()->for_site();
		$options = array( wp_roles()->role_key, 'tiparna_lpmwc_revision', 'tiparna_lpmwc_capabilities' );
		$stored  = \array_combine( $options, \array_map( get_option( ... ), $options ) );
		get_role( 'shop_manager' )?->remove_cap( 'unlock_tiparna_lpm_via_user_profiles' );
		foreach ( $held_in_v1 as $capability => $granted ) {
			get_role( 'shop_manager' )?->add_cap( $capability, $granted );
		}

		update_option( 'locked_payment_methods_for_woocommerce_version', array( 'DeepWebSolutions\\WC_Plugins\\LockedPaymentMethods\\Permissions' => wp_json_encode( $recorded ) ) );
		delete_option( 'tiparna_lpmwc_revision' );
		delete_option( 'tiparna_lpmwc_capabilities' );

		try {
			self::assertSame( LockClaim::Acquired, $lock->acquire( 'another request' ) );
			$beside = self::request( $held );
			$lock->release( 'another request' );
			$after = self::request( $held );
			$later = self::request( $held );
		} finally {
			$lock->release( 'another request' );
			delete_option( 'locked_payment_methods_for_woocommerce_version' );
			wp_cache_flush();
			\array_walk( $stored, static fn ( mixed $value, string $option ) => update_option( $option, $value ) );
			tiparna_lpmwc_plugin()->scheduler->unschedule_hook( 'locked_payment_methods_for_woocommerce/migration/run' );
			wp_roles()->for_site();
		}

		self::assertSame( $expected, array( $beside['last'], $after['last'], $later['last'] ), $beside['output'] . $after['output'] . $later['output'] );
	}
}
