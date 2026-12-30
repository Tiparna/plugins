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
 * @phpstan-type Name key-of<self::SETTINGS['bool']>
 */
final class Options {
	// region FIELDS AND CONSTANTS

	/**
	 * The option that holds 'yes' where the site consents to uninstall removing the plugin's settings.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string DELETE_DATA = 'tiparna_qrwc_delete_data';

	/**
	 * Each setting's option by the type it reads as, with its default in the form the option stores it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{bool: array<string, array{default: 'yes'|'no'}>}
	 */
	public const array SETTINGS = array(
		'bool' => array(
			self::DELETE_DATA => array( 'default' => 'no' ),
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
	 * Returns a setting's field with its default from the list.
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

	// endregion
}
