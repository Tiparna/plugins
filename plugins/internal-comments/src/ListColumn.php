<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds a column to the lists of the selected post types and order types, which counts each post's internal comments and opens a quick view of them.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class ListColumn implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The id of the posts list column.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string COLUMN = 'tiparna-internal-comments';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Assets $assets The registrar of the plugin's built scripts and styles.
	 */
	public function __construct( protected Assets $assets ) {}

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
		foreach ( Options::get_list( 'tiparna_ic_post_types' ) as $post_type ) {
			// WooCommerce rebuilds its orders' and coupons' columns on this hook at the default priority.
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'insert_column' ), 20 );
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_cell' ), 10, 2 );

			// WooCommerce's order tables list each order type through hooks of its own, which other post types never reach.
			add_filter( "woocommerce_{$post_type}_list_table_columns", array( $this, 'insert_column' ) );
			add_action( "woocommerce_{$post_type}_list_table_custom_column", array( $this, 'render_order_cell' ), 10, 2 );
		}

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list_assets' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Inserts the internal comments column after the comments column, or after the title where the list has none, in the list of the post or order type whose columns hook runs, where the column shows.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $columns The list's columns.
	 *
	 * @return  array<string, string>
	 */
	public function insert_column( array $columns ): array {
		// One callback serves every selected type, so the running hook names the list's.
		if ( 1 !== \preg_match( '/^(?:manage|woocommerce)_(.+)_(?:posts|list_table)_columns$/', (string) current_filter(), $matches ) || ! $this->is_shown_for( $matches[1] ) ) {
			return $columns;
		}

		$preceding = isset( $columns['comments'] ) ? 'comments' : 'title';

		/**
		 * Filters the column the internal comments column follows in the list of a post or order type.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use internal_comments/list_table/preceding_column.
		 *
		 * @param       string      $preceding The id of the column it follows.
		 * @param       string|null $post_type The list's post or order type.
		 */
		$preceding = apply_filters_deprecated( 'internal_comments/wp_table_output/insert_after', array( $preceding, $matches[1] ), '2.0.0', 'internal_comments/list_table/preceding_column' );

		/**
		 * Filters the column the internal comments column follows in the list of a post or order type, which it ends where that column is missing.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   string $preceding The id of the column it follows.
		 * @param   string $post_type The list's post or order type.
		 */
		$preceding = apply_filters( 'internal_comments/list_table/preceding_column', $preceding, $matches[1] );

		$position = \array_search( $preceding, \array_keys( $columns ), true );
		$position = false === $position ? \count( $columns ) : $position + 1;

		return \array_slice( $columns, 0, $position, true ) + array( self::COLUMN => __( 'Internal Comments', 'internal-comments' ) ) + \array_slice( $columns, $position, null, true );
	}

	/**
	 * Prints an order's cell of the internal comments column in the order tables' list.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $column The column's id.
	 * @param   mixed  $order  The row's order.
	 *
	 * @return  void
	 */
	public function render_order_cell( string $column, mixed $order ): void {
		if ( $order instanceof \WC_Abstract_Order ) {
			$this->render_cell( $column, $order->get_id() );
		}
	}

	/**
	 * Prints a post's cell of the internal comments column: the number of its comments the user can see, in a button that opens their quick view, which links to them on the Comments screen where the user may list them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $column  The column's id.
	 * @param   int    $post_id The row's post id.
	 *
	 * @return  void
	 */
	public function render_cell( string $column, int $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$is_trashed = 'trash' === get_post_status( $post_id );
		if ( $is_trashed ) {
			$count = \count( tiparna_ic_get_internal_comments_from_trash_meta( $post_id ) );
		} elseif ( current_user_can( Capabilities::SEE ) && current_user_can( Capabilities::SEE_PRIVATE ) && current_user_can( 'edit_post', $post_id ) ) {
			// A user who sees every comment of the post needs no check per comment.
			$count = get_comments(
				array(
					'post_id' => $post_id,
					'type'    => Comments::TYPE,
					'status'  => Comments::STATUS,
					'count'   => true,
				)
			);
		} else {
			$count = \count( tiparna_ic_get_internal_comments( $post_id, array( 'hierarchical' => false ) ) );
		}

		if ( 0 === $count ) {
			echo '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No internal comments', 'internal-comments' ) . '</span>';
			return;
		}

		$label = \sprintf(
			/* translators: %s: The number of internal comments. */
			_n( '%s internal comment', '%s internal comments', $count, 'internal-comments' ),
			number_format_i18n( $count )
		);

		$title = \sprintf(
			/* translators: 1: The number of internal comments. 2: The title of the post or order. */
			_n( '%1$s internal comment on &#8220;%2$s&#8221;', '%1$s internal comments on &#8220;%2$s&#8221;', $count, 'internal-comments' ),
			number_format_i18n( $count ),
			Comments::get_order_title( $post_id ) ?? wp_strip_all_tags( get_the_title( $post_id ) )
		);
		$popover = 'tiparna-internal-comments-quick-view-' . $post_id;
		$link    = add_query_arg(
			array(
				'p'            => $post_id,
				'comment_type' => Comments::TYPE,
			),
			admin_url( 'edit-comments.php' )
		);

		// WordPress draws its comment bubble only inside a column of its own, and column-comments would hide this one with the Comments column.
		?>
		<div class="post-com-count-wrapper column-response tiparna-internal-comments-column">
			<button type="button" class="button-link post-com-count post-com-count-approved" popovertarget="<?php echo esc_attr( $popover ); ?>" aria-label="<?php echo esc_attr( $title ); ?>">
				<span class="comment-count comment-count-approved" aria-hidden="true"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
				<span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
			</button>
			<div id="<?php echo esc_attr( $popover ); ?>" class="tiparna-internal-comments-quick-view no-link" popover role="dialog" aria-labelledby="<?php echo esc_attr( $popover ); ?>-title" data-post-id="<?php echo esc_attr( (string) $post_id ); ?>">
				<div class="tiparna-internal-comments-quick-view__header">
					<h2 id="<?php echo esc_attr( $popover ); ?>-title"><?php echo esc_html( $title ); ?></h2>
					<button type="button" class="button-link" popovertarget="<?php echo esc_attr( $popover ); ?>" popovertargetaction="hide">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Close', 'internal-comments' ); ?></span>
					</button>
				</div>
				<div class="tiparna-internal-comments-quick-view__comments" aria-live="polite"><?php esc_html_e( 'Loading…', 'internal-comments' ); ?></div>
				<?php if ( ! $is_trashed && current_user_can( Capabilities::SEE_TABLE ) ) : ?>
					<div class="tiparna-internal-comments-quick-view__footer">
						<a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'View on the Comments screen', 'internal-comments' ); ?></a>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Loads the quick view's script and stylesheet on the list of a selected post type, for a user who may see its column.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $hook_suffix The admin screen's hook suffix.
	 *
	 * @return  void
	 */
	public function enqueue_list_assets( string $hook_suffix ): void {
		$screen    = \function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = null;
		if ( 'edit.php' === $hook_suffix ) {
			$post_type = \is_null( $screen ) || '' === $screen->post_type ? 'post' : $screen->post_type;
		} elseif ( \function_exists( 'wc_get_page_screen_id' ) && ! \in_array( $_GET['action'] ?? '', array( 'edit', 'new' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tells the order tables' list from the order screen, which shares its hook suffix.
			$post_type = \array_find( Options::get_list( 'tiparna_ic_post_types' ), static fn ( string $type ): bool => wc_get_page_screen_id( $type ) === $hook_suffix );
		}

		if ( \is_null( $post_type ) || ! $this->is_shown_for( $post_type ) ) {
			return;
		}

		if ( $this->assets->register_script( Plugin::SLUG . '-quick-view', 'assets/build/quick-view.js', array(), array( 'strategy' => 'defer' ) ) ) {
			wp_enqueue_script( Plugin::SLUG . '-quick-view' );
		}

		if ( $this->assets->register_style( Plugin::SLUG . '-quick-view', 'assets/build/quick-view.css' ) ) {
			wp_enqueue_style( Plugin::SLUG . '-quick-view' );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether the column shows in the list of a post or order type, which takes a selected type and a user who may see internal comments and the column.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $post_type The list's post or order type.
	 *
	 * @return  bool
	 */
	protected function is_shown_for( string $post_type ): bool {
		return \in_array( $post_type, Options::get_list( 'tiparna_ic_post_types' ), true ) && current_user_can( Capabilities::SEE ) && current_user_can( Capabilities::SEE_COLUMN );
	}

	// endregion
}
