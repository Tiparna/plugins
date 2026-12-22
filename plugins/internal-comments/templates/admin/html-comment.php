<?php declare( strict_types=1 );
/**
 * Admin view: an internal comment's list item in the meta box and the quick view, with its text, author, date and the actions the current user may take, and the list of its replies.
 *
 * It reads only $args and assigns no WordPress global, since load_template() declares several in its scope.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\InternalComments
 *
 * @var     array{comment: Tiparna_Internal_Comment, level: int} $args The comment, and its depth in its thread, from 0.
 */

use Tiparna\InternalComments\Capabilities;

defined( 'ABSPATH' ) || exit;

$tiparna_ic_comment    = $args['comment'];
$tiparna_ic_comment_id = (int) $tiparna_ic_comment->comment_ID;
$tiparna_ic_classes    = array( 'tiparna-internal-comment' );
if ( $args['level'] > 0 ) {
	$tiparna_ic_classes[] = 'internal-comment-reply';
}
if ( true === tiparna_ic_is_private_comment( $tiparna_ic_comment_id ) ) {
	$tiparna_ic_classes[] = 'is-private';
}

/**
 * Filters the classes of an internal comment's list item in the meta box and the quick view.
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use internal_comments/meta_box/comment_classes.
 *
 * @param       list<string>         $classes The classes the plugin adds to its own.
 * @param       Tiparna_Internal_Comment $comment The comment.
 */
$tiparna_ic_extra = apply_filters_deprecated( 'internal_comments/metabox_output/comment_classes', array( array(), $tiparna_ic_comment ), '2.0.0', 'internal_comments/meta_box/comment_classes' );

/**
 * Filters the classes of an internal comment's list item in the meta box and the quick view.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   list<string>         $classes The item's classes.
 * @param   Tiparna_Internal_Comment $comment The comment.
 */
$tiparna_ic_classes = apply_filters( 'internal_comments/meta_box/comment_classes', array_merge( $tiparna_ic_classes, is_array( $tiparna_ic_extra ) ? $tiparna_ic_extra : array() ), $tiparna_ic_comment );

$tiparna_ic_replies = array();
foreach ( (array) $tiparna_ic_comment->get_children() as $tiparna_ic_child ) {
	$tiparna_ic_replies[] = new Tiparna_Internal_Comment( $tiparna_ic_child );
}

$tiparna_ic_author      = get_comment_author( $tiparna_ic_comment_id );
$tiparna_ic_date        = (string) get_comment_date( '', $tiparna_ic_comment_id ); // Both return false only for a missing comment, which the template never receives.
$tiparna_ic_time        = (string) get_comment_time( '', false, true, $tiparna_ic_comment_id );
$tiparna_ic_keeps_trash = (bool) EMPTY_TRASH_DAYS; // WordPress deletes at once wherever the constant is falsy.

// Each action names its comment, since the list holds many of each.
$tiparna_ic_labels = array(
	/* translators: 1: The name of the comment's author. 2: The comment's date. 3: Its time. */
	'edit'  => __( 'Edit internal comment by %1$s from %2$s at %3$s', 'internal-comments' ),
	/* translators: 1: The name of the comment's author. 2: The comment's date. 3: Its time. */
	'reply' => __( 'Reply to internal comment by %1$s from %2$s at %3$s', 'internal-comments' ),
	'trash' => $tiparna_ic_keeps_trash
		/* translators: 1: The name of the comment's author. 2: The comment's date. 3: Its time. */
		? __( 'Move to Trash: internal comment by %1$s from %2$s at %3$s', 'internal-comments' )
		/* translators: 1: The name of the comment's author. 2: The comment's date. 3: Its time. */
		: __( 'Delete permanently: internal comment by %1$s from %2$s at %3$s', 'internal-comments' ),
);
$tiparna_ic_labels = array_map( static fn ( string $label ): string => sprintf( $label, $tiparna_ic_author, $tiparna_ic_date, $tiparna_ic_time ), $tiparna_ic_labels );
?>
<li id="<?php echo esc_attr( ( 0 === $args['level'] ? 'comment-' : 'reply-' ) . $tiparna_ic_comment_id ); ?>" class="<?php echo esc_attr( implode( ' ', array_filter( (array) $tiparna_ic_classes, 'is_string' ) ) ); ?>" data-comment-id="<?php echo esc_attr( (string) $tiparna_ic_comment_id ); ?>">
	<div class="tiparna-internal-comment__content">
		<?php echo wp_kses_post( wpautop( wptexturize( (string) $tiparna_ic_comment->comment_content ) ) ); ?>
	</div>
	<div class="tiparna-internal-comment__other">
		<p class="tiparna-internal-comment__meta">
			<?php if ( true === tiparna_ic_is_private_comment( $tiparna_ic_comment_id ) ) : ?>
				<span class="tiparna-internal-comment__private"><?php esc_html_e( 'Private', 'internal-comments' ); ?></span>
			<?php endif; ?>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: 1: The comment's date. 2: The comment's time. 3: The name of its author. */
					__( 'Added on %1$s at %2$s by %3$s', 'internal-comments' ),
					esc_html( $tiparna_ic_date ),
					esc_html( $tiparna_ic_time ),
					$tiparna_ic_comment->can_edit_author() ? '<a href="' . esc_url( get_edit_user_link( (int) $tiparna_ic_comment->user_id ) ) . '">' . esc_html( $tiparna_ic_author ) . '</a>' : esc_html( $tiparna_ic_author )
				),
				array( 'a' => array( 'href' => true ) )
			);
			?>
		</p>
		<div class="tiparna-internal-comment__actions">
			<?php
			/**
			 * Fires before the actions of an internal comment in the meta box and the quick view.
			 *
			 * @since       1.0.0
			 * @version     2.0.0
			 * @deprecated  2.0.0 Use internal_comments/meta_box/before_comment_actions.
			 *
			 * @param       Tiparna_Internal_Comment $comment The comment.
			 */
			do_action_deprecated( 'internal_comments/metabox_output/single_comment/actions/start', array( $tiparna_ic_comment ), '2.0.0', 'internal_comments/meta_box/before_comment_actions' );

			/**
			 * Fires before the actions of an internal comment in the meta box and the quick view.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   Tiparna_Internal_Comment $comment The comment.
			 */
			do_action( 'internal_comments/meta_box/before_comment_actions', $tiparna_ic_comment );
			?>
			<?php if ( $tiparna_ic_comment->can_edit() ) : ?>
				<button type="button" class="button-link" data-action="edit" data-comment-id="<?php echo esc_attr( (string) $tiparna_ic_comment_id ); ?>" aria-label="<?php echo esc_attr( $tiparna_ic_labels['edit'] ); ?>"><?php esc_html_e( 'Edit', 'internal-comments' ); ?></button>
			<?php endif; ?>
			<?php if ( current_user_can( Capabilities::INSERT ) ) : ?>
				<button type="button" class="button-link" data-action="reply" data-comment-id="<?php echo esc_attr( (string) $tiparna_ic_comment_id ); ?>" aria-label="<?php echo esc_attr( $tiparna_ic_labels['reply'] ); ?>"><?php esc_html_e( 'Reply', 'internal-comments' ); ?></button>
			<?php endif; ?>
			<?php if ( $tiparna_ic_comment->can_trash() ) : ?>
				<button type="button" class="button-link button-link-delete" data-action="trash" data-comment-id="<?php echo esc_attr( (string) $tiparna_ic_comment_id ); ?>" aria-label="<?php echo esc_attr( $tiparna_ic_labels['trash'] ); ?>"<?php echo ! $tiparna_ic_keeps_trash ? ' data-confirm="' . esc_attr__( 'Delete this internal comment permanently? This cannot be undone.', 'internal-comments' ) . '"' : ''; ?>><?php $tiparna_ic_keeps_trash ? esc_html_e( 'Move to Trash', 'internal-comments' ) : esc_html_e( 'Delete permanently', 'internal-comments' ); ?></button>
			<?php endif; ?>
			<?php
			/**
			 * Fires after the actions of an internal comment in the meta box and the quick view.
			 *
			 * @since       1.0.0
			 * @version     2.0.0
			 * @deprecated  2.0.0 Use internal_comments/meta_box/after_comment_actions.
			 *
			 * @param       Tiparna_Internal_Comment $comment The comment.
			 */
			do_action_deprecated( 'internal_comments/metabox_output/single_comment/actions/end', array( $tiparna_ic_comment ), '2.0.0', 'internal_comments/meta_box/after_comment_actions' );

			/**
			 * Fires after the actions of an internal comment in the meta box and the quick view.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   Tiparna_Internal_Comment $comment The comment.
			 */
			do_action( 'internal_comments/meta_box/after_comment_actions', $tiparna_ic_comment );
			?>
		</div>
	</div>
	<?php if ( array() !== $tiparna_ic_replies ) : ?>
		<ul id="replies-comment-<?php echo esc_attr( (string) $tiparna_ic_comment_id ); ?>" class="tiparna-internal-comment-replies tiparna-internal-comments-replies__list" data-level="<?php echo esc_attr( (string) ( $args['level'] + 1 ) ); ?>">
			<?php
			foreach ( $tiparna_ic_replies as $tiparna_ic_reply ) {
				load_template(
					__FILE__,
					false,
					array(
						'comment' => $tiparna_ic_reply,
						'level'   => $args['level'] + 1,
					)
				);
			}
			?>
		</ul>
	<?php endif; ?>
</li>
