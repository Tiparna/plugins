<?php declare( strict_types=1 );
/**
 * Creates and reads internal comments: comments of their own type, stored under a status of their own that WordPress's queries, counts, feeds and REST API leave out.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\InternalComments
 */

use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the internal comment that an id, a comment or an array holding a comment_ID names, or null when there is none or it is an ordinary comment.
 *
 * It checks no capability: Tiparna_IC_Comment::can_see() tells whether a user may read the comment.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   mixed $comment The comment's id, the comment, or an array with its comment_ID.
 *
 * @return  Tiparna_IC_Comment|null
 */
function tiparna_ic_get_internal_comment( mixed $comment ): ?Tiparna_IC_Comment {
	return true === tiparna_ic_is_internal_comment( $comment ) ? new Tiparna_IC_Comment( $comment ) : null;
}

/**
 * Returns whether a comment is internal, or null when there is no such comment.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   mixed $comment The comment's id, the comment, or an array with its comment_ID.
 *
 * @return  bool|null
 */
function tiparna_ic_is_internal_comment( mixed $comment ): ?bool {
	$comment = Comments::get_comment( $comment );
	return is_null( $comment ) ? null : Comments::TYPE === $comment->comment_type;
}

/**
 * Returns whether a post's type, or an order's type in any of WooCommerce's storages, is one the settings select for internal comments.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   int|null $post_id Optional. The post's or order's id. Default is the current post.
 *
 * @return  bool
 */
function tiparna_ic_is_selected_post_type( ?int $post_id = null ): bool {
	return in_array( Comments::get_post_type( $post_id ), tiparna_ic_get_selected_post_types(), true );
}

/**
 * Stores an internal comment by an author, the current user by default, and returns its id, or an error that says why it is not stored: a filter took its type from it, its parent is not an internal comment of its post, or WordPress could not store the comment or that it is private.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   array<string, mixed> $args   Optional. The comment's fields, as wp_insert_comment() takes them unslashed, and its comment_meta. Default is an empty comment on the current post.
 * @param   WP_User|null         $author Optional. The comment's author. Default is the current user.
 *
 * @return  int|WP_Error
 */
function tiparna_ic_create_internal_comment( array $args = array(), ?WP_User $author = null ): int|WP_Error {
	$author = $author ?? wp_get_current_user();
	$data   = array(
		'comment_type'     => Comments::TYPE,
		'comment_approved' => Comments::STATUS,
	) + $args + array(
		'user_id'              => $author->ID,
		'comment_author'       => $author->display_name,
		'comment_author_email' => $author->user_email,
		'comment_author_url'   => $author->user_url,
		'comment_content'      => '',
		'comment_post_ID'      => get_the_ID(),
		'comment_parent'       => 0,
		'comment_meta'         => array(),
	);

	/**
	 * Filters the fields of an internal comment before it is stored.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use internal_comments/internal_comment/creation_data.
	 *
	 * @param       array<string, mixed> $data The comment's fields.
	 */
	$data = apply_filters_deprecated( 'internal_comments/create_comment_data', array( $data ), '2.0.0', 'internal_comments/internal_comment/creation_data' );

	/**
	 * Filters the fields of an internal comment before it is stored, which it is only while its comment_type stays.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $data The comment's fields, as wp_insert_comment() takes them unslashed, and its comment_meta.
	 */
	$data = apply_filters( 'internal_comments/internal_comment/creation_data', $data );
	if ( Comments::TYPE !== ( $data['comment_type'] ?? null ) ) { // WordPress would store it as an ordinary, approved comment, on no post where a callback returned nothing.
		return new WP_Error( 'tiparna_ic_invalid_type', __( 'The internal comment was not posted, because other code on this site changed its type.', 'internal-comments' ) );
	}

	// A reply under anything but an internal comment of its own post shows in no thread and takes its privacy from that parent, while '' and false mean no parent.
	$parent    = $data['comment_parent'] ?? 0;
	$parent_id = in_array( $parent, array( '', false ), true ) ? 0 : filter_var( $parent, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE );
	$post_id   = filter_var( $data['comment_post_ID'] ?? 0, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE );
	if ( 0 !== $parent_id && ( is_null( $parent_id ) || is_null( $post_id ) || ! Comments::is_valid_parent( $parent_id, $post_id ) ) ) {
		return new WP_Error( 'tiparna_ic_invalid_parent', __( 'The comment you are replying to is not one of this item\'s internal comments.', 'internal-comments' ) );
	}

	$data['comment_parent'] = $parent_id;

	$comment_id = wp_insert_comment( wp_slash( $data ) ); // @phpstan-ignore argument.type (The fields pass through public filters, which wp_insert_comment() accepts in any shape.)
	if ( false === $comment_id ) {
		return new WP_Error( 'tiparna_ic_not_stored', __( 'The internal comment could not be stored. Please try again.', 'internal-comments' ) );
	}

	// WordPress stores a comment's meta after the comment and reports no failure of it.
	$meta = $data['comment_meta'] ?? array();
	if ( is_array( $meta ) && true === filter_var( $meta[ Comments::META_PRIVATE ] ?? null, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE ) && ! Comments::is_marked_private( $comment_id ) ) {
		wp_delete_comment( $comment_id, true );
		return new WP_Error( 'tiparna_ic_privacy_not_stored', __( 'The internal comment was not posted, because it could not be stored as private. Please try again.', 'internal-comments' ) );
	}

	return $comment_id;
}

/**
 * Returns a post's internal comments the current user can see, threaded by default, each wrapped in the plugin's model, a threaded comment's replies being only those the user can see too.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   int                  $post_id        The post's id.
 * @param   array<string, mixed> $args           Optional. Further WP_Comment_Query arguments, other than count and fields. Default is the post's internal comments, threaded.
 * @param   bool                 $include_hidden Optional. Whether to include the comments the current user cannot see. Default is false.
 *
 * @return  list<Tiparna_IC_Comment>
 */
function tiparna_ic_get_internal_comments( int $post_id, array $args = array(), bool $include_hidden = false ): array {
	$args = array(
		'post_id' => $post_id,
		'type'    => Comments::TYPE,
	) + $args + array(
		'status'       => Comments::STATUS,
		'hierarchical' => 'threaded',
	);
	unset( $args['count'], $args['fields'] );

	$comments = array();
	foreach ( (array) get_comments( $args ) as $comment ) { // @phpstan-ignore argument.type (The caller's arguments are WP_Comment_Query's own.)
		if ( ! $comment instanceof WP_Comment || ( ! $include_hidden && ! current_user_can( Permissions::SEE_COMMENT, (int) $comment->comment_ID ) ) ) {
			continue;
		}

		$comments[] = new Tiparna_IC_Comment( ! $include_hidden && 'threaded' === $args['hierarchical'] ? Comments::keep_visible_replies( $comment ) : $comment );
	}

	return $comments;
}

/**
 * Returns the internal comments a trashed post held under a status, as WordPress recorded them when it trashed the post, which the current user can see.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   int    $post_id        The trashed post's id.
 * @param   string $status         Optional. The status the comments had, or 'any'. Default is 'tiparna_internal', the internal status.
 * @param   bool   $include_hidden Optional. Whether to include the comments the current user cannot see. Default is false.
 *
 * @return  list<Tiparna_IC_Comment>
 */
function tiparna_ic_get_internal_comments_from_trash_meta( int $post_id, string $status = 'tiparna_internal', bool $include_hidden = false ): array {
	$statuses = get_post_meta( $post_id, '_wp_trash_meta_comments_status', true );
	// v1 recorded the internal comments of a post it trashed as approved.
	$accepted = Comments::STATUS === $status ? array( Comments::STATUS, '1' ) : array( $status );

	$comments = array();
	foreach ( is_array( $statuses ) ? $statuses : array() as $comment_id => $comment_status ) {
		if ( ( 'any' !== $status && ! in_array( $comment_status, $accepted, true ) ) || true !== tiparna_ic_is_internal_comment( $comment_id ) ) {
			continue;
		}

		$comment = new Tiparna_IC_Comment( $comment_id );
		if ( $include_hidden || $comment->can_see() ) {
			$comments[] = $comment;
		}
	}

	return $comments;
}

/**
 * Returns whether an internal comment is private, because its author or the author of one of its ancestors marked it so, or null for a comment that is not internal.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   mixed $comment The comment's id, the comment, or an array with its comment_ID.
 *
 * @return  bool|null
 */
function tiparna_ic_is_private_comment( mixed $comment ): ?bool {
	$owners = Comments::get_private_owners( $comment );
	return is_null( $owners ) ? null : array() !== $owners;
}
