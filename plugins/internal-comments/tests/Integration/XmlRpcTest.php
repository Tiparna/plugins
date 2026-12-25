<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Tests\Support\CreatesUsersTrait;

#[CoversNothing]
final class XmlRpcTest extends TestCase {
	use CreatesUsersTrait;

	// XML-RPC's wp.getComments returns the comments of any status a user who moderates comments names, so a request defines a constant this process keeps.
	#[RunInSeparateProcess]
	public function test_xml_rpc_lists_no_internal_comments_and_none_another_plugin_leaves_out(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		$admin  = self::create_user( 'ic-xmlrpc-admin', 'administrator' );
		$editor = self::create_user( 'ic-xmlrpc-editor', 'editor' );
		$post   = (int) wp_insert_post(
			array(
				'post_title'  => 'XML-RPC',
				'post_status' => 'publish',
			)
		);
		tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $post,
				'comment_content' => 'Secret',
				'comment_meta'    => array( Comments::META_PRIVATE => 'yes' ),
			),
			get_user_by( 'id', $admin ) ?: null
		);
		wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_type'    => 'acme_note',
			)
		);
		\define( 'XMLRPC_REQUEST', true );
		add_filter( 'xmlrpc_enabled', '__return_true' );
		add_action(
			'pre_get_comments',
			static function ( \WP_Comment_Query $query ): void {
				$query->query_vars['type__not_in'] = array( 'acme_note' );
			},
			1
		);
		$list = static fn ( string $status ): mixed => new \wp_xmlrpc_server()->wp_getComments(
			array(
				1,
				'ic-xmlrpc-editor',
				'password',
				array(
					'post_id' => $post,
					'status'  => $status,
				),
			)
		);

		try {
			$comments = array( $list( Comments::STATUS ), $list( 'approve' ) );
		} finally {
			wp_delete_post( $post, true );
			wp_delete_user( $admin );
			wp_delete_user( $editor );
		}

		self::assertSame( array( array(), array() ), $comments );
	}

	// The exclusion that keeps internal comments from XML-RPC's lists must not hide them from the plugin's own queries in the same request.
	#[RunInSeparateProcess]
	public function test_a_private_comment_deleted_over_xml_rpc_keeps_its_replies_private(): void {
		$post    = (int) wp_insert_post(
			array(
				'post_title'  => 'XML-RPC deletion',
				'post_status' => 'publish',
			)
		);
		$private = (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $post,
				'comment_meta'    => array( Comments::META_PRIVATE => 'yes' ),
			)
		);
		$reply   = (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $post,
				'comment_parent'  => $private,
			)
		);
		\define( 'XMLRPC_REQUEST', true );

		try {
			wp_delete_comment( $private, true );
			$is_private = tiparna_ic_is_private_comment( $reply );
		} finally {
			wp_delete_post( $post, true );
		}

		self::assertTrue( $is_private );
	}
}
