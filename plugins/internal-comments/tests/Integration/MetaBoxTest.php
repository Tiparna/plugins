<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\MetaBox;
use Tiparna\InternalComments\Plugin;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\InternalComments\Tests\Support\CreatesCommentsTrait;
use Tiparna\InternalComments\Tests\Support\CreatesUsersTrait;
use Tiparna\InternalComments\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\InternalComments\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;

#[CoversClass( MetaBox::class )]
final class MetaBoxTest extends TestCase {
	use CreatesCommentsTrait;
	use CreatesUsersTrait;
	use LoadsAdminScreensTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled' );

	protected int $post;

	protected int $page;

	// WordPress reports a deprecated hook only when something listens on it.
	protected const array V1_HOOKS = array(
		'internal_comments/metabox_output/comment_classes',
		'internal_comments/metabox_output/single_comment/actions/start',
		'internal_comments/metabox_output/single_comment/actions/end',
		'internal_comments/metabox_output/inline_actions',
		'internal_comments/metabox_output/inline_actions/insert',
		'internal_comments/metabox_output/inline_actions/edit',
		'internal_comments/metabox_output/reply',
	);

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php'; // In the shared environment another plugin's box calls it, as in wp-admin.
		self::create_users( 'ic-meta-box', 'administrator', 'editor', 'subscriber' );
	}

	#[Before]
	protected function create_posts(): void {
		update_option( 'tiparna_ic_post_types', array( 'post' ) );
		update_option( 'tiparna_ic_private_comments_enabled', 'yes' );
		foreach ( array( 'post', 'page' ) as $type ) {
			$this->$type = (int) wp_insert_post(
				array(
					'post_title'  => 'Meta box',
					'post_type'   => $type,
					'post_status' => 'publish',
				)
			);
		}

		$this->listen_on( ...self::V1_HOOKS );
	}

	#[After]
	protected function delete_posts(): void {
		global $wp_meta_boxes;
		$wp_meta_boxes = array();
		wp_delete_post( $this->post, true );
		wp_delete_post( $this->page, true );
		wp_set_current_user( 0 );
		wp_dequeue_script( 'internal-comments-meta-box' );
		wp_dequeue_style( 'internal-comments-meta-box' );
	}

	public function test_the_meta_box_shows_on_a_selected_post_type_to_users_with_the_capability(): void {
		self::assertTrue( $this->registers( 'administrator', $this->post ) );
		self::assertFalse( $this->registers( 'subscriber', $this->post ) );
		self::assertFalse( $this->registers( 'administrator', $this->page ) );
	}

	// v1 showed the meta box only to users who may see internal comments.
	public function test_the_meta_box_needs_the_capability_to_see_internal_comments(): void {
		self::assertFalse( self::without( array( Capabilities::SEE ), fn (): bool => $this->registers( 'editor', $this->post ) ) );
		self::assertTrue( $this->registers( 'editor', $this->post ) );
	}

	// The meta box's own capability and the capability to post each refuse on their own, for a role that keeps the rest.
	public function test_the_meta_box_and_its_form_each_need_their_own_capability(): void {
		$form = fn (): ?\Dom\Element => $this->render( 'editor' )->querySelector( 'textarea#tiparna-internal-comments-new-comment' );

		self::assertFalse( self::without( array( Capabilities::SEE_METABOX ), fn (): bool => $this->registers( 'editor', $this->post ) ) );
		self::assertNull( self::without( array( Capabilities::INSERT ), $form ) );
		self::assertNotNull( $form() );
	}

	public function test_the_meta_box_lists_the_comments_and_the_forms_the_user_may_use(): void {
		$comment = $this->comment( 'First' );

		$admin  = $this->render( 'administrator' );
		$editor = $this->render( 'editor' );

		self::assertSame( 'First', \trim( (string) $admin->querySelector( "#comment-$comment .tiparna-internal-comment__content" )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertNotNull( $admin->querySelector( 'textarea#tiparna-internal-comments-new-comment' ) );
		self::assertNotNull( $admin->querySelector( 'input[type="checkbox"]#tiparna-internal-comments-new-comment-private' ) );
		self::assertNotNull( $admin->querySelector( 'template#tiparna-internal-comments-edit-form' ) );
		self::assertNotNull( $admin->querySelector( 'template#tiparna-internal-comments-reply-form' ) );
		self::assertNotNull( $admin->querySelector( '.tiparna-internal-comments__status' ) );
		// The edit screen submits every named field inside the post's form, and WordPress saves the one named content as the post's body.
		self::assertNull( $admin->querySelector( '.tiparna-internal-comments [name]' ) );
		self::assertSame( '-1', $admin->querySelector( '.tiparna-internal-comments' )?->getAttribute( 'tabindex' ) );
		self::assertSame( array( 'edit', 'reply', 'trash' ), $this->actions( $admin, $comment ) );
		self::assertSame( array( 'reply' ), $this->actions( $editor, $comment ) );
		update_option( 'tiparna_ic_private_comments_enabled', 'no' );
		self::assertNull( $this->render( 'administrator' )->querySelector( '#tiparna-internal-comments-new-comment-private' ) );
	}

	// The byline reads as one sentence in every language, and each action names its comment, since a list holds many of each.
	public function test_a_comment_reads_as_one_byline_and_its_actions_name_it(): void {
		$comment = $this->comment( 'Named' );
		$author  = get_comment_author( $comment );
		$when    = get_comment_date( '', $comment ) . ' at ' . get_comment_time( '', false, true, $comment );

		$document = $this->render( 'administrator' );
		$labels   = array();
		foreach ( $document->querySelectorAll( "#comment-$comment button[data-action]" ) as $button ) {
			$labels[ $button->getAttribute( 'data-action' ) ] = $button->getAttribute( 'aria-label' );
		}

		self::assertSame( "Added on $when by $author", \trim( (string) \preg_replace( '/\s+/', ' ', (string) $document->querySelector( "#comment-$comment .tiparna-internal-comment__meta" )?->textContent ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertNotNull( $document->querySelector( "#comment-$comment .tiparna-internal-comment__meta a[href]" ) );
		self::assertSame(
			array(
				'edit'  => "Edit internal comment by $author from $when",
				'reply' => "Reply to internal comment by $author from $when",
				'trash' => "Move to Trash: internal comment by $author from $when",
			),
			$labels
		);
	}

	// A reply belongs to its parent's list item, so assistive technology reads the thread as nested.
	public function test_replies_nest_inside_their_parents_item(): void {
		$parent = $this->comment( 'Parent' );
		$reply  = $this->comment( 'Reply', array(), $parent );
		$nested = $this->comment( 'Nested', array(), $reply );

		$document = $this->render( 'administrator' );

		self::assertNotNull( $document->querySelector( "#comment-$parent > ul#replies-comment-$parent > #reply-$reply > ul#replies-comment-$reply > #reply-$nested" ) );
		self::assertCount( 1, $document->querySelectorAll( '.tiparna-internal-comments__list > li' ) );
	}

	public function test_the_newest_comment_comes_first(): void {
		$old = $this->comment( 'Old' );
		$new = $this->comment( 'New' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->comments, array( 'comment_date_gmt' => '2001-01-01 00:00:00' ), array( 'comment_ID' => $old ) );
		clean_comment_cache( $old );

		$items = \iterator_to_array( $this->render( 'administrator' )->querySelectorAll( '.tiparna-internal-comments__list > li' ) );

		self::assertSame( array( "comment-$new", "comment-$old" ), \array_map( static fn ( \Dom\Element $item ): string => (string) $item->getAttribute( 'id' ), $items ) );
	}

	public function test_a_comments_lines_and_paragraphs_show_as_typed(): void {
		$comment = $this->comment( "First line\nSecond line\n\nSecond paragraph" );

		$content = $this->render( 'administrator' )->querySelector( "#comment-$comment .tiparna-internal-comment__content" );

		self::assertCount( 2, $content?->querySelectorAll( 'p' ) ?? array() );
		self::assertCount( 1, $content?->querySelectorAll( 'p:first-of-type br' ) ?? array() );
	}

	public function test_a_post_without_comments_says_so_in_one_sentence(): void {
		self::assertSame( 'No internal comments yet.', \trim( (string) $this->render( 'administrator' )->querySelector( '.tiparna-internal-comments__empty' )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	public function test_a_reply_the_user_cannot_see_is_left_out_of_its_thread(): void {
		$parent  = $this->comment( 'Open' );
		$private = $this->comment( 'Private reply', array( Comments::META_PRIVATE => 'yes' ), $parent );

		self::assertNotNull( $this->render( 'administrator' )->querySelector( "#reply-$private" ) );
		self::assertNull( $this->render( 'editor' )->querySelector( "#reply-$private" ) );
	}

	// The v2 filter receives what the v1 filter returned.
	public function test_each_v1_markup_hook_names_its_v2_replacement_and_v2s_callbacks_reach_the_markup(): void {
		$comment = $this->comment( 'Hooked' );
		$v1      = static fn ( array $extra ): array => array( ...$extra, 'from-v1' );
		$v2      = static fn ( array $classes ): array => \in_array( 'from-v1', $classes, true ) ? array( ...$classes, 'from-v2' ) : $classes;
		$action  = static function ( \Tiparna_IC_Comment $comment ): void {
			echo '<span class="from-action">' . esc_html( (string) $comment->comment_ID ) . '</span>';
		};
		add_filter( 'internal_comments/metabox_output/comment_classes', $v1 );
		add_filter( 'internal_comments/meta_box/comment_classes', $v2 );
		add_action( 'internal_comments/meta_box/before_comment_actions', $action );
		add_action( 'internal_comments/meta_box/after_comment_actions', $action );

		try {
			$document = $this->render( 'administrator' );
		} finally {
			remove_filter( 'internal_comments/metabox_output/comment_classes', $v1 );
			remove_filter( 'internal_comments/meta_box/comment_classes', $v2 );
			remove_action( 'internal_comments/meta_box/before_comment_actions', $action );
			remove_action( 'internal_comments/meta_box/after_comment_actions', $action );
		}

		self::assertTrue( (bool) $document->querySelector( "#comment-$comment" )?->classList->contains( 'from-v2' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertCount( 2, $document->querySelectorAll( "#comment-$comment .from-action" ) );
		self::assertEqualsCanonicalizing(
			array(
				array( 'internal_comments/metabox_output/comment_classes', 'internal_comments/meta_box/comment_classes' ),
				array( 'internal_comments/metabox_output/single_comment/actions/start', 'internal_comments/meta_box/before_comment_actions' ),
				array( 'internal_comments/metabox_output/single_comment/actions/end', 'internal_comments/meta_box/after_comment_actions' ),
				array( 'internal_comments/metabox_output/inline_actions', 'internal_comments/meta_box/before_form_buttons' ),
				array( 'internal_comments/metabox_output/inline_actions/insert', 'internal_comments/meta_box/before_new_comment_buttons' ),
				array( 'internal_comments/metabox_output/inline_actions', 'internal_comments/meta_box/before_form_buttons' ),
				array( 'internal_comments/metabox_output/inline_actions/edit', 'internal_comments/meta_box/before_edit_comment_buttons' ),
				array( 'internal_comments/metabox_output/inline_actions', 'internal_comments/meta_box/before_form_buttons' ),
				array( 'internal_comments/metabox_output/reply', 'internal_comments/meta_box/before_reply_buttons' ),
			),
			$this->deprecated
		);
	}

	public function test_the_edit_screen_of_a_selected_post_loads_the_meta_boxs_assets(): void {
		$box = new MetaBox( self::make_assets() );
		wp_set_current_user( self::$users['administrator'] );

		$box->add_meta_box( 'post', get_post( $this->post ) );
		self::assertSame( 10, has_action( 'admin_enqueue_scripts', array( $box, 'enqueue_assets' ) ) );
		$box->enqueue_assets();

		self::assertTrue( wp_script_is( 'internal-comments-meta-box' ) );
		self::assertTrue( wp_style_is( 'internal-comments-meta-box' ) );
	}

	protected function registers( string $role, int $post ): bool {
		global $wp_meta_boxes;
		$wp_meta_boxes = array();
		wp_set_current_user( self::$users[ $role ] );
		$type = (string) get_post_type( $post );
		do_action( 'add_meta_boxes', $type, get_post( $post ) );

		return isset( $wp_meta_boxes[ $type ]['normal']['core'][ MetaBox::ID ] );
	}

	protected function render( string $role ): \Dom\HTMLDocument {
		global $wp_meta_boxes;
		$this->registers( 'administrator', $this->post );
		wp_set_current_user( self::$users[ $role ] );
		$box = $wp_meta_boxes['post']['normal']['core'][ MetaBox::ID ];
		\ob_start();
		\call_user_func( $box['callback'], get_post( $this->post ), $box );

		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );
	}

	protected function actions( \Dom\HTMLDocument $document, int $comment ): array {
		return \array_map( static fn ( \Dom\Element $button ): string => $button->getAttribute( 'data-action' ), \iterator_to_array( $document->querySelectorAll( "#comment-$comment button[data-action]" ) ) );
	}

	protected static function make_assets(): Assets {
		return new Assets( new PluginIdentity( TIPARNA_IC_FILE, Plugin::SLUG, Plugin::PREFIX ) );
	}
}
