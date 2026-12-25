<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Keeps v1's settings functions and filters working, which address a setting by v1's group and field id, until the next major removes them.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Name from Options
 * @phpstan-import-type Field from Forms
 */
final class V1Settings {
	// region FIELDS AND CONSTANTS

	/**
	 * The option of each of v1's settings, by v1's group and field id. A setting v1 did not have has no entry.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, array<string, Name>>
	 */
	protected const array NAMES = array(
		'general' => array(
			'post-types'              => 'tiparna_ic_post_types',
			'enable-private-comments' => 'tiparna_ic_private_comments_enabled',
		),
		'plugin'  => array(
			'remove-data-uninstall' => Options::DELETE_DATA,
		),
	);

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
	 * Returns a setting's group without its '-settings' suffix, its field id and its option, or null for a group v1 did not have.
	 *
	 * As in v1, a read without a group names the group in the field id, such as 'general/post-types', and a field an extension adds to a group lives in the option tiparna_ic_{group}_{field}.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
	 * @param   string|null $group    The field's v1 group, with or without its '-settings' suffix.
	 *
	 * @return  array{group: string, field: string, name: string}|null
	 */
	public static function find( string $field_id, ?string $group ): ?array {
		if ( \is_null( $group ) ) {
			$parts = \explode( '/', $field_id, 2 );
			if ( 2 !== \count( $parts ) ) {
				return null;
			}

			list( $group, $field_id ) = $parts;
		}

		$group = \str_ends_with( $group, '-settings' ) ? \substr( $group, 0, -9 ) : $group;
		return isset( self::NAMES[ $group ] ) ? array(
			'group' => $group,
			'field' => $field_id,
			'name'  => self::NAMES[ $group ][ $field_id ] ?? "tiparna_ic_{$group}_$field_id",
		) : null;
	}

	/**
	 * Returns a setting's value as v1's settings read it: validated, through its group's filter, then through v1's page filter when the group is null, or null for a group v1 did not have.
	 *
	 * As in v1, a read without a group is filtered even for an id no group maps, so an extension's callback can answer for it, and the selected post types are only those registered with an admin screen.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
	 * @param   string|null $group    The field's v1 group, with or without its '-settings' suffix.
	 *
	 * @return  mixed
	 */
	public static function read( string $field_id, ?string $group ): mixed {
		$setting     = self::find( $field_id, $group );
		$name        = $setting['name'] ?? null;
		$replacement = \is_null( $name ) ? 'get_option' : "option_$name";

		$value = null;
		if ( ! \is_null( $setting ) ) {
			$value = match ( true ) {
				'tiparna_ic_post_types' === $setting['name']           => \array_values( \array_intersect( Options::get_list( $setting['name'] ), get_post_types( array( 'show_ui' => true ) ) ) ),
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

		if ( ! \is_null( $group ) ) {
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

	/**
	 * Returns what replaces a v1 read of a setting, for the read's deprecation notice.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
	 * @param   string|null $group    The field's v1 group, with or without its '-settings' suffix.
	 *
	 * @return  string
	 */
	public static function get_read_replacement( string $field_id, ?string $group ): string {
		$name = self::find( $field_id, $group )['name'] ?? null;
		return \is_null( $name ) ? 'get_option()' : "get_option() on $name";
	}

	/**
	 * Returns a group's fields through v1's filter on them, which receives them by their v1 ids, each naming that id too, and a setting v1 did not have by its option.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $group  The group.
	 * @param   list<Field> $fields The group's fields.
	 *
	 * @return  list<Field>
	 */
	public static function filter_fields( string $group, array $fields ): array {
		$names = self::NAMES[ $group ] ?? array();
		$keyed = array();
		foreach ( $fields as $field ) {
			$id           = \array_search( $field['id'], $names, true );
			$id           = \is_string( $id ) ? $id : $field['id'];
			$names[ $id ] = $field['id'];
			$keyed[ $id ] = array( 'id' => $id ) + $field;
		}

		/**
		 * Filters the fields of one of the settings page's groups, keyed by their v1 ids.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use internal_comments/options_page/fields.
		 *
		 * @param       array<string, Field> $keyed The group's fields.
		 */
		$filtered = apply_filters_deprecated( "internal_comments/{$group}_settings/get_group_fields", array( $keyed ), '2.0.0', 'internal_comments/options_page/fields' );

		$fields = array();
		foreach ( $filtered as $id => $field ) {
			$id       = \is_string( $field['id'] ?? null ) ? $field['id'] : $id; // A field a v1 callback appends has its id in the field alone.
			$fields[] = array( 'id' => $names[ $id ] ?? "tiparna_ic_{$group}_$id" ) + $field; // A field a v1 callback adds lives in the option its id names, which v1's getters read.
		}

		return $fields;
	}

	// endregion
}
