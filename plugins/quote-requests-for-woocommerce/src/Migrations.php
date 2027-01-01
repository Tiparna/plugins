<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the plugin's migration steps, which bring its stored data to the revision its code expects.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Migrations {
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
	 * Returns the migration steps, append-only, where index 0 brings the data to revision 1.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<callable(): void>
	 */
	public static function get_steps(): array {
		return array(
			self::copy_v1_settings( ... ),
			self::add_settings( ... ),
			self::rename_v1_order_type( ... ),
			self::rename_v1_order_type_in_internal_comments( ... ),
			self::rename_v1_product_fields( ... ),
			self::create_quote_page( ... ),
			self::create_request_page( ... ),
		);
	}

	// endregion

	// region HELPERS

	/**
	 * Copies v1's settings and email settings to the plugin's own options on a site v1 ran on, where the site has not stored them yet, and leaves v1's rows in place until the plugin is uninstalled.
	 *
	 * A setting v1 never stored takes v1's default, so the site keeps working as it did where a new site starts with another one. A text or a page v1 never stored stays absent.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @throws  \RuntimeException Thrown when a setting could not be stored.
	 *
	 * @return  void
	 */
	protected static function copy_v1_settings(): void {
		if ( false === get_option( 'quote_requests_for_woocommerce_version' ) ) {
			return;
		}

		$products = get_option( 'dws-qrwc_requests_valid-products', 'categories' );
		$terms    = array(
			'product_cat' => 'categories' === $products ? wp_parse_id_list( (array) get_option( 'dws-qrwc_requests_valid-products-categories', array() ) ) : array(),
			'product_tag' => 'tags' === $products ? wp_parse_id_list( (array) get_option( 'dws-qrwc_requests_valid-products-tags', array() ) ) : array(),
		);

		// An empty list of categories let v1 take every product that has a category, which WooCommerce gives each product.
		$takes_all = 'all' === $products || ( 'categories' === $products && array() === $terms['product_cat'] );
		$settings  = array(
			'tiparna_qrwc_requests_enabled'              => get_option( 'dws-qrwc_requests_enabled', 'no' ),
			'tiparna_qrwc_requests_customers'            => match ( get_option( 'dws-qrwc_requests_valid-customers', 'logged-in' ) ) {
				'all'        => 'all',
				'logged-out' => 'guests',
				'logged-in'  => 'logged_in',
				default      => 'roles', // v1 let nobody request on a value it did not know, as an empty list of roles does.
			},
			'tiparna_qrwc_requests_products'             => $takes_all ? 'all' : 'groups',
			'tiparna_qrwc_requests_terms_product_cat'    => $terms['product_cat'],
			'tiparna_qrwc_requests_terms_product_tag'    => $terms['product_tag'],
			'tiparna_qrwc_requests_ask_shipping_address' => 'no' === get_option( 'dws-qrwc_requests_disable-shipping-fields', 'yes' ) ? 'yes' : 'no',
			'tiparna_qrwc_price_disclaimer'              => get_option( 'dws-qrwc_request-messages_price-subject-to-change' ),
			'tiparna_qrwc_request_button_text'           => get_option( 'dws-qrwc_request-lists_add-to-list-text' ),
			'tiparna_qrwc_removed_from_list_message'     => get_option( 'dws-qrwc_request-list-messages_removed-invalid-product-from-list' ),
			'tiparna_qrwc_tracking_page'                 => get_option( 'dws-qrwc_general_tracking-page' ),
			'tiparna_qrwc_validity_days'                 => '0', // v1 gave its quotes no end date.
			'tiparna_qrwc_linked_orders_link_quotes'     => get_option( 'dws-qrwc_linked-orders-for-wc-integration_allow-quotes-linking', 'no' ),
			'tiparna_qrwc_linked_orders_quotes_as_children' => get_option( 'dws-qrwc_linked-orders-for-wc-integration_allow-quotes-as-order-children', 'no' ),
			'tiparna_qrwc_delete_data'                   => get_option( 'dws-qrwc_plugin_remove-data-uninstall', 'no' ),
			'woocommerce_tiparna_qrwc_new_request_settings' => get_option( 'woocommerce_dws_new_quote_request_settings' ),
			'woocommerce_tiparna_qrwc_cancelled_request_settings' => get_option( 'woocommerce_dws_cancelled_quote_request_settings' ),
			'woocommerce_tiparna_qrwc_declined_quote_settings' => get_option( 'woocommerce_dws_rejected_quote_settings' ),
			'woocommerce_tiparna_qrwc_customer_request_received_settings' => get_option( 'woocommerce_dws_customer_processing_quote_request_settings' ),
			'woocommerce_tiparna_qrwc_customer_quote_ready_settings' => get_option( 'woocommerce_dws_customer_waiting_quote_request_settings' ),
		);

		$settings = \array_filter( $settings, static fn ( mixed $value ): bool => false !== $value );
		wp_prime_option_caches( \array_keys( $settings ) );
		foreach ( $settings as $key => $value ) {
			if ( false === get_option( $key ) && ! add_option( $key, $value, '', true ) ) {
				throw new \RuntimeException( "The option $key could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}
	}

	/**
	 * Stores the default of each setting a site has not stored.
	 *
	 * Each release that adds settings lists this step again, so that existing sites store the new defaults.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	protected static function add_settings(): void {
		foreach ( Options::get_defaults() as $key => $value ) {
			add_option( $key, $value, '', true );
		}
	}

	/**
	 * Moves v1's quotes to the plugin's order type in both order storages, which WooCommerce can keep in step with each other.
	 *
	 * It changes the rows themselves, so no quote is saved, which would change its modification date and run its save hooks.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a query fails.
	 *
	 * @return  void
	 */
	protected static function rename_v1_order_type(): void {
		global $wpdb;

		$orders = "{$wpdb->prefix}wc_orders";

		// v1 left a quote that staff reopened the number of its old order, by which it would count as accepted. What a quote in the trash was before does not show in its status, so it keeps the number.
		$queries = array(
			array( "DELETE FROM %i WHERE meta_key = '_accepted_order_id' AND post_id IN ( SELECT ID FROM %i WHERE post_type = 'dws_shop_quote' AND post_status NOT IN ( 'wc-quote-accepted', 'trash' ) )", array( $wpdb->postmeta, $wpdb->posts ) ),
			array( "UPDATE %i SET post_type = 'tiparna_shop_quote' WHERE post_type = 'dws_shop_quote'", array( $wpdb->posts ) ),
		);

		$listed = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The order tables exist only once WooCommerce created them.
		if ( ! \is_null( $listed ) ) { // Any listed name counts, since some servers store table names in lower case, whatever letters the prefix has.
			$queries[] = array( "DELETE FROM %i WHERE meta_key = '_accepted_order_id' AND order_id IN ( SELECT id FROM %i WHERE type = 'dws_shop_quote' AND status NOT IN ( 'wc-quote-accepted', 'trash' ) )", array( "{$orders}_meta", $orders ) );
			$queries[] = array( "UPDATE %i SET type = 'tiparna_shop_quote' WHERE type = 'dws_shop_quote'", array( $orders ) );
		}

		foreach ( $queries as list( $query, $tables ) ) {
			if ( false === $wpdb->query( $wpdb->prepare( $query, $tables ) ?? '' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- A one-time rename, whose caches are flushed below, by the literal queries above.
				throw new \RuntimeException( "v1's quotes in the table {$tables[0]} could not be renamed." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		// WooCommerce caches orders in several groups of its own, some for as long as the cache lives, so the whole cache goes, even where an earlier run that failed renamed every row.
		wp_cache_flush();
	}

	/**
	 * Renames the quotes' order type in the types Internal Comments works on, in its present option and in v1's, which it copies when it is updated itself, before or after this plugin.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @throws  \RuntimeException Thrown when an option could not be stored.
	 *
	 * @return  void
	 */
	protected static function rename_v1_order_type_in_internal_comments(): void {
		foreach ( array( 'tiparna_ic_post_types', 'dws-internal-comments_general' ) as $key ) {
			$stored  = get_option( $key );
			$renamed = map_deep( $stored, static fn ( mixed $value ): mixed => 'dws_shop_quote' === $value ? 'tiparna_shop_quote' : $value );
			if ( $stored !== $renamed && ! update_option( $key, $renamed ) ) {
				throw new \RuntimeException( "The option $key could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}
	}

	/**
	 * Renames v1's product fields, where v1's value for following the setting becomes no row.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a query fails.
	 *
	 * @return  void
	 */
	protected static function rename_v1_product_fields(): void {
		global $wpdb;

		$queries = array(
			"DELETE FROM %i WHERE meta_key IN ( '_dws-qrwc_general_is-valid-product', '_dws-qrwc_general_valid-customers', '_dws-qrwc_ui_add-to-list-text' ) AND meta_value IN ( 'global', '' )",
			"UPDATE %i SET meta_key = '_tiparna_qrwc_requestable' WHERE meta_key = '_dws-qrwc_general_is-valid-product'",
			"UPDATE %i SET meta_value = CASE meta_value WHEN 'all' THEN 'all' WHEN 'logged-out' THEN 'guests' WHEN 'logged-in' THEN 'logged_in' ELSE 'roles' END, meta_key = '_tiparna_qrwc_request_customers' WHERE meta_key = '_dws-qrwc_general_valid-customers'",
			"UPDATE %i SET meta_key = '_tiparna_qrwc_request_button_text' WHERE meta_key = '_dws-qrwc_ui_add-to-list-text'",
		);
		foreach ( $queries as $query ) {
			if ( false === $wpdb->query( $wpdb->prepare( $query, $wpdb->postmeta ) ?? '' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- A one-time rename, whose caches are flushed below, by the literal queries above.
				throw new \RuntimeException( "v1's product fields could not be renamed." );
			}
		}

		wp_cache_flush(); // The products' meta is cached under each product's id and in WooCommerce's own groups.
	}

	/**
	 * Creates the page on which customers without an account see their quotes, unless the shop has one, and lets WordPress learn the addresses of the account's pages.
	 *
	 * The page takes the site's language, whoever's visit runs the step.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	protected static function create_quote_page(): void {
		require_once WC()->plugin_path() . '/includes/admin/wc-admin-functions.php';
		wc_switch_to_site_locale();
		wc_create_page( _x( 'your-quote', 'page slug', 'quote-requests-for-woocommerce' ), 'tiparna_qrwc_tracking_page', __( 'Your quote', 'quote-requests-for-woocommerce' ), '<!-- wp:tiparna-quote-requests/quote /-->' );
		wc_restore_locale();

		update_option( 'woocommerce_queue_flush_rewrite_rules', 'yes' );
	}

	/**
	 * Creates the page on which customers review and send their request, where the shop takes requests and has none. Every other shop gets it once it switches them on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	protected static function create_request_page(): void {
		if ( 'yes' !== get_option( 'tiparna_qrwc_requests_enabled' ) ) {
			return;
		}

		require_once WC()->plugin_path() . '/includes/admin/wc-admin-functions.php';
		wc_switch_to_site_locale();
		wc_create_page( _x( 'your-quote-request', 'page slug', 'quote-requests-for-woocommerce' ), 'tiparna_qrwc_request_page', __( 'Your quote request', 'quote-requests-for-woocommerce' ), '<!-- wp:tiparna-quote-requests/request /-->' );
		wc_restore_locale();
	}

	// endregion
}
