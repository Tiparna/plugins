<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Tests\Support\CreatesUsersTrait;
use Tiparna\InternalComments\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class CommentsTest extends TestCase {
	use CreatesUsersTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_ic_post_types' );

	protected int $post;

	protected int $admin;

	#[Before]
	protected function create_post(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$this->admin = self::create_user( 'ic-comments-admin', 'administrator', array( 'display_name' => 'Comments Admin' ) );
		wp_set_current_user( $this->admin );
		$this->post = (int) wp_insert_post(
			array(
				'post_title'  => 'Comments',
				'post_status' => 'publish',
			)
		);
	}

	#[After]
	protected function delete_post(): void {
		wp_delete_post( $this->post, true );
		wp_set_current_user( 0 );
		wp_delete_user( $this->admin );
	}

	public function test_an_internal_comment_takes_the_plugins_type_and_status_and_its_author(): void {
		$id = tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_content' => 'A back\\slashed note',
			)
		);

		$comment = get_comment( (int) $id );
		self::assertInstanceOf( \WP_Comment::class, $comment );
		self::assertSame( 'tiparna_internal', $comment->comment_type );
		self::assertSame( 'tiparna_internal', $comment->comment_approved );
		self::assertSame( 'A back\\slashed note', $comment->comment_content );
		self::assertSame( (string) $this->admin, $comment->user_id );
		self::assertSame( 'Comments Admin', $comment->comment_author );
		self::assertSame( 'ic-comments-admin@example.org', $comment->comment_author_email );
	}

	public function test_the_creation_data_passes_v1s_filter_then_the_v2_filter(): void {
		$seen = array();
		$v1   = static function ( array $data ) use ( &$seen ): array {
			$seen[] = 'v1';
			return array( 'comment_content' => 'v1' ) + $data;
		};
		$v2   = static function ( array $data ) use ( &$seen ): array {
			$seen[]                  = 'v2:' . $data['comment_content'];
			$data['comment_content'] = 'v2';

			return $data;
		};
		add_filter( 'internal_comments/create_comment_data', $v1 );
		add_filter( 'internal_comments/internal_comment/creation_data', $v2 );

		try {
			$id = tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) );
		} finally {
			remove_filter( 'internal_comments/create_comment_data', $v1 );
			remove_filter( 'internal_comments/internal_comment/creation_data', $v2 );
		}

		self::assertSame( array( 'v1', 'v2:v1' ), $seen );
		self::assertSame( 'v2', get_comment( (int) $id )?->comment_content );
		self::assertSame( array( array( 'internal_comments/create_comment_data', 'internal_comments/internal_comment/creation_data' ) ), $this->deprecated );
	}

	// WordPress stores a comment without a type as an ordinary, approved one, which every visitor of the post reads.
	public function test_a_creation_filter_that_drops_the_type_stores_nothing(): void {
		global $wpdb;
		$callbacks = array(
			static fn (): null => null,
			static fn ( array $data ): array => \array_intersect_key( $data, \array_flip( array( 'comment_post_ID', 'comment_content' ) ) ),
		);
		$count     = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->comments ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Counts a comment on any post.
		$before    = $count();

		$created = array();
		foreach ( $callbacks as $callback ) {
			add_filter( 'internal_comments/internal_comment/creation_data', $callback );
			try {
				$created[] = tiparna_ic_create_internal_comment(
					array(
						'comment_post_ID' => $this->post,
						'comment_content' => 'Secret',
					)
				);
			} finally {
				remove_filter( 'internal_comments/internal_comment/creation_data', $callback );
			}
		}

		self::assertSame( array( 'tiparna_ic_invalid_type', 'tiparna_ic_invalid_type' ), self::get_codes( $created ) );
		self::assertSame( $before, $count() );
	}

	public function test_a_comment_reads_as_internal_by_its_type(): void {
		$internal = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) );
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		self::assertTrue( tiparna_ic_is_internal_comment( $internal ) );
		self::assertTrue( tiparna_ic_is_internal_comment( get_comment( $internal ) ) );
		self::assertTrue( tiparna_ic_is_internal_comment( array( 'comment_ID' => $internal ) ) );
		self::assertFalse( tiparna_ic_is_internal_comment( $public ) );
		self::assertNull( tiparna_ic_is_internal_comment( 0 ) );
		self::assertNull( tiparna_ic_is_internal_comment( \PHP_INT_MAX ) );
		self::assertSame( $internal, (int) tiparna_ic_get_internal_comment( (string) $internal )?->comment_ID );
		self::assertNull( tiparna_ic_get_internal_comment( $public ) );
		self::assertNull( tiparna_ic_get_internal_comment( \PHP_INT_MAX ) );
	}

	public function test_a_post_supports_internal_comments_when_its_type_is_selected(): void {
		update_option( 'tiparna_ic_post_types', array( 'page' ) );
		self::assertFalse( tiparna_ic_is_selected_post_type( $this->post ) );

		update_option( 'tiparna_ic_post_types', array( 'post' ) );
		self::assertTrue( tiparna_ic_is_selected_post_type( $this->post ) );
	}

	public function test_the_internal_comments_of_a_post_read_threaded_as_models(): void {
		$parent = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) );
		$reply  = (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_parent'  => $parent,
			)
		);
		wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		$comments = tiparna_ic_get_internal_comments( $this->post );

		self::assertCount( 1, $comments );
		self::assertInstanceOf( \Tiparna_IC_Comment::class, $comments[0] );
		self::assertSame( (string) $parent, $comments[0]->comment_ID );
		self::assertSame( array( (string) $reply ), \array_map( static fn ( \WP_Comment $child ): string => $child->comment_ID, \array_values( $comments[0]->get_children() ) ) );
		self::assertCount( 2, tiparna_ic_get_internal_comments( $this->post, array( 'hierarchical' => false ) ) );
	}

	public function test_the_model_wraps_only_internal_comments(): void {
		$internal = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) );
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		$model = new \Tiparna_IC_Comment( $internal );

		self::assertSame( (string) $internal, $model->comment_ID );
		self::assertNull( $model->not_a_property );
		self::assertTrue( $model->is_author() );
		self::assertTrue( $model->can_see() );
		self::assertTrue( $model->can_edit() );
		self::assertTrue( $model->can_trash() );
		self::assertTrue( $model->can_edit_author() );
		self::assertStringContainsString( "c=$internal", (string) $model->get_edit_comment_link() );
		$this->expectException( \InvalidArgumentException::class );
		new \Tiparna_IC_Comment( $public );
	}

	public function test_the_model_answers_for_the_user_it_is_asked_about(): void {
		$model    = new \Tiparna_IC_Comment( (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) ) );
		$stranger = self::create_user( 'ic-comments-stranger', 'subscriber' );
		$ask      = static fn ( ?int $user ): array => array( $model->is_author( $user ), $model->can_see( $user ), $model->can_edit( $user ), $model->can_trash( $user ), $model->can_edit_author( $user ) );

		$of_stranger = $ask( $stranger );
		wp_set_current_user( $stranger );
		$of_admin = $ask( $this->admin );
		wp_set_current_user( 0 );
		$authorless = new \Tiparna_IC_Comment( (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) ) );
		$of_visitor = $authorless->is_author();
		wp_delete_user( $stranger );

		self::assertSame( \array_fill( 0, 5, false ), $of_stranger );
		self::assertSame( \array_fill( 0, 5, true ), $of_admin );
		self::assertFalse( $of_visitor );
	}

	// An access manager adds capabilities to the current user's object alone, while WordPress reads a user it is asked about by id from the database.
	public function test_the_model_counts_the_capabilities_added_to_the_current_user_at_run_time(): void {
		$author = self::create_user( 'ic-comments-author', 'subscriber' ); // WooCommerce lets nobody but an administrator edit an administrator's profile.
		$user   = self::create_user( 'ic-comments-run-time', 'subscriber' );
		$model  = new \Tiparna_IC_Comment( (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ), get_userdata( $author ) ?: null ) );
		$ask    = static fn ( ?int $user_id ): array => array( $model->can_see( $user_id ), $model->can_edit( $user_id ), $model->can_trash( $user_id ), $model->can_edit_author( $user_id ) );

		wp_set_current_user( $user );
		wp_get_current_user()->allcaps += get_userdata( $this->admin )->allcaps;

		$of_current = $ask( null );
		$of_id      = $ask( $user );
		wp_delete_user( $user );
		wp_delete_user( $author );

		self::assertSame( \array_fill( 0, 4, true ), $of_current );
		self::assertSame( \array_fill( 0, 4, false ), $of_id );
	}

	public function test_a_trashed_posts_internal_comments_read_from_its_trash_meta(): void {
		$internal = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) );
		wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		wp_trash_post( $this->post );

		self::assertSame( array( (string) $internal ), \array_map( static fn ( \Tiparna_IC_Comment $comment ): string => $comment->comment_ID, \array_values( tiparna_ic_get_internal_comments_from_trash_meta( $this->post ) ) ) );

		$statuses              = get_post_meta( $this->post, '_wp_trash_meta_comments_status', true );
		$statuses[ $internal ] = '1'; // v1 stored internal comments approved.
		update_post_meta( $this->post, '_wp_trash_meta_comments_status', $statuses );
		self::assertCount( 1, tiparna_ic_get_internal_comments_from_trash_meta( $this->post ) );
	}

	public function test_a_comment_is_private_by_its_meta_or_any_ancestors(): void {
		$private = (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_meta'    => array( '_tiparna_ic_is_private' => 'yes' ),
			)
		);
		$reply   = (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_parent'  => $private,
			)
		);
		$open    = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $this->post ) );

		self::assertTrue( tiparna_ic_is_private_comment( $private ) );
		self::assertTrue( tiparna_ic_is_private_comment( $reply ) );
		self::assertFalse( tiparna_ic_is_private_comment( $open ) );
		self::assertNull( tiparna_ic_is_private_comment( (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) ) ) );
	}

	// A threaded read fills each comment's replies from the query, so a reply the reader cannot see is left out of its parent's.
	public function test_a_threaded_read_leaves_out_the_replies_the_reader_cannot_see(): void {
		$open   = $this->comment();
		$hidden = $this->comment(
			array(
				'comment_parent' => $open,
				'comment_meta'   => array( Comments::META_PRIVATE => 'yes' ),
			)
		);
		$this->comment( array( 'comment_parent' => $hidden ) );
		$shown  = $this->comment( array( 'comment_parent' => $open ) );
		$editor = self::create_user( 'ic-comments-editor', 'editor' );
		$ids    = static fn ( array $comments ): array => \array_map( static fn ( object $comment ): string => $comment->comment_ID, \array_values( $comments ) );

		try {
			wp_set_current_user( $editor );
			$read = tiparna_ic_get_internal_comments( $this->post );
			$all  = tiparna_ic_get_internal_comments( $this->post, array(), true );
		} finally {
			wp_set_current_user( $this->admin );
			wp_delete_user( $editor );
		}

		self::assertSame( array( (string) $open ), $ids( $read ) );
		self::assertSame( array( (string) $shown ), $ids( $read[0]->get_children() ) );
		self::assertEqualsCanonicalizing( array( (string) $hidden, (string) $shown ), $ids( $all[0]->get_children() ) ); // WordPress orders replies by their second alone.
	}

	public function test_trashing_an_internal_comment_trashes_its_replies_and_restoring_it_restores_them(): void {
		$parent = $this->comment();
		$reply  = $this->comment( array( 'comment_parent' => $parent ) );
		$nested = $this->comment( array( 'comment_parent' => $reply ) );
		$public = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$answer = (int) wp_insert_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_parent'  => $public,
			)
		);
		$status = static fn ( int $comment ): ?string => get_comment( $comment )?->comment_approved;

		wp_trash_comment( $parent );
		wp_trash_comment( $public );
		$trashed = array( $status( $reply ), $status( $nested ), $status( $answer ) );
		wp_untrash_comment( $parent );

		self::assertSame( array( 'trash', 'trash', '1' ), $trashed );
		self::assertSame( array( Comments::STATUS, Comments::STATUS, Comments::STATUS ), array( $status( $parent ), $status( $reply ), $status( $nested ) ) );
	}

	// WordPress stores a comment's meta after the comment and reports no failure of it, so a private comment would otherwise be stored for every reader.
	public function test_a_comment_whose_private_flag_is_refused_is_not_stored(): void {
		$refuse = static fn ( mixed $check, int $comment, string $key ): mixed => Comments::META_PRIVATE === $key ? false : $check;
		add_filter( 'add_comment_metadata', $refuse, 10, 3 );

		try {
			$private = tiparna_ic_create_internal_comment(
				array(
					'comment_post_ID' => $this->post,
					'comment_content' => 'Meant private',
					'comment_meta'    => array( Comments::META_PRIVATE => 'yes' ),
				)
			);
			$public  = tiparna_ic_create_internal_comment(
				array(
					'comment_post_ID' => $this->post,
					'comment_content' => 'Meant public',
					'comment_meta'    => array( Comments::META_PRIVATE => 'no' ),
				)
			);
		} finally {
			remove_filter( 'add_comment_metadata', $refuse );
		}

		self::assertSame( array( 'tiparna_ic_privacy_not_stored' ), self::get_codes( array( $private ) ) );
		self::assertIsInt( $public );
		$stored = get_comments(
			array(
				'post_id' => $this->post,
				'type'    => Comments::TYPE,
				'status'  => 'any',
			)
		);
		self::assertSame( array( 'Meant public' ), wp_list_pluck( $stored, 'comment_content' ) );
	}

	// A reply under anything but an internal comment of its own post shows in no thread and takes its privacy from that parent, while '' and false mean no parent.
	public function test_a_reply_is_stored_only_under_an_internal_comment_of_its_own_post(): void {
		$parent    = $this->comment();
		$public    = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$page      = (int) wp_insert_post(
			array(
				'post_title'  => 'Elsewhere',
				'post_status' => 'publish',
				'post_type'   => 'page',
			)
		);
		$elsewhere = (int) tiparna_ic_create_internal_comment( array( 'comment_post_ID' => $page ) );
		$moves     = static fn ( array $data ): array => array( 'comment_parent' => $elsewhere ) + $data;

		try {
			$replies = array();
			foreach ( array( $parent, '', false, $public, $elsewhere, \PHP_INT_MAX, 'abc', array() ) as $parent_id ) {
				$replies[] = tiparna_ic_create_internal_comment(
					array(
						'comment_post_ID' => $this->post,
						'comment_parent'  => $parent_id,
					)
				);
			}

			add_filter( 'internal_comments/internal_comment/creation_data', $moves );
			$replies[] = tiparna_ic_create_internal_comment(
				array(
					'comment_post_ID' => $this->post,
					'comment_parent'  => $parent,
				)
			);
		} finally {
			remove_filter( 'internal_comments/internal_comment/creation_data', $moves );
			wp_delete_post( $page, true );
		}

		self::assertContainsOnlyInt( \array_slice( $replies, 0, 3 ) );
		self::assertSame( \array_fill( 0, 6, 'tiparna_ic_invalid_parent' ), self::get_codes( \array_slice( $replies, 3 ) ) );
		$stored = get_comments(
			array(
				'post_id' => $this->post,
				'type'    => Comments::TYPE,
				'status'  => 'any',
				'orderby' => 'comment_ID',
				'order'   => 'ASC',
			)
		);
		self::assertSame( array( '0', (string) $parent, '0', '0' ), wp_list_pluck( $stored, 'comment_parent' ) );
	}

	public function test_the_model_returns_a_comments_earlier_versions_newest_first(): void {
		$comment = $this->comment( array( 'comment_content' => 'First' ) );
		$model   = new \Tiparna_IC_Comment( $comment );
		self::assertSame( array(), $model->get_revisions() );

		foreach ( array( 'Second', 'Third' ) as $content ) {
			wp_update_comment(
				array(
					'comment_ID'      => $comment,
					'comment_content' => $content,
				)
			);
		}

		add_comment_meta( $comment, '_tiparna_ic_change_id', 'malformed' );
		$revisions = new \Tiparna_IC_Comment( $comment )->get_revisions();

		self::assertSame( array( 'Second', 'First' ), \array_column( $revisions, 'content' ) );
		self::assertSame( array( $this->admin, $this->admin ), \array_column( $revisions, 'user_id' ) );
		foreach ( $revisions as $revision ) {
			self::assertIsInt( $revision['time'] );
			self::assertEqualsWithDelta( \time(), $revision['time'], 60 );
		}
	}

	// v1 led an internal comment's link to the meta box on its post's edit screen, where the comment shows.
	public function test_an_internal_comments_link_leads_to_its_posts_edit_screen(): void {
		$comment = $this->comment();
		$reply   = $this->comment( array( 'comment_parent' => $comment ) );
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$edit    = (string) get_edit_post_link( $this->post, 'url' );

		self::assertSame( "$edit#comment-$comment", get_comment_link( $comment ) );
		self::assertSame( "$edit#reply-$reply", get_comment_link( $reply ) );
		self::assertStringStartsWith( (string) get_permalink( $this->post ), get_comment_link( $public ) );
	}

	public function test_an_internal_comments_link_leads_to_its_posts_edit_screen_after_a_callback_that_returns_nothing(): void {
		$comment         = $this->comment();
		$returns_nothing = static function (): void {};
		add_filter( 'get_comment_link', $returns_nothing, 9 );

		try {
			self::assertSame( get_edit_post_link( $this->post, 'url' ) . "#comment-$comment", get_comment_link( $comment ) );
		} finally {
			remove_filter( 'get_comment_link', $returns_nothing, 9 );
		}
	}

	protected static function get_codes( array $results ): array {
		return \array_map( static fn ( mixed $result ): mixed => $result instanceof \WP_Error ? $result->get_error_code() : $result, $results );
	}

	protected function comment( array $args = array() ): int {
		return (int) tiparna_ic_create_internal_comment( $args + array( 'comment_post_ID' => $this->post ) );
	}
}
