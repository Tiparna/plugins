<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class ReadmeTest extends TestCase {
	public function test_the_readme_repeats_the_entry_files_version_and_floors(): void {
		$readme = self::read_fields( 'readme.txt' );
		$entry  = self::read_fields( 'locked-payment-methods-for-woocommerce.php' );

		// A prerelease leaves the Stable tag at the last stable release, which wordpress.org keeps offering.
		if ( \str_contains( $entry['Version'], '-' ) ) {
			self::assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $readme['Stable tag'] );
			self::assertTrue( \version_compare( $readme['Stable tag'], $entry['Version'], '<' ) );
		} else {
			self::assertSame( $entry['Version'], $readme['Stable tag'] );
		}
		self::assertSame( $entry['Requires at least'], $readme['Requires at least'] );
		self::assertSame( $entry['Requires PHP'], $readme['Requires PHP'] );
	}

	// The floor rises with WooCommerce's releases, and the readme names it in prose a field read cannot reach.
	public function test_the_readme_names_the_woocommerce_floor_where_it_installs_and_upgrades(): void {
		$readme = (string) \file_get_contents( \dirname( __DIR__, 2 ) . '/readme.txt' );
		$floor  = self::read_fields( 'locked-payment-methods-for-woocommerce.php' )['WC requires at least'];

		self::assertSame( 2, \preg_match_all( '/WooCommerce ' . \preg_quote( $floor, '/' ) . '\b/', (string) \strstr( (string) \strstr( $readme, '== Installation ==' ), '== Upgrade Notice ==', true ) ) );
		self::assertMatchesRegularExpression( '/== Upgrade Notice ==\s+= 2\.0\.0 =\s+[^\n]*\bbelow ' . \preg_quote( $floor, '/' ) . '\b/', $readme );
	}

	// Plugin Check refuses a Tested up to in the entry, in any case, as WordPress reads headers, so the readme holds the only one.
	public function test_the_entry_leaves_tested_up_to_to_the_readme(): void {
		self::assertDoesNotMatchRegularExpression( '/^(?:[ \t]*<\?(?:php)?)?[ \t\/*#@]*Tested up to:/mi', (string) \file_get_contents( \dirname( __DIR__, 2 ) . '/locked-payment-methods-for-woocommerce.php' ) );
		self::assertArrayHasKey( 'Tested up to', self::read_fields( 'readme.txt' ) );
	}

	public function test_the_readme_holds_the_changelog_markers_the_sync_fills(): void {
		$readme = (string) \file_get_contents( \dirname( __DIR__, 2 ) . '/readme.txt' );

		self::assertMatchesRegularExpression( '/== Changelog ==\s+<!-- Start changelog -->.+<!-- End changelog -->/s', $readme );
	}

	// wordpress.org trims an upgrade notice past 300 bytes, which Plugin Check counts after stripping its tags and escaping its HTML characters, and the release's Plugin Check skips its readme checks.
	public function test_each_upgrade_notice_fits_the_300_bytes_wordpress_org_shows(): void {
		$readme = (string) \file_get_contents( \dirname( __DIR__, 2 ) . '/readme.txt' );

		self::assertSame( 1, \preg_match( '/== Upgrade Notice ==\n(.*?)\n== /s', $readme, $section ) );
		foreach ( \preg_split( '/^= [^\n]+ =$/m', $section[1], -1, \PREG_SPLIT_NO_EMPTY ) ?: array() as $notice ) {
			self::assertLessThanOrEqual( 300, \strlen( \htmlspecialchars( \strip_tags( \trim( $notice ) ), \ENT_QUOTES ) ), \trim( $notice ) );
		}
	}

	protected static function read_fields( string $file ): array {
		\preg_match_all( '/^[\s*]*([A-Za-z ]+):\s*(\S.*?)\s*$/m', (string) \file_get_contents( \dirname( __DIR__, 2 ) . "/$file" ), $matches );
		return \array_combine( $matches[1], $matches[2] );
	}
}
