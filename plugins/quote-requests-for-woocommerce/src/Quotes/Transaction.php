<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Quotes;

\defined( 'ABSPATH' ) || exit;

/**
 * Stores a new order with everything that belongs to it, or nothing at all.
 *
 * Where two requests get in each other's way, the database takes back what one of them has written so far. WooCommerce does not notice that while it saves an order, and writes on.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Transaction {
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
	 * Starts to store. Until end(), nothing is stored for good, also where the database ends the transaction itself and WooCommerce writes on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb WordPress's database object.
	 *
	 * @return  void
	 */
	public static function start(): void {
		global $wpdb;

		// From 11.6.2 on, MariaDB also takes everything back where a row to write has changed meanwhile, such as the one WooCommerce writes with every order on a site without a persistent object cache. Other servers read the second part as a comment.
		$wpdb->query( 'SET autocommit = 0 /*M!110602 , innodb_snapshot_isolation = OFF */' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- It changes the connection, no data.
		wc_transaction_query( 'start', true );
	}

	/**
	 * Keeps everything that was written since start(), or takes all of it back where something failed or the order is gone.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order       $order The new order.
	 * @param   \Throwable|null $error What failed, if anything did.
	 *
	 * @global  \wpdb           $wpdb  WordPress's database object.
	 *
	 * @return  \Throwable|null Why nothing is stored, or null where everything is.
	 */
	public static function end( \WC_Order $order, ?\Throwable $error ): ?\Throwable {
		global $wpdb;

		// WooCommerce writes this row before all others of an order, also where orders have tables of their own.
		if ( \is_null( $error ) && \is_null( $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE ID = %d', $wpdb->posts, $order->get_id() ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A cache would still hold what the database has taken back.
			$error = new \RuntimeException( 'The order was no longer in the database at the end, as after a deadlock.' );
		}

		if ( \is_null( $error ) ) {
			wc_transaction_query( 'commit', true );
			$error = '' === $wpdb->last_error ? null : new \RuntimeException( $wpdb->last_error );
		}

		if ( ! \is_null( $error ) ) {
			wc_transaction_query( 'rollback', true );
		}

		$wpdb->query( 'SET autocommit = 1 /*M!110602 , innodb_snapshot_isolation = DEFAULT */' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- It changes the connection, no data.
		if ( ! \is_null( $error ) ) {
			wp_cache_flush(); // Any plugin's hooks can have cached what the rollback takes back.
		}

		return $error;
	}

	// endregion
}
