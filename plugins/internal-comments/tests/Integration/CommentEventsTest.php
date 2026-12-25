<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\CommentEvents;
use Tiparna\InternalComments\Comments;

#[CoversClass( CommentEvents::class )]
final class CommentEventsTest extends TestCase {
	protected const array EVENTS = array( 'created', 'updated', 'trashed', 'restored', 'deleted' );

	protected int $post;

	protected array $seen = array();

	#[Before]
	protected function listen(): void {
		$this->post = (int) wp_insert_post(
			array(
				'post_title'  => 'Events',
				'post_status' => 'publish',
			)
		);
		foreach ( self::EVENTS as $event ) {
			add_action( "internal_comments/internal_comment/$event", array( $this, 'record' ) );
		}
	}

	#[After]
	protected function stop_listening(): void {
		foreach ( self::EVENTS as $event ) {
			remove_action( "internal_comments/internal_comment/$event", array( $this, 'record' ) );
		}

		wp_delete_post( $this->post, true );
	}

	public function record( \Tiparna_IC_Comment $comment ): void {
		$this->seen[] = array( \basename( (string) current_action() ), (int) $comment->comment_ID, $comment->comment_approved );
	}

	public function test_each_change_to_an_internal_comment_fires_its_action_once_and_an_ordinary_comment_fires_none(): void {
		$thread = $this->store( Comments::TYPE );
		$reply  = $this->store( Comments::TYPE, $thread );
		$public = $this->store( 'comment' );

		foreach ( array( $thread, $public ) as $comment ) {
			wp_update_comment(
				array(
					'comment_ID'      => $comment,
					'comment_content' => 'Changed',
				)
			);
			wp_trash_comment( $comment );
			wp_untrash_comment( $comment );
			wp_delete_comment( $comment, true );
		}

		self::assertSame(
			array(
				array( 'created', $thread, Comments::STATUS ),
				array( 'created', $reply, Comments::STATUS ),
				array( 'updated', $thread, Comments::STATUS ),
				array( 'trashed', $thread, 'trash' ),
				array( 'trashed', $reply, 'trash' ),
				array( 'restored', $thread, Comments::STATUS ),
				array( 'restored', $reply, Comments::STATUS ),
				array( 'deleted', $thread, Comments::STATUS ),
			),
			$this->seen
		);
	}

	// wp_new_comment() stores a reply without its parent, so a listener that mails the text would take a reply in a private thread for one everyone may read.
	public function test_a_reply_wordpress_stores_itself_is_announced_in_its_private_thread(): void {
		$private = (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_meta'    => array( Comments::META_PRIVATE => 'yes' ),
			)
		);
		$seen    = array();
		$listen  = static function ( \Tiparna_IC_Comment $comment ) use ( &$seen ): void {
			$seen[] = array( (int) $comment->comment_parent, tiparna_ic_is_private_comment( $comment->comment_ID ) );
		};
		add_action( 'internal_comments/internal_comment/created', $listen );

		try {
			$reply = wp_new_comment(
				array(
					'comment_post_ID'      => $this->post,
					'comment_parent'       => $private,
					'comment_content'      => 'Reply',
					'comment_author'       => 'Events',
					'comment_author_email' => 'events@example.org',
					'comment_author_url'   => '',
					'comment_author_IP'    => '127.0.0.1',
				),
				true
			);
		} finally {
			remove_action( 'internal_comments/internal_comment/created', $listen );
		}

		self::assertIsInt( $reply );
		self::assertSame( array( array( $private, true ) ), $seen );
		self::assertSame( array(), get_comment_meta( $reply ) );
	}

	// Stored approved, as an import stores one.
	protected function store( string $type, int $parent_id = 0 ): int {
		return (int) wp_insert_comment(
			array(
				'comment_post_ID'  => $this->post,
				'comment_type'     => $type,
				'comment_approved' => '1',
				'comment_parent'   => $parent_id,
			)
		);
	}
}
