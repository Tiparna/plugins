<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Plugin;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;

#[CoversNothing]
final class FootprintTest extends TestCase {
	// Prefix families a port keeps from its v1 names, which uninstall must still remove.
	protected const array LEGACY_FAMILIES = array( 'dws-lowc_', '_dws_lo_', 'linked_orders_for_woocommerce_', '_linked_orders_for_woocommerce_', ...Capabilities::GRANTS['administrator'], ...Capabilities::V1_NAMES );

	public function test_the_prefix_has_one_segment_after_tiparna_so_no_prefix_in_its_family_starts_with_another(): void {
		self::assertMatchesRegularExpression( '/^tiparna_[a-z0-9]+$/', Plugin::PREFIX );
	}

	public function test_every_kind_is_one_the_uninstall_engine_removes(): void {
		$doc = (string) new \ReflectionClass( Uninstaller::class )->getDocComment();
		self::assertSame( 1, \preg_match( '/@phpstan-type Footprint (.+)$/m', $doc, $type ) );
		\preg_match_all( '/(\w+)\?:/', $type[1], $kinds );

		self::assertSame( array(), \array_diff( \array_keys( Plugin::FOOTPRINT ), $kinds[1] ) );
	}

	public function test_every_entry_is_in_the_plugin_prefix_family(): void {
		$family = array(
			Plugin::PREFIX . '_',
			\str_replace( '-', '_', Plugin::SLUG ) . '/', // Hook names root in the slug.
			'_' . Plugin::PREFIX . '_', // WordPress hides meta keys that start with an underscore.
			'_transient_' . Plugin::PREFIX . '_',
			'_transient_timeout_' . Plugin::PREFIX . '_',
			...self::LEGACY_FAMILIES,
		);

		foreach ( Plugin::FOOTPRINT as $kind => $entries ) {
			$entries = \in_array( $kind, array( 'meta', 'meta_prefixes' ), true ) ? \array_merge( ...\array_values( $entries ) ) : $entries;
			foreach ( $entries as $entry ) {
				$covered = 'as_groups' === $kind ? Plugin::PREFIX === $entry : \array_any( $family, static fn ( string $start ): bool => \str_starts_with( $entry, $start ) );
				self::assertTrue( $covered, "The $kind entry $entry is outside the plugin's prefix family." );
			}
		}
	}

	public function test_it_covers_what_the_framework_roots_store(): void {
		$prefix = Plugin::PREFIX . '_';

		self::assertContains( $prefix, Plugin::FOOTPRINT['option_prefixes'] );
		self::assertContains( '_transient_' . $prefix, Plugin::FOOTPRINT['option_prefixes'] );
		self::assertContains( '_transient_timeout_' . $prefix, Plugin::FOOTPRINT['option_prefixes'] );
		self::assertContains( $prefix, Plugin::FOOTPRINT['user_meta_site_prefixes'] );
		self::assertContains( $prefix, Plugin::FOOTPRINT['user_meta_global_prefixes'] );
		self::assertContains( $prefix . 'network_notices', Plugin::FOOTPRINT['network_options'] );
		self::assertContains( 'linked_orders_for_woocommerce/migration/run', Plugin::FOOTPRINT['cron_hooks'] );
		self::assertContains( Plugin::PREFIX, Plugin::FOOTPRINT['as_groups'] );
	}

	public function test_it_covers_every_option_key(): void {
		$keys = \array_filter( new \ReflectionClass( Options::class )->getConstants(), \is_string( ... ) );

		self::assertNotSame( array(), $keys );
		foreach ( $keys as $key ) {
			$covered = \in_array( $key, Plugin::FOOTPRINT['options'] ?? array(), true ) || \array_any( Plugin::FOOTPRINT['option_prefixes'], static fn ( string $prefix ): bool => \str_starts_with( $key, $prefix ) );
			self::assertTrue( $covered, "The option $key is outside the footprint." );
		}
	}

	public function test_it_covers_what_v1_stored(): void {
		$footprint = Plugin::FOOTPRINT;

		self::assertContains( 'dws-lowc_', $footprint['option_prefixes'] );
		self::assertSame( array( '_tiparna_lowc_', '_dws_lo_' ), $footprint['meta_prefixes']['order'] );
		self::assertSame( array( 'linked_orders_for_woocommerce_version', 'linked_orders_for_woocommerce_original_version', '_linked_orders_for_woocommerce_admin_notices' ), $footprint['options'] );
		self::assertSame( array( '_linked_orders_for_woocommerce_admin_notices' ), $footprint['user_meta_global'] );
	}

	public function test_it_covers_every_capability_the_plugin_grants(): void {
		foreach ( Capabilities::GRANTS as $capabilities ) {
			self::assertSame( array(), \array_diff( $capabilities, Plugin::FOOTPRINT['capabilities'] ) );
		}
	}

	public function test_it_covers_every_capability_under_the_name_v1_granted_it(): void {
		$names = \array_values( \array_filter( new \ReflectionClass( Capabilities::class )->getConstants(), \is_string( ... ) ) );

		self::assertEqualsCanonicalizing( $names, \str_replace( 'dws', 'tiparna', Capabilities::V1_NAMES ) );
		self::assertSame( array(), \array_diff( Capabilities::V1_NAMES, Plugin::FOOTPRINT['capabilities'] ) );
	}
}
