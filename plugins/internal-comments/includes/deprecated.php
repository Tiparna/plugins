<?php declare( strict_types=1 );
/**
 * Keeps the names v1 gave its functions, constants and model, for code written against v1.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\InternalComments
 */

use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Migrations;
use Tiparna\InternalComments\Options;

defined( 'ABSPATH' ) || exit;

// Code written against v1 type-hints the model under v1's name, which stays an alias of the class.
class_alias( Tiparna_IC_Comment::class, 'DWS_Internal_Comment' );

/**
 * The plugin's header values that v1's constants and getters returned, read once per request.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @var     array<string, string>
 */
$tiparna_ic_header = get_file_data(
	TIPARNA_IC_FILE,
	array(
		'Name'        => 'Plugin Name',
		'Version'     => 'Version',
		'RequiresWP'  => 'Requires at least',
		'RequiresPHP' => 'Requires PHP',
	)
);

/**
 * The plugin's untranslated name.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_plugin_name().
 */
define( 'DWS_IC_NAME', $tiparna_ic_header['Name'] );

/**
 * The plugin's version.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_plugin_version().
 */
define( 'DWS_IC_VERSION', $tiparna_ic_header['Version'] );

/**
 * The path of the plugin's main file.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use TIPARNA_IC_FILE.
 */
define( 'DWS_IC_PATH', TIPARNA_IC_FILE );

/**
 * The oldest PHP version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 */
define( 'DWS_IC_MIN_PHP', $tiparna_ic_header['RequiresPHP'] );

/**
 * The oldest WordPress version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 */
define( 'DWS_IC_MIN_WP', $tiparna_ic_header['RequiresWP'] );

unset( $tiparna_ic_header );

/**
 * Returns the plugin's name, translated once init has fired.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_plugin_name().
 *
 * @return      string
 */
function dws_ic_name(): string {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_get_plugin_name()' );
	return tiparna_ic_get_plugin_name();
}

/**
 * Returns the plugin's version.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_plugin_version().
 *
 * @return      string
 */
function dws_ic_version(): string {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_get_plugin_version()' );
	return tiparna_ic_get_plugin_version();
}

/**
 * Returns the path of the plugin's main file.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use TIPARNA_IC_FILE.
 *
 * @return      string
 */
function dws_ic_path(): string {
	_deprecated_function( __FUNCTION__, '2.0.0', 'TIPARNA_IC_FILE' );
	return DWS_IC_PATH;
}

/**
 * Returns the oldest PHP version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @return      string
 */
function dws_ic_min_php(): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	return DWS_IC_MIN_PHP;
}

/**
 * Returns the oldest WordPress version the plugin runs on.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @return      string
 */
function dws_ic_min_wp(): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	return DWS_IC_MIN_WP;
}

/**
 * Returns a hook name under the plugin's v1 root, its non-empty parts joined with slashes, with spaces and backslashes as underscores, control and non-ASCII bytes stripped and lowercased, as v1 built it.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @param       string               $name  The hook's name.
 * @param       string|array<string> $extra Optional. The name's further parts. Default is none.
 *
 * @return      string
 */
function dws_ic_get_hook_tag( string $name, mixed $extra = array() ): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	return strtolower( (string) filter_var( str_replace( array( ' ', '\\' ), '_', implode( '/', array_filter( array_merge( array( 'internal_comments', $name ), (array) $extra ), 'boolval' ) ) ), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH ) );
}

/**
 * Returns a hook name under one of v1's components, as v1 built it.
 *
 * Its non-empty parts join with slashes, with spaces and backslashes as underscores, control and non-ASCII bytes stripped and lowercased, under the root v1 named the component's hooks under: its id with dashes as underscores, but for two components v1 renamed.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0
 *
 * @param       string               $component_id The v1 component's id.
 * @param       string               $name         The hook's name.
 * @param       string|array<string> $extra        Optional. The name's further parts. Default is none.
 *
 * @return      string
 */
function dws_ic_get_component_hook_tag( string $component_id, string $name, mixed $extra = array() ): string {
	_deprecated_function( __FUNCTION__, '2.0.0' );
	$root = match ( $component_id ) {
		'comments-list-table' => 'internal_comments_list_table',
		'comment-permissions' => 'comments_permissions',
		default               => str_replace( '-', '_', $component_id ),
	};

	return strtolower( (string) filter_var( str_replace( array( ' ', '\\' ), '_', implode( '/', array_filter( array_merge( array( 'internal_comments', $root, $name ), (array) $extra ), 'boolval' ) ) ), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH ) );
}

/**
 * Returns the comment that an id, a comment or an array holding a comment_ID names, or null when there is none.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_internal_comment(), or get_comment() for an ordinary comment.
 *
 * @param       mixed $comment The comment's id, the comment, or an array with its comment_ID.
 *
 * @return      WP_Comment|null
 */
function dws_ic_get_comment( mixed $comment ): ?WP_Comment {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_get_internal_comment()' );
	return Comments::get_comment( $comment );
}

/**
 * Returns whether a comment is internal, or null when there is no such comment.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_is_internal_comment().
 *
 * @param       mixed $comment The comment's id, the comment, or an array with its comment_ID.
 *
 * @return      bool|null
 */
function dws_ic_is_internal_comment( mixed $comment ): ?bool {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_is_internal_comment()' );
	return tiparna_ic_is_internal_comment( $comment );
}

/**
 * Returns whether a post's type, or an order's type in any of WooCommerce's storages, is one the settings select for internal comments.
 *
 * @api
 *
 * @since       1.1.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_is_selected_post_type().
 *
 * @param       int|null $post_id Optional. The post's or order's id. Default is the current post.
 *
 * @return      bool
 */
function dws_ic_is_selected_post_type( ?int $post_id = null ): bool {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_is_selected_post_type()' );
	return tiparna_ic_is_selected_post_type( $post_id );
}

/**
 * Stores an internal comment by an author, the current user by default, and returns its id, or null when it could not be stored or its parent is not an internal comment of its post.
 *
 * @api
 *
 * @since       1.1.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_create_internal_comment().
 *
 * @param       array<string, mixed> $args   Optional. The comment's fields, as wp_insert_comment() takes them unslashed, and its comment_meta. Default is an empty comment on the current post.
 * @param       WP_User|null         $author Optional. The comment's author. Default is the current user.
 *
 * @return      int|null
 */
function dws_ic_create_internal_comment( array $args = array(), ?WP_User $author = null ): ?int {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_create_internal_comment()' );
	$comment_id = tiparna_ic_create_internal_comment( $args, $author );

	return is_int( $comment_id ) ? $comment_id : null;
}

/**
 * Returns a post's internal comments the current user can see, threaded by default, each wrapped in the plugin's model, a threaded comment's replies being only those the user can see too.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_internal_comments().
 *
 * @param       int                  $post_id        The post's id.
 * @param       array<string, mixed> $args           Optional. Further WP_Comment_Query arguments, other than count and fields. Default is the post's internal comments, threaded.
 * @param       bool                 $include_hidden Optional. Whether to include the comments the current user cannot see. Default is false.
 *
 * @return      list<Tiparna_IC_Comment>
 */
function dws_ic_get_internal_comments( int $post_id, array $args = array(), bool $include_hidden = false ): array {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_get_internal_comments()' );
	return tiparna_ic_get_internal_comments( $post_id, $args, $include_hidden );
}

/**
 * Returns the internal comments a trashed post held under a status, as WordPress recorded them when it trashed the post, which the current user can see.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_internal_comments_from_trash_meta().
 *
 * @param       int    $post_id        The trashed post's id.
 * @param       string $status         Optional. The status the comments had, or 'any'. Default is 'tiparna_internal', the internal status.
 * @param       bool   $include_hidden Optional. Whether to include the comments the current user cannot see. Default is false.
 *
 * @return      list<Tiparna_IC_Comment>
 */
function dws_ic_get_internal_comments_from_trash_meta( int $post_id, string $status = 'tiparna_internal', bool $include_hidden = false ): array {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_get_internal_comments_from_trash_meta()' );
	return tiparna_ic_get_internal_comments_from_trash_meta( $post_id, $status, $include_hidden );
}

/**
 * Returns the names of the post types selected for internal comments, as stored, so a post type that registers late stays selected.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use tiparna_ic_get_selected_post_types().
 *
 * @return      list<string>
 */
function dws_ic_get_selected_post_types(): array {
	_deprecated_function( __FUNCTION__, '2.0.0', 'tiparna_ic_get_selected_post_types()' );
	return tiparna_ic_get_selected_post_types();
}

/**
 * Returns the stored value of a setting, or null for a setting that is not stored or a group v1 did not have.
 *
 * @api
 *
 * @since       1.0.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use get_option() on the option the notice names.
 *
 * @param       string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
 * @param       string|null $group    Optional. The field's v1 group, with or without its '-settings' suffix. Default is null.
 *
 * @return      mixed
 */
function dws_ic_get_raw_setting( string $field_id, ?string $group = null ): mixed {
	$name = Migrations::find_v1_setting( $field_id, $group )['name'] ?? null;
	_deprecated_function( __FUNCTION__, '2.0.0', esc_html( is_null( $name ) ? 'get_option()' : "get_option() on $name" ) );

	return is_null( $name ) ? null : get_option( $name, null );
}

/**
 * Returns the validated value of a setting, through v1's filters, or null for a group v1 did not have.
 *
 * As in v1, a read without a group is filtered even for an id no group maps, so an extension's callback can answer for it, and the selected post types are only those registered with an admin screen.
 *
 * @api
 *
 * @since       1.1.0
 * @version     2.0.0
 * @deprecated  2.0.0 Use get_option() on the option the notice names.
 *
 * @param       string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
 * @param       string|null $group    Optional. The field's v1 group, with or without its '-settings' suffix. Default is null.
 *
 * @return      mixed
 */
function dws_ic_get_validated_setting( string $field_id, ?string $group = null ): mixed {
	$setting = Migrations::find_v1_setting( $field_id, $group );
	$name    = $setting['name'] ?? null;
	_deprecated_function( __FUNCTION__, '2.0.0', esc_html( is_null( $name ) ? 'get_option()' : "get_option() on $name" ) );

	$value       = null;
	$replacement = is_null( $name ) ? 'get_option' : "option_$name";
	if ( ! is_null( $setting ) ) {
		$value = match ( true ) {
			'tiparna_ic_post_types' === $setting['name']           => array_values( array_intersect( Options::get_list( $setting['name'] ), get_post_types( array( 'show_ui' => true ) ) ) ),
			isset( Options::SETTINGS['bool'][ $setting['name'] ] ) => Options::get_bool( $setting['name'] ),
			default                                                => get_option( $setting['name'], null ),
		};

		/**
		 * Filters a setting's validated value.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use the hook the deprecation notice names.
		 *
		 * @param       mixed  $value    The validated value.
		 * @param       string $field_id The field's v1 id.
		 */
		$value = apply_filters_deprecated( "internal_comments/{$setting['group']}_settings/get_validated_option_value", array( $value, $setting['field'] ), '2.0.0', $replacement );
	}

	if ( ! is_null( $group ) ) {
		return $value;
	}

	/**
	 * Filters the validated value of a setting read through the page, after its group's filter, or null for an id no group maps.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use the hook the deprecation notice names.
	 *
	 * @param       mixed  $value    The validated value.
	 * @param       string $field_id The field's v1 id, prefixed with its group and a slash.
	 */
	return apply_filters_deprecated( 'internal_comments/settings/get_validated_option_value', array( $value, $field_id ), '2.0.0', $replacement );
}
