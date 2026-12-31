<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Quotes;

\defined( 'ABSPATH' ) || exit;

/**
 * Deletes every quote while the plugin is uninstalled, only where wp-config.php asks for it, as WooCommerce treats its orders.
 *
 * It deletes by SQL, because WooCommerce may be inactive during an uninstall and the plugin's order type is not registered.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuoteDeletion {
	// region FIELDS AND CONSTANTS

	/**
	 * The constant a site defines as true in wp-config.php so that uninstall deletes its quotes, with everything else the plugin stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string CONSENT = 'TIPARNA_QRWC_REMOVE_ALL_DATA';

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
	 * Deletes the current site's quotes from both order storages with their items, addresses, notes and meta, those under v1's type included, and leaves the orders made from them.
	 *
	 * Each quote's own row goes last, so an interrupted run finds what is left.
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
	public static function run(): void {
		global $wpdb;

		if ( ! \defined( self::CONSENT ) || true !== \constant( self::CONSENT ) ) {
			return;
		}

		$is_type  = "IN ( 'tiparna_shop_quote', 'dws_shop_quote' )";
		$items    = "{$wpdb->prefix}woocommerce_order_items";
		$storages = array(
			$wpdb->posts               => array( 'ID', 'post_type' ),
			"{$wpdb->prefix}wc_orders" => array( 'id', 'type' ),
		);
		$children = array(
			$wpdb->comments                            => 'comment_post_ID',
			$wpdb->postmeta                            => 'post_id',
			$items                                     => 'order_id',
			"{$wpdb->prefix}wc_orders_meta"            => 'order_id',
			"{$wpdb->prefix}wc_order_addresses"        => 'order_id',
			"{$wpdb->prefix}wc_order_operational_data" => 'order_id',
		);

		// Each query with the tables it reads or deletes from, in the order it names them.
		$queries = array();
		foreach ( $storages as $quotes => list( $id, $type ) ) {
			$queries[] = array( "DELETE meta FROM %i meta JOIN %i child ON child.comment_ID = meta.comment_id JOIN %i quote ON quote.$id = child.comment_post_ID WHERE quote.$type $is_type", $wpdb->commentmeta, $wpdb->comments, $quotes );
			$queries[] = array( "DELETE meta FROM %i meta JOIN %i child ON child.order_item_id = meta.order_item_id JOIN %i quote ON quote.$id = child.order_id WHERE quote.$type $is_type", "{$wpdb->prefix}woocommerce_order_itemmeta", $items, $quotes );
			foreach ( $children as $table => $column ) {
				$queries[] = array( "DELETE child FROM %i child JOIN %i quote ON quote.$id = child.$column WHERE quote.$type $is_type", $table, $quotes );
			}

			if ( $wpdb->posts !== $quotes ) { // WooCommerce holds each order's id with an empty post while it does not sync its storages.
				$queries[] = array( "DELETE child FROM %i child JOIN %i quote ON quote.$id = child.ID WHERE quote.$type $is_type AND child.post_type = 'shop_order_placehold'", $wpdb->posts, $quotes );
			}

			$queries[] = array( "DELETE FROM %i WHERE $type $is_type", $quotes );
		}

		$wpdb->flush();
		$existing = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce's tables may be gone already.
		foreach ( $queries as $tables ) {
			$query = \array_shift( $tables );
			if ( '' === $wpdb->last_error && array() === \array_udiff( $tables, $existing, static fn ( ?string $one, ?string $other ): int => \strcasecmp( (string) $one, (string) $other ) ) ) { // Some servers store table names in lower case, whatever the prefix's.
				$wpdb->query( $wpdb->prepare( $query, $tables ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- The literal queries above, whose caches the uninstall engine flushes.
			}

			if ( '' !== $wpdb->last_error ) {
				throw new \RuntimeException( "The quotes' rows in the table {$tables[0]} could not be deleted." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}
	}

	// endregion
}
