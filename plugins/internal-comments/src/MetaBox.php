<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the internal comments meta box to the edit screens of the selected post types, for users who may see it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class MetaBox implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The meta box's id, which the edit screen's screen options name.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string ID = 'tiparna-internal-comments';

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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the meta box to the edit screen of a post or order of a selected type, for a user who may see it and edit the post or order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $screen_id The edit screen's id, which for a post is its type.
	 * @param   mixed  $edited    The edited post, or the edited order on WooCommerce's order tables screen.
	 *
	 * @return  void
	 */
	public function add_meta_box( string $screen_id, mixed $edited ): void {
		$object_id = $this->get_object_id( $edited );
		if ( 0 === $object_id || ! $this->is_shown_for( $object_id ) ) {
			return;
		}

		add_meta_box( self::ID, __( 'Internal Comments', 'internal-comments' ), array( $this, 'render_meta_box' ), $screen_id, 'normal', 'core' );
	}

	/**
	 * Loads the meta box's script and stylesheet on the edit screen of a post that shows it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $hook_suffix The admin screen's hook suffix.
	 *
	 * @return  void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		// WooCommerce's order tables screen holds its edited order in a global of its own.
		$object_id = \in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ? $this->get_object_id( get_post() ) : $this->get_object_id( $GLOBALS['theorder'] ?? null );
		if ( 0 === $object_id || ! $this->is_shown_for( $object_id ) ) {
			return;
		}

		if ( $this->assets->register_script( Plugin::SLUG . '-meta-box', 'assets/build/meta-box.js', array(), array( 'strategy' => 'defer' ) ) ) {
			wp_enqueue_script( Plugin::SLUG . '-meta-box' );
		}

		if ( $this->assets->register_style( Plugin::SLUG . '-meta-box', 'assets/build/meta-box.css' ) ) {
			wp_enqueue_style( Plugin::SLUG . '-meta-box' );
		}
	}

	/**
	 * Prints the meta box: the post's comments, the form for a new comment where the user may post, and the templates the script clones to edit and reply.
	 *
	 * Its forms are groups of unnamed fields whose buttons the script handles, because the edit screen wraps every meta box in the post's form, which would submit a named field with the post and save one named content as the post's body.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $edited The edited post or order.
	 *
	 * @return  void
	 */
	public function render_meta_box( mixed $edited ): void {
		$object_id   = $this->get_object_id( $edited );
		$can_post    = current_user_can( Capabilities::INSERT );
		$can_private = $can_post && Comments::can_mark_private();
		?>
		<div class="tiparna-internal-comments" tabindex="-1" data-post-id="<?php echo esc_attr( (string) $object_id ); ?>">
			<div class="tiparna-internal-comments__comments">
				<?php CommentsList::render( $object_id ); ?>
			</div>
			<p class="tiparna-internal-comments__status"></p>
			<?php if ( $can_post ) : ?>
				<?php $this->render_form( 'new', $can_private ); ?>
				<template id="tiparna-internal-comments-reply-form">
					<?php $this->render_form( 'reply' ); ?>
				</template>
			<?php endif; ?>
			<template id="tiparna-internal-comments-edit-form">
				<?php $this->render_form( 'edit' ); ?>
			</template>
		</div>
		<?php
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the id of an edited post or order, or 0 for anything else.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $edited The edited post or order.
	 *
	 * @return  int
	 */
	protected function get_object_id( mixed $edited ): int {
		if ( $edited instanceof \WP_Post ) {
			return $edited->ID;
		}

		return $edited instanceof \WC_Abstract_Order ? $edited->get_id() : 0;
	}

	/**
	 * Returns whether the current user may see the meta box on a post or order: one of a selected type that they can edit.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $post_id The post's id.
	 *
	 * @return  bool
	 */
	protected function is_shown_for( int $post_id ): bool {
		return tiparna_ic_is_selected_post_type( $post_id ) && current_user_can( Capabilities::SEE ) && current_user_can( Capabilities::SEE_METABOX ) && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Prints a form of the meta box: the one for a new comment, or one the script clones to edit or reply to a comment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   'new'|'edit'|'reply' $form        The form.
	 * @param   bool                 $can_private Optional. Whether the current user may mark a new comment private. Default is false.
	 *
	 * @return  void
	 */
	protected function render_form( string $form, bool $can_private = false ): void {
		load_template(
			plugin_dir_path( TIPARNA_IC_FILE ) . 'templates/admin/html-comment-form.php',
			false,
			array(
				'form'        => $form,
				'can_private' => $can_private,
			)
		);
	}

	// endregion
}
