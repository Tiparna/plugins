<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Permissions;
use Tiparna\InternalComments\Tests\Support\InsertsUsersTrait;

#[CoversClass( Permissions::class )]
final class PermissionsTest extends TestCase {
	use InsertsUsersTrait;

	protected static array $users = array();

	protected array $posts = array();

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( array( 'administrator', 'editor', 'author', 'subscriber' ) as $role ) {
			self::$users[ $role ] = self::insert_user(
				array(
					'user_login' => "ic-permissions-$role",
					'user_pass'  => 'password',
					'user_email' => "ic-permissions-$role@example.org",
					'role'       => $role,
				)
			);
		}
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		foreach ( self::$users as $user ) {
			wp_delete_user( $user );
		}
	}

	#[After]
	protected function delete_posts(): void {
		foreach ( $this->posts as $post ) {
			wp_delete_post( $post, true );
		}
		wp_set_current_user( 0 );
	}

	public function test_an_author_sees_their_own_comment_and_others_need_the_see_capability(): void {
		$post    = $this->post( 'author' );
		$comment = $this->comment( $post, 'author' );

		self::assertTrue( user_can( self::$users['author'], 'see_tiparna_internal_comment', $comment ) );
		self::assertTrue( user_can( self::$users['editor'], 'see_tiparna_internal_comment', $comment ) );
		self::assertTrue( user_can( self::$users['administrator'], 'see_tiparna_internal_comment', $comment ) );
		self::assertFalse( user_can( self::$users['subscriber'], 'see_tiparna_internal_comment', $comment ) );
	}

	public function test_reading_a_comment_needs_access_to_edit_its_post(): void {
		$comment = $this->comment( $this->post( 'administrator' ), 'administrator' );

		self::assertFalse( user_can( self::$users['author'], 'see_tiparna_internal_comment', $comment ) );
		self::assertTrue( user_can( self::$users['editor'], 'see_tiparna_internal_comment', $comment ) );
	}

	public function test_editing_and_trashing_follow_v1s_own_and_others_capabilities(): void {
		$post   = $this->post( 'author' );
		$own    = $this->comment( $post, 'author' );
		$others = $this->comment( $post, 'administrator' );

		self::assertFalse( user_can( self::$users['author'], 'edit_tiparna_internal_comment', $own ) );
		self::assertFalse( user_can( self::$users['author'], 'trash_tiparna_internal_comment', $own ) );
		get_role( 'author' )?->add_cap( Capabilities::EDIT );
		get_role( 'author' )?->add_cap( Capabilities::TRASH );
		try {
			self::assertTrue( user_can( self::$users['author'], 'edit_tiparna_internal_comment', $own ) );
			self::assertTrue( user_can( self::$users['author'], 'trash_tiparna_internal_comment', $own ) );
			self::assertFalse( user_can( self::$users['author'], 'edit_tiparna_internal_comment', $others ) );
			self::assertFalse( user_can( self::$users['author'], 'trash_tiparna_internal_comment', $others ) );
		} finally {
			get_role( 'author' )?->remove_cap( Capabilities::EDIT );
			get_role( 'author' )?->remove_cap( Capabilities::TRASH );
		}
		self::assertTrue( user_can( self::$users['administrator'], 'edit_tiparna_internal_comment', $own ) );
		self::assertTrue( user_can( self::$users['administrator'], 'trash_tiparna_internal_comment', $own ) );
	}

	// Core's comment screens and REST API check edit_comment for every change to a comment.
	public function test_editing_an_internal_comment_through_core_needs_the_edit_capability(): void {
		$post     = $this->post( 'author' );
		$internal = $this->comment( $post, 'author' );
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $post ) );

		self::assertTrue( user_can( self::$users['editor'], 'edit_comment', $public ) );
		self::assertFalse( user_can( self::$users['editor'], 'edit_comment', $internal ) );
		self::assertTrue( user_can( self::$users['administrator'], 'edit_comment', $internal ) );
	}

	// Core trashes, deletes, restores and moderates a comment on edit_comment alone, so it asks for both capabilities, while the meta box asks for each on its own.
	public function test_core_changes_to_an_internal_comment_need_the_edit_and_the_trash_capability(): void {
		$internal = $this->comment( $this->post( 'author' ), 'author' );
		$editor   = get_role( 'editor' );
		$editor?->add_cap( Capabilities::EDIT_OTHERS );

		try {
			$edit_only = array(
				user_can( self::$users['editor'], 'edit_tiparna_internal_comment', $internal ),
				user_can( self::$users['editor'], 'trash_tiparna_internal_comment', $internal ),
				user_can( self::$users['editor'], 'edit_comment', $internal ),
			);
			$editor?->add_cap( Capabilities::TRASH_OTHERS );
			$both = user_can( self::$users['editor'], 'edit_comment', $internal );
		} finally {
			$editor?->remove_cap( Capabilities::EDIT_OTHERS );
			$editor?->remove_cap( Capabilities::TRASH_OTHERS );
		}

		self::assertSame( array( true, false, false ), $edit_only );
		self::assertTrue( $both );
	}

	// The plugin's safeguard refuses core's actions on an internal comment unless the booted plugin relaxes it with an explicit false.
	public function test_core_actions_on_an_internal_comment_follow_the_plugin_only_while_it_relaxes_its_safeguard(): void {
		$post     = $this->post( 'administrator' );
		$internal = $this->comment( $post, 'administrator' );
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $post ) );
		$relaxed  = user_can( self::$users['administrator'], 'edit_comment', $internal );
		add_filter( 'internal_comments/core_comment_actions/should_restrict', '__return_true', 20 );

		try {
			$restricted = user_can( self::$users['administrator'], 'edit_comment', $internal );
			$other      = user_can( self::$users['administrator'], 'edit_comment', $public );
		} finally {
			remove_filter( 'internal_comments/core_comment_actions/should_restrict', '__return_true', 20 );
		}

		self::assertTrue( $relaxed );
		self::assertFalse( $restricted );
		self::assertTrue( $other );
	}

	// Core reads an empty id as the comment of the current loop, so the plugin maps that comment too.
	public function test_an_empty_id_maps_the_internal_comment_of_the_current_loop(): void {
		$comment  = $this->comment( $this->post( 'administrator' ), 'administrator' );
		$previous = $GLOBALS['comment'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Stands in for the comment loop.
		$GLOBALS['comment'] = get_comment( $comment );

		try {
			$editor        = \array_map( static fn ( mixed $id ): bool => user_can( self::$users['editor'], 'edit_comment', $id ), array( 0, '', false, array() ) );
			$administrator = user_can( self::$users['administrator'], 'edit_comment', 0 );
		} finally {
			$GLOBALS['comment'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the loop.
		}

		self::assertSame( array( false, false, false, false ), $editor );
		self::assertTrue( $administrator );
	}

	// The edit form starts from the comment's stored text, so editing someone else's comment needs seeing it.
	public function test_editing_another_users_comment_needs_seeing_it(): void {
		$comment = $this->comment( $this->post( 'administrator' ), 'administrator' );
		get_role( 'editor' )?->add_cap( Capabilities::EDIT_OTHERS );
		get_role( 'editor' )?->remove_cap( Capabilities::SEE );

		try {
			$without = user_can( self::$users['editor'], 'edit_tiparna_internal_comment', $comment );
			get_role( 'editor' )?->add_cap( Capabilities::SEE );
			$with = user_can( self::$users['editor'], 'edit_tiparna_internal_comment', $comment );
		} finally {
			get_role( 'editor' )?->add_cap( Capabilities::SEE );
			get_role( 'editor' )?->remove_cap( Capabilities::EDIT_OTHERS );
		}

		self::assertFalse( $without );
		self::assertTrue( $with );
	}

	public function test_the_meta_capabilities_refuse_a_comment_that_is_not_internal(): void {
		$public = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post( 'administrator' ) ) );

		foreach ( array( 'see', 'edit', 'trash' ) as $action ) {
			self::assertFalse( user_can( self::$users['administrator'], "{$action}_tiparna_internal_comment", $public ) );
			self::assertFalse( user_can( self::$users['administrator'], "{$action}_tiparna_internal_comment", \PHP_INT_MAX ) );
		}
	}

	public function test_a_private_thread_is_seen_by_its_authors_and_holders_of_the_private_capability(): void {
		$post    = $this->post( 'author' );
		$private = $this->comment( $post, 'author', array( 'comment_meta' => array( Comments::META_PRIVATE => 'yes' ) ) );
		$reply   = $this->comment( $post, 'administrator', array( 'comment_parent' => $private ) );

		self::assertTrue( user_can( self::$users['author'], 'see_tiparna_internal_comment', $private ) );
		self::assertTrue( user_can( self::$users['author'], 'see_tiparna_internal_comment', $reply ) );
		self::assertTrue( user_can( self::$users['administrator'], 'see_tiparna_internal_comment', $private ) );
		self::assertFalse( user_can( self::$users['editor'], 'see_tiparna_internal_comment', $private ) );
		self::assertFalse( user_can( self::$users['editor'], 'see_tiparna_internal_comment', $reply ) );
	}

	public function test_the_comments_a_user_reads_leave_out_the_ones_they_cannot_see(): void {
		$post    = $this->post( 'author' );
		$open    = $this->comment( $post, 'author' );
		$private = $this->comment( $post, 'author', array( 'comment_meta' => array( Comments::META_PRIVATE => 'yes' ) ) );
		$ids     = static fn ( array $comments ): array => \array_map( static fn ( \Tiparna_Internal_Comment $comment ): int => (int) $comment->comment_ID, \array_values( $comments ) );

		wp_set_current_user( self::$users['editor'] );
		self::assertSame( array( $open ), $ids( tiparna_ic_get_internal_comments( $post ) ) );
		self::assertEqualsCanonicalizing( array( $open, $private ), $ids( tiparna_ic_get_internal_comments( $post, array(), true ) ) );
		wp_set_current_user( self::$users['author'] );
		self::assertEqualsCanonicalizing( array( $open, $private ), $ids( tiparna_ic_get_internal_comments( $post ) ) );
	}

	public function test_the_rest_api_shows_an_internal_comment_only_to_who_can_edit_it(): void {
		$comment = $this->comment( $this->post( 'administrator' ), 'administrator' );

		self::assertSame( 401, rest_do_request( new \WP_REST_Request( 'GET', "/wp/v2/comments/$comment" ) )->get_status() );
		wp_set_current_user( self::$users['editor'] );
		self::assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', "/wp/v2/comments/$comment" ) )->get_status() );
		wp_set_current_user( self::$users['administrator'] );
		self::assertSame( 200, rest_do_request( new \WP_REST_Request( 'GET', "/wp/v2/comments/$comment" ) )->get_status() );
	}

	// Core's REST API lets any user who moderates comments update or delete one, without asking about the comment itself.
	public function test_core_rest_writes_to_an_internal_comment_need_the_plugins_capabilities(): void {
		$private = $this->comment(
			$this->post( 'administrator' ),
			'administrator',
			array(
				'comment_content' => 'Secret',
				'comment_meta'    => array( Comments::META_PRIVATE => 'yes' ),
			)
		);
		wp_set_current_user( self::$users['editor'] );

		$update = new \WP_REST_Request( 'PUT', "/wp/v2/comments/$private" );
		$update->set_param( 'author_name', 'probe' );
		$updated = rest_do_request( $update );
		$deleted = rest_do_request( new \WP_REST_Request( 'DELETE', "/wp/v2/comments/$private" ) );

		self::assertSame( 403, $updated->get_status() );
		self::assertStringNotContainsString( 'Secret', (string) wp_json_encode( $updated->get_data() ) );
		self::assertSame( 403, $deleted->get_status() );
		self::assertSame( Comments::STATUS, get_comment( $private )?->comment_approved );
		wp_set_current_user( self::$users['administrator'] );
		$update->set_param( 'content', 'Rewritten' );
		self::assertSame( 200, rest_do_request( $update )->get_status() );
	}

	// WordPress hands the replies of a deleted comment to its parent, which would drop the privacy they took from it.
	public function test_the_replies_of_a_deleted_private_comment_stay_private(): void {
		$post    = $this->post( 'author' );
		$private = $this->comment( $post, 'administrator', array( 'comment_meta' => array( Comments::META_PRIVATE => 'yes' ) ) );
		$reply   = $this->comment( $post, 'administrator', array( 'comment_parent' => $private ) );
		wp_set_current_user( self::$users['editor'] ); // A signed-in user who may not change the reply's privacy deletes the comment.

		self::assertTrue( wp_delete_comment( $private, true ) );

		self::assertSame( '0', get_comment( $reply )?->comment_parent );
		self::assertTrue( tiparna_ic_is_private_comment( $reply ) );
		self::assertFalse( user_can( self::$users['editor'], 'see_tiparna_internal_comment', $reply ) );
	}

	// The REST server takes a query's id over the route's and matches routes regardless of letter case.
	public function test_core_rest_writes_are_checked_on_the_comment_core_acts_on(): void {
		$post    = $this->post( 'administrator' );
		$private = $this->comment( $post, 'administrator', array( 'comment_meta' => array( Comments::META_PRIVATE => 'yes' ) ) );
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $post ) );
		wp_set_current_user( self::$users['editor'] );

		$overridden = new \WP_REST_Request( 'DELETE', "/wp/v2/comments/$public" );
		$overridden->set_query_params(
			array(
				'id'    => $private,
				'force' => true,
			)
		);
		$cased = new \WP_REST_Request( 'DELETE', "/wp/v2/Comments/$private" );
		$cased->set_query_params( array( 'force' => true ) );

		self::assertSame( 403, rest_do_request( $overridden )->get_status() );
		self::assertSame( 403, rest_do_request( $cased )->get_status() );
		self::assertInstanceOf( \WP_Comment::class, get_comment( $private ) );
	}

	// Core lets a comment's author read it before it asks about the comment's post.
	public function test_core_rest_reads_of_an_internal_comment_need_the_see_capability(): void {
		$post    = $this->post( 'author' );
		$comment = $this->comment( $post, 'author', array( 'comment_content' => 'Mine' ) );
		wp_update_post(
			array(
				'ID'          => $post,
				'post_author' => self::$users['administrator'],
			)
		);
		wp_set_current_user( self::$users['author'] );

		$listed = new \WP_REST_Request( 'GET', '/wp/v2/comments' );
		$listed->set_query_params(
			array(
				'post'   => $post,
				'type'   => Comments::TYPE,
				'status' => Comments::STATUS,
			)
		);

		self::assertFalse( user_can( self::$users['author'], 'see_tiparna_internal_comment', $comment ) );
		self::assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', "/wp/v2/comments/$comment" ) )->get_status() );
		self::assertSame( array(), wp_list_pluck( (array) rest_do_request( $listed )->get_data(), 'id' ) );
	}

	// Core's reply action takes the comment's type and parent from the request, and drops a parent under the internal status, so a reply would land top-level and not private.
	public function test_core_replies_post_no_internal_comment_whoever_asks(): void {
		$post    = $this->post( 'administrator' );
		$stop    = static function (): callable {
			return static function ( mixed $message ): void {
				throw new \RuntimeException( 'Refused: ' . \print_r( $message, true ) );
			};
		};
		$refuse  = function ( string $type, int $parent_id = 0 ) use ( $post ): bool {
			$_POST = array(
				'comment_post_ID' => (string) $post,
				'comment_ID'      => (string) $parent_id,
				'comment_type'    => $type,
				'content'         => 'Reply',
			);
			try {
				do_action( 'wp_ajax_replyto-comment' );
			} catch ( \RuntimeException ) {
				return true;
			} finally {
				$_POST = array();
			}

			return false;
		};
		$parent  = $this->comment( $post, 'administrator' );
		$private = $this->comment( $post, 'administrator', array( 'comment_meta' => array( Comments::META_PRIVATE => 'yes' ) ) );
		$plain   = (int) wp_insert_comment( array( 'comment_post_ID' => $post ) );
		// WooCommerce's handler for product reviews refuses a request without its nonce, and the hook object is shared, so its callbacks are kept to add back.
		$woocommerce = $GLOBALS['wp_filter']['wp_ajax_replyto-comment']->callbacks[-1] ?? array();
		remove_all_actions( 'wp_ajax_replyto-comment', -1 );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $stop );
		wp_set_current_user( self::$users['administrator'] );

		try {
			$refused = array(
				'internal'                 => $refuse( Comments::TYPE ),
				'internal-cased'           => $refuse( ' Tiparna_Internal ' ),
				'internal-reply'           => $refuse( Comments::TYPE, $parent ),
				'internal-reply-private'   => $refuse( Comments::TYPE, $private ),
				'public-reply-to-internal' => $refuse( 'comment', $parent ),
				'internal-reply-to-plain'  => $refuse( Comments::TYPE, $plain ),
				'public'                   => $refuse( 'comment' ),
				'public-reply'             => $refuse( 'comment', $plain ),
			);
		} finally {
			foreach ( $woocommerce as $callback ) {
				add_action( 'wp_ajax_replyto-comment', $callback['function'], -1, $callback['accepted_args'] );
			}
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $stop );
		}

		self::assertSame(
			array(
				'internal'                 => true,
				'internal-cased'           => true,
				'internal-reply'           => true,
				'internal-reply-private'   => true,
				'public-reply-to-internal' => true,
				'internal-reply-to-plain'  => true,
				'public'                   => false,
				'public-reply'             => false,
			),
			$refused
		);
	}

	protected function post( string $role ): int {
		$post          = (int) wp_insert_post(
			array(
				'post_title'  => 'Permissions',
				'post_status' => 'publish',
				'post_author' => self::$users[ $role ],
			)
		);
		$this->posts[] = $post;
		return $post;
	}

	protected function comment( int $post, string $role, array $args = array() ): int {
		return (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $post ) + $args, get_user_by( 'id', self::$users[ $role ] ) ?: null );
	}
}
