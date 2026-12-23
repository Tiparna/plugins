<?php declare( strict_types=1 );
/**
 * Admin view: a post's internal comments in the meta box and the quick view, or the note that it has none.
 *
 * It reads only $args and assigns no WordPress global, since load_template() declares several in its scope.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\InternalComments
 *
 * @var     array{comments: list<Tiparna_IC_Comment>} $args The post's top-level comments the user can see.
 */

defined( 'ABSPATH' ) || exit;

if ( array() === $args['comments'] ) : ?>
	<p class="tiparna-internal-comments__empty"><?php esc_html_e( 'No internal comments yet.', 'internal-comments' ); ?></p>
<?php else : ?>
	<ul class="tiparna-internal-comments__list">
		<?php
		foreach ( $args['comments'] as $tiparna_ic_comment ) {
			load_template(
				__DIR__ . '/html-comment.php',
				false,
				array(
					'comment' => $tiparna_ic_comment,
					'level'   => 0,
				)
			);
		}
		?>
	</ul>
	<?php
endif;
