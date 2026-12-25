<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Forms;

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
	public const string DELETE_DATA = 'tiparna_ic_delete_data';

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
			'tiparna_ic_private_comments_enabled' => array( 'default' => 'no' ),
			self::DELETE_DATA                     => array( 'default' => 'no' ),
		),
		'list' => array(
			'tiparna_ic_post_types' => array( 'default' => array() ),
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
	 * Returns a setting's strings in their stored order, or its default where its option holds no list.
	 *
	 * The selected post types are not checked against the registered ones, so a post type that registers late stays selected and the per-type hooks the boot adds agree with every later read.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['list']> $name The setting's option.
	 *
	 * @return  list<string>
	 */
	public static function get_list( string $name ): array {
		$default = self::SETTINGS['list'][ $name ]['default'];
		$list    = get_option( $name, $default );

		return \is_array( $list ) ? \array_values( \array_filter( $list, 'is_string' ) ) : $default;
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

	// endregion
}
