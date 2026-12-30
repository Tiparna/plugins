<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class UninstallTest extends TestCase {
	use CreatesQuotesTrait;
	use RunsRequestsTrait;

	protected const int USER = 1;

	protected const string REVISION = Plugin::PREFIX . '_revision';

	#[AfterClass]
	public static function forget_the_rows_the_uninstall_deleted(): void {
		wp_cache_flush(); // The uninstall ran in a child process, so this process still caches the rows it deleted, such as a setting the tab saved.
	}

	#[Group( 'changes-files' )]
	#[RunInSeparateProcess]
	public function test_an_uninstall_checks_the_floors_of_its_own_main_file(): void {
		\define( 'WP_UNINSTALL_PLUGIN', 'another-plugin/another-plugin.php' ); // A bulk uninstall keeps the first plugin's value for every later one.
		$source = (string) \file_get_contents( TIPARNA_QRWC_FILE );
		\file_put_contents( TIPARNA_QRWC_FILE, (string) \preg_replace( '/^(\s*\*\s*Requires PHP:\s*).*$/m', '${1}99.0', $source ) );
		$log = (string) \tempnam( \sys_get_temp_dir(), \str_replace( '_', '-', Plugin::PREFIX ) . '-uninstall-' );
		\ini_set( 'error_log', $log ); // The child process's stderr would fail the test.

		try {
			include \dirname( TIPARNA_QRWC_FILE ) . '/uninstall.php';
		} finally {
			\file_put_contents( TIPARNA_QRWC_FILE, $source );
		}

		self::assertStringContainsString( 'below its PHP or WordPress floor', (string) \file_get_contents( $log ) );
		\unlink( $log );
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
		wp_schedule_single_event( \time() + HOUR_IN_SECONDS, 'quote_requests_for_woocommerce/migration/run' );
		as_schedule_single_action( \time() + HOUR_IN_SECONDS, "{$prefix}seeded", array(), Plugin::PREFIX );

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_QRWC_FILE ) ) );
			wp_cache_flush();

			self::assertFalse( get_option( Options::DELETE_DATA ) );
			self::assertFalse( get_option( self::REVISION ) );
			self::assertFalse( get_option( "{$prefix}notices" ) );
			self::assertFalse( get_network_option( null, "{$prefix}network_notices" ) );
			self::assertFalse( get_transient( "{$prefix}boot_failure_seeded" ) );
			self::assertFalse( get_option( "_transient_timeout_{$prefix}boot_failure_seeded" ) );
			self::assertFalse( get_user_option( "{$prefix}hidden_notices", self::USER ) );
			self::assertSame( '', get_user_meta( self::USER, "{$prefix}network_hidden_notices", true ) );
			self::assertFalse( wp_next_scheduled( 'quote_requests_for_woocommerce/migration/run' ) );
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
	}

	#[RunInSeparateProcess]
	public function test_a_consenting_uninstall_removes_the_rows_v1_left(): void {
		$options = array(
			'dws-qrwc_requests_enabled',
			'dws-qrwc_general_tracking-page',
			'woocommerce_dws_new_quote_request_settings',
			'woocommerce_dws_cancelled_quote_request_settings',
			'woocommerce_dws_rejected_quote_settings',
			'woocommerce_dws_customer_processing_quote_request_settings',
			'woocommerce_dws_customer_waiting_quote_request_settings',
			'quote_requests_for_woocommerce_version',
			'quote_requests_for_woocommerce_original_version',
			'quote_requests_for_woocommerce_invalidation_suffix_key',
			'_quote_requests_for_woocommerce_admin_notices',
		);
		foreach ( $options as $option ) {
			update_option( $option, 'seeded' );
		}

		update_user_meta( self::USER, '_quote_requests_for_woocommerce_admin_notices', array( 'seeded' ) );
		$post_id = wp_insert_post( array( 'post_title' => 'Seeded' ) );
		update_post_meta( $post_id, '_dws-qrwc_general_is-valid-product', 'yes' );
		update_option( Options::DELETE_DATA, 'yes' );

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_QRWC_FILE ) ) );
			wp_cache_flush();

			self::assertSame( array(), \array_filter( $options, static fn ( string $option ): bool => false !== get_option( $option ) ) );
			self::assertSame( '', get_user_meta( self::USER, '_quote_requests_for_woocommerce_admin_notices', true ) );
			self::assertSame( '', get_post_meta( $post_id, '_dws-qrwc_general_is-valid-product', true ) );
		} finally {
			wp_delete_post( $post_id, true );
			self::restore_a_new_sites_data();
		}
	}

	public static function consents(): array {
		return array(
			'none'     => array( 'no', false, true, true ),
			'setting'  => array( 'yes', false, false, true ),
			'constant' => array( 'no', true, false, false ),
			'both'     => array( 'yes', true, false, false ),
		);
	}

	// WooCommerce, too, keeps its orders on uninstall unless a constant in wp-config.php says otherwise.
	#[DataProvider( 'consents' )]
	#[RunInSeparateProcess]
	public function test_an_uninstall_deletes_the_settings_on_either_consent_and_the_quotes_only_on_the_constant( string $setting, bool $constant, bool $keeps_settings, bool $keeps_quotes ): void {
		global $wpdb;
		$rows = array();
		foreach ( self::storages() as $storage => $arguments ) {
			$this->use_storage( ...$arguments );
			$quote = $this->create_quote();
			add_comment_meta( $quote->add_order_note( 'Called the customer.' ), 'seeded', '1' );
			wc_add_order_item_meta( \array_key_first( $quote->get_items( 'fee' ) ), 'seeded', '1' );
			$order = $this->create_order();
			$order->update_meta_data( '_origin_quote_id', $quote->get_id() );
			$order->add_order_note( 'Made from a quote.' );
			$order->save();
			$this->restore_storage();

			$rows[ $storage ] = array( $quote->get_id(), $this->count_rows( $quote->get_id() ), $order->get_id(), $this->count_rows( $order->get_id() ) );
			self::assertGreaterThan( 5, $rows[ $storage ][1] );
		}

		$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET post_type = 'dws_shop_quote' WHERE ID = %d", $rows['posts'][0] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A quote of v1's that no migration reached.
		$product = new \WC_Product_Simple();
		$product->update_meta_data( '_tiparna_qrwc_requestable', 'yes' );
		$product_id = $product->save();
		update_option( Options::DELETE_DATA, $setting );
		if ( $constant ) {
			\define( 'TIPARNA_QRWC_REMOVE_ALL_DATA', true );
		}

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_QRWC_FILE ) ) );
			wp_cache_flush();

			self::assertSame( $keeps_settings ? $setting : false, get_option( Options::DELETE_DATA ) );
			self::assertSame( $keeps_settings ? 'yes' : '', get_post_meta( $product_id, '_tiparna_qrwc_requestable', true ) );
			foreach ( $rows as $storage => list( $quote_id, $quote_rows, $order_id, $order_rows ) ) {
				self::assertSame( $keeps_quotes ? $quote_rows : 0, $this->count_rows( $quote_id ), $storage );
				self::assertSame( $order_rows, $this->count_rows( $order_id ), $storage );
			}

			self::assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->commentmeta meta LEFT JOIN $wpdb->comments comment ON comment.comment_ID = meta.comment_id WHERE meta.meta_key = 'seeded' AND comment.comment_ID IS NULL" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Finds rows no API reaches.
			self::assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_order_itemmeta meta LEFT JOIN {$wpdb->prefix}woocommerce_order_items item ON item.order_item_id = meta.order_item_id WHERE meta.meta_key = 'seeded' AND item.order_item_id IS NULL" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Finds rows no API reaches.
		} finally {
			wp_delete_post( $product_id, true );
			$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET post_type = 'tiparna_shop_quote' WHERE ID = %d", $rows['posts'][0] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce deletes only the orders of a type it knows.
			wp_cache_flush();
			foreach ( $rows as $storage => list( $quote_id, , $order_id ) ) {
				$this->use_storage( ...self::storages()[ $storage ] ); // An order is deleted from the storage it is loaded from.
				foreach ( array( $quote_id, $order_id ) as $id ) {
					$order = wc_get_order( $id );
					if ( $order instanceof \WC_Order ) {
						$order->delete( true );
					}
				}
			}

			$this->restore_storage();
			self::restore_a_new_sites_data();
		}
	}

	public static function refusals(): array {
		return array(
			'the-stored-setting-refuses'    => array( 'no' ),
			'the-site-never-ran-the-update' => array( false ), // The update copies v1's consent with the other settings.
		);
	}

	#[DataProvider( 'refusals' )]
	#[RunInSeparateProcess]
	public function test_an_uninstall_keeps_the_settings_without_the_plugins_own_consent_whatever_v1s_row_holds( string|false $setting ): void {
		false === $setting ? delete_option( Options::DELETE_DATA ) : update_option( Options::DELETE_DATA, $setting );
		update_option( 'dws-qrwc_plugin_remove-data-uninstall', 'yes' );

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_QRWC_FILE ) ) );
			wp_cache_flush();

			self::assertSame( $setting, get_option( Options::DELETE_DATA ) );
			self::assertSame( 'yes', get_option( 'dws-qrwc_plugin_remove-data-uninstall' ) );
		} finally {
			delete_option( 'dws-qrwc_plugin_remove-data-uninstall' );
			self::restore_a_new_sites_data();
		}
	}

	// WooCommerce drops its tables when it is uninstalled with a constant of its own, so they can be gone before the plugin is uninstalled.
	#[RunInSeparateProcess]
	public function test_an_uninstall_passes_over_the_tables_woocommerce_dropped(): void {
		global $wpdb;
		$this->use_storage( true, true );
		$quote_id = $this->create_quote()->get_id();
		$tables   = $wpdb->get_col( "SHOW TABLES LIKE '{$wpdb->prefix}w%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Lists WooCommerce's tables.
		$hide     = static fn ( string $query ): string => \str_starts_with( $query, 'SHOW TABLES' ) ? "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name NOT IN ( '" . \implode( "', '", $tables ) . "' )" : $query;
		\define( 'TIPARNA_QRWC_REMOVE_ALL_DATA', true );
		add_filter( 'query', $hide );

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_QRWC_FILE ) ) );
			remove_filter( 'query', $hide );
			wp_cache_flush();

			self::assertNull( get_post( $quote_id ) );
			self::assertSame( '1', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE id = %d", $quote_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads a table the deletion was told is gone.
		} finally {
			remove_filter( 'query', $hide );
			self::restore_a_new_sites_data();
		}
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_in_a_request_that_never_loaded_the_plugin_removes_its_data(): void {
		update_option( Options::DELETE_DATA, 'yes' );

		try {
			// WordPress uninstalls a plugin in a request that never included it, as WP-CLI's --skip-plugins does here.
			$request = self::request( 'require_once ABSPATH . "wp-admin/includes/plugin.php"; echo wp_json_encode( array( uninstall_plugin( "' . plugin_basename( TIPARNA_QRWC_FILE ) . '" ), get_option( "' . Options::DELETE_DATA . '" ) ) );', '--skip-plugins=' . Plugin::SLUG );

			self::assertSame( '[true,false]', $request['last'], $request['output'] );
		} finally {
			self::restore_a_new_sites_data();
		}
	}

	public static function failing_deletions(): array {
		return array(
			'option' => array( "options` WHERE `option_name` = '" . self::REVISION . "'", 'option ' . self::REVISION ),
			'quotes' => array( "posts` WHERE post_type IN ( 'tiparna_shop_quote'", 'cleanup' ),
		);
	}

	#[DataProvider( 'failing_deletions' )]
	#[RunInSeparateProcess]
	public function test_a_web_uninstall_whose_deletion_fails_ends_with_its_message_and_keeps_the_consent( string $failing, string $subject ): void {
		global $wpdb;

		\define( 'WP_UNINSTALL_PLUGIN', plugin_basename( TIPARNA_QRWC_FILE ) );
		\define( 'TIPARNA_QRWC_REMOVE_ALL_DATA', true );
		update_option( Options::DELETE_DATA, 'yes' );
		add_filter( 'query', static fn ( string $query ): string => \str_starts_with( $query, 'DELETE' ) && \str_contains( $query, $failing ) ? 'SELECT * FROM tiparna_qrwc_missing_table' : $query );
		add_filter( 'wp_die_handler', static fn (): \Closure => static fn ( string $message, string $title, array $args ): never => throw new \LogicException( $args['response'] . ' ' . $message ) );
		$wpdb->suppress_errors();

		try {
			include \dirname( TIPARNA_QRWC_FILE ) . '/uninstall.php';
			self::fail( 'The uninstall finished.' );
		} catch ( \LogicException $died ) {
			self::assertStringStartsWith( "500 Uninstall could not remove everything: $subject", $died->getMessage() );
			self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		} finally {
			remove_all_filters( 'query' );
			self::restore_a_new_sites_data();
		}
	}

	protected function count_rows( int $id ): int {
		global $wpdb;
		$columns = array(
			$wpdb->posts                               => 'ID',
			$wpdb->postmeta                            => 'post_id',
			$wpdb->comments                            => 'comment_post_ID',
			"{$wpdb->prefix}woocommerce_order_items"   => 'order_id',
			"{$wpdb->prefix}wc_orders"                 => 'id',
			"{$wpdb->prefix}wc_orders_meta"            => 'order_id',
			"{$wpdb->prefix}wc_order_addresses"        => 'order_id',
			"{$wpdb->prefix}wc_order_operational_data" => 'order_id',
		);

		return \array_sum( \array_map( static fn ( string $table, string $column ): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %d', $table, $column, $id ) ), \array_keys( $columns ), $columns ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads both storages, whichever WooCommerce reads.
	}

	// The other tests share the database, so the runner stores again what a new site starts with, also after an uninstall that failed and kept the consent and the revision.
	protected static function restore_a_new_sites_data(): void {
		wp_cache_flush();
		delete_option( Options::DELETE_DATA );
		delete_option( self::REVISION );
		tiparna_qrwc_plugin()->migrations?->run();
	}
}
