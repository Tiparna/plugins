<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\CommentEditScreen;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Tests\Support\CreatesCommentsTrait;
use Tiparna\InternalComments\Tests\Support\CreatesUsersTrait;
use Tiparna\InternalComments\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;

#[CoversClass( CommentEditScreen::class )]
final class CommentEditScreenTest extends TestCase {
	use CreatesCommentsTrait;
	use CreatesUsersTrait;
	use LoadsAdminScreensTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled' );

	protected int $post;

	#[\Override]
	public static function setUpBeforeClass(): void {
		self::create_users( 'ic-screens', 'administrator', 'editor' );
	}

	#[Before]
	protected function create_post(): void {
		update_option( 'tiparna_ic_post_types', array( 'post' ) );
		$this->post = (int) wp_insert_post(
			array(
				'post_title'  => 'Screens',
				'post_status' => 'publish',
			)
		);
		wp_set_current_user( self::$users['administrator'] );
	}

	#[After]
	protected function delete_post(): void {
		wp_delete_post( $this->post, true );
		wp_set_current_user( 0 );
	}

	public function test_the_edit_screen_of_an_internal_comment_shows_its_revisions_and_its_author_its_privacy(): void {
		global $wp_meta_boxes;
		update_option( 'tiparna_ic_post_types', array( 'post' ) );
		update_option( 'tiparna_ic_private_comments_enabled', 'yes' );
		$comment = $this->comment( 'Before' );
		wp_update_comment(
			array(
				'comment_ID'      => $comment,
				'comment_content' => 'After',
			)
		);
		$screens = new CommentEditScreen();

		$wp_meta_boxes = array();
		$screens->add_revisions_meta_box( get_comment( $comment ) );
		$box = $wp_meta_boxes['comment']['normal']['default']['tiparna-internal-comments-revisions'] ?? null;
		self::assertIsArray( $box );
		\ob_start();
		\call_user_func( $box['callback'], get_comment( $comment ), $box );
		$revisions = (string) \ob_get_clean();
		self::assertStringContainsString( 'Before', $revisions );
		self::assertStringContainsString( (string) get_userdata( self::$users['administrator'] )?->display_name, $revisions );

		$author = $screens->add_privacy_field( '', get_comment( $comment ) );
		$null   = $screens->add_privacy_field( null, get_comment( $comment ) );
		wp_set_current_user( self::$users['editor'] );
		$other = $screens->add_privacy_field( '', get_comment( $comment ) );
		self::assertStringContainsString( 'name="comment_meta[_tiparna_ic_is_private]"', $author );
		self::assertSame( $author, $null, 'An earlier callback that returns nothing leaves the field to print.' );
		self::assertStringNotContainsString( 'name="comment_meta[_tiparna_ic_is_private]"', $other );
		self::assertSame( '', $screens->add_privacy_field( '', get_comment( (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) ) ) ) );

		// Once someone has replied, the author may still make a private comment public, but not the other way round.
		wp_set_current_user( self::$users['administrator'] );
		$private = $this->comment( 'Private', array( Comments::META_PRIVATE => 'yes' ) );
		foreach ( array( $comment, $private ) as $replied_to ) {
			tiparna_ic_create_internal_comment(
				array(
					'comment_post_ID' => $this->post,
					'comment_parent'  => $replied_to,
				)
			);
		}

		self::assertStringNotContainsString( 'name="comment_meta[_tiparna_ic_is_private]"', $screens->add_privacy_field( '', get_comment( $comment ) ) );
		self::assertStringContainsString( 'name="comment_meta[_tiparna_ic_is_private]"', $screens->add_privacy_field( '', get_comment( $private ) ) );
	}

	// The screen's form stores the choice it shows, so one that showed a private comment as public would open it to every reader.
	public function test_the_privacy_field_shows_what_is_stored_after_an_earlier_callbacks_markup(): void {
		update_option( 'tiparna_ic_private_comments_enabled', 'yes' );
		$private = $this->comment( 'Private', array( Comments::META_PRIVATE => 'yes' ) );
		$public  = $this->comment( 'Public' );
		$field   = static fn ( int $comment ): \Dom\HTMLDocument => \Dom\HTMLDocument::createFromString( new CommentEditScreen()->add_privacy_field( '<p id="earlier"></p>', get_comment( $comment ) ), \LIBXML_NOERROR );
		$checked = static fn ( \Dom\HTMLDocument $field ): array => \array_map( static fn ( \Dom\Element $input ): ?string => $input->getAttribute( 'value' ), \iterator_to_array( $field->querySelectorAll( 'input[checked]' ) ) );

		$author = array( $field( $private ), $field( $public ) );
		wp_set_current_user( self::$users['editor'] );
		$reader = array( $field( $private ), $field( $public ) );
		update_option( 'tiparna_ic_private_comments_enabled', 'no' );
		$disallowed = array( $field( $private )->querySelector( 'strong' ), $field( $public )->querySelector( 'strong' ) );

		self::assertSame( array( array( 'yes' ), array( 'no' ) ), \array_map( $checked, $author ) );
		self::assertSame( array( 'Yes', 'No' ), \array_map( static fn ( \Dom\HTMLDocument $field ): ?string => $field->querySelector( 'strong' )?->textContent, $reader ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertNotNull( $author[0]->querySelector( '#earlier' ) );
		self::assertNotNull( $disallowed[0], 'A private comment stays private, and says so, where the site no longer allows new ones.' );
		self::assertNull( $disallowed[1] );
	}

	// Saving keeps an internal comment's author, status and date as stored, so the edit screen does not offer them.
	public function test_the_comment_edit_screen_hides_the_fields_an_internal_comment_keeps(): void {
		$screens = new CommentEditScreen();
		$styles  = static function ( int $comment ) use ( $screens ): string {
			$GLOBALS['comment'] = get_comment( $comment );
			try {
				$screens->enqueue_comment_screen_style( 'comment.php' );
				return \implode( '', (array) wp_styles()->get_data( 'internal-comments-comment-screen', 'after' ) );
			} finally {
				unset( $GLOBALS['comment'] );
				wp_dequeue_style( 'internal-comments-comment-screen' );
				wp_deregister_style( 'internal-comments-comment-screen' );
			}
		};

		$internal = $styles( $this->comment( 'Internal' ) );
		// WordPress's parent control offers only parents that saving an internal comment refuses.
		foreach ( array( '#namediv', '#comment-status', '.misc-pub-curtime', '.misc-pub-reply-to' ) as $selector ) {
			self::assertStringContainsString( $selector, $internal );
		}

		self::assertSame( '', $styles( (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) ) ) );
	}
}
