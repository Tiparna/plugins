<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Lists the plugin's stored settings by the type each reads as, and reads them.
 *
 * PHPStan takes the names a reader accepts from the list, up to 256 for each type, so it reports a misspelled name and a reader of another type.
 *
 * @since   2.0.0
 * @version 2.1.0
 *
 * @phpstan-import-type Field from Forms
 *
 * @phpstan-type Name key-of<self::SETTINGS['bool']>|key-of<self::SETTINGS['int']>
 */
final class Options {
	// region FIELDS AND CONSTANTS

	/**
	 * The option that holds 'yes' where the site consents to uninstall removing the plugin's data.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string DELETE_DATA = 'tiparna_lowc_delete_data';

	/**
	 * Each setting's option by the type it reads as, with its default, which v1 stored too for each setting it had, in the form the option stores it and the limits of a number that has any.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @var     array{bool: array<string, array{default: 'yes'|'no'}>, int: array<string, array{default: numeric-string, min?: int, max?: int}>}
	 */
	public const array SETTINGS = array(
		'bool' => array(
			'tiparna_lowc_autocomplete_descendants' => array( 'default' => 'no' ),
			'tiparna_lowc_autocomplete_unpaid'      => array( 'default' => 'no' ),
			self::DELETE_DATA                       => array( 'default' => 'no' ),
		),
		'int'  => array(
			'tiparna_lowc_max_depth' => array(
				'default' => '1',
				'min'     => 1,
				'max'     => 99,
			),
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
	 * Returns whether a setting is on, or its default where its option holds neither yes nor no, through v1's filter on its value.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['bool']> $name The setting's option.
	 *
	 * @return  bool
	 */
	public static function get_bool( string $name ): bool {
		return self::validate_bool( $name, self::read( $name ) );
	}

	/**
	 * Returns a setting's number within its limits, or its default where its option holds no whole number, through v1's filter on its value, which can go beyond the limits.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['int']> $name The setting's option.
	 *
	 * @return  int
	 */
	public static function get_int( string $name ): int {
		return \filter_var( self::read( $name ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? (int) self::SETTINGS['int'][ $name ]['default'];
	}

	/**
	 * Returns each setting's default in the form its option stores it, by option.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<Name, string>
	 */
	public static function get_defaults(): array {
		return \array_map( static fn ( array $setting ): string => $setting['default'], \array_merge( ...\array_values( self::SETTINGS ) ) );
	}

	/**
	 * Returns a setting's field with what the list holds: its default and, for a number, its limits, the step of a whole number and the default as placeholder, since an emptied number reads as its default.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field&array{id: Name} $field The field, whose id is the setting's option.
	 *
	 * @return  Field
	 */
	public static function prepare_field( array $field ): array {
		$number = self::SETTINGS['int'][ $field['id'] ] ?? null;
		if ( ! \is_null( $number ) ) {
			$field['custom_attributes'] = \array_diff_key( $number, array( 'default' => null ) ) + array( 'step' => 1 ) + ( $field['custom_attributes'] ?? array() );
			$field['placeholder']     ??= $number['default'];
		}

		return array( 'default' => \array_column( self::SETTINGS, $field['id'] )[0]['default'] ) + $field;
	}

	/**
	 * Returns a value validated as the plugin validates the given setting, or the value itself for any other option.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $name  The setting's option.
	 * @param   mixed  $value The value to validate.
	 *
	 * @return  mixed
	 */
	public static function validate( string $name, mixed $value ): mixed {
		return match ( true ) {
			isset( self::SETTINGS['bool'][ $name ] ) => self::validate_bool( $name, $value ),
			isset( self::SETTINGS['int'][ $name ] )  => self::validate_int( $name, $value ),
			default                                  => $value,
		};
	}

	/**
	 * Returns the value of one of v1's settings, or of a field an extension added to v1's groups, validated and through v1's filter on its group.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array{group: string, field: string, name: string} $setting The setting, as Migrations::find_v1_setting() returns it.
	 *
	 * @return  mixed
	 */
	public static function read_v1_setting( array $setting ): mixed {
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
		return apply_filters_deprecated( "linked_orders_for_woocommerce/{$setting['group']}_settings/get_validated_option_value", array( self::validate( $setting['name'], get_option( $setting['name'], null ) ), $setting['field'] ), '2.0.0', self::get_v1_filter_replacement( $setting['name'] ) );
	}

	/**
	 * Returns the hook that replaces v1's filters on a setting's value, for their deprecation notices.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string|null $name The setting's option, or null for an id v1 had no setting for.
	 *
	 * @return  string
	 */
	public static function get_v1_filter_replacement( ?string $name ): string {
		return match ( $name ) {
			null                     => 'get_option',
			'tiparna_lowc_max_depth' => 'linked_orders_for_woocommerce/node/can_create_child',
			default                  => "option_$name",
		};
	}

	// endregion

	// region HELPERS

	/**
	 * Returns a setting's validated value, which for a setting v1 had passes v1's filter, so v1's callbacks keep changing what the plugin does until the next major removes v1's filters.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Name $name The setting's option.
	 *
	 * @return  mixed
	 */
	protected static function read( string $name ): mixed {
		foreach ( Migrations::V1_SETTINGS as $group => $names ) {
			$field = \array_search( $name, $names, true );
			if ( \is_string( $field ) ) {
				return self::read_v1_setting( \compact( 'group', 'field', 'name' ) );
			}
		}

		return self::validate( $name, get_option( $name, null ) );
	}

	/**
	 * Returns a value as a boolean, or the setting's default where it is missing or reads as neither yes nor no.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['bool']> $name  The setting's option.
	 * @param   mixed                          $value The value, or null for none.
	 *
	 * @return  bool
	 */
	protected static function validate_bool( string $name, mixed $value ): bool {
		$default = self::SETTINGS['bool'][ $name ]['default'];
		return \filter_var( $value ?? $default, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE ) ?? \filter_var( $default, \FILTER_VALIDATE_BOOL );
	}

	/**
	 * Returns a value as a number within the setting's limits, or the setting's default where it is no whole number.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['int']> $name  The setting's option.
	 * @param   mixed                         $value The value, or null for none.
	 *
	 * @return  int
	 */
	protected static function validate_int( string $name, mixed $value ): int {
		$setting = self::SETTINGS['int'][ $name ];
		return \min( \max( \filter_var( $value, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? (int) $setting['default'], $setting['min'] ), $setting['max'] );
	}

	// endregion
}
