<?php declare( strict_types=1 );
/**
 * Tells which post types are selected for internal comments and whether one can be marked private.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\InternalComments
 */

use Tiparna\InternalComments\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the names of the post types selected for internal comments, as stored, so a post type that registers late stays selected.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @return  list<string>
 */
function tiparna_ic_get_selected_post_types(): array {
	return Options::get_list( 'tiparna_ic_post_types' );
}

/**
 * Returns whether internal comments can be marked private.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @return  bool
 */
function tiparna_ic_are_enabled_private_comments(): bool {
	return Options::get_bool( 'tiparna_ic_private_comments_enabled' );
}
