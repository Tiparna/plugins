<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the plugin's safeguards, the restrictions that hold even when the rest of the plugin fails to load: WordPress's own actions on internal comments stay refused unless the booted plugin relaxes them, and WooCommerce's note routes, comment queries and feeds, core's REST and XML-RPC listings and the mail to a post's author stay off them.
 *
 * The entry requires it by path before the floor gate, so it parses on PHP 7.4 and calls only what the oldest WordPress the bootstrap package runs on provides.
 *
 * @since   2.0.0
 * @version 2.0.2
 */
final class Safeguards {
	// region FIELDS AND CONSTANTS

	/**
	 * The type of the plugin's internal comments.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const TYPE = 'tiparna_internal';

	/**
	 * The status the plugin's internal comments are stored under.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const STATUS = 'tiparna_internal';

	/**
	 * The type v1 stored internal comments under, which each keeps until the plugin's migration reaches it, on a site below the plugin's floors for as long as it stays there.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const V1_TYPE = 'dws_internal';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Hooks the safeguards, as static closures, so that only their own filters relax them.
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 *
	 * @return  void
	 */
	public static function register(): void {
		// Runs last, so no capability mapping that runs after it can reopen what it refuses.
		add_filter(
			'map_meta_cap',
			static function ( array $caps, string $cap, int $user_id, array $args ): array {
				$comment = 'edit_comment' === $cap && isset( $args[0] ) ? get_comment( $args[0] ) : null; // @phpstan-ignore argument.type (Core's own mapping resolves the argument as given, an empty one naming the loop's comment.)
				return self::is_internal( $comment ) && self::is_restricted( $comment ) ? array( 'do_not_allow' ) : $caps;
			},
			\PHP_INT_MAX,
			4
		);

		// Core's REST API lets a user who moderates comments update or delete one before it asks about edit_comment, and WooCommerce's note routes read and delete any comment on the order.
		add_filter(
			'rest_request_before_callbacks',
			static function ( $response, array $handler, \WP_REST_Request $request ) {
				list( $controller, $method ) = \is_array( $handler['callback'] ) ? $handler['callback'] : array( null, null );

				$is_note = $controller instanceof \WC_REST_Order_Notes_V1_Controller;
				$is_core = $controller instanceof \WP_REST_Comments_Controller;
				if ( ( ! $is_note && ! $is_core ) || ! \in_array( $method, array( 'get_item', 'update_item', 'delete_item' ), true ) ) {
					return $response;
				}

				$comment = \is_numeric( $request['id'] ) ? get_comment( (int) $request['id'] ) : null;
				if ( ! self::is_internal( $comment ) ) {
					return $response;
				}

				if ( $is_note ) {
					return new \WP_Error( 'woocommerce_rest_invalid_id', __( 'Invalid resource ID.', 'internal-comments' ), array( 'status' => 404 ) );
				}

				return self::is_restricted( $comment ) ? new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that to this internal comment.', 'internal-comments' ), array( 'status' => rest_authorization_required_code() ) ) : $response;
			},
			10,
			3
		);

		// WooCommerce's note deletion casts whatever note id it is sent and deletes the comment it names for good, whatever its type, so the refusal reads the id as WooCommerce does.
		add_action(
			'wp_ajax_woocommerce_delete_order_note',
			static function (): void {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the nonce once this refusal has passed.
				$note_id = absint( $_POST['note_id'] ?? 0 ); // @phpstan-ignore argument.type (WooCommerce casts the id as sent.)
				if ( self::is_internal( get_comment( $note_id ) ) ) {
					wp_die( -1, '', array( 'response' => 403 ) );
				}
			},
			-10
		);

		// WordPress mails the author of a post the text of a comment that is approved, or of any comment where another plugin asks it to.
		add_filter(
			'comment_notification_recipients',
			static function ( $recipients, int $comment_id ) {
				return self::is_internal( get_comment( $comment_id ) ) ? array() : $recipients;
			},
			\PHP_INT_MAX,
			2
		);

		// 1.2.4 stored internal comments approved, and a query for any status lists them too, so their type keeps them out.
		add_filter(
			'comments_clauses',
			static function ( array $clauses, \WP_Comment_Query $query ): array {
				// Before the boot, a query that names internal comments comes from input the plugin has not judged, such as the Comments screen's type from its URL.
				$lists_internal = self::has_booted() && self::names_internal_comments( $query->query_vars );

				// WooCommerce leaves product reviews out of no query that names types to leave out, so the type goes into the WHERE clause.
				$where            = \is_string( $clauses['where'] ?? null ) ? $clauses['where'] : '';
				$clauses['where'] = ( '' === $where ? '' : "$where AND " ) . self::get_type_condition( $lists_internal );

				return $clauses;
			},
			10,
			2
		);
		add_filter(
			'comment_feed_where',
			static function ( string $where ): string {
				return $where . ' AND ' . self::get_type_condition( false );
			}
		);

		// WordPress caches a query's results under its arguments, so before the boot a query that names internal comments, which then returns none, takes a cache domain of its own, apart from the booted plugin's answers.
		add_action(
			'pre_get_comments',
			static function ( \WP_Comment_Query $query ): void {
				if ( ! self::has_booted() && self::names_internal_comments( $query->query_vars ) ) {
					$query->query_vars['cache_domain'] = 'tiparna_internal_unbooted';
				}
			}
		);

		// Core's REST listing and WooCommerce's Reviews screen let a user who moderates comments name any type and status, so internal comments reach REST only through the plugin's own routes, and never that screen.
		foreach ( array( 'rest_comment_query', 'woocommerce_product_reviews_list_table_prepare_items_args' ) as $listing ) {
			add_filter(
				$listing,
				static function ( array $args ): array {
					$args['type__not_in'] = self::exclude_internal_type( $args['type__not_in'] ?? array() );
					return $args;
				}
			);
		}

		// XML-RPC's wp.getComments lists the comments of any status a user who moderates comments names and takes no type, so a query that names the type is the plugin's own.
		add_action(
			'pre_get_comments',
			static function ( \WP_Comment_Query $query ): void {
				if ( \defined( 'XMLRPC_REQUEST' ) && true === XMLRPC_REQUEST && ! self::names_internal_type( $query->query_vars ) ) {
					$query->query_vars['type__not_in'] = self::exclude_internal_type( $query->query_vars['type__not_in'] ?? array() );
				}
			}
		);
	}

	/**
	 * Returns whether a comment query's arguments name the internal type among the types it lists.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $query_vars The query's arguments.
	 *
	 * @return  bool
	 */
	public static function names_internal_type( array $query_vars ): bool {
		return \in_array( self::TYPE, \array_merge( (array) ( $query_vars['type'] ?? array() ), (array) ( $query_vars['type__in'] ?? array() ) ), true );
	}

	/**
	 * Returns a comment query's excluded types with the internal type and v1's among them.
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 *
	 * @param   mixed $excluded The types the query excludes, as a list or a single type.
	 *
	 * @return  array<mixed>
	 */
	public static function exclude_internal_type( $excluded ): array {
		return \array_merge( (array) $excluded, array( self::TYPE, self::V1_TYPE ) );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether a comment query's arguments name the internal type or the internal status, reading the status argument as WordPress does, from a list or a comma-separated string.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $query_vars The query's arguments.
	 *
	 * @return  bool
	 */
	protected static function names_internal_comments( array $query_vars ): bool {
		return self::names_internal_type( $query_vars ) || \in_array( self::STATUS, wp_parse_list( $query_vars['status'] ?? array() ), true ); // @phpstan-ignore argument.type (WP_Comment_Query parses the query's statuses as given.)
	}

	/**
	 * Returns the SQL condition that leaves internal comments out of a query on the comments table, or only those still under v1's type.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   bool $lists_internal Whether the query lists the plugin's internal comments.
	 *
	 * @return  string
	 */
	protected static function get_type_condition( bool $lists_internal ): string {
		global $wpdb;

		// The plugin's capabilities do not cover a comment still under v1's type, so no query returns one.
		$excluded = $lists_internal ? array( self::V1_TYPE ) : array( self::TYPE, self::V1_TYPE );
		// The comments table's name comes from WordPress, and wpdb::prepare() takes identifiers only since WordPress 6.2.
		return "$wpdb->comments.comment_type NOT IN ('" . \implode( "', '", $excluded ) . "')";
	}

	/**
	 * Returns whether a value is an internal comment, the plugin's or one still under v1's type.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $comment The value, such as what get_comment() returned.
	 *
	 * @return  bool
	 *
	 * @phpstan-assert-if-true  \WP_Comment $comment
	 */
	protected static function is_internal( $comment ): bool {
		return $comment instanceof \WP_Comment && \in_array( $comment->comment_type, array( self::TYPE, self::V1_TYPE ), true );
	}

	/**
	 * Returns whether WordPress's own actions on an internal comment stay refused, as they do on every comment still under v1's type.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WP_Comment $comment The comment.
	 *
	 * @return  bool
	 */
	protected static function is_restricted( \WP_Comment $comment ): bool {
		/**
		 * Filters whether WordPress's own actions on an internal comment stay refused.
		 *
		 * Only an explicit false, once the plugin has booted, leaves them to its capabilities.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   bool $restricted Whether WordPress's actions on the comment stay refused.
		 * @param   int  $comment_id The comment's id.
		 */
		return self::V1_TYPE === $comment->comment_type || ! self::is_relaxed( apply_filters( 'internal_comments/core_comment_actions/should_restrict', true, (int) $comment->comment_ID ) );
	}

	/**
	 * Returns whether a safeguard's filtered value relaxes it, which takes an explicit false once the plugin has finished booting.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $filtered The value the safeguard's filter returned for true.
	 *
	 * @return  bool
	 */
	protected static function is_relaxed( $filtered ): bool {
		return self::has_booted() && false === $filtered;
	}

	/**
	 * Returns whether the plugin has finished booting in this request.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected static function has_booted(): bool {
		return 0 < did_action( 'internal_comments/boot/succeeded' );
	}

	// endregion
}
