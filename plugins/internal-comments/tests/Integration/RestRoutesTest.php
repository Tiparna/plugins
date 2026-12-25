<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\RestRoutes;
use Tiparna\InternalComments\Tests\Support\CreatesUsersTrait;
use Tiparna\InternalComments\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;

#[CoversClass( RestRoutes::class )]
final class RestRoutesTest extends TestCase {
	use CreatesUsersTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled' );

	protected int $post;

	protected int $page;

	protected array $seen = array();

	// WordPress reports a deprecated hook only when something listens on it.
	protected const array V1_HOOKS = array(
		'internal_comments/ajax/before_insert_comment',
		'internal_comments/ajax/update_internal_comment_data',
		'internal_comments/ajax/before_update_comment',
		'internal_comments/ajax/before_trash_comment',
	);

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::create_users( 'ic-rest', 'administrator', 'editor', 'author', 'subscriber' );
	}

	#[Before]
	protected function create_posts(): void {
		update_option( 'tiparna_ic_post_types', array( 'post' ) );
		update_option( 'tiparna_ic_private_comments_enabled', 'yes' );
		foreach ( array( 'post', 'page' ) as $type ) {
			$this->$type = (int) wp_insert_post(
				array(
					'post_title'  => 'Rest',
					'post_type'   => $type,
					'post_status' => 'publish',
					'post_author' => self::$users['administrator'],
				)
			);
		}

		$this->listen_on( ...self::V1_HOOKS );
	}

	#[After]
	protected function delete_posts(): void {
		wp_delete_post( $this->post, true );
		wp_delete_post( $this->page, true );
		wp_set_current_user( 0 );
	}

	public function record_deprecation( string $name, string $replacement ): void {
		$this->seen[] = "deprecated:$name";
	}

	public function test_posting_a_comment_stores_its_text_and_answers_with_the_list(): void {
		$recorder = function ( int $post_id ): void {
			$this->seen[] = "before:$post_id";
		};
		add_action( 'internal_comments/internal_comment/before_insert', $recorder );

		try {
			$response = $this->create( 'administrator', $this->post, array( 'content' => "<b>Bold</b> line\nnext" ) );
		} finally {
			remove_action( 'internal_comments/internal_comment/before_insert', $recorder );
		}

		$comments = $this->stored_comments();
		self::assertSame( 201, $response->get_status() );
		self::assertSame( array( "Bold line\nnext" ), \array_column( $comments, 'comment_content' ) );
		self::assertFalse( tiparna_ic_is_private_comment( $comments[0] ), 'A comment is private only when the request says so.' );
		self::assertStringContainsString( 'Bold line', $response->get_data()['html'] ?? '' );
		self::assertSame( array( 'deprecated:internal_comments/ajax/before_insert_comment', "before:$this->post" ), $this->seen );
	}

	public function test_a_reply_names_an_internal_comment_of_the_same_post(): void {
		$parent    = $this->comment( 'Parent' );
		$public    = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$elsewhere = $this->comment( 'Elsewhere', array(), $this->page );

		self::assertSame( 201, $this->reply( $parent ) );
		self::assertSame( array( (string) $parent ), \array_column( \array_slice( $this->stored_comments(), 1 ), 'comment_parent' ) );
		foreach ( array( $public, $elsewhere, \PHP_INT_MAX ) as $invalid ) {
			self::assertSame( 400, $this->reply( $invalid ) );
		}
	}

	// The meta box shows the reason, which would otherwise read as a fault to try again.
	public function test_a_comment_the_plugin_does_not_store_is_reported_with_its_reason(): void {
		$drops_type = static fn ( array $data ): array => \array_diff_key( $data, array( 'comment_type' => null ) );
		add_filter( 'internal_comments/internal_comment/creation_data', $drops_type );

		try {
			$response = $this->create( 'administrator', $this->post, array( 'content' => 'Dropped' ) );
		} finally {
			remove_filter( 'internal_comments/internal_comment/creation_data', $drops_type );
		}

		self::assertSame( 500, $response->get_status() );
		self::assertSame( 'tiparna_ic_invalid_type', $response->as_error()?->get_error_code() );
	}

	// A request for a private comment the site no longer allows is refused rather than stored for every reader.
	public function test_a_comment_is_private_only_where_the_site_allows_it(): void {
		$allowed = $this->create( 'administrator', $this->post, $this->private_request( 'Private', true ) );
		update_option( 'tiparna_ic_private_comments_enabled', 'no' );
		$refused = $this->create( 'administrator', $this->post, $this->private_request( 'Disabled', true ) );
		$public  = $this->create( 'administrator', $this->post, $this->private_request( 'Public', false ) );

		$private = array();
		foreach ( $this->stored_comments() as $comment ) {
			$private[ $comment->comment_content ] = tiparna_ic_is_private_comment( $comment->comment_ID );
		}

		self::assertSame( 201, $allowed->get_status() );
		self::assertSame( 403, $refused->get_status() );
		self::assertSame( 'tiparna_ic_cannot_be_private', $refused->get_data()['code'] ?? null );
		self::assertStringContainsString( 'was not posted', $refused->get_data()['message'] ?? '' );
		self::assertSame( 201, $public->get_status() );
		self::assertSame(
			array(
				'Private' => true,
				'Public'  => false,
			),
			$private
		);
	}

	public function test_posting_needs_the_capability_access_to_the_post_and_a_selected_post_type(): void {
		$status = fn ( string $role, int $post, string $content = 'Denied' ): int => $this->create( $role, $post, array( 'content' => $content ) )->get_status();

		self::assertSame( 401, $status( '', $this->post ) );
		self::assertSame( 403, $status( 'subscriber', $this->post ) );
		self::assertSame( 403, $status( 'author', $this->post ) );
		self::assertSame( 403, $status( 'administrator', $this->page ) );
		self::assertSame( 403, $status( 'administrator', \PHP_INT_MAX ) );
		self::assertSame( 400, $status( 'administrator', $this->post, " \n " ) );
		self::assertSame( array(), $this->stored_comments() );
	}

	public function test_the_list_shows_the_comments_the_user_can_see(): void {
		$open    = $this->comment( 'Open' );
		$private = $this->comment( 'Hidden', array( Comments::META_PRIVATE => 'yes' ) );

		$response = $this->request( 'editor', 'GET', "/internal-comments/v1/posts/$this->post/comments" );

		self::assertSame( 200, $response->get_status() );
		self::assertStringContainsString( "comment-$open", $response->get_data()['html'] ?? '' );
		self::assertStringNotContainsString( 'Hidden', $response->get_data()['html'] ?? '' );
		self::assertStringNotContainsString( "comment-$private", $response->get_data()['html'] ?? '' );
		self::assertSame( 403, $this->request( 'subscriber', 'GET', "/internal-comments/v1/posts/$this->post/comments" )->get_status() );
	}

	public function test_editing_reads_and_replaces_the_text_of_a_comment_the_user_can_edit(): void {
		$this->comment( 'Elsewhere', array(), $this->page );
		$comment = $this->comment( "Raw\ntext" );
		$extra   = static fn ( array $extra ): array => $extra + array(
			'comment_meta'    => array( 'tiparna_ic_test' => 'merged' ),
			'comment_content' => 'Ignored',
		);
		$before  = function ( array $comment, array $data ): void {
			$this->seen[] = "before:{$data['comment_content']}";
		};
		add_filter( 'internal_comments/internal_comment/update_data', $extra );
		add_action( 'internal_comments/internal_comment/before_update', $before, 10, 2 );

		try {
			$read   = $this->request( 'administrator', 'GET', "/internal-comments/v1/comments/$comment" );
			$update = $this->request( 'administrator', 'PUT', "/internal-comments/v1/comments/$comment", array( 'content' => 'Changed' ) );
		} finally {
			remove_filter( 'internal_comments/internal_comment/update_data', $extra );
			remove_action( 'internal_comments/internal_comment/before_update', $before );
		}

		self::assertSame(
			array(
				'id'      => $comment,
				'content' => "Raw\ntext",
			),
			$read->get_data()
		);
		self::assertSame( 200, $update->get_status() );
		self::assertSame( 'Changed', get_comment( $comment )?->comment_content );
		self::assertStringContainsString( 'Changed', $update->get_data()['html'] ?? '' );
		self::assertStringNotContainsString( 'Elsewhere', $update->get_data()['html'] ?? '' );
		self::assertSame( 'merged', get_comment_meta( $comment, 'tiparna_ic_test', true ) );
		self::assertSame( array( 'deprecated:internal_comments/ajax/update_internal_comment_data', 'deprecated:internal_comments/ajax/before_update_comment', 'before:Changed' ), $this->seen );
		self::assertSame( 403, $this->request( 'editor', 'GET', "/internal-comments/v1/comments/$comment" )->get_status() );
		self::assertSame( 403, $this->request( 'editor', 'PUT', "/internal-comments/v1/comments/$comment", array( 'content' => 'Denied' ) )->get_status() );
		$empty = $this->request( 'administrator', 'PUT', "/internal-comments/v1/comments/$comment", array( 'content' => '' ) );
		self::assertSame( 400, $empty->get_status() );
		self::assertSame( 'An internal comment cannot be empty.', $empty->as_error()?->get_error_message() );
	}

	public function test_an_update_wordpress_refuses_is_reported(): void {
		$comment = $this->comment( 'Before' );
		$refuse  = static fn (): \WP_Error => new \WP_Error( 'refused' );
		add_filter( 'wp_update_comment_data', $refuse );

		try {
			$update = $this->request( 'administrator', 'PUT', "/internal-comments/v1/comments/$comment", array( 'content' => 'After' ) );
		} finally {
			remove_filter( 'wp_update_comment_data', $refuse );
		}

		self::assertSame( 500, $update->get_status() );
		self::assertSame( 'tiparna_ic_not_updated', $update->as_error()?->get_error_code() );
	}

	public function test_v1s_names_receive_the_comment_and_the_fields_v1_passed_and_add_fields(): void {
		$comment = $this->comment( 'Before' );
		$passed  = array();
		$record  = static function ( mixed ...$arguments ) use ( &$passed ): array {
			$passed[ current_filter() ] = $arguments;
			return array( 'comment_meta' => array( 'tiparna_ic_test' => 'from v1' ) );
		};
		foreach ( self::V1_HOOKS as $hook ) {
			add_filter( $hook, $record, 10, 2 );
		}

		try {
			$this->create( 'administrator', $this->post, array( 'content' => 'New' ) );
			$this->request( 'administrator', 'PUT', "/internal-comments/v1/comments/$comment", array( 'content' => 'After' ) );
			$this->request( 'administrator', 'DELETE', "/internal-comments/v1/comments/$comment" );
		} finally {
			foreach ( self::V1_HOOKS as $hook ) {
				remove_filter( $hook, $record );
			}
		}

		$data = array(
			'comment_ID'      => $comment,
			'comment_content' => 'After',
		);
		self::assertSame( array( $this->post ), $passed['internal_comments/ajax/before_insert_comment'] ?? null );
		self::assertSame( array( array(), $data ), $passed['internal_comments/ajax/update_internal_comment_data'] ?? null );
		self::assertSame( 'Before', $passed['internal_comments/ajax/before_update_comment'][0]['comment_content'] ?? null );
		self::assertSame( $data + array( 'comment_meta' => array( 'tiparna_ic_test' => 'from v1' ) ), $passed['internal_comments/ajax/before_update_comment'][1] ?? null );
		self::assertSame( (string) $comment, $passed['internal_comments/ajax/before_trash_comment'][0]['comment_ID'] ?? null );
		self::assertSame( 'from v1', get_comment_meta( $comment, 'tiparna_ic_test', true ) );
	}

	// Sites hide internal comments from a role by taking one of v1's capabilities from it, so each refuses on its own.
	public function test_each_capability_the_routes_ask_for_refuses_a_role_that_keeps_the_rest(): void {
		$comment = $this->comment( 'Admin note' );
		$private = $this->comment( 'Admin secret', array( Comments::META_PRIVATE => 'yes' ) );
		$list    = fn (): \WP_REST_Response => $this->request( 'editor', 'GET', "/internal-comments/v1/posts/$this->post/comments" );

		$unseen    = self::without( array( Capabilities::SEE ), $list );
		$unlisted  = self::without( array( Capabilities::SEE_METABOX, Capabilities::SEE_COLUMN ), $list );
		$one_place = array( self::without( array( Capabilities::SEE_METABOX ), $list )->get_status(), self::without( array( Capabilities::SEE_COLUMN ), $list )->get_status() );
		$unposted  = self::without( array( Capabilities::INSERT ), fn (): \WP_REST_Response => $this->create( 'editor', $this->post, array( 'content' => 'Posted' ) ) );
		$unprivate = self::without( array( Capabilities::INSERT_PRIVATE ), fn (): \WP_REST_Response => $this->create( 'editor', $this->post, $this->private_request( 'Private', true ) ) );

		self::assertSame( 200, $unseen->get_status() );
		self::assertStringNotContainsString( 'Admin note', $unseen->get_data()['html'] ?? '' );
		self::assertStringContainsString( 'Admin note', $list()->get_data()['html'] ?? '' );
		self::assertSame( 403, $unlisted->get_status() );
		self::assertSame( array( 200, 200 ), $one_place, 'The meta box and the quick view each read the list on their own capability.' );
		self::assertSame( 403, $unposted->get_status() );
		self::assertSame( 403, $unprivate->get_status() );
		self::assertSame( 400, $this->reply( $private, 'editor' ) );
		self::assertSame( 201, $this->reply( $comment, 'editor' ) );
	}

	// WordPress stores no comment text longer than its column, so the routes refuse it before they write anything.
	public function test_a_text_longer_than_wordpress_stores_is_refused_before_any_write(): void {
		$comment = $this->comment( 'Short' );
		$long    = \str_repeat( 'a', wp_get_comment_fields_max_lengths()['comment_content'] + 1 );

		$created = $this->create( 'administrator', $this->post, array( 'content' => $long ) );
		$updated = $this->request( 'administrator', 'PUT', "/internal-comments/v1/comments/$comment", array( 'content' => $long ) );

		self::assertSame( 400, $created->get_status() );
		self::assertSame( 'tiparna_ic_too_long', $created->as_error()?->get_error_code() );
		self::assertSame( 400, $updated->get_status() );
		self::assertSame( 'tiparna_ic_too_long', $updated->as_error()?->get_error_code() );
		self::assertCount( 1, $this->stored_comments() );
		self::assertSame( 'Short', get_comment( $comment )?->comment_content );
		self::assertSame( array(), new \Tiparna_IC_Comment( $comment )->get_revisions() );
	}

	public function test_trashing_moves_a_comment_the_user_can_trash_to_the_trash(): void {
		$comment = $this->comment( 'Trashed' );
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$before  = function ( array $comment ): void {
			$this->seen[] = "before:{$comment['comment_ID']}";
		};
		$this->comment( 'Kept' );
		$this->comment( 'Elsewhere', array(), $this->page );

		self::assertSame( 403, $this->request( 'editor', 'DELETE', "/internal-comments/v1/comments/$comment" )->get_status() );
		self::assertSame( 403, $this->request( 'administrator', 'DELETE', "/internal-comments/v1/comments/$public" )->get_status() );
		add_action( 'internal_comments/internal_comment/before_trash', $before );
		try {
			$response = $this->request( 'administrator', 'DELETE', "/internal-comments/v1/comments/$comment" );
		} finally {
			remove_action( 'internal_comments/internal_comment/before_trash', $before );
		}

		self::assertSame( 200, $response->get_status() );
		self::assertSame( 'trash', get_comment( $comment )?->comment_approved );
		self::assertStringNotContainsString( 'Trashed', $response->get_data()['html'] ?? '' );
		self::assertStringContainsString( 'Kept', $response->get_data()['html'] ?? '' );
		self::assertStringNotContainsString( 'Elsewhere', $response->get_data()['html'] ?? '' );
		self::assertSame( array( 'deprecated:internal_comments/ajax/before_trash_comment', "before:$comment" ), $this->seen );
	}

	protected function comment( string $content, array $meta = array(), int $post = 0 ): int {
		return (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => 0 === $post ? $this->post : $post,
				'comment_content' => $content,
				'comment_meta'    => $meta,
			),
			get_user_by( 'id', self::$users['administrator'] ) ?: null
		);
	}

	protected function private_request( string $content, bool $is_private ): array {
		return array(
			'content' => $content,
			'private' => $is_private,
		);
	}

	protected function create( string $role, int $post, array $params ): \WP_REST_Response {
		return $this->request( $role, 'POST', "/internal-comments/v1/posts/$post/comments", $params );
	}

	protected function reply( int $parent_id, string $role = 'administrator' ): int {
		return $this->create(
			$role,
			$this->post,
			array(
				'content' => 'Reply',
				'parent'  => $parent_id,
			)
		)->get_status();
	}

	protected function stored_comments(): array {
		return get_comments(
			array(
				'post_id' => $this->post,
				'type'    => Comments::TYPE,
				'status'  => Comments::STATUS,
				'orderby' => 'comment_ID',
				'order'   => 'ASC',
			)
		);
	}

	protected function request( string $role, string $method, string $route, array $params = array() ): \WP_REST_Response {
		wp_set_current_user( '' === $role ? 0 : self::$users[ $role ] );
		$request = new \WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}
}
