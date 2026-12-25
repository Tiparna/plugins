<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Keeps internal comments under their own status through every way WordPress changes a comment, and records each change to an internal comment's content.
 *
 * The status is what keeps them out of WordPress's queries, counts, feeds and REST API, so a comment stored, approved, held, marked spam or restored from the trash under another status is put back under it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Comments implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The comment type of internal comments.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string TYPE = 'tiparna_internal';

	/**
	 * The status internal comments are stored under, which no WordPress query of comments includes unless it names it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string STATUS = 'tiparna_internal';

	/**
	 * The comment meta key that holds 'yes' on an internal comment its author marked private.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_PRIVATE = '_tiparna_ic_is_private';

	/**
	 * The comment meta key that holds the id of each change to an internal comment's text, one row per change, oldest first.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_CHANGE_ID = '_tiparna_ic_change_id';

	/**
	 * The start of the comment meta key that holds the text a change replaced, which the change's id ends.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_PREVIOUS_CONTENT = '_tiparna_ic_previous_content_';

	/**
	 * The start of the comment meta key that holds the id of the user who made a change, which the change's id ends.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_CHANGED_BY = '_tiparna_ic_changed_by_';

	/**
	 * The start of the comment meta key that holds the time of a change, which the change's id ends.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_CHANGED_TIME = '_tiparna_ic_changed_time_';

	/**
	 * The meta key under which a reply carries its parent past wp_new_comment(), until restore_reply_parent() reads and deletes it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string META_REPLY_PARENT = '_tiparna_ic_reply_parent';

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		// Before any other listener reads the reply's thread or privacy.
		add_action( 'wp_insert_comment', array( $this, 'restore_reply_parent' ), 1 );
		add_action( 'wp_insert_comment', array( $this, 'keep_inserted_internal' ) );
		// Before wp_new_comment_notify_postauthor(), which wp_set_comment_status() hooks to mail an approved comment to the post's author.
		add_action( 'wp_set_comment_status', array( $this, 'keep_internal' ), 1 );
		// After every listener of WordPress's own announcement of the change the plugin undoes.
		add_action( 'transition_comment_status', array( $this, 'announce_kept_internal' ), \PHP_INT_MAX, 3 );
		// WooCommerce counts afresh without internal comments, so its adjustments of its cached counts pass over them too.
		if ( remove_action( 'wp_insert_comment', array( 'WC_Comments', 'increment_comments_count_cache_on_wp_insert_comment' ) ) ) {
			add_action( 'wp_insert_comment', array( $this, 'count_inserted_for_woocommerce' ), 10, 2 );
		}

		if ( remove_action( 'transition_comment_status', array( 'WC_Comments', 'update_comments_count_cache_on_comment_status_change' ) ) ) {
			add_action( 'transition_comment_status', array( $this, 'count_transition_for_woocommerce' ), 10, 3 );
		}

		add_action( 'untrash_comment', array( $this, 'prepare_restore' ) );
		add_filter( 'get_comment_link', array( $this, 'link_to_edit_screen' ), \PHP_INT_MAX, 2 );
		add_action( 'trashed_comment', array( $this, 'trash_replies' ) );
		add_action( 'untrashed_comment', array( $this, 'restore_replies' ) );
		add_action( 'edit_comment', array( $this, 'announce_update' ) );
		add_action( 'deleted_comment', array( $this, 'announce_deletion' ), 10, 2 );
		add_action( 'untrashed_post_comments', array( $this, 'keep_post_comments_internal' ) );
		add_filter( 'preprocess_comment', array( $this, 'keep_reply_internal' ), \PHP_INT_MAX );
		add_filter( 'rest_pre_insert_comment', array( $this, 'keep_reply_internal' ), \PHP_INT_MAX );
		add_filter( 'wp_update_comment_data', array( $this, 'filter_update_data' ), \PHP_INT_MAX, 2 );
		add_filter( 'update_comment_metadata', array( $this, 'guard_privacy' ), 10, 4 );
		add_filter( 'delete_comment_metadata', array( $this, 'guard_privacy' ), 10, 3 );
		add_action( 'delete_comment', array( $this, 'keep_replies_private' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns the comment that an id, a comment or an array holding a comment_ID names, internal or not, or null when there is none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $comment The comment's id, the comment, or an array with its comment_ID.
	 *
	 * @return  \WP_Comment|null
	 */
	public static function get_comment( mixed $comment ): ?\WP_Comment {
		if ( \is_array( $comment ) ) {
			$comment = $comment['comment_ID'] ?? null;
		}

		// WordPress reads an empty id as the comment of the current loop.
		if ( ! $comment instanceof \WP_Comment && ( ! \is_numeric( $comment ) || (int) $comment <= 0 ) ) {
			return null;
		}

		$comment = get_comment( $comment instanceof \WP_Comment ? $comment : (int) $comment );
		return $comment instanceof \WP_Comment ? $comment : null;
	}

	/**
	 * Returns a post's type, or an order's type where WooCommerce stores the order in its order tables, or null when there is no such post or order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|null $post_id Optional. The post's or order's id. Default is the current post.
	 *
	 * @return  string|null
	 */
	public static function get_post_type( ?int $post_id = null ): ?string {
		$post_type = get_post_type( $post_id );
		$post_id   = $post_id ?? get_the_ID();

		// An order in the order tables has no post, or only a placeholder, so WooCommerce names its type.
		if ( ( false === $post_type || 'shop_order_placehold' === $post_type ) && \is_int( $post_id ) && $post_id > 0 && \class_exists( OrderUtil::class ) ) {
			$post_type = OrderUtil::get_order_type( $post_id );
		}

		return \is_string( $post_type ) && '' !== $post_type ? $post_type : null;
	}

	/**
	 * Returns whether a post id names a WooCommerce order of any type, on either order storage.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $post_id The post's or order's id.
	 *
	 * @return  bool
	 */
	public static function is_order( int $post_id ): bool {
		return \class_exists( OrderUtil::class ) && \in_array( self::get_post_type( $post_id ), wc_get_order_types(), true );
	}

	/**
	 * Returns an order's title as WooCommerce's screens name it, such as "Order #14", or null for a post that is not an order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $post_id The post's or order's id.
	 *
	 * @return  string|null
	 */
	public static function get_order_title( int $post_id ): ?string {
		$order = self::is_order( $post_id ) ? wc_get_order( $post_id ) : null;
		/* translators: %s: The order's number. */
		return $order instanceof \WC_Order ? \sprintf( __( 'Order #%s', 'internal-comments' ), $order->get_order_number() ) : null;
	}

	/**
	 * Returns the ids of the users who wrote the comments that make an internal comment private, being the comment and those of its ancestors marked private, or null for a comment that is not internal.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $comment The comment's id, the comment, or an array with its comment_ID.
	 *
	 * @return  list<int>|null
	 */
	public static function get_private_owners( mixed $comment ): ?array {
		$comment = self::get_comment( $comment );
		if ( \is_null( $comment ) || self::TYPE !== $comment->comment_type ) {
			return null;
		}

		$owners = array();
		$node   = $comment;
		while ( ! \is_null( $node ) ) {
			if ( self::is_marked_private( (int) $node->comment_ID ) ) {
				$owners[] = (int) $node->user_id;
			}

			$node = self::get_comment( $node->comment_parent );
		}

		return $owners;
	}

	/**
	 * Returns a copy of a comment read in a thread whose replies, at every depth, are only those the current user can see.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WP_Comment $comment The comment, its replies filled by a threaded query.
	 *
	 * @return  \WP_Comment
	 */
	public static function keep_visible_replies( \WP_Comment $comment ): \WP_Comment {
		$fields = $comment->to_array();
		unset( $fields['children'], $fields['populated_children'], $fields['post_fields'] );

		$thread = new \WP_Comment( (object) $fields );
		$thread->populated_children( true );
		foreach ( $comment->get_children() as $reply ) {
			if ( $reply instanceof \WP_Comment && current_user_can( Permissions::SEE_COMMENT, (int) $reply->comment_ID ) ) {
				$thread->add_child( self::keep_visible_replies( $reply ) );
			}
		}

		return $thread;
	}

	/**
	 * Returns whether a comment is itself marked private, unlike tiparna_ic_is_private_comment(), which also counts the comments above it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $comment_id The comment's id.
	 *
	 * @return  bool
	 */
	public static function is_marked_private( int $comment_id ): bool {
		return \filter_var( get_comment_meta( $comment_id, self::META_PRIVATE, true ), \FILTER_VALIDATE_BOOL );
	}

	/**
	 * Returns whether the current user may mark an internal comment private, which the site's setting and the private capability both allow.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public static function can_mark_private(): bool {
		return Options::get_bool( 'tiparna_ic_private_comments_enabled' ) && current_user_can( Capabilities::INSERT_PRIVATE );
	}

	/**
	 * Returns whether any internal comment replies to a comment, whatever its status.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $comment_id The comment's id.
	 *
	 * @return  bool
	 */
	public static function has_replies( int $comment_id ): bool {
		return array() !== self::get_reply_ids( $comment_id, 'any' );
	}

	/**
	 * Returns whether a comment can parent an internal comment on a post, which only an internal comment of that post can.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $parent_id The parent's id.
	 * @param   int $post_id   The id of the reply's post.
	 *
	 * @return  bool
	 */
	public static function is_valid_parent( int $parent_id, int $post_id ): bool {
		$parent = self::get_comment( $parent_id );
		return ! \is_null( $parent ) && self::TYPE === $parent->comment_type && (int) $parent->comment_post_ID === $post_id;
	}

	// endregion

	// region HOOKS

	/**
	 * Puts an internal comment whose status WordPress changed back under the internal status, before WordPress announces the change.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  void
	 */
	public function keep_internal( int|string $comment_id ): void {
		$this->put_back( $comment_id );
	}

	/**
	 * Puts an internal comment stored under another status that would show it, such as one an import stores approved, back under the internal status, announces the move as a status change, since WordPress announces none for a new comment, and then announces the comment itself.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  void
	 */
	public function keep_inserted_internal( int|string $comment_id ): void {
		$replaced = $this->put_back( $comment_id );
		$stored   = self::get_comment( $comment_id );
		if ( ! \is_null( $replaced ) && ! \is_null( $stored ) ) {
			wp_transition_comment_status( self::STATUS, $replaced, $stored );
		}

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
	 * Announces the move of an internal comment back under the internal status after WordPress announces the change the plugin undid, so whatever follows status changes ends where the comment is.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $new_status The status WordPress announced.
	 * @param   int|string $old_status The status the comment had before.
	 * @param   mixed      $comment    The comment.
	 *
	 * @return  void
	 */
	public function announce_kept_internal( int|string $new_status, int|string $old_status, mixed $comment ): void {
		if ( ! $comment instanceof \WP_Comment || self::TYPE !== $comment->comment_type || self::STATUS === $new_status ) {
			return;
		}

		$stored = self::get_comment( (int) $comment->comment_ID );
		if ( ! \is_null( $stored ) && self::STATUS === $stored->comment_approved ) {
			wp_transition_comment_status( self::STATUS, (string) $new_status, $stored );
		}
	}

	/**
	 * Lets WooCommerce adjust its cached comment counts for an inserted comment other than an internal one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 * @param   mixed      $comment    The comment.
	 *
	 * @return  void
	 */
	public function count_inserted_for_woocommerce( int|string $comment_id, mixed $comment ): void {
		if ( $comment instanceof \WP_Comment && self::TYPE !== $comment->comment_type ) {
			\WC_Comments::increment_comments_count_cache_on_wp_insert_comment( (int) $comment_id, $comment );
		}
	}

	/**
	 * Lets WooCommerce adjust its cached comment counts for a status change of a comment other than an internal one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $new_status The comment's new status.
	 * @param   int|string $old_status The comment's old status.
	 * @param   mixed      $comment    The comment.
	 *
	 * @return  void
	 */
	public function count_transition_for_woocommerce( int|string $new_status, int|string $old_status, mixed $comment ): void {
		if ( $comment instanceof \WP_Comment && self::TYPE !== $comment->comment_type ) {
			\WC_Comments::update_comments_count_cache_on_comment_status_change( $new_status, $old_status, $comment );
		}
	}

	/**
	 * Lets WordPress restore a trashed internal comment, which it does only to a status of its own, after which keep_internal() puts it back under the internal status.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  void
	 */
	public function prepare_restore( int|string $comment_id ): void {
		if ( true === tiparna_ic_is_internal_comment( $comment_id ) ) {
			update_comment_meta( (int) $comment_id, '_wp_trash_meta_status', '0' );
		}
	}

	/**
	 * Returns an internal comment's link to its place in the meta box on its post's or order's edit screen, since the front end never shows it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed       $link    The comment's link, which an earlier callback that returns nothing leaves null.
	 * @param   \WP_Comment $comment The comment.
	 *
	 * @return  mixed
	 */
	public function link_to_edit_screen( mixed $link, \WP_Comment $comment ): mixed {
		if ( self::TYPE !== $comment->comment_type ) {
			return $link;
		}

		$post_id = (int) $comment->comment_post_ID;
		$edit    = self::is_order( $post_id ) ? OrderUtil::get_order_admin_edit_url( $post_id ) : get_edit_post_link( $post_id, 'url' );

		return \is_string( $edit ) && '' !== $edit ? $edit . '#' . ( 0 === (int) $comment->comment_parent ? 'comment-' : 'reply-' ) . $comment->comment_ID : $link;
	}

	/**
	 * Announces an internal comment moved to the trash and trashes its internal replies, each of which does the same in turn.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The trashed comment's id.
	 *
	 * @return  void
	 */
	public function trash_replies( int|string $comment_id ): void {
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

		foreach ( self::get_reply_ids( (int) $comment_id, self::STATUS ) as $reply ) {
			wp_trash_comment( $reply );
		}
	}

	/**
	 * Announces an internal comment restored from the trash and restores its trashed internal replies, each of which does the same in turn.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The restored comment's id.
	 *
	 * @return  void
	 */
	public function restore_replies( int|string $comment_id ): void {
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

		foreach ( self::get_reply_ids( (int) $comment_id, 'trash' ) as $reply ) {
			wp_untrash_comment( $reply );
		}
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
	public function announce_update( int|string $comment_id ): void {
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
	public function announce_deletion( int|string $comment_id, mixed $comment ): void {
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

	/**
	 * Puts a restored post's internal comments back under the internal status, which WordPress restores from what it recorded at trashing, approved for a post v1 trashed.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $post_id The restored post's id.
	 *
	 * @return  void
	 */
	public function keep_post_comments_internal( int $post_id ): void {
		$comments = get_comments(
			array(
				'post_id' => $post_id,
				'type'    => self::TYPE,
				'status'  => array( 'hold', 'approve', 'spam' ),
				'fields'  => 'ids',
			)
		);
		foreach ( \is_array( $comments ) ? $comments : array() as $comment_id ) {
			$this->put_back( $comment_id );
		}
	}

	/**
	 * Makes a reply to an internal comment internal where WordPress itself stores it, over XML-RPC or through its REST API, since it would otherwise become a comment anyone can read.
	 *
	 * The reply keeps its parent only on the parent's own post. The REST API stores that parent, while wp_new_comment() drops one stored under the internal status, so the reply's meta also carries it to restore_reply_parent().
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $data The new comment's fields, or the error an earlier callback of the REST API's filter returned.
	 *
	 * @return  mixed
	 */
	public function keep_reply_internal( mixed $data ): mixed {
		$parent_id = \is_array( $data ) ? (int) \filter_var( $data['comment_parent'] ?? 0, \FILTER_VALIDATE_INT ) : 0;
		if ( ! \is_array( $data ) || true !== tiparna_ic_is_internal_comment( $parent_id ) ) {
			return $data;
		}

		$post_id   = (int) \filter_var( $data['comment_post_ID'] ?? 0, \FILTER_VALIDATE_INT );
		$parent_id = self::is_valid_parent( $parent_id, $post_id ) ? $parent_id : 0;

		$meta = \is_array( $data['comment_meta'] ?? null ) ? $data['comment_meta'] : array();

		return array(
			'comment_type'   => self::TYPE,
			'comment_parent' => $parent_id,
			'comment_meta'   => ( 0 === $parent_id ? array() : array( self::META_REPLY_PARENT => $parent_id ) ) + $meta,
		) + $data;
	}

	/**
	 * Puts back the parent that wp_new_comment() dropped from a reply to an internal comment, so the reply shows in its thread and is private where the thread is.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   int|string $comment_id The new comment's id.
	 *
	 * @return  void
	 */
	public function restore_reply_parent( int|string $comment_id ): void {
		global $wpdb;

		$parent_id = true === tiparna_ic_is_internal_comment( $comment_id ) ? (int) \filter_var( get_comment_meta( (int) $comment_id, self::META_REPLY_PARENT, true ), \FILTER_VALIDATE_INT ) : 0;
		if ( 0 === $parent_id ) {
			return;
		}

		$wpdb->update( $wpdb->comments, array( 'comment_parent' => $parent_id ), array( 'comment_ID' => (int) $comment_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_update_comment() changes only an internal comment's text, and the cache is cleaned below.
		clean_comment_cache( (int) $comment_id );
		delete_metadata( 'comment', absint( $comment_id ), self::META_REPLY_PARENT );
	}

	/**
	 * Keeps every field of an internal comment but its content as stored, and records the content it replaces.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed>|\WP_Error $data    The comment's fields to store, unslashed.
	 * @param   array<string, mixed>           $comment The comment's stored fields, slashed.
	 *
	 * @return  array<string, mixed>|\WP_Error
	 */
	public function filter_update_data( array|\WP_Error $data, array $comment ): array|\WP_Error {
		if ( is_wp_error( $data ) || self::TYPE !== ( $comment['comment_type'] ?? null ) ) {
			return $data;
		}

		$comment_id = (int) \filter_var( $comment['comment_ID'] ?? 0, \FILTER_VALIDATE_INT );
		$previous   = wp_unslash( $comment['comment_content'] ?? '' );
		if ( ( $data['comment_content'] ?? '' ) !== $previous ) {
			$change_id = wp_generate_uuid4();
			add_comment_meta( $comment_id, self::META_CHANGE_ID, wp_slash( $change_id ) );
			add_comment_meta( $comment_id, self::META_PREVIOUS_CONTENT . $change_id, wp_slash( $previous ) );
			add_comment_meta( $comment_id, self::META_CHANGED_BY . $change_id, get_current_user_id() );
			add_comment_meta( $comment_id, self::META_CHANGED_TIME . $change_id, \time() );
		}

		return array( 'comment_content' => $data['comment_content'] ?? $previous ) + \array_map( 'wp_unslash', $comment );
	}

	/**
	 * Marks the replies of an internal comment marked private as private themselves before WordPress deletes it, as WordPress then hands them to its parent, which would drop the privacy they took from it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int|string $comment_id The id of the comment WordPress deletes.
	 *
	 * @return  void
	 */
	public function keep_replies_private( int|string $comment_id ): void {
		if ( true !== tiparna_ic_is_internal_comment( $comment_id ) || ! self::is_marked_private( (int) $comment_id ) ) {
			return;
		}

		$replies = self::get_reply_ids( (int) $comment_id, 'any' );

		// The plugin carries the privacy over, whoever deletes the comment.
		remove_filter( 'update_comment_metadata', array( $this, 'guard_privacy' ) );
		try {
			foreach ( $replies as $reply ) {
				update_comment_meta( $reply, self::META_PRIVATE, 'yes' );
			}
		} finally {
			add_filter( 'update_comment_metadata', array( $this, 'guard_privacy' ), 10, 4 );
		}
	}

	/**
	 * Refuses a change to whether an internal comment is private by a signed-in user other than its author, turning one private by a signed-in user who may not mark comments private, and turning one private once anyone has replied to it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed  $check      Null to let the change proceed, or the result that replaces it.
	 * @param   int    $comment_id The comment's id.
	 * @param   string $meta_key   The meta key changed.
	 * @param   mixed  $meta_value The value written, or null where the meta is deleted.
	 *
	 * @return  mixed
	 */
	public function guard_privacy( mixed $check, int $comment_id, string $meta_key, mixed $meta_value = null ): mixed {
		if ( self::META_PRIVATE !== $meta_key ) {
			return $check;
		}

		// A comment turns private only before anyone replies, since a reply's author would otherwise own the private thread once the comment above is deleted.
		$turns_private = true === \filter_var( $meta_value, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE ) && ! self::is_marked_private( $comment_id );
		if ( $turns_private && self::has_replies( $comment_id ) ) {
			return false;
		}

		if ( 0 === get_current_user_id() ) {
			return $check;
		}

		$comment = self::get_comment( $comment_id );
		return ( ! \is_null( $comment ) && get_current_user_id() !== (int) $comment->user_id ) || ( $turns_private && ! self::can_mark_private() ) ? false : $check;
	}

	// endregion

	// region HELPERS

	/**
	 * Puts an internal comment stored under a status that would show it back under the internal status, and returns the status it replaced, or null where it moved nothing or its write failed.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   int|string $comment_id The comment's id.
	 *
	 * @return  string|null
	 */
	protected function put_back( int|string $comment_id ): ?string {
		global $wpdb;

		$comment = self::get_comment( $comment_id );
		if ( \is_null( $comment ) || self::TYPE !== $comment->comment_type || \in_array( $comment->comment_approved, array( self::STATUS, 'trash', 'post-trashed' ), true ) ) {
			return null;
		}

		$moved = $wpdb->update( $wpdb->comments, array( 'comment_approved' => self::STATUS ), array( 'comment_ID' => (int) $comment->comment_ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_set_comment_status() refuses a status of its own, and the cache is cleaned below.
		if ( false === $moved ) {
			// WordPress has already approved the comment it is about to mail the post's author about.
			remove_action( 'wp_set_comment_status', 'wp_new_comment_notify_postauthor' );
			return null;
		}

		clean_comment_cache( (int) $comment->comment_ID );
		wp_update_comment_count( (int) $comment->comment_post_ID );

		return $comment->comment_approved;
	}

	/**
	 * Returns the ids of the internal replies to a comment under a status, or under any status.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int    $comment_id The comment's id.
	 * @param   string $status     The replies' status, or 'any'.
	 *
	 * @return  list<int>
	 */
	protected static function get_reply_ids( int $comment_id, string $status ): array {
		$replies = get_comments(
			array(
				'parent' => $comment_id,
				'type'   => self::TYPE,
				'status' => $status,
				'fields' => 'ids',
			)
		);
		return \is_array( $replies ) ? \array_map( 'intval', \array_values( $replies ) ) : array();
	}

	// endregion
}
