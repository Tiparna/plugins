<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Lists the plugin's stored settings by the type each reads as, and reads them.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 *
 * @phpstan-type Name key-of<self::SETTINGS['bool']>|key-of<self::SETTINGS['int']>|key-of<self::SETTINGS['choice']>|key-of<self::SETTINGS['text']>|key-of<self::SETTINGS['list']>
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
	 * The meta key that holds a product's own text for the button that requests it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_BUTTON_TEXT = '_tiparna_qrwc_request_button_text';

	/**
	 * Each setting's option by the type it reads as, with its default in the form the option stores it, the limits of a number and the values of a choice.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array{bool: array<string, array{default: 'yes'|'no'}>, int: array<string, array{default: numeric-string, min: int, max: int}>, choice: array<string, array{default: string, values: list<string>}>, text: array<string, array{default: string}>, list: array<string, array{default: list<string>}>}
	 */
	public const array SETTINGS = array(
		'bool'   => array(
			'tiparna_qrwc_requests_enabled'          => array( 'default' => 'no' ),
			'tiparna_qrwc_requests_ask_address'      => array( 'default' => 'no' ),
			'tiparna_qrwc_disable_purchase'          => array( 'default' => 'no' ),
			'tiparna_qrwc_hide_price'                => array( 'default' => 'no' ),
			'tiparna_qrwc_allow_out_of_stock'        => array( 'default' => 'no' ),
			'tiparna_qrwc_linked_orders_link_quotes' => array( 'default' => 'no' ),
			'tiparna_qrwc_linked_orders_quotes_as_children' => array( 'default' => 'no' ),
			'tiparna_qrwc_require_decline_reason'    => array( 'default' => 'no' ),
			self::DELETE_DATA                        => array( 'default' => 'no' ),
		),
		'int'    => array(
			'tiparna_qrwc_validity_days' => array(
				'default' => '14',
				'min'     => 0,
				'max'     => 365,
			),
		),
		'choice' => array(
			'tiparna_qrwc_requests_customers' => array(
				'default' => 'all',
				'values'  => array( 'all', 'guests', 'logged_in', 'roles' ),
			),
			'tiparna_qrwc_requests_products'  => array(
				'default' => 'all',
				'values'  => array( 'all', 'groups' ),
			),
			'tiparna_qrwc_pdf_paper'          => array(
				'default' => 'a4',
				'values'  => array( 'a4', 'letter' ),
			),
		),
		'text'   => array(
			'tiparna_qrwc_pdf_logo'   => array( 'default' => '' ),
			'tiparna_qrwc_pdf_footer' => array( 'default' => '' ),
		),
		'list'   => array(
			'tiparna_qrwc_requests_roles' => array( 'default' => array() ),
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
	 * Returns whether a setting is on, or its default where the site has stored none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['bool']> $name The setting's option.
	 *
	 * @return  bool
	 */
	public static function get_bool( string $name ): bool {
		return \filter_var( get_option( $name, self::SETTINGS['bool'][ $name ]['default'] ), \FILTER_VALIDATE_BOOL );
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
	 * Returns the value a setting chose, or its default where its option holds none of its values.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['choice']> $name The setting's option.
	 *
	 * @return  string
	 */
	public static function get_choice( string $name ): string {
		$value = get_option( $name );
		return self::is_choice( $name, $value ) ? $value : self::SETTINGS['choice'][ $name ]['default'];
	}

	/**
	 * Returns whether a stored value is one that a setting can choose, such as a product's exception from it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['choice']> $name  The setting's option.
	 * @param   mixed                            $value The stored value.
	 *
	 * @phpstan-assert-if-true string $value
	 *
	 * @return  bool
	 */
	public static function is_choice( string $name, mixed $value ): bool {
		return \in_array( $value, self::SETTINGS['choice'][ $name ]['values'], true );
	}

	/**
	 * Returns a setting's text, or its default where its option holds none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   key-of<self::SETTINGS['text']> $name The setting's option.
	 *
	 * @return  string
	 */
	public static function get_text( string $name ): string {
		$value = get_option( $name );
		return \is_string( $value ) ? $value : self::SETTINGS['text'][ $name ]['default'];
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
		$value = get_option( $name );
		return \is_array( $value ) ? \array_values( \array_filter( $value, 'is_string' ) ) : self::SETTINGS['list'][ $name ]['default'];
	}

	/**
	 * Returns the ids of the terms of one kind whose products can be requested.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $taxonomy The taxonomy.
	 *
	 * @return  list<int>
	 */
	public static function get_request_terms( string $taxonomy ): array {
		return \array_values( wp_parse_id_list( (array) get_option( "tiparna_qrwc_requests_terms_$taxonomy", array() ) ) );
	}

	/**
	 * Returns the id of the page on which customers without an account see their quotes, in the visitor's language where the shop has translated it, or 0 where the shop has none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  int
	 */
	public static function get_tracking_page(): int {
		return self::find_page( get_option( 'tiparna_qrwc_tracking_page' ) );
	}

	/**
	 * Returns the id of the published page on which customers send their request, in the visitor's language where the shop has translated it, or 0 where the shop has none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  int
	 */
	public static function get_request_page(): int {
		$page = self::find_page( get_option( 'tiparna_qrwc_request_page' ) );
		return 0 !== $page && 'publish' === get_post_status( $page ) ? $page : 0;
	}

	/**
	 * Returns the address of the page on which customers send their request, or an empty string where the shop shows none, since nothing can be requested without it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_request_page_url(): string {
		$page = self::get_request_page();
		return 0 === $page ? '' : (string) get_permalink( $page );
	}

	/**
	 * Returns the text of the button that puts a product on the customer's request: the product's own, or else the shop's.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product|null $product Optional. The product. Default is none, for the shop's text.
	 *
	 * @return  string
	 */
	public static function get_request_button_text( ?\WC_Product $product = null ): string {
		return self::find_text( $product?->get_meta( self::META_BUTTON_TEXT ), get_option( 'tiparna_qrwc_request_button_text' ) ) ?? self::get_default_request_button_text();
	}

	/**
	 * Returns that text as it reads until the shop writes its own, in the site's language.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_default_request_button_text(): string {
		return __( 'Request a quote', 'quote-requests-for-woocommerce' );
	}

	/**
	 * Returns what stands in the place of a hidden price.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_hidden_price_text(): string {
		return self::find_text( get_option( 'tiparna_qrwc_hidden_price_text' ) ) ?? self::get_default_hidden_price_text();
	}

	/**
	 * Returns that text as it reads until the shop writes its own, in the site's language.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_default_hidden_price_text(): string {
		return __( 'Price on request', 'quote-requests-for-woocommerce' );
	}

	/**
	 * Returns what tells a customer until when they can accept a quote, or an empty string where they no longer can, there is no end date or the shop shows no such text.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	public static function get_end_date_message( \Tiparna_QRWC_Quote $quote ): string {
		$date = OrderType::STATUS_WAITING === $quote->get_customer_status() ? $quote->get_date( 'expiring' ) : null;
		if ( \is_null( $date ) ) {
			return '';
		}

		$message = get_option( 'tiparna_qrwc_end_date_message' );
		return \strtr(
			\is_string( $message ) ? $message : self::get_default_end_date_message(),
			array(
				'{expiration_date}' => wc_format_datetime( $date ),
				'{expiration_time}' => wc_format_datetime( $date, wc_time_format() ),
			)
		);
	}

	/**
	 * Returns that text, before its dates are filled in, as it reads until the shop writes its own, in the site's language, which is why the list above does not hold it.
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
	 * Returns what customers read below the prices of their request, or an empty string where the shop shows nothing there.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_price_disclaimer(): string {
		$text = get_option( 'tiparna_qrwc_price_disclaimer' );
		return \is_string( $text ) ? $text : self::get_default_price_disclaimer();
	}

	/**
	 * Returns that text as it reads until the shop writes its own, in the site's language.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_default_price_disclaimer(): string {
		return __( 'These prices can still change. You get the final ones with our quote.', 'quote-requests-for-woocommerce' );
	}

	/**
	 * Returns what tells a customer that a product has left their request, since they can no longer request it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $product_name The product's name.
	 *
	 * @return  string
	 */
	public static function get_removed_message( string $product_name ): string {
		return \str_replace( '{product_name}', $product_name, self::find_text( get_option( 'tiparna_qrwc_removed_from_list_message' ) ) ?? self::get_default_removed_message() );
	}

	/**
	 * Returns that text, before the name is filled in, as it reads until the shop writes its own, in the site's language.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_default_removed_message(): string {
		return __( '{product_name} has been removed from your quote request because a quote for it can no longer be requested. Please contact us if you need assistance.', 'quote-requests-for-woocommerce' );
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
			'default'           => self::get_defaults()[ $field['id'] ],
			'skip_initial_save' => true, // An update of WooCommerce can come before the migrations, and its defaults would then keep them from copying v1's settings.
		) + $field;
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the id of a page that a setting names, in the visitor's language where the shop has translated it, or 0 where it names none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $page The setting's value.
	 *
	 * @return  int
	 */
	protected static function find_page( mixed $page ): int {
		$page = \filter_var( $page, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0;
		return \filter_var( apply_filters( 'wpml_object_id', $page, 'page', true ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter, which Polylang answers too, for the page in the visitor's language.
	}

	/**
	 * Returns the first of several stored values that is a text and not blank, or null where none is, for what a customer must be able to read.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed ...$values The stored values.
	 *
	 * @return  string|null
	 */
	protected static function find_text( mixed ...$values ): ?string {
		return \array_find( $values, static fn ( mixed $value ): bool => \is_string( $value ) && '' !== \trim( $value ) );
	}

	// endregion
}
