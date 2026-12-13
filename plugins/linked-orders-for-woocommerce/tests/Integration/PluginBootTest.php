<?php declare( strict_types=1 );

namespace DeepWebSolutions\LinkedOrders\Tests\Integration;

use DeepWebSolutions\LinkedOrders\Integration\SequentialOrderNumbersPro;
use DeepWebSolutions\LinkedOrders\Migrations;
use DeepWebSolutions\LinkedOrders\Plugin;
use DeepWebSolutions\LinkedOrders\Scoped\DeepWebSolutions\Framework\Core\Migration\MigrationRunner;
use DeepWebSolutions\LinkedOrders\Tests\Support\RunsRequestsTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class PluginBootTest extends TestCase {
	use RunsRequestsTrait;

	public static function debug_definitions(): array {
		return array(
			'true' => array( 'true', 100 ),
			'yes'  => array( "'yes'", 100 ),
			'one'  => array( '1', 100 ),
			'no'   => array( "'no'", null ),
		);
	}

	// v1 read the debug constant as a boolean, so a site that defines it as 'yes' or 1 still logs debug records.
	#[DataProvider( 'debug_definitions' )]
	public function test_the_debug_constant_reads_as_a_boolean_as_v1_read_it( string $definition, ?int $threshold ): void {
		$request = self::request( '$plugin = dws_lowc_plugin(); $logger = new ReflectionProperty( $plugin, "logger" )->getValue( $plugin ); echo wp_json_encode( new ReflectionProperty( $logger, "threshold" )->getValue( $logger ) );', "--exec=define( 'DWS_LOWC_DEBUG', {$definition} );" );

		self::assertSame( wp_json_encode( $threshold ), $request['last'] );
	}

	public function test_the_plugin_boots_every_component_but_the_integration_with_an_absent_plugin(): void {
		$plugin = dws_lowc_plugin();

		self::assertSame( 'succeeded', $plugin->boundary->status );
		self::assertSame( array( SequentialOrderNumbersPro::class ), $plugin->kernel->skipped );
	}

	public function test_the_entry_loads_every_include_but_those_whose_names_start_with_an_underscore(): void {
		$includes = \dirname( DWS_LOWC_FILE ) . '/includes/';

		self::assertContains( $includes . 'index.php', \get_included_files() );
		self::assertIsInt( \file_put_contents( $includes . '_lowc-skipped.php', "<?php\nconst DWS_LOWC_SKIPPED_INCLUDE = true;\n" ) );
		try {
			$request = self::request( 'echo 0 < did_action( "linked_orders_for_woocommerce/boot/succeeded" ) ? ( defined( "DWS_LOWC_SKIPPED_INCLUDE" ) ? "loaded" : "skipped" ) : "not booted";' );
		} finally {
			\unlink( $includes . '_lowc-skipped.php' );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( 'skipped', $request['last'], $request['output'] );
	}

	public function test_a_boot_listener_that_throws_is_not_reported_as_an_incomplete_build(): void {
		$include = \dirname( DWS_LOWC_FILE ) . '/includes/zz-boot-listener.php';
		\file_put_contents( $include, "<?php\nadd_action( 'linked_orders_for_woocommerce/boot/succeeded', static function (): void { throw new RuntimeException( 'A boot listener failed.' ); } );\n" );
		try {
			$request = self::request_provoking( 'A boot listener failed.', 'echo 1;' );
		} finally {
			\unlink( $include );
		}

		self::assertStringContainsString( 'A boot listener failed.', $request['output'] );
		self::assertStringNotContainsString( 'did not finish loading', $request['output'] );
	}

	public function test_the_entry_loads_its_safeguards_before_the_bootstrap_package_and_its_floor_gate(): void {
		$root       = \dirname( DWS_LOWC_FILE );
		$safeguards = \array_search( $root . '/Safeguards.php', \get_included_files(), true );
		$bootstrap  = \array_search( $root . '/vendor-prefixed/ahegyes/wp-framework-bootstrap/load.php', \get_included_files(), true );

		self::assertIsInt( $safeguards );
		self::assertIsInt( $bootstrap );
		self::assertLessThan( $bootstrap, $safeguards );
	}

	// The update's second step runs its batches only from the runner's scheduled hook, so from the revision before it a request of its own fires the hook as the scheduler would, and this process then reads the revision afresh.
	public function test_the_stored_data_reaches_the_revision_of_the_code_once_the_runners_hook_runs(): void {
		self::assertInstanceOf( MigrationRunner::class, dws_lowc_plugin()->migrations );
		update_option( Plugin::PREFIX . '_revision', 1 );

		$request = self::request( 'do_action( "linked_orders_for_woocommerce/migration/run" );' );
		wp_cache_flush();

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( \count( Migrations::get_steps() ), MigrationRunner::get_revision( Plugin::PREFIX . '_revision' ) );
	}

	public function test_the_plugin_declares_itself_compatible_with_woocommerces_order_tables(): void {
		$plugins = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( 'custom_order_tables' );

		self::assertContains( plugin_basename( DWS_LOWC_FILE ), $plugins['compatible'] );
	}

	// WooCommerce fires before_woocommerce_init in releases older than FeaturesUtil, below the floor the boot checks after this file loads.
	public function test_the_compatibility_declaration_ends_cleanly_without_features_util(): void {
		$request = self::request( 'do_action( "before_woocommerce_init" ); echo "ended";', '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( 'ended', $request['last'], $request['output'] );
	}
}
