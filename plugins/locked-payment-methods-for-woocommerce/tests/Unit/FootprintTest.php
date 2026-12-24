<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Capabilities;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;

#[CoversNothing]
final class FootprintTest extends TestCase {
	// Prefix families a port keeps from its v1 names, which uninstall must still remove.
	protected const array LEGACY_FAMILIES = array( 'dws-wc-lpm_', 'dws_wc_lpm_', 'locked_payment_methods_for_woocommerce_', '_locked_payment_methods_for_woocommerce_', ...Capabilities::GRANTS['administrator'], ...Capabilities::V1_NAMES );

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

	// A single site, where the uninstall rows run, keeps this row among its options and removes it by their prefix.
	public function test_it_lists_the_network_option_the_framework_stores(): void {
		self::assertContains( Plugin::PREFIX . '_network_notices', Plugin::FOOTPRINT['network_options'] );
	}

	public function test_it_covers_every_option_key(): void {
		$keys = \array_filter( new \ReflectionClass( Options::class )->getConstants(), \is_string( ... ) );

		self::assertNotSame( array(), $keys );
		foreach ( $keys as $key ) {
			$covered = \in_array( $key, Plugin::FOOTPRINT['options'] ?? array(), true ) || \array_any( Plugin::FOOTPRINT['option_prefixes'], static fn ( string $prefix ): bool => \str_starts_with( $key, $prefix ) );
			self::assertTrue( $covered, "The option $key is outside the footprint." );
		}
	}

	public function test_it_covers_every_capability_and_the_names_v1_granted_them_under(): void {
		$names = \array_values( \array_filter( new \ReflectionClass( Capabilities::class )->getConstants(), \is_string( ... ) ) );

		self::assertSame( array(), \array_diff( \str_replace( 'dws', 'tiparna', Capabilities::V1_NAMES ), $names ) );
		self::assertSame( array(), \array_diff( array( ...$names, ...Capabilities::V1_NAMES ), Plugin::FOOTPRINT['capabilities'] ) );
	}
}
