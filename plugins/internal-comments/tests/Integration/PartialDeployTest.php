<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Options;
use Tiparna\InternalComments\Plugin;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;
use Tiparna\InternalComments\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
#[Group( 'changes-files' )]
final class PartialDeployTest extends TestCase {
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( Options::DELETE_DATA );

	protected const string NOTICE = 'Internal Comments is missing some of its files, so its features stay off until the plugin is reinstalled.';

	// Prints whether the plugin booted and what an administrator and a visitor see of the admin notices.
	protected const string PROBE = <<<'PHP'
		require_once ABSPATH . 'wp-admin/includes/plugin.php'; // The framework's notices read the plugin's header.
		$seen = array( 'booted' => did_action( 'internal_comments/boot/succeeded' ) );
		foreach ( array( 'administrator' => 1, 'visitor' => 0 ) as $viewer => $user_id ) {
			wp_set_current_user( $user_id );
			ob_start();
			do_action( 'all_admin_notices' );
			$seen[ $viewer ] = html_entity_decode( wp_strip_all_tags( (string) ob_get_clean() ) );
		}

		echo wp_json_encode( $seen );
		PHP;

	// Tries core's and WooCommerce's own ways to change or read an internal comment, as an administrator, who moderates comments and edits orders, and prints what is left. Each empty value names the loop's comment in the edit check.
	protected const string CORE_ACTIONS = <<<'PHP'
		wp_set_current_user( 1 );
		$_POST    = array( 'note_id' => '%4$dabc', 'security' => wp_create_nonce( 'delete-order-note' ) );
		$_REQUEST = $_POST;
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn () => static fn ( $message, $title = '', $args = array() ) => throw new RuntimeException( (string) ( $args['response'] ?? '' ) ) );
		$seen = array( 'booted' => did_action( 'internal_comments/boot/succeeded' ) );

		$seen['note_read'] = rest_do_request( new WP_REST_Request( 'GET', '/wc/v3/orders/%3$d/notes/%4$d' ) )->get_status();
		try {
			do_action( 'wp_ajax_woocommerce_delete_order_note' );
		} catch ( RuntimeException $stopped ) {
			$seen['note_deletion'] = $stopped->getMessage();
		}

		$GLOBALS['comment']  = get_comment( %1$d );
		$seen['edit_looped'] = array_filter( array( 0, '', false, array() ), static fn ( mixed $id ): bool => current_user_can( 'edit_comment', $id ) );
		unset( $GLOBALS['comment'] );
		$seen['edit_internal'] = current_user_can( 'edit_comment', %1$d );
		$seen['edit_public']   = current_user_can( 'edit_comment', %2$d );

		$update = new WP_REST_Request( 'PUT', '/wp/v2/comments/%1$d' );
		$update->set_body_params( array( 'status' => 'approve' ) );
		$seen['rest_update'] = rest_do_request( $update )->get_status();
		$delete = new WP_REST_Request( 'DELETE', '/wp/v2/comments/%1$d' );
		$delete->set_query_params( array( 'force' => true ) );
		$seen['rest_delete'] = rest_do_request( $delete )->get_status();

		$seen['status']    = get_comment( %1$d )?->comment_approved;
		$seen['note_kept'] = get_comment( %4$d ) instanceof WP_Comment;
		echo wp_json_encode( $seen );
		PHP;

	// Lists internal comments through core as the tests site's administrator, who moderates comments, and queries the Trash again once the boot's event has fired, which must not answer from the first query's cache.
	protected const string LISTINGS = <<<'PHP'
		wp_set_current_user( 1 );
		$seen  = array( 'booted' => did_action( 'internal_comments/boot/succeeded' ) );
		$trash = array( 'type' => 'tiparna_internal', 'status' => 'trash', 'post_id' => %2$d, 'fields' => 'ids' );

		$list = new WP_REST_Request( 'GET', '/wp/v2/comments' );
		$list->set_query_params( array( 'id' => %1$d, 'status' => 'tiparna_internal', 'type' => 'tiparna_internal', 'post' => %2$d, 'context' => 'edit' ) ); // The listing ignores the id.
		$listed              = rest_do_request( $list );
		$seen['rest_status'] = $listed->get_status();
		$seen['rest']        = wp_list_pluck( (array) $listed->get_data(), 'id' );
		$seen['trash']       = get_comments( $trash );

		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		define( 'XMLRPC_REQUEST', true );
		add_filter( 'xmlrpc_enabled', '__return_true' );
		$xml            = new wp_xmlrpc_server()->wp_getComments( array( 1, 'admin', 'password', array( 'status' => 'tiparna_internal', 'post_id' => %2$d ) ) );
		$seen['xmlrpc'] = is_array( $xml ) ? wp_list_pluck( $xml, 'comment_id' ) : $xml;

		do_action( 'internal_comments/boot/succeeded' );
		$seen['status']            = get_comment( %1$d )?->comment_approved;
		$seen['trash_once_booted'] = get_comments( $trash );
		echo wp_json_encode( $seen );
		PHP;

	// Reads the post's comments and its feed's, neither naming the internal type or status.
	protected const string V1_LISTINGS = <<<'PHP'
		global $wpdb;
		$where = apply_filters( 'comment_feed_where', "WHERE comment_post_ID = %2$d AND comment_approved = '1'", null );
		echo wp_json_encode(
			array(
				'booted' => did_action( 'internal_comments/boot/succeeded' ),
				'query'  => get_comments( array( 'post_id' => %2$d, 'fields' => 'ids' ) ),
				'feed'   => $wpdb->get_col( "SELECT comment_ID FROM $wpdb->comments $where" ),
				'status' => get_comment( %1$d )?->comment_approved,
			)
		);
		PHP;

	public static function missing_build_files(): array {
		return array(
			'bootstrap-package' => array( 'vendor-prefixed/tiparna/framework-bootstrap/load.php' ),
			'scripts-build'     => array( 'assets/build/meta-box.asset.php' ),
		);
	}

	public function test_a_complete_build_boots_and_shows_no_build_notice(): void {
		$request = self::request( self::PROBE );

		self::assertSame( 0, $request['status'], $request['output'] );
		$seen = \json_decode( $request['last'], true );
		self::assertSame( 1, $seen['booted'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['administrator'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['visitor'] );
	}

	#[DataProvider( 'missing_build_files' )]
	public function test_a_missing_build_file_shows_the_build_notice_to_plugin_managers_and_boots_nothing( string $file ): void {
		$path = \dirname( TIPARNA_IC_FILE ) . "/$file";
		\rename( $path, "$path.hidden" );
		try {
			$request = self::request( self::PROBE );
		} finally {
			\rename( "$path.hidden", $path );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		$seen = \json_decode( $request['last'], true );
		self::assertSame( 0, $seen['booted'] );
		self::assertStringContainsString( self::NOTICE, $seen['administrator'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['visitor'] );
	}

	// The safeguard loads before the bootstrap package, so core and WooCommerce still ask the plugin before they let anyone change or read an internal comment, whatever capability lets them past their own checks.
	public function test_a_build_that_cannot_boot_leaves_internal_comments_unchangeable_through_core(): void {
		$post     = (int) wp_insert_post(
			array(
				'post_title'  => 'Safeguarded',
				'post_status' => 'publish',
			)
		);
		$order    = wc_create_order();
		$author   = get_user_by( 'id', 1 ) ?: null;
		$internal = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $post ), $author );
		$noted    = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $order->get_id() ), $author );
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $post ) );
		try {
			$request = self::request_without_the_bootstrap( \sprintf( self::CORE_ACTIONS, $internal, $public, $order->get_id(), $noted ) );
		} finally {
			wp_delete_post( $post, true );
			wp_delete_comment( $noted, true );
			$order->delete( true );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame(
			array(
				'booted'        => 0,
				'note_read'     => 404,
				'note_deletion' => '403',
				'edit_looped'   => array(),
				'edit_internal' => false,
				'edit_public'   => true,
				'rest_update'   => 403,
				'rest_delete'   => 403,
				'status'        => Comments::STATUS,
				'note_kept'     => true,
			),
			\json_decode( $request['last'], true )
		);
	}

	// Core's REST listing and XML-RPC's list comments of any status a user who moderates comments names, and the Comments screen queries the type its URL names.
	public function test_a_build_that_cannot_boot_lists_no_internal_comments_through_core(): void {
		$post     = (int) wp_insert_post(
			array(
				'post_title'  => 'Listed',
				'post_status' => 'publish',
			)
		);
		$internal = (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $post,
				'comment_meta'    => array( Comments::META_PRIVATE => 'yes' ),
			),
			get_user_by( 'id', 1 ) ?: null
		);
		$trashed  = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $post ), get_user_by( 'id', 1 ) ?: null );
		self::assertTrue( 0 < $internal && 0 < $trashed && wp_trash_comment( $trashed ) );
		// The booted plugin answers the same query the failed boot must not.
		self::assertSame(
			array( $trashed ),
			get_comments(
				array(
					'type'    => Comments::TYPE,
					'status'  => 'trash',
					'post_id' => $post,
					'fields'  => 'ids',
				)
			)
		);
		try {
			$request = self::request_without_the_bootstrap( \sprintf( self::LISTINGS, $internal, $post ) );
		} finally {
			wp_delete_post( $post, true );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame(
			array(
				'booted'            => 0,
				'rest_status'       => 200,
				'rest'              => array(),
				'trash'             => array(),
				'xmlrpc'            => array(),
				'status'            => Comments::STATUS,
				'trash_once_booted' => array( $trashed ),
			),
			\json_decode( $request['last'], true )
		);
	}

	// 1.2.4 stored internal comments approved, so until the migration moves them only their type keeps them out of the post's comments and feeds.
	public function test_a_build_that_cannot_boot_shows_no_comment_1_2_4_stored_approved(): void {
		$post     = (int) wp_insert_post(
			array(
				'post_title'  => 'Stored approved',
				'post_status' => 'publish',
			)
		);
		$internal = (int) wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_content' => 'Stored approved',
				'comment_type'    => 'dws_internal',
			)
		);
		try {
			$request = self::request_without_the_bootstrap( \sprintf( self::V1_LISTINGS, $internal, $post ) );
		} finally {
			wp_delete_post( $post, true );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame(
			array(
				'booted' => 0,
				'query'  => array(),
				'feed'   => array(),
				'status' => '1',
			),
			\json_decode( $request['last'], true )
		);
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_whose_engine_is_missing_keeps_the_data_and_lets_the_web_delete_the_files(): void {
		update_option( Options::DELETE_DATA, 'yes' );
		$log = (string) \tempnam( \sys_get_temp_dir(), \str_replace( '_', '-', Plugin::PREFIX ) . '-uninstall-' );
		\ini_set( 'error_log', $log ); // The child process's stderr would fail the test.
		\spl_autoload_register(
			static function ( string $class_name ): void {
				if ( Uninstaller::class === $class_name ) {
					throw new \Error( "Failed opening required '$class_name'." ); // Stands in for an engine that cannot load.
				}
			},
			true,
			true
		);

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_IC_FILE ) ) );
			self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
			self::assertStringContainsString( 'kept its data on uninstall', (string) \file_get_contents( $log ) );
		} finally {
			\unlink( $log );
		}
	}

	protected static function request_without_the_bootstrap( string $php ): array {
		$path = \dirname( TIPARNA_IC_FILE ) . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
		\rename( $path, "$path.hidden" );
		try {
			return self::request( $php );
		} finally {
			\rename( "$path.hidden", $path );
		}
	}
}
