<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Plugin;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Storage\Lock;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Storage\LockClaim;
use Tiparna\InternalComments\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class CapabilitiesTest extends TestCase {
	use RunsRequestsTrait;

	protected const array EVERY = array(
		'insert_tiparna_internal_comments',
		'edit_tiparna_internal_comments',
		'edit_others_tiparna_internal_comments',
		'trash_tiparna_internal_comments',
		'trash_others_tiparna_internal_comments',
		'see_tiparna_internal_comments',
		'see_tiparna_internal_comments_table',
		'see_tiparna_internal_comments_metabox',
		'see_tiparna_internal_comments_column',
		'manage_tiparna_internal_comments_options',
		'insert_private_tiparna_internal_comments',
		'see_private_tiparna_internal_comments',
	);

	protected const array CONTRIBUTING = array(
		'insert_tiparna_internal_comments',
		'see_tiparna_internal_comments',
		'see_tiparna_internal_comments_metabox',
		'see_tiparna_internal_comments_column',
		'insert_private_tiparna_internal_comments',
	);

	public function test_the_capabilities_keep_their_names(): void {
		self::assertSame(
			self::EVERY,
			array(
				Capabilities::INSERT,
				Capabilities::EDIT,
				Capabilities::EDIT_OTHERS,
				Capabilities::TRASH,
				Capabilities::TRASH_OTHERS,
				Capabilities::SEE,
				Capabilities::SEE_TABLE,
				Capabilities::SEE_METABOX,
				Capabilities::SEE_COLUMN,
				Capabilities::MANAGE_OPTIONS,
				Capabilities::INSERT_PRIVATE,
				Capabilities::SEE_PRIVATE,
			)
		);
	}

	public function test_each_role_receives_the_capabilities_v1_granted_it(): void {
		self::assertSame(
			array(
				'administrator' => self::EVERY,
				'editor'        => self::CONTRIBUTING,
				'author'        => self::CONTRIBUTING,
				'contributor'   => self::CONTRIBUTING,
				'shop_manager'  => self::CONTRIBUTING,
			),
			Capabilities::GRANTS
		);
		foreach ( Capabilities::GRANTS as $role => $capabilities ) {
			if ( \is_null( get_role( $role ) ) ) {
				continue; // The shop manager role exists only beside WooCommerce.
			}
			foreach ( $capabilities as $capability ) {
				self::assertTrue( get_role( $role )->has_cap( $capability ), "The $role role lacks $capability." );
			}
		}
		self::assertFalse( get_role( 'subscriber' )?->has_cap( Capabilities::SEE ) );
		self::assertFalse( get_role( 'editor' )?->has_cap( Capabilities::SEE_PRIVATE ) );
	}

	public static function v1_states(): array {
		return array(
			'denied'        => array( array( 'insert_dws_internal_comments' => false ), array( 'insert_dws_internal_comments' ), array( '"absent"', 'false', 'false' ) ),
			'removed'       => array( array(), array( 'insert_dws_internal_comments' ), array( '"absent"', '"absent"', '"absent"' ) ),
			'never-granted' => array( array(), array( 'see_dws_internal_comments' ), array( '"absent"', '"absent"', 'true' ) ),
		);
	}

	// v1 recorded the capabilities it granted, so one a role lacks was taken from it. Two requests can meet the update at once: one holds the migration's lock while the other goes on to the grants.
	#[DataProvider( 'v1_states' )]
	public function test_the_update_grants_a_role_only_what_v1_never_did( array $held_in_v1, array $recorded, array $expected ): void {
		$lock = new Lock( new PluginIdentity( TIPARNA_IC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'revision_lock', 600 );
		$held = 'echo wp_json_encode( get_role( "editor" )->capabilities["insert_tiparna_internal_comments"] ?? "absent" );';
		wp_cache_flush(); // The uninstall tests change the roles in processes of their own, and this test stores back the copy it reads.
		wp_roles()->for_site();
		$options = array( wp_roles()->role_key, 'tiparna_ic_revision', 'tiparna_ic_capabilities' );
		$stored  = \array_combine( $options, \array_map( get_option( ... ), $options ) );
		get_role( 'editor' )?->remove_cap( 'insert_tiparna_internal_comments' );
		foreach ( $held_in_v1 as $capability => $granted ) {
			get_role( 'editor' )?->add_cap( $capability, $granted );
		}

		update_option( 'internal_comments_version', array( 'DeepWebSolutions\\Plugins\\InternalComments\\Permissions' => wp_json_encode( $recorded ) ) );
		delete_option( 'tiparna_ic_revision' );
		delete_option( 'tiparna_ic_capabilities' );

		try {
			self::assertSame( LockClaim::Acquired, $lock->acquire( 'another request' ) );
			$beside = self::request( $held );
			$lock->release( 'another request' );
			$after = self::request( $held );
			$later = self::request( $held );
		} finally {
			$lock->release( 'another request' );
			delete_option( 'internal_comments_version' );
			wp_cache_flush();
			\array_walk( $stored, static fn ( mixed $value, string $option ) => update_option( $option, $value ) );
			tiparna_ic_plugin()->scheduler->unschedule_hook( 'internal_comments/migration/run' );
			wp_roles()->for_site();
		}

		self::assertSame( $expected, array( $beside['last'], $after['last'], $later['last'] ), $beside['output'] . $after['output'] . $later['output'] );
	}
}
