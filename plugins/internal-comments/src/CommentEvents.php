<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Fires the plugin's actions for the changes to an internal comment, whichever code makes the change through WordPress's comment functions.
 *
 * WordPress moves the comments of a post it trashes or restores by a direct query that announces none of them, as the personal data eraser changes comments, so those changes fire nothing here either.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CommentEvents implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		// After Comments has put the new comment under the internal status and its parent.
		add_action( 'wp_insert_comment', array( $this, 'announce_created' ), 20 );
		add_action( 'edit_comment', array( $this, 'announce_updated' ) );
		// Before Comments trashes or restores the comment's replies, each of which has its own action.
		add_action( 'trashed_comment', array( $this, 'announce_trashed' ), 1 );
		add_action( 'untrashed_comment', array( $this, 'announce_restored' ), 1 );
		add_action( 'deleted_comment', array( $this, 'announce_deleted' ), 10, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Announces a new internal comment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  void
	 */
	public function announce_created( int|string $comment_id ): void {
		$comment = tiparna_ic_get_internal_comment( $comment_id );
		if ( \is_null( $comment ) ) {
			return;
		}

		/**
		 * Fires after an internal comment is stored, by any code that stores it through WordPress.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \Tiparna_IC_Comment $comment The comment.
		 */
		do_action( 'internal_comments/internal_comment/created', $comment );
	}

	/**
	 * Announces an update of an internal comment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  void
	 */
	public function announce_updated( int|string $comment_id ): void {
		$comment = tiparna_ic_get_internal_comment( $comment_id );
		if ( \is_null( $comment ) ) {
			return;
		}

		/**
		 * Fires after an internal comment is updated, with its text changed or not.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \Tiparna_IC_Comment $comment The updated comment, whose get_revisions() returns the texts it had before.
		 */
		do_action( 'internal_comments/internal_comment/updated', $comment );
	}

	/**
	 * Announces an internal comment moved to the trash.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  void
	 */
	public function announce_trashed( int|string $comment_id ): void {
		$comment = tiparna_ic_get_internal_comment( $comment_id );
		if ( \is_null( $comment ) ) {
			return;
		}

		/**
		 * Fires after an internal comment is moved to the trash, for the comment and then for each of its replies.
		 *
		 * A site that keeps no trash deletes the comment instead, which fires internal_comments/internal_comment/deleted.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \Tiparna_IC_Comment $comment The trashed comment.
		 */
		do_action( 'internal_comments/internal_comment/trashed', $comment );
	}

	/**
	 * Announces an internal comment restored from the trash.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  void
	 */
	public function announce_restored( int|string $comment_id ): void {
		$comment = tiparna_ic_get_internal_comment( $comment_id );
		if ( \is_null( $comment ) ) {
			return;
		}

		/**
		 * Fires after an internal comment is restored from the trash, for the comment and then for each of its replies.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \Tiparna_IC_Comment $comment The restored comment.
		 */
		do_action( 'internal_comments/internal_comment/restored', $comment );
	}

	/**
	 * Announces an internal comment deleted for good.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 * @param   mixed      $comment    The comment as it was.
	 *
	 * @return  void
	 */
	public function announce_deleted( int|string $comment_id, mixed $comment ): void {
		$comment = tiparna_ic_get_internal_comment( $comment );
		if ( \is_null( $comment ) ) {
			return;
		}

		/**
		 * Fires after an internal comment is deleted for good.
		 *
		 * Its meta is gone too, so nothing tells any more whether it was private.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \Tiparna_IC_Comment $comment The comment as it was.
		 */
		do_action( 'internal_comments/internal_comment/deleted', $comment );
	}

	// endregion
}
