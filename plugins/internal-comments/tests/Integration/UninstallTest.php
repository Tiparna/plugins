<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Options;
use Tiparna\InternalComments\Plugin;
use Tiparna\InternalComments\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class UninstallTest extends TestCase {
	use RunsRequestsTrait;

	protected const int USER = 1;

	protected const string REVISION = Plugin::PREFIX . '_revision';

	#[AfterClass]
	public static function forget_the_rows_the_uninstall_deleted(): void {
		wp_cache_flush(); // The uninstall ran in a child process, so this process still caches the rows it deleted, such as a setting the page saved.
	}

	#[Group( 'changes-files' )]
	#[RunInSeparateProcess]
	public function test_an_uninstall_checks_the_floors_of_its_own_main_file(): void {
		\define( 'WP_UNINSTALL_PLUGIN', 'another-plugin/another-plugin.php' ); // A bulk uninstall keeps the first plugin's value for every later one.
		$source = (string) \file_get_contents( TIPARNA_IC_FILE );
		\file_put_contents( TIPARNA_IC_FILE, (string) \preg_replace( '/^(\s*\*\s*Requires PHP:\s*).*$/m', '${1}99.0', $source ) );
		$log = (string) \tempnam( \sys_get_temp_dir(), \str_replace( '_', '-', Plugin::PREFIX ) . '-uninstall-' );
		\ini_set( 'error_log', $log ); // The child process's stderr would fail the test.

		try {
			include \dirname( TIPARNA_IC_FILE ) . '/uninstall.php';
		} finally {
			\file_put_contents( TIPARNA_IC_FILE, $source );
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
		wp_schedule_single_event( \time() + HOUR_IN_SECONDS, 'internal_comments/migration/run' );
		as_schedule_single_action( \time() + HOUR_IN_SECONDS, "{$prefix}seeded", array(), Plugin::PREFIX );

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_IC_FILE ) ) );
			wp_cache_flush();

			self::assertFalse( get_option( Options::DELETE_DATA ) );
			self::assertFalse( get_option( self::REVISION ) );
			self::assertFalse( get_option( "{$prefix}notices" ) );
			self::assertFalse( get_network_option( null, "{$prefix}network_notices" ) );
			self::assertFalse( get_transient( "{$prefix}boot_failure_seeded" ) );
			self::assertFalse( get_option( "_transient_timeout_{$prefix}boot_failure_seeded" ) );
			self::assertFalse( get_user_option( "{$prefix}hidden_notices", self::USER ) );
			self::assertSame( '', get_user_meta( self::USER, "{$prefix}network_hidden_notices", true ) );
			self::assertFalse( wp_next_scheduled( 'internal_comments/migration/run' ) );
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
	public function test_an_uninstall_in_a_request_that_never_loaded_the_plugin_removes_its_data(): void {
		update_option( Options::DELETE_DATA, 'yes' );

		try {
			// WordPress uninstalls a plugin in a request that never included it, as WP-CLI's --skip-plugins does here.
			$request = self::request( 'require_once ABSPATH . "wp-admin/includes/plugin.php"; echo wp_json_encode( array( uninstall_plugin( "' . plugin_basename( TIPARNA_IC_FILE ) . '" ), get_option( "' . Options::DELETE_DATA . '" ) ) );', '--skip-plugins=' . Plugin::SLUG );

			self::assertSame( '[true,false]', $request['last'], $request['output'] );
		} finally {
			self::restore_a_new_sites_data();
		}
	}

	#[RunInSeparateProcess]
	public function test_a_web_uninstall_whose_engine_fails_ends_with_its_message_and_keeps_the_consent(): void {
		global $wpdb;

		\define( 'WP_UNINSTALL_PLUGIN', plugin_basename( TIPARNA_IC_FILE ) );
		update_option( Options::DELETE_DATA, 'yes' );
		$failing = "DELETE FROM `$wpdb->options` WHERE `option_name` = '" . self::REVISION . "'";
		add_filter( 'query', static fn ( string $query ): string => \str_contains( $query, $failing ) ? 'SELECT * FROM tiparna_ic_missing_table' : $query );
		add_filter( 'wp_die_handler', static fn (): \Closure => static fn ( string $message, string $title, array $args ): never => throw new \LogicException( $args['response'] . ' ' . $message ) );
		$wpdb->suppress_errors();

		try {
			include \dirname( TIPARNA_IC_FILE ) . '/uninstall.php';
			self::fail( 'The uninstall finished.' );
		} catch ( \LogicException $died ) {
			self::assertStringStartsWith( '500 Uninstall could not remove everything: option ' . self::REVISION, $died->getMessage() );
			self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		} finally {
			remove_all_filters( 'query' );
			self::restore_a_new_sites_data();
		}
	}

	#[RunInSeparateProcess]
	public function test_a_consenting_uninstall_removes_the_internal_comments_the_settings_v1s_rows_and_the_capabilities(): void {
		update_option( 'dws-internal-comments_general', array( 'post-types' => array( 'post' ) ) );
		update_option( 'dws-internal-comments_plugin', array( 'remove-data-uninstall' => 'yes' ) );
		update_option( Options::DELETE_DATA, 'yes' );
		update_option( 'internal_comments_version', array( 'seeded' ) );
		update_option( 'internal_comments_original_version', array( 'seeded' ) );
		update_option( '_internal_comments_admin_notices', array( 'seeded' ) );
		update_user_meta( self::USER, '_internal_comments_admin_notices', array( 'seeded' ) );
		$post     = wp_insert_post(
			array(
				'post_title'  => 'Uninstall',
				'post_status' => 'publish',
			)
		);
		$public   = wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_content' => 'Public',
			)
		);
		$internal = array();
		foreach ( array( '1', 'trash', 'post-trashed' ) as $status ) {
			$internal[] = wp_insert_comment(
				array(
					'comment_post_ID'  => $post,
					'comment_content'  => "Internal, $status",
					'comment_type'     => 'tiparna_internal',
					'comment_approved' => $status,
				)
			);
		}

		add_comment_meta( $internal[0], '_tiparna_ic_is_private', 'yes' );
		// A site can be uninstalled before its data moves off v1's names, and v1's premium edition recorded revisions on any comment.
		$internal[] = wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_content' => 'Internal, under v1\'s type',
				'comment_type'    => 'dws_internal',
			)
		);
		add_comment_meta( $public, '_dws_ic_change_id', 'a-b' );
		add_comment_meta( $public, '_tiparna_ic_change_id', 'a-b' );
		get_role( 'editor' )?->add_cap( Capabilities::V1_NAMES[0] );

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_IC_FILE ) ) );
			wp_cache_flush();
			wp_roles()->for_site();

			foreach ( $internal as $comment ) {
				self::assertNull( get_comment( $comment ), "The internal comment $comment is still stored." );
			}

			self::assertSame( '', get_comment_meta( $internal[0], '_tiparna_ic_is_private', true ) );
			self::assertInstanceOf( \WP_Comment::class, get_comment( $public ) );
			self::assertSame( '', get_comment_meta( $public, '_dws_ic_change_id', true ) );
			self::assertSame( '', get_comment_meta( $public, '_tiparna_ic_change_id', true ) );
			self::assertArrayNotHasKey( Capabilities::V1_NAMES[0], get_role( 'editor' )?->capabilities );
			foreach ( array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled', Options::DELETE_DATA, 'dws-internal-comments_general', 'dws-internal-comments_plugin', 'internal_comments_version', 'internal_comments_original_version', '_internal_comments_admin_notices' ) as $option ) {
				self::assertFalse( get_option( $option ), "The option $option is still stored." );
			}

			self::assertSame( '', get_user_meta( self::USER, '_internal_comments_admin_notices', true ) );
			foreach ( Capabilities::GRANTS as $role => $capabilities ) {
				foreach ( $capabilities as $capability ) {
					self::assertFalse( (bool) get_role( $role )?->has_cap( $capability ), "The $role role still holds $capability." );
				}
			}
		} finally {
			self::restore_a_new_sites_data();
			wp_delete_post( $post, true );
		}
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_keeps_the_internal_comments_where_the_stored_setting_refuses_whatever_v1s_row_holds(): void {
		update_option( Options::DELETE_DATA, 'no' );
		update_option( 'dws-internal-comments_plugin', array( 'remove-data-uninstall' => 'yes' ) );
		$post     = wp_insert_post( array( 'post_title' => 'Kept' ) );
		$internal = wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_content' => 'Kept',
				'comment_type'    => 'tiparna_internal',
			)
		);

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_IC_FILE ) ) );
			wp_cache_flush();

			self::assertInstanceOf( \WP_Comment::class, get_comment( $internal ) );
			self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
		} finally {
			delete_option( 'dws-internal-comments_plugin' );
			wp_delete_post( $post, true );
		}
	}

	// The update copies v1's consent with the other settings, so a site that never ran it consents to nothing.
	#[RunInSeparateProcess]
	public function test_an_uninstall_on_a_site_that_never_ran_the_update_keeps_its_data_whatever_v1s_row_holds(): void {
		delete_option( Options::DELETE_DATA );
		update_option( 'dws-internal-comments_plugin', array( 'remove-data-uninstall' => 'yes' ) );
		$post     = wp_insert_post( array( 'post_title' => 'Never migrated' ) );
		$internal = wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_content' => 'Never migrated',
				'comment_type'    => 'tiparna_internal',
			)
		);

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_IC_FILE ) ) );
			wp_cache_flush();

			self::assertInstanceOf( \WP_Comment::class, get_comment( $internal ) );
			self::assertSame( array( 'remove-data-uninstall' => 'yes' ), get_option( 'dws-internal-comments_plugin' ) );
		} finally {
			delete_option( 'dws-internal-comments_plugin' );
			self::restore_a_new_sites_data();
			wp_delete_post( $post, true );
		}
	}

	// The other tests share the database, so a request with the plugin stores again what a new site starts with and grants the capabilities, also after an uninstall that failed and kept the consent and the revision.
	protected static function restore_a_new_sites_data(): void {
		wp_cache_flush();
		delete_option( Options::DELETE_DATA );
		delete_option( self::REVISION );
		$restored = self::request( 'do_action( "internal_comments/migration/run" );' );
		wp_cache_flush();
		wp_roles()->for_site();

		self::assertSame( 0, $restored['status'], $restored['output'] );
	}
}
