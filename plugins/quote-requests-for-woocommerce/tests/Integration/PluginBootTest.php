<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Integrations\CompositeProducts;
use Tiparna\QuoteRequests\Integrations\ProductBundles;
use Tiparna\QuoteRequests\Integrations\SequentialOrderNumbersPro;
use Tiparna\QuoteRequests\Migrations;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\Recurrence;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\ScheduledHook;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class PluginBootTest extends TestCase {
	use RunsRequestsTrait;

	protected const string REVISION = Plugin::PREFIX . '_revision';

	public function test_the_plugin_boots_every_component_but_the_integrations_with_absent_plugins(): void {
		$plugin = tiparna_qrwc_plugin();

		self::assertSame( 'succeeded', $plugin->boundary->status );
		self::assertSame( array( SequentialOrderNumbersPro::class, ProductBundles::class, CompositeProducts::class ), $plugin->kernel?->skipped );
	}

	#[Group( 'changes-files' )]
	public function test_the_entry_loads_every_include_but_those_whose_names_start_with_an_underscore(): void {
		$includes = \dirname( TIPARNA_QRWC_FILE ) . '/includes/';

		self::assertContains( $includes . 'index.php', \get_included_files() );
		self::assertIsInt( \file_put_contents( $includes . '_skipped-include.php', "<?php\nconst TIPARNA_QRWC_SKIPPED_INCLUDE = true;\n" ) );
		try {
			$request = self::request( 'echo 0 < did_action( "quote_requests_for_woocommerce/boot/succeeded" ) ? ( defined( "TIPARNA_QRWC_SKIPPED_INCLUDE" ) ? "loaded" : "skipped" ) : "not booted";' );
		} finally {
			\unlink( $includes . '_skipped-include.php' );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( 'skipped', $request['last'], $request['output'] );
	}

	public function test_the_entry_loads_its_safeguards_before_the_bootstrap_package_and_its_floor_gate(): void {
		$root       = \dirname( TIPARNA_QRWC_FILE );
		$safeguards = \array_search( $root . '/Safeguards.php', \get_included_files(), true );
		$bootstrap  = \array_search( $root . '/vendor-prefixed/tiparna/framework-bootstrap/load.php', \get_included_files(), true );

		self::assertIsInt( $safeguards );
		self::assertIsInt( $bootstrap );
		self::assertLessThan( $bootstrap, $safeguards );
	}

	public function test_a_request_brings_the_stored_data_to_the_revision_of_the_code(): void {
		update_option( self::REVISION, 0 );
		try {
			$request = self::request( 'echo ' . MigrationRunner::class . '::get_revision( "' . self::REVISION . '" );' );
		} finally {
			wp_cache_flush(); // The request wrote the revision behind this process's cache.
			update_option( self::REVISION, \count( Migrations::get_steps() ) );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( (string) \count( Migrations::get_steps() ), $request['last'] );
	}

	// Without WooCommerce's Action Scheduler the job is WP-Cron's, which drops one whose schedule a later request does not register.
	public function test_a_later_request_keeps_a_recurring_jobs_wp_cron_schedule_while_the_plugin_is_blocked(): void {
		$hook = 'quote_requests_for_woocommerce/boot_test/recur';
		try {
			$scheduled = self::request( 'echo wp_json_encode( tiparna_qrwc_plugin()->scheduler->ensure_recurring( new ' . ScheduledHook::class . "( '$hook' ), " . Recurrence::class . '::from_interval( 3600 ) ) );', '--skip-plugins=woocommerce' );
			$later     = self::request( "echo wp_json_encode( array( tiparna_qrwc_plugin()->boundary->status, wp_get_schedules()[ wp_get_schedule( '$hook' ) ]['interval'] ?? null ) );", '--skip-plugins=woocommerce' );
		} finally {
			wp_cache_flush(); // The request stored the job behind this process's cache.
			wp_clear_scheduled_hook( $hook );
		}

		self::assertSame( 'true', $scheduled['last'], $scheduled['output'] );
		self::assertSame( '["blocked",3600]', $later['last'], $later['output'] );
	}

	public function test_the_plugin_declares_itself_compatible_with_woocommerces_order_tables(): void {
		$plugins = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( 'custom_order_tables' );

		self::assertContains( plugin_basename( TIPARNA_QRWC_FILE ), $plugins['compatible'] );
	}

	// WooCommerce fires before_woocommerce_init in releases older than FeaturesUtil, below the floor the boot checks after this file loads.
	public function test_the_compatibility_declaration_ends_cleanly_without_features_util(): void {
		$request = self::request( 'do_action( "before_woocommerce_init" ); echo "ended";', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( 'ended', $request['last'], $request['output'] );
	}
}
