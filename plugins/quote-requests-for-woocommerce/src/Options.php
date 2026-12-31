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
 * @phpstan-type Name key-of<self::SETTINGS['bool']>|key-of<self::SETTINGS['int']>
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
	 * Each setting's option by the type it reads as, with its default in the form the option stores it and the limits of a number.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{bool: array<string, array{default: 'yes'|'no'}>, int: array<string, array{default: numeric-string, min: int, max: int}>}
	 */
	public const array SETTINGS = array(
		'bool' => array(
			'tiparna_qrwc_linked_orders_link_quotes' => array( 'default' => 'no' ),
			'tiparna_qrwc_linked_orders_quotes_as_children' => array( 'default' => 'no' ),
			'tiparna_qrwc_require_decline_reason'    => array( 'default' => 'no' ),
			self::DELETE_DATA                        => array( 'default' => 'no' ),
		),
		'int'  => array(
			'tiparna_qrwc_validity_days' => array(
				'default' => '14',
				'min'     => 0,
				'max'     => 365,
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
		$setting = self::SETTINGS['int'][ $name ];
		return \min( \max( \filter_var( get_option( $name ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? (int) $setting['default'], $setting['min'] ), $setting['max'] );
	}

	/**
	 * Returns the id of the page on which customers without an account see their quotes, or 0 where the shop has none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  int
	 */
	public static function get_tracking_page(): int {
		return \filter_var( get_option( 'tiparna_qrwc_tracking_page' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0;
	}

	/**
	 * Returns the text that tells a customer until when a quote is valid, or an empty string where the shop shows none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_end_date_message(): string {
		$message = get_option( 'tiparna_qrwc_end_date_message' );
		return \is_string( $message ) ? $message : self::get_default_end_date_message();
	}

	/**
	 * Returns that text as it reads until the shop writes its own, in the site's language, which is why the list above does not hold it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_default_end_date_message(): string {
		return __( 'This quote is valid until {expiration_date}.', 'quote-requests-for-woocommerce' );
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

		return array(
			'default'           => \array_column( self::SETTINGS, $field['id'] )[0]['default'],
			'skip_initial_save' => true, // An update of WooCommerce can come before the migrations, and its defaults would then keep them from copying v1's settings.
		) + $field;
	}

	// endregion
}
