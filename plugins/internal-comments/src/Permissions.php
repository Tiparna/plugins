<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Maps the plugin's meta capabilities, and core's edit_comment on an internal comment, to the capabilities the plugin grants.
 *
 * Each also needs access to edit the comment's post, and for a private comment, to be one of the users who made it private or to hold the private capability.
 *
 * @since   2.0.0
 * @version 2.0.2
 */
final class Permissions implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The meta capability to see one internal comment, which takes its id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SEE_COMMENT = 'see_tiparna_internal_comment';

	/**
	 * The meta capability to edit one internal comment, which takes its id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string EDIT_COMMENT = 'edit_tiparna_internal_comment';

	/**
	 * The meta capability to trash one internal comment, which takes its id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string TRASH_COMMENT = 'trash_tiparna_internal_comment';

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'map_meta_cap', array( $this, 'map_meta_cap' ), 10, 4 );
		add_filter( 'internal_comments/core_comment_actions/should_restrict', '__return_false' ); // The capabilities mapped here decide instead.
		add_filter( 'rest_request_before_callbacks', array( $this, 'guard_core_rest_comment' ), 10, 3 );
		// Before WooCommerce's handler for product reviews at -1 and core's at 1.
		add_action( 'wp_ajax_replyto-comment', array( $this, 'guard_core_replies' ), -10 );
	}

	// endregion

	// region HOOKS

	/**
	 * Returns the primitive capabilities a user needs to see, edit or trash an internal comment.
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 *
	 * @param   list<string> $caps    The primitive capabilities the user needs.
	 * @param   string       $cap     The capability checked.
	 * @param   int          $user_id The user's id.
	 * @param   array<mixed> $args    The check's arguments, the comment's id first.
	 *
	 * @return  array<string>
	 */
	public function map_meta_cap( array $caps, string $cap, int $user_id, array $args ): array {
		// Core trashes, deletes, restores and moderates a comment on edit_comment alone, so it asks for both capabilities.
		if ( 'edit_comment' === $cap ) {
			$comment = tiparna_ic_get_internal_comment( $args[0] ?? null );
			if ( \is_null( $comment ) ) {
				return $caps;
			}

			return \array_merge( map_meta_cap( self::EDIT_COMMENT, $user_id, (int) $comment->comment_ID ), map_meta_cap( self::TRASH_COMMENT, $user_id, (int) $comment->comment_ID ) );
		}

		if ( ! \in_array( $cap, array( self::SEE_COMMENT, self::EDIT_COMMENT, self::TRASH_COMMENT ), true ) ) {
			return $caps;
		}

		$comment = Comments::get_comment( $args[0] ?? null );
		$owners  = Comments::get_private_owners( $comment );
		if ( \is_null( $comment ) || \is_null( $owners ) ) {
			return array( 'do_not_allow' );
		}

		$is_author = 0 !== $user_id && (int) $comment->user_id === $user_id;
		$caps      = match ( $cap ) {
			self::SEE_COMMENT  => $is_author ? array() : array( Capabilities::SEE ),
			self::EDIT_COMMENT => $is_author ? array( Capabilities::EDIT ) : array( Capabilities::EDIT_OTHERS, Capabilities::SEE ),
			default            => $is_author ? array( Capabilities::TRASH ) : array( Capabilities::TRASH_OTHERS, Capabilities::SEE ),
		};
		if ( array() !== $owners && ! $is_author && ! \in_array( $user_id, $owners, true ) ) {
			$caps[] = Capabilities::SEE_PRIVATE;
		}

		return \array_merge( $caps, map_meta_cap( 'edit_post', $user_id, (int) $comment->comment_post_ID ) );
	}

	/**
	 * Refuses core's REST API a read, update or deletion of an internal comment the current user may not see, edit or trash.
	 *
	 * Core lets a comment's author read it, and any user who moderates comments update or delete one, before it asks about the comment itself. The check names the comment the route acts on, the request's id, which a query or body parameter can set apart from the route's.
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 *
	 * @param   mixed                                  $response The response so far, or an error.
	 * @param   array<mixed>                           $handler  The route's handler.
	 * @param   \WP_REST_Request<array<string, mixed>> $request  The request.
	 *
	 * @return  mixed
	 */
	public function guard_core_rest_comment( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		list( $controller, $method ) = \is_array( $handler['callback'] ) ? $handler['callback'] : array( null, null );

		$comment = $controller instanceof \WP_REST_Comments_Controller ? tiparna_ic_get_internal_comment( $request['id'] ) : null;
		if ( \is_null( $comment ) ) {
			return $response;
		}

		$is_allowed = match ( $method ) {
			'get_item'    => $comment->can_see(),
			'update_item' => $comment->can_edit() && ( ! isset( $request['status'] ) || $comment->can_trash() ), // A status can trash the comment.
			'delete_item' => $comment->can_trash(),
			default       => true, // The listing ignores an id.
		};
		return $is_allowed ? $response : new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that to this internal comment.', 'internal-comments' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Refuses core's reply action an internal comment, posted as one or as a reply to one, which the plugin's REST route alone posts.
	 *
	 * Core takes the comment's type and parent from the request, and drops a parent stored under the internal status, so its reply would land at the top of the list and lose the privacy it takes from a private thread.
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 *
	 * @return  void
	 */
	public function guard_core_replies(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Core verifies the nonce once this refusal has passed.
		$type      = isset( $_POST['comment_type'] ) && \is_string( $_POST['comment_type'] ) ? sanitize_key( wp_unslash( $_POST['comment_type'] ) ) : '';
		$parent_id = absint( $_POST['comment_ID'] ?? 0 ); // @phpstan-ignore argument.type (Core casts the parent's id as sent.)
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( Comments::TYPE === $type || true === tiparna_ic_is_internal_comment( $parent_id ) ) {
			wp_die( -1, '', array( 'response' => 403 ) );
		}
	}

	// endregion
}
