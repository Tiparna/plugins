<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

// What other requests and the database do to a transaction that is open in this one.
trait LosesTransactionsTrait {
	// Another connection writes the row that WooCommerce writes with every order. On MariaDB 11.6.2 and newer, this request's next write to it then takes back everything since the transaction began.
	protected static function write_an_orders_row_meanwhile(): \Closure {
		if ( wp_using_ext_object_cache() ) {
			self::markTestSkipped( 'WooCommerce keeps the value in the object cache and writes no such row.' );
		}

		\WC_Cache_Helper::get_transient_version( 'orders' ); // WooCommerce adds the row where it is missing, which the other request would wait for.
		return static function (): void {
			$wpdb = $GLOBALS['wpdb'];
			$wpdb->get_var( "SELECT option_id FROM {$wpdb->options} LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The transaction sees the database as of its first read.

			$other   = new \wpdb( \DB_USER, \DB_PASSWORD, \DB_NAME, \DB_HOST );
			$written = $other->query( $other->prepare( "UPDATE %i SET option_value = %s WHERE option_name = '_transient_orders-transient-version'", $wpdb->options, \microtime() ) );
			$other->close();
			self::assertSame( 1, $written );
		};
	}

	// As a database ends a deadlock. WooCommerce does not notice and writes on.
	protected static function roll_back_once(): \Closure {
		$is_over = false;
		return static function () use ( &$is_over ): void {
			$is_over || $GLOBALS['wpdb']->query( 'ROLLBACK' );
			$is_over = true;
		};
	}

	protected static function count_items( int ...$orders ): int {
		return (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}woocommerce_order_items WHERE order_id IN (" . \implode( ',', array( 0, ...$orders ) ) . ')' );
	}
}
