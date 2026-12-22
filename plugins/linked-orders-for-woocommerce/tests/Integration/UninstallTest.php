<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Plugin;
use Tiparna\LinkedOrders\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class UninstallTest extends TestCase {
	use RunsRequestsTrait;

	protected const int USER = 1;

	#[AfterClass]
	public static function forget_the_rows_the_uninstall_deleted(): void {
		wp_cache_flush(); // The uninstall ran in a child process, so this process still caches the rows it deleted, such as a setting the section saved.
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_checks_the_floors_of_its_own_main_file(): void {
		\define( 'WP_UNINSTALL_PLUGIN', 'another-plugin/another-plugin.php' ); // A bulk uninstall keeps the first plugin's value for every later one.
		$source = (string) \file_get_contents( TIPARNA_LOWC_FILE );
		\file_put_contents( TIPARNA_LOWC_FILE, (string) \preg_replace( '/^(\s*\*\s*Requires PHP:\s*).*$/m', '${1}99.0', $source ) );
		$log = (string) \tempnam( \sys_get_temp_dir(), Plugin::PREFIX . '-uninstall-' );
		\ini_set( 'error_log', $log );

		try {
			include \dirname( TIPARNA_LOWC_FILE ) . '/uninstall.php';
			self::assertStringContainsString( 'below its PHP or WordPress floor', (string) \file_get_contents( $log ) );
		} finally {
			\file_put_contents( TIPARNA_LOWC_FILE, $source );
			\unlink( $log );
		}
	}

	// WordPress uninstalls an inactive plugin, so the request loads uninstall.php alone, never the entry file or functions.php.
	public function test_an_uninstall_in_a_request_that_skips_the_plugin_removes_its_data(): void {
		update_option( Options::DELETE_DATA, 'yes' );
		$php = 'uninstall_plugin( "linked-orders-for-woocommerce/linked-orders-for-woocommerce.php" ); echo wp_json_encode( array( defined( "TIPARNA_LOWC_FILE" ), get_option( "' . Options::DELETE_DATA . '" ) ) );';

		try {
			$request = self::request( $php, '--skip-plugins=' . Plugin::SLUG );

			self::assertSame( 0, $request['status'], $request['output'] );
			self::assertSame( '[false,false]', $request['last'], $request['output'] );
		} finally {
			self::restore_a_new_sites_data();
		}

		self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
		self::assertTrue( get_role( 'shop_manager' )?->has_cap( Capabilities::CREATE_LINKED_CHILDREN ) );
	}

	#[RunInSeparateProcess]
	public function test_a_web_uninstall_whose_engine_fails_ends_with_its_message_and_keeps_the_consent(): void {
		global $wpdb;

		\define( 'WP_UNINSTALL_PLUGIN', plugin_basename( TIPARNA_LOWC_FILE ) );
		update_option( Options::DELETE_DATA, 'yes' );
		$failing = "DELETE FROM `$wpdb->options` WHERE `option_name` = '" . Plugin::PREFIX . "_revision'";
		add_filter( 'query', static fn ( string $query ): string => \str_contains( $query, $failing ) ? 'SELECT * FROM tiparna_lowc_missing_table' : $query );
		add_filter( 'wp_die_handler', static fn (): \Closure => static fn ( string $message, string $title, array $args ): never => throw new \LogicException( $args['response'] . ' ' . $message ) );
		$wpdb->suppress_errors();

		try {
			include \dirname( TIPARNA_LOWC_FILE ) . '/uninstall.php';
			self::fail( 'The uninstall finished.' );
		} catch ( \LogicException $died ) {
			self::assertStringStartsWith( '500 Uninstall could not remove everything: option ' . Plugin::PREFIX . '_revision', $died->getMessage() );
			self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		} finally {
			remove_all_filters( 'query' );
			delete_option( Options::DELETE_DATA );
			delete_option( Plugin::PREFIX . '_revision' );
			self::restore_a_new_sites_data();
		}
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_after_consent_removes_the_links_on_both_storages_v1s_rows_and_the_capabilities(): void {
		global $wpdb;
		update_option( Options::DELETE_DATA, 'yes' );
		update_option( 'dws-lowc_general_max-depth', '3' );
		get_role( 'editor' )?->add_cap( Capabilities::V1_NAMES[0] );
		update_option( 'linked_orders_for_woocommerce_version', array( 'seeded' ) );
		update_option( 'linked_orders_for_woocommerce_original_version', array( 'seeded' ) );
		update_option( '_linked_orders_for_woocommerce_admin_notices', array( 'seeded' ) );
		update_user_meta( self::USER, '_linked_orders_for_woocommerce_admin_notices', array( 'seeded' ) );
		$linked = array();
		foreach ( array( 'yes', 'no' ) as $hpos ) {
			$storage = static fn (): string => $hpos;
			add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $storage );
			add_filter( 'pre_option_woocommerce_custom_orders_table_data_sync_enabled', '__return_empty_string' );
			$order = wc_create_order();
			$order->update_meta_data( '_tiparna_lowc_depth', 1 );
			$order->update_meta_data( '_tiparna_lowc_parent', 7 );
			$order->update_meta_data( '_dws_lo_depth', 1 ); // A site can be uninstalled before its data moves off v1's names.
			$order->save();
			$linked[ $order->get_id() ] = $hpos;
			remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $storage );
			remove_filter( 'pre_option_woocommerce_custom_orders_table_data_sync_enabled', '__return_empty_string' );
		}

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_LOWC_FILE ) ) );
			wp_cache_flush();
			wp_roles()->for_site();

			$ids = \implode( ',', \array_map( 'intval', \array_keys( $linked ) ) );
			self::assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id IN ($ids) AND ( meta_key LIKE '\\_tiparna\\_%' OR meta_key LIKE '\\_dws\\_%' )" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Reads both storages' rows directly; the ids are cast to integers.
			self::assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE order_id IN ($ids) AND ( meta_key LIKE '\\_tiparna\\_%' OR meta_key LIKE '\\_dws\\_%' )" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Reads both storages' rows directly; the ids are cast to integers.
			foreach ( array( Options::DELETE_DATA, 'dws-lowc_general_max-depth', 'linked_orders_for_woocommerce_version', 'linked_orders_for_woocommerce_original_version', '_linked_orders_for_woocommerce_admin_notices' ) as $option ) {
				self::assertFalse( get_option( $option ), "The option $option is still stored." );
			}
			self::assertSame( '', get_user_meta( self::USER, '_linked_orders_for_woocommerce_admin_notices', true ) );
			self::assertArrayNotHasKey( Capabilities::V1_NAMES[0], get_role( 'editor' )?->capabilities );
			foreach ( Capabilities::GRANTS as $role => $capabilities ) {
				foreach ( $capabilities as $capability ) {
					self::assertFalse( get_role( $role )?->has_cap( $capability ), "The $role role still holds $capability." );
				}
			}
		} finally {
			self::restore_a_new_sites_data();
			foreach ( $linked as $id => $hpos ) {
				$storage = static fn (): string => $hpos;
				add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $storage );
				$order   = wc_get_order( $id );
				if ( $order instanceof \WC_Order ) {
					$order->delete( true );
				}
				remove_filter( 'pre_option_woocommerce_custom_orders_table_enabled', $storage );
			}
		}
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_on_a_site_that_never_ran_the_update_keeps_its_data_whatever_v1s_row_holds(): void {
		delete_option( Options::DELETE_DATA );
		update_option( 'dws-lowc_plugin_remove-data-uninstall', 'yes' );
		$order = wc_create_order();
		$order->update_meta_data( '_dws_lo_depth', 1 );
		$order->save();

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_LOWC_FILE ) ) );
			wp_cache_flush();

			self::assertSame( '1', wc_get_order( $order->get_id() )->get_meta( '_dws_lo_depth' ) );
			self::assertSame( 'yes', get_option( 'dws-lowc_plugin_remove-data-uninstall' ) );
		} finally {
			// The other tests share the database, so v1's consent and the order go, and the runner stores again what a new site starts with, from the first step.
			delete_option( 'dws-lowc_plugin_remove-data-uninstall' );
			$order->delete( true );
			delete_option( Plugin::PREFIX . '_revision' );
			self::restore_a_new_sites_data();
		}
	}

	#[RunInSeparateProcess]
	public function test_a_consenting_uninstall_removes_a_row_of_every_kind_the_framework_roots_store(): void {
		$prefix = Plugin::PREFIX . '_';
		update_option( Options::DELETE_DATA, 'yes' );
		update_option( "{$prefix}notices", array( 'seeded' ) );
		update_network_option( null, "{$prefix}network_notices", array( 'seeded' ) );
		set_transient( "{$prefix}boot_failure_seeded", 1, HOUR_IN_SECONDS );
		update_user_option( self::USER, "{$prefix}hidden_notices", array( 'seeded' ) );
		update_user_meta( self::USER, "{$prefix}network_hidden_notices", array( 'seeded' ) );
		wp_schedule_single_event( \time() + HOUR_IN_SECONDS, 'linked_orders_for_woocommerce/migration/run' );
		as_schedule_single_action( \time() + HOUR_IN_SECONDS, "{$prefix}seeded", array(), Plugin::PREFIX );

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_LOWC_FILE ) ) );
			wp_cache_flush();

			self::assertFalse( get_option( Options::DELETE_DATA ) );
			self::assertFalse( get_option( "{$prefix}notices" ) );
			self::assertFalse( get_network_option( null, "{$prefix}network_notices" ) );
			self::assertFalse( get_transient( "{$prefix}boot_failure_seeded" ) );
			self::assertFalse( get_user_option( "{$prefix}hidden_notices", self::USER ) );
			self::assertSame( '', get_user_meta( self::USER, "{$prefix}network_hidden_notices", true ) );
			self::assertFalse( wp_next_scheduled( 'linked_orders_for_woocommerce/migration/run' ) );
			self::assertSame(
				array(),
				as_get_scheduled_actions(
					array(
						'group'  => Plugin::PREFIX,
						'status' => 'pending',
					),
					'ids'
				)
			);
		} finally {
			self::restore_a_new_sites_data();
		}

		self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
	}

	// The rows share the database, so a request with the plugin stores again what a new site starts with and grants the capabilities again, as the site's next request and the runner's scheduled hook would, and this process then reads them afresh.
	protected static function restore_a_new_sites_data(): void {
		$restored = self::request( 'do_action( "linked_orders_for_woocommerce/migration/run" );' );
		wp_cache_flush();
		wp_roles()->for_site();
		self::assertSame( 0, $restored['status'], $restored['output'] );
	}
}
