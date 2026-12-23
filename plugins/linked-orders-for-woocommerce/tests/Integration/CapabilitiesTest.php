<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\Plugin;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Storage\Lock;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Storage\LockClaim;
use Tiparna\LinkedOrders\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class CapabilitiesTest extends TestCase {
	use RunsRequestsTrait;

	public function test_the_capabilities_keep_their_names(): void {
		self::assertSame( 'create_tiparna_linked_children', Capabilities::CREATE_LINKED_CHILDREN );
		self::assertSame( 'see_tiparna_order_links', Capabilities::SEE_ORDER_LINKS );
		self::assertSame( 'see_tiparna_linked_orders_metabox', Capabilities::SEE_METABOX );
		self::assertSame( 'see_tiparna_linked_orders_column', Capabilities::SEE_TABLE_COLUMN );
	}

	public function test_administrators_and_shop_managers_hold_every_capability_as_in_v1(): void {
		$all = array( Capabilities::CREATE_LINKED_CHILDREN, Capabilities::SEE_ORDER_LINKS, Capabilities::SEE_METABOX, Capabilities::SEE_TABLE_COLUMN );

		self::assertSame(
			array(
				'administrator' => $all,
				'shop_manager'  => $all,
			),
			Capabilities::GRANTS
		);
		foreach ( Capabilities::GRANTS as $role => $capabilities ) {
			foreach ( $capabilities as $capability ) {
				self::assertTrue( get_role( $role )?->has_cap( $capability ), "The $role role lacks $capability." );
			}
		}
		self::assertFalse( get_role( 'customer' )?->has_cap( Capabilities::SEE_ORDER_LINKS ) );
	}

	public static function v1_states(): array {
		return array(
			'denied'        => array( array( 'create_dws_linked_children' => false ), array( 'create_dws_linked_children' ), array( '"absent"', 'false', 'false' ) ),
			'removed'       => array( array(), array( 'create_dws_linked_children' ), array( '"absent"', '"absent"', '"absent"' ) ),
			'never-granted' => array( array(), array( 'see_dws_order_links' ), array( '"absent"', '"absent"', 'true' ) ),
		);
	}

	// v1 recorded the capabilities it granted, so one a role lacks was taken from it. Two requests can meet the update at once: one holds the migration's lock while the other goes on to the grants.
	#[DataProvider( 'v1_states' )]
	public function test_the_update_grants_a_role_only_what_v1_never_did( array $held_in_v1, array $recorded, array $expected ): void {
		$lock = new Lock( new PluginIdentity( TIPARNA_LOWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'revision_lock', 600 );
		$held = 'echo wp_json_encode( get_role( "shop_manager" )->capabilities["create_tiparna_linked_children"] ?? "absent" );';
		wp_cache_flush(); // The uninstall tests change the roles in processes of their own, and this test stores back the copy it reads.
		wp_roles()->for_site();
		$options = array( wp_roles()->role_key, 'tiparna_lowc_revision', 'tiparna_lowc_capabilities' );
		$stored  = \array_combine( $options, \array_map( get_option( ... ), $options ) );
		get_role( 'shop_manager' )?->remove_cap( 'create_tiparna_linked_children' );
		foreach ( $held_in_v1 as $capability => $granted ) {
			get_role( 'shop_manager' )?->add_cap( $capability, $granted );
		}

		update_option( 'linked_orders_for_woocommerce_version', array( 'DeepWebSolutions\\WC_Plugins\\LinkedOrders\\Permissions' => wp_json_encode( $recorded ) ) );
		delete_option( 'tiparna_lowc_revision' );
		delete_option( 'tiparna_lowc_capabilities' );

		try {
			self::assertSame( LockClaim::Acquired, $lock->acquire( 'another request' ) );
			$beside = self::request( $held );
			$lock->release( 'another request' );
			$after = self::request( $held );
			$later = self::request( $held );
		} finally {
			$lock->release( 'another request' );
			delete_option( 'linked_orders_for_woocommerce_version' );
			wp_cache_flush();
			\array_walk( $stored, static fn ( mixed $value, string $option ) => update_option( $option, $value ) );
			tiparna_lowc_plugin()->scheduler->unschedule_hook( 'linked_orders_for_woocommerce/migration/run' );
			wp_roles()->for_site();
		}

		self::assertSame( $expected, array( $beside['last'], $after['last'], $later['last'] ), $beside['output'] . $after['output'] . $later['output'] );
	}
}
