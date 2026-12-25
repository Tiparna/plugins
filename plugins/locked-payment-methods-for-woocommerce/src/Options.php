<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods;

use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Lists the plugin's stored settings by the type each reads as, and reads them.
 *
 * PHPStan takes the names a reader accepts from the list, up to 256 for each type, so it reports a misspelled name and a reader of another type.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 *
 * @phpstan-type Name key-of<self::SETTINGS['bool']>|key-of<self::SETTINGS['list']>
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
	public const string DELETE_DATA = 'tiparna_lpmwc_delete_data';

	/**
	 * Each setting's option by the type it reads as, with its default, which v1 stored too, in the form the option stores it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{bool: array<string, array{default: 'yes'|'no'}>, list: array<string, array{default: list<string>}>}
	 */
	public const array SETTINGS = array(
		'bool' => array(
			'tiparna_lpmwc_unlock_via_user_roles'     => array( 'default' => 'yes' ),
			'tiparna_lpmwc_unlock_via_user_profiles'  => array( 'default' => 'yes' ),
			'tiparna_lpmwc_unlock_via_orders'         => array( 'default' => 'no' ),
			'tiparna_lpmwc_unlock_via_groups'         => array( 'default' => 'no' ),
			'tiparna_lpmwc_unlock_via_wc_memberships' => array( 'default' => 'no' ),
			self::DELETE_DATA                         => array( 'default' => 'no' ),
		),
		'list' => array(
			'tiparna_lpmwc_locked_payment_methods' => array( 'default' => array() ),
			'tiparna_lpmwc_full_access_user_roles' => array( 'default' => array( 'administrator', 'shop_manager' ) ),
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
	 * Returns whether a setting is on, or its default where its option holds neither yes nor no.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['bool']> $name The setting's option.
	 *
	 * @return  bool
	 */
	public static function get_bool( string $name ): bool {
		return self::validate_bool( $name, get_option( $name, null ) );
	}

	/**
	 * Returns a setting's strings in their stored order, or its default where its option holds no list.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['list']> $name The setting's option.
	 *
	 * @return  list<string>
	 */
	public static function get_list( string $name ): array {
		return self::validate_list( $name, get_option( $name, null ) );
	}

	/**
	 * Returns each setting's default in the form its option stores it, by option.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<Name, string|list<string>>
	 */
	public static function get_defaults(): array {
		return \array_map( static fn ( array $setting ): string|array => $setting['default'], \array_merge( ...\array_values( self::SETTINGS ) ) );
	}

	/**
	 * Returns a setting's field with the default the list holds.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Field&array{id: Name} $field The field, whose id is the setting's option.
	 *
	 * @return  Field
	 */
	public static function prepare_field( array $field ): array {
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
			isset( self::SETTINGS['list'][ $name ] ) => self::validate_list( $name, $value ),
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
		return Safeguards::apply_v1_setting_filter( self::validate( $setting['name'], get_option( $setting['name'], null ) ), $setting['group'], $setting['field'], self::get_v1_filter_replacement( $setting['name'] ) );
	}

	/**
	 * Returns what replaces a v1 read of a setting, for the read's deprecation notice: the locked list's global route and hooks, or get_option() on any other option.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string|null $name The setting's option, or null for an id v1 had no setting for.
	 *
	 * @return  string
	 */
	public static function get_v1_read_replacement( ?string $name ): string {
		return match ( $name ) {
			null                                   => 'get_option()',
			'tiparna_lpmwc_locked_payment_methods' => 'tiparna_lpmwc_get_locked_payment_method_ids(), the locked_payment_methods_for_woocommerce/payment_method/locked_ids filter or tiparna_lpmwc_is_payment_method_locked()',
			default                                => "get_option() on $name",
		};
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
			null                                   => 'get_option',
			'tiparna_lpmwc_locked_payment_methods' => 'locked_payment_methods_for_woocommerce/payment_method/locked_ids',
			default                                => "option_$name",
		};
	}

	// endregion

	// region HELPERS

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
	 * Returns a value's strings as a list, or the setting's default where it is no list.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['list']> $name  The setting's option.
	 * @param   mixed                          $value The value, or null for none.
	 *
	 * @return  list<string>
	 */
	protected static function validate_list( string $name, mixed $value ): array {
		return \is_array( $value ) ? \array_values( \array_filter( $value, 'is_string' ) ) : self::SETTINGS['list'][ $name ]['default'];
	}

	// endregion
}
