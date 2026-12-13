<?php declare( strict_types=1 );

namespace DeepWebSolutions\InternalComments\Tests\Integration;

use DeepWebSolutions\InternalComments\Comments;
use DeepWebSolutions\InternalComments\Options;
use DeepWebSolutions\InternalComments\Scoped\DeepWebSolutions\Framework\Core\Uninstallation\Uninstaller;
use DeepWebSolutions\InternalComments\Tests\Support\RunsRequestsTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class PartialDeployTest extends TestCase {
	use RunsRequestsTrait;

	protected const string NOTICE = 'Internal Comments is missing some of its files, so its features stay off until the plugin is reinstalled.';

	// Finds the notice the entry hooks for an incomplete build, and prints whether the plugin booted and what an administrator and a visitor see of the notice.
	protected const string PROBE = '$notice = null; foreach ( isset( $GLOBALS["wp_filter"]["all_admin_notices"] ) ? $GLOBALS["wp_filter"]["all_admin_notices"]->callbacks : array() as $callbacks ) { foreach ( $callbacks as $callback ) { if ( $callback["function"] instanceof Closure && DWS_IC_FILE === new ReflectionFunction( $callback["function"] )->getFileName() ) { $notice = $callback["function"]; } } } $seen = array(); foreach ( array( 1, 0 ) as $user ) { wp_set_current_user( $user ); ob_start(); if ( $notice instanceof Closure ) { $notice(); } $seen[] = trim( wp_strip_all_tags( (string) ob_get_clean() ) ); } echo wp_json_encode( array( did_action( "internal_comments/boot/succeeded" ), $seen ) );';

	// As an administrator, who moderates comments and edits orders: core's edit check by id and by each empty value, which names the loop's comment, a REST update that approves and a deletion, WooCommerce's note route and its note deletion, then what is left of both comments.
	protected const string CORE_ACTIONS = 'wp_set_current_user( 1 ); $update = new WP_REST_Request( "PUT", "/wp/v2/comments/%1$d" ); $update->set_body_params( array( "status" => "approve" ) ); $delete = new WP_REST_Request( "DELETE", "/wp/v2/comments/%1$d" ); $delete->set_query_params( array( "force" => true ) ); $note = rest_do_request( new WP_REST_Request( "GET", "/wc/v3/orders/%3$d/notes/%4$d" ) )->get_status(); $_POST = array( "note_id" => "%4$dabc", "security" => wp_create_nonce( "delete-order-note" ) ); $_REQUEST = $_POST; add_filter( "wp_doing_ajax", "__return_true" ); add_filter( "wp_die_ajax_handler", static fn () => static function ( $message, $title = "", $args = array() ) { throw new RuntimeException( (string) ( $args["response"] ?? "" ) ); } ); try { do_action( "wp_ajax_woocommerce_delete_order_note" ); $deletion = "not stopped"; } catch ( RuntimeException $stopped ) { $deletion = $stopped->getMessage(); } $GLOBALS["comment"] = get_comment( %1$d ); $looped = current_user_can( "edit_comment", 0 ) || current_user_can( "edit_comment", "" ) || current_user_can( "edit_comment", false ) || current_user_can( "edit_comment", array() ); unset( $GLOBALS["comment"] ); echo wp_json_encode( array( did_action( "internal_comments/boot/succeeded" ), current_user_can( "edit_comment", %1$d ), $looped, current_user_can( "edit_comment", %2$d ), rest_do_request( $update )->get_status(), rest_do_request( $delete )->get_status(), $note, $deletion, get_comment( %1$d )?->comment_approved, get_comment( %4$d ) instanceof WP_Comment ) );';

	// As the tests site's administrator, who moderates comments: core's REST listing of the internal type and status, whose type defaults to plain comments, with an internal comment's id that the listing ignores, a query of the internal type's Trash, as the Comments screen builds one from its URL, XML-RPC's listing, which reads the request type from a constant, then the Trash query again once the boot's event has fired, which must not answer from the first query's cache.
	protected const string LISTINGS = '$list = new WP_REST_Request( "GET", "/wp/v2/comments" ); $list->set_query_params( array( "id" => %1$d, "status" => "dws_internal", "type" => "dws_internal", "post" => %2$d, "context" => "edit" ) ); wp_set_current_user( 1 ); $listed = rest_do_request( $list ); $rest = array( $listed->get_status(), wp_list_pluck( (array) $listed->get_data(), "id" ) ); $table = get_comments( array( "type" => "dws_internal", "status" => "trash", "post_id" => %2$d, "fields" => "ids" ) ); require_once ABSPATH . WPINC . "/class-IXR.php"; require_once ABSPATH . WPINC . "/class-wp-xmlrpc-server.php"; define( "XMLRPC_REQUEST", true ); add_filter( "xmlrpc_enabled", "__return_true" ); $xml = new wp_xmlrpc_server()->wp_getComments( array( 1, "admin", "password", array( "status" => "dws_internal", "post_id" => %2$d ) ) ); $booted = did_action( "internal_comments/boot/succeeded" ); do_action( "internal_comments/boot/succeeded" ); echo wp_json_encode( array( $booted, $rest, $table, is_array( $xml ) ? wp_list_pluck( $xml, "comment_id" ) : $xml, get_comment( %1$d )?->comment_approved, get_comments( array( "type" => "dws_internal", "status" => "trash", "post_id" => %2$d, "fields" => "ids" ) ) ) );';

	// A comment query and a feed's comment query of the post, neither naming the internal type or status, then whether the comment is still approved.
	protected const string V1_LISTINGS = 'global $wpdb; $where = apply_filters( "comment_feed_where", "WHERE comment_post_ID = %2$d AND comment_approved = \'1\'", null ); echo wp_json_encode( array( did_action( "internal_comments/boot/succeeded" ), get_comments( array( "post_id" => %2$d, "fields" => "ids" ) ), $wpdb->get_col( "SELECT comment_ID FROM $wpdb->comments $where" ), get_comment( %1$d )?->comment_approved ) );';

	public static function missing_build_files(): array {
		return array(
			'bootstrap-package' => array( 'vendor-prefixed/ahegyes/wp-framework-bootstrap/load.php', '' ),
			'scripts-build'     => array( 'assets/build/meta-box.asset.php', '' ),
			'autoloader'        => array( 'vendor/autoload.php', 'Failed to open stream' ),
		);
	}

	public function test_a_complete_build_boots_and_shows_no_build_notice(): void {
		$request = self::request( self::PROBE );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( 1, array( '', '' ) ) ), $request['last'] );
	}

	#[DataProvider( 'missing_build_files' )]
	public function test_a_missing_build_file_shows_the_build_notice_to_plugin_managers_and_boots_nothing( string $file, string $diagnostic ): void {
		$path = \dirname( DWS_IC_FILE ) . "/$file";
		\rename( $path, "$path.hidden" );
		try {
			$request = self::request_provoking( $diagnostic, self::PROBE );
		} finally {
			\rename( "$path.hidden", $path );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( 0, array( self::NOTICE, '' ) ) ), $request['last'] );
	}

	// The safeguard loads before the autoloader, so core and WooCommerce still ask the plugin before they let anyone change or read an internal comment, whatever capability lets them past their own checks.
	public function test_a_build_that_cannot_boot_leaves_internal_comments_unchangeable_through_core(): void {
		$post     = (int) wp_insert_post(
			array(
				'post_title'  => 'Safeguarded',
				'post_status' => 'publish',
			)
		);
		$order    = wc_create_order();
		$author   = get_user_by( 'id', 1 ) ?: null;
		$internal = (int) dws_ic_create_internal_comment( array( 'comment_post_ID' => $post ), $author );
		$noted    = (int) dws_ic_create_internal_comment( array( 'comment_post_ID' => $order->get_id() ), $author );
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $post ) );
		$path     = \dirname( DWS_IC_FILE ) . '/vendor/autoload.php';
		\rename( $path, "$path.hidden" );
		try {
			$request = self::request_provoking( 'Failed to open stream', \sprintf( self::CORE_ACTIONS, $internal, $public, $order->get_id(), $noted ) );
		} finally {
			\rename( "$path.hidden", $path );
			wp_delete_post( $post, true );
			wp_delete_comment( $noted, true );
			$order->delete( true );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( 0, false, false, true, 403, 403, 404, '403', Comments::STATUS, true ) ), $request['last'] );
	}

	// Core's REST listing and XML-RPC's list comments of any status a user who moderates comments names, and the Comments screen queries the type its URL names.
	public function test_a_build_that_cannot_boot_lists_no_internal_comments_through_core(): void {
		$post     = (int) wp_insert_post(
			array(
				'post_title'  => 'Listed',
				'post_status' => 'publish',
			)
		);
		$internal = (int) dws_ic_create_internal_comment(
			array(
				'comment_post_ID' => $post,
				'comment_meta'    => array( Comments::META_PRIVATE => 'yes' ),
			),
			get_user_by( 'id', 1 ) ?: null
		);
		$trashed  = (int) dws_ic_create_internal_comment( array( 'comment_post_ID' => $post ), get_user_by( 'id', 1 ) ?: null );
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
		$path = \dirname( DWS_IC_FILE ) . '/vendor/autoload.php';
		\rename( $path, "$path.hidden" );
		try {
			$request = self::request_provoking( 'Failed to open stream', \sprintf( self::LISTINGS, $internal, $post ) );
		} finally {
			\rename( "$path.hidden", $path );
			wp_delete_post( $post, true );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( 0, array( 200, array() ), array(), array(), Comments::STATUS, array( $trashed ) ) ), $request['last'] );
	}

	// 1.2.4 stored internal comments approved, so until the migration moves them only their type keeps them out of the post's comments and feeds.
	public function test_a_build_that_cannot_boot_shows_no_comment_1_2_4_stored_approved(): void {
		global $wpdb;
		$post = (int) wp_insert_post(
			array(
				'post_title'  => 'Stored approved',
				'post_status' => 'publish',
			)
		);
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Stands in for 1.2.4, which ran without the plugin's guards.
			$wpdb->comments,
			array(
				'comment_post_ID'  => $post,
				'comment_type'     => Comments::TYPE,
				'comment_approved' => '1',
				'comment_content'  => 'Stored approved',
				'comment_date'     => current_time( 'mysql' ),
				'comment_date_gmt' => current_time( 'mysql', true ),
			)
		);
		$internal = (int) $wpdb->insert_id;
		$path     = \dirname( DWS_IC_FILE ) . '/vendor/autoload.php';
		\rename( $path, "$path.hidden" );
		try {
			$request = self::request_provoking( 'Failed to open stream', \sprintf( self::V1_LISTINGS, $internal, $post ) );
		} finally {
			\rename( "$path.hidden", $path );
			wp_delete_post( $post, true );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( 0, array(), array(), '1' ) ), $request['last'] );
	}

	public function test_an_include_that_throws_shows_the_build_notice_and_boots_nothing_without_a_log_line(): void {
		$request = self::request_with_throwing_include( 'zz-throws.php', self::PROBE );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( 0, array( self::NOTICE, '' ) ) ), $request['last'] );
	}

	public function test_the_peer_getters_a_partial_deploy_defines_still_answer(): void {
		// The include sorts right after metadata.php, so no later include loads.
		$request = self::request_with_throwing_include( 'metadata_zz-throws.php', 'echo wp_json_encode( array( did_action( "internal_comments/boot/succeeded" ), dws_ic_get_plugin_slug(), dws_ic_get_plugin_name(), dws_ic_get_plugin_version() ) );' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( 0, dws_ic_get_plugin_slug(), dws_ic_get_plugin_name(), dws_ic_get_plugin_version() ) ), $request['last'] );
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_whose_engine_is_missing_keeps_the_data_and_lets_the_web_delete_the_files(): void {
		$stored = get_option( Options::DELETE_DATA );
		update_option( Options::DELETE_DATA, 'yes' );
		$log = (string) \tempnam( \sys_get_temp_dir(), 'dws-ic-uninstall-' );
		\ini_set( 'error_log', $log );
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
			self::assertTrue( uninstall_plugin( plugin_basename( DWS_IC_FILE ) ) );
			self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
			self::assertStringContainsString( 'kept its data on uninstall', (string) \file_get_contents( $log ) );
		} finally {
			\unlink( $log );
			update_option( Options::DELETE_DATA, $stored );
		}
	}

	protected static function request_with_throwing_include( string $name, string $php ): array {
		$include = \dirname( DWS_IC_FILE ) . "/includes/$name";
		\file_put_contents( $include, "<?php\nthrow new RuntimeException( 'A partial deploy.' );\n" );
		try {
			return self::request( $php );
		} finally {
			\unlink( $include );
		}
	}
}
