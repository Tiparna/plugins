<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Settings\Forms;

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
 * @phpstan-type Name key-of<self::SETTINGS['bool']>|key-of<self::SETTINGS['int']>|key-of<self::SETTINGS['string']>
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
	public const string DELETE_DATA = 'tiparna_qrwc_delete_data';

	/**
	 * Each setting's option by the type it reads as, with its default in the form the option stores it and the limits of a number that has any.
	 *
	 * An empty string stands in for a translated default, which the component that shows the option supplies.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{bool: array<string, array{default: 'yes'|'no'}>, int: array<string, array{default: numeric-string, min?: int, max?: int}>, string: array<string, array{default: string}>}
	 */
	public const array SETTINGS = array(
		'bool'   => array(
			'tiparna_qrwc_greeting_enabled' => array( 'default' => 'no' ),
			self::DELETE_DATA => array( 'default' => 'no' ), // phpcs:ignore WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned -- The other keys are as long as the plugin's prefix makes them.
		),
		'int'    => array(
			'tiparna_qrwc_greeting_orders' => array(
				'default' => '1',
				'min'     => 1, // A lower number would greet customers without any paid order.
			),
		),
		'string' => array(
			'tiparna_qrwc_greeting' => array( 'default' => '' ),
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
		$default = self::SETTINGS['bool'][ $name ]['default'];
		return \filter_var( get_option( $name, $default ), \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE ) ?? \filter_var( $default, \FILTER_VALIDATE_BOOL );
	}

	/**
	 * Returns a setting's number within its limits, or its default where its option holds no whole number.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['int']> $name The setting's option.
	 *
	 * @return  int
	 */
	public static function get_int( string $name ): int {
		$setting = self::SETTINGS['int'][ $name ] + array(
			'min' => \PHP_INT_MIN,
			'max' => \PHP_INT_MAX,
		);
		$number  = \filter_var( get_option( $name, $setting['default'] ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? (int) $setting['default'];

		return \min( \max( $number, $setting['min'] ), $setting['max'] );
	}

	/**
	 * Returns a setting's text, or its default where its option holds none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['string']> $name The setting's option.
	 *
	 * @return  string
	 */
	public static function get_string( string $name ): string {
		$default = self::SETTINGS['string'][ $name ]['default'];
		$text    = get_option( $name, $default );

		return \is_string( $text ) ? $text : $default;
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

	// endregion
}
