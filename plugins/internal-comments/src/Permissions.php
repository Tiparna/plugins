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
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'map_meta_cap', array( $this, 'map_meta_cap' ), 10, 4 );
		add_filter( 'internal_comments/core_comment_actions/should_restrict', array( $this, 'relax_core_comment_actions' ) );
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
	 * @return  list<string>
	 */
	public function map_meta_cap( array $caps, string $cap, int $user_id, array $args ): array {
		// Core trashes, deletes, restores and moderates a comment on edit_comment alone, so it asks for both capabilities.
		if ( 'edit_comment' === $cap ) {
			$comment = isset( $args[0] ) ? get_comment( $args[0] ) : null; // @phpstan-ignore argument.type (Core's own mapping resolves the argument as given, an empty one naming the loop's comment.)
			if ( ! $comment instanceof \WP_Comment || Comments::TYPE !== $comment->comment_type ) {
				return $caps;
			}

			return $this->get_unique( \array_merge( map_meta_cap( self::EDIT_COMMENT, $user_id, (int) $comment->comment_ID ), map_meta_cap( self::TRASH_COMMENT, $user_id, (int) $comment->comment_ID ) ) );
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

		return $this->get_unique( \array_merge( $caps, map_meta_cap( 'edit_post', $user_id, (int) $comment->comment_post_ID ) ) );
	}

	/**
	 * Relaxes the safeguard that refuses WordPress's own actions on internal comments, which the plugin's capabilities decide once it has booted.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public function relax_core_comment_actions(): bool {
		return false;
	}

	/**
	 * Refuses core's REST API a read, update or deletion of an internal comment the current user may not see, edit or trash.
	 *
	 * Core lets a comment's author read it, and any user who moderates comments update or delete one, before it asks about the comment itself. The check names the comment the route acts on, the request's id, which a query or body parameter can set apart from the route's.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed                                  $response The response so far, or an error.
	 * @param   mixed                                  $handler  The route's handler.
	 * @param   \WP_REST_Request<array<string, mixed>> $request  The request.
	 *
	 * @return  mixed
	 */
	public function guard_core_rest_comment( mixed $response, mixed $handler, \WP_REST_Request $request ): mixed {
		$callback   = \is_array( $handler ) ? ( $handler['callback'] ?? null ) : null;
		$capability = \is_array( $callback ) && ( $callback[0] ?? null ) instanceof \WP_REST_Comments_Controller ? match ( $callback[1] ?? null ) {
			'get_item'    => self::SEE_COMMENT,
			'update_item' => self::EDIT_COMMENT,
			'delete_item' => self::TRASH_COMMENT,
			default       => null,
		} : null;
		$comment_id = \is_numeric( $request['id'] ) ? (int) $request['id'] : 0;
		if ( is_wp_error( $response ) || \is_null( $capability ) || true !== tiparna_ic_is_internal_comment( $comment_id ) || current_user_can( $capability, $comment_id ) ) {
			return $response;
		}

		return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that to this internal comment.', 'internal-comments' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Refuses core's reply action an internal comment, posted as one or as a reply to one, which the plugin's REST route alone posts.
	 *
	 * Core takes the comment's type and parent from the request, and drops a parent stored under the internal status, so its reply would land at the top of the list and lose the privacy it takes from a private thread.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function guard_core_replies(): void {
		// Core casts the parent's id whatever its shape, an array included, so the guard reads the id core acts on.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Core verifies the nonce once this refusal has passed.
		$type      = isset( $_POST['comment_type'] ) && \is_string( $_POST['comment_type'] ) ? sanitize_key( wp_unslash( $_POST['comment_type'] ) ) : '';
		$parent_id = isset( $_POST['comment_ID'] ) && ( \is_scalar( $_POST['comment_ID'] ) || \is_array( $_POST['comment_ID'] ) ) ? absint( $_POST['comment_ID'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( Comments::TYPE === $type || true === tiparna_ic_is_internal_comment( $parent_id ) ) {
			wp_die( -1, '', array( 'response' => 403 ) );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns a list of primitive capabilities without its repeats.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string> $caps The capabilities.
	 *
	 * @return  list<string>
	 */
	protected function get_unique( array $caps ): array {
		return \array_values( \array_unique( $caps ) );
	}

	// endregion
}
