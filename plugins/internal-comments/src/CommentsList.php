<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

\defined( 'ABSPATH' ) || exit;

/**
 * Loads the template of a post's internal comments list, which the meta box prints and the REST routes answer with.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CommentsList {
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
	 * Returns the markup of a post's internal comments that the current user can see.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $post_id The post's id.
	 *
	 * @return  string
	 */
	public static function get_html( int $post_id ): string {
		\ob_start();
		self::render( $post_id );

		return (string) \ob_get_clean();
	}

	/**
	 * Prints a post's internal comments that the current user can see, threaded, or as WordPress recorded them for a trashed post.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $post_id The post's id.
	 *
	 * @return  void
	 */
	public static function render( int $post_id ): void {
		load_template(
			plugin_dir_path( TIPARNA_IC_FILE ) . 'templates/admin/html-comments-list.php',
			false,
			array(
				'comments' => 'trash' === get_post_status( $post_id ) ? tiparna_ic_get_internal_comments_from_trash_meta( $post_id ) : tiparna_ic_get_internal_comments( $post_id ),
			)
		);
	}

	// endregion
}
