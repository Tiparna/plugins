<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;

#[CoversNothing]
final class FootprintTest extends TestCase {
	// The prefix families v1 used, which uninstall must still remove, and the names WooCommerce gives the settings of the plugin's emails and account pages.
	protected const array LEGACY_FAMILIES = array(
		'dws-qrwc_',
		'_dws-qrwc_',
		'quote_requests_for_woocommerce_',
		'_quote_requests_for_woocommerce_',
		'woocommerce_tiparna_qrwc_',
		'woocommerce_myaccount_quotes_endpoint',
		'woocommerce_myaccount_view-quote_endpoint',
		'woocommerce_dws_new_quote_request_settings',
		'woocommerce_dws_cancelled_quote_request_settings',
		'woocommerce_dws_rejected_quote_settings',
		'woocommerce_dws_customer_processing_quote_request_settings',
		'woocommerce_dws_customer_waiting_quote_request_settings',
	);

	public function test_the_prefix_has_one_segment_after_tiparna_so_no_prefix_in_its_family_starts_with_another(): void {
		self::assertMatchesRegularExpression( '/^tiparna_[a-z0-9]+$/', Plugin::PREFIX );
	}

	// Quality rehearses the fill-in at the longest prefix it accepts, which this row holds to the framework's own bound.
	public function test_the_prefix_makes_an_identity_the_framework_accepts(): void {
		self::assertSame( Plugin::PREFIX, new PluginIdentity( __FILE__, Plugin::SLUG, Plugin::PREFIX )->prefix );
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

	public function test_it_covers_every_setting(): void {
		foreach ( \array_keys( Options::get_defaults() ) as $key ) {
			$covered = \in_array( $key, Plugin::FOOTPRINT['options'] ?? array(), true ) || \array_any( Plugin::FOOTPRINT['option_prefixes'], static fn ( string $prefix ): bool => \str_starts_with( $key, $prefix ) );
			self::assertTrue( $covered, "The option $key is outside the footprint." );
		}
	}
}
