<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Automattic\WooCommerce\Caches\OrderCache;
use Automattic\WooCommerce\Enums\OrderStatus;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\Lock;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\LockClaim;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;

\defined( 'ABSPATH' ) || exit;

/**
 * Accepts, rejects and cancels quotes, one answer at a time for each quote, and makes the one order of an accepted quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Answering {
	// region FIELDS AND CONSTANTS

	/**
	 * The order meta key that holds the id of the quote an order was made from.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_ORIGIN = '_origin_quote_id';

	/**
	 * The pattern of the meta keys an order takes over from its quote: whether the customer pays no tax, and the fields that other plugins add to WooCommerce's checkout and addresses, but not the text WooCommerce searches an address by.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string COPIED_META = '~^(is_vat_exempt$|_(billing|shipping)_(?!address_index$)|_wc_(billing|shipping|other)/)~';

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
	 * Gives a quote the status its answer leads to and returns it as it is stored, also where it was answered this way before, or the error that says why it does not take the answer.
	 *
	 * Two answers at once would both find the quote waiting, so an answer holds a lock on the quote and reads it from the database under it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int                                         $quote_id The quote's id.
	 * @param   string                                      $status   The status: accepted, rejected or cancelled.
	 * @param   array{offer_hash?: string, reason?: string} $args     The hash of the offer that is answered, where the answer holds for that offer alone, and the reason as plain text.
	 *
	 * @return  \Tiparna_QRWC_Quote|\WP_Error
	 */
	public static function answer( int $quote_id, string $status, array $args ): \Tiparna_QRWC_Quote|\WP_Error {
		$owner = wp_generate_uuid4();
		$lock  = self::acquire_lock( $quote_id, $owner );
		if ( \is_null( $lock ) ) {
			return new \WP_Error( 'tiparna_qrwc_answering_busy', __( 'Another answer to this quote was being saved at the same time. Please try again.', 'quote-requests-for-woocommerce' ) );
		}

		$reason = $args['reason'] ?? '';
		try {
			$quote = self::read( $quote_id );
			if ( ! $quote instanceof \Tiparna_QRWC_Quote ) {
				/* translators: %d: The quote's id. */
				return new \WP_Error( 'tiparna_qrwc_missing_quote', \sprintf( __( 'There is no quote %d.', 'quote-requests-for-woocommerce' ), $quote_id ) );
			}

			$has_order = '' !== $quote->get_meta( OrderType::META_ACCEPTED_ORDER );
			if ( $has_order ? OrderType::STATUS_ACCEPTED === $status : $status === $quote->get_status() ) {
				return $quote;
			}

			if ( $has_order || ! $quote->can_change_status_to( $status ) ) {
				return new \WP_Error(
					'tiparna_qrwc_answer_refused',
					match ( $status ) {
						OrderType::STATUS_ACCEPTED => __( 'This quote cannot be accepted.', 'quote-requests-for-woocommerce' ),
						OrderType::STATUS_REJECTED => __( 'This quote cannot be declined.', 'quote-requests-for-woocommerce' ),
						default                    => __( 'This quote cannot be cancelled.', 'quote-requests-for-woocommerce' ),
					}
				);
			}

			if ( isset( $args['offer_hash'] ) && ! \hash_equals( $quote->get_offer_hash(), $args['offer_hash'] ) ) {
				return new \WP_Error( 'tiparna_qrwc_quote_changed', __( 'This quote has changed since you opened it. Please check it again.', 'quote-requests-for-woocommerce' ) );
			}

			/* translators: %s: The reason a customer gave. */
			$note   = '' === $reason ? '' : \sprintf( __( 'Reason given: %s', 'quote-requests-for-woocommerce' ), esc_html( $reason ) );
			$stored = OrderType::STATUS_ACCEPTED === $status ? self::store_accepted( $quote, $lock, $owner ) : $quote->update_status( $status, $note );
		} finally {
			$lock->release( $owner );
		}

		$quote = $stored ? self::read( $quote_id ) : null;
		if ( ! $quote instanceof \Tiparna_QRWC_Quote || $status !== $quote->get_status() ) {
			return new \WP_Error( 'tiparna_qrwc_answer_not_stored', __( 'The answer could not be saved. Please try again.', 'quote-requests-for-woocommerce' ) );
		}

		if ( OrderType::STATUS_ACCEPTED === $status ) {
			self::announce_order( $quote );
		} elseif ( OrderType::STATUS_REJECTED === $status ) {
			/**
			 * Fires once a customer or another plugin has rejected a quote, but not where staff set its status, which quote_requests_for_woocommerce/quote/status_changed tells.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   \Tiparna_QRWC_Quote $quote  The quote.
			 * @param   string              $reason The reason as plain text, or an empty string where none was given.
			 */
			do_action( 'quote_requests_for_woocommerce/quote/rejected', $quote, $reason );
		}

		return $quote;
	}

	/**
	 * Returns the totals, the items and the copied meta by which a quote and its order are compared, as text and without the ids that differ from one order to the next.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order or the quote.
	 *
	 * @return  array{totals: mixed, meta: list<string>, items: list<array{type: string, data: mixed, meta: list<string>}>}
	 */
	public static function get_contents( \WC_Order $order ): array {
		$totals = array( 'currency', 'prices_include_tax', 'discount_total', 'discount_tax', 'shipping_total', 'shipping_tax', 'cart_tax', 'total', 'total_tax' );
		$items  = array();
		foreach ( self::get_items( $order ) as $item ) {
			$items[] = array(
				'type' => $item->get_type(),
				'data' => map_deep( \array_diff_key( \array_replace( $item->get_data(), $item->get_changes() ), \array_flip( array( 'id', 'order_id', 'meta_data' ) ) ), 'strval' ),
				'meta' => self::get_meta_as_text( $item ),
			);
		}

		return array(
			'totals' => map_deep( \array_intersect_key( \array_replace( $order->get_base_data(), $order->get_changes() ), \array_flip( $totals ) ), 'strval' ),
			'meta'   => self::get_meta_as_text( $order, self::COPIED_META ),
			'items'  => $items,
		);
	}

	// endregion

	// region HELPERS

	/**
	 * Waits up to five seconds for the lock on a quote's answers and returns it once the owner holds it, or null when another request still holds it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int    $quote_id The quote's id.
	 * @param   string $owner    The token that identifies the holder.
	 *
	 * @return  Lock|null
	 */
	protected static function acquire_lock( int $quote_id, string $owner ): ?Lock {
		$lock     = new Lock( new PluginIdentity( TIPARNA_QRWC_FILE, Plugin::SLUG, Plugin::PREFIX ), "answering_$quote_id", 30 );
		$deadline = \microtime( true ) + 5;
		while ( LockClaim::Busy === $lock->acquire( $owner ) ) {
			if ( \microtime( true ) >= $deadline ) {
				return null;
			}

			\usleep( 50000 );
		}

		return $lock;
	}

	/**
	 * Stores the order of a quote and the quote as accepted, both or neither, and returns whether they are stored.
	 *
	 * WooCommerce logs a write that fails and carries on, so both are read back before the transaction ends.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 * @param   Lock                $lock  The lock on the quote's answers.
	 * @param   string              $owner The token that identifies its holder.
	 *
	 * @throws  \RuntimeException Thrown, and caught again, when what was stored is not what the quote says.
	 *
	 * @return  bool
	 */
	protected static function store_accepted( \Tiparna_QRWC_Quote $quote, Lock $lock, string $owner ): bool {
		global $wpdb;

		$autocommits             = '1' === $wpdb->get_var( 'SELECT @@autocommit' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Another plugin can have switched it off.
		$retries                 = $wpdb->reconnect_retries;
		$wpdb->reconnect_retries = 0; // A lost connection ends the transaction, and WordPress would store the rest through a new one.
		if ( $autocommits ) {
			$wpdb->query( 'SET autocommit = 0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A deadlock ends the transaction too, and the database would keep each write that follows.
		}

		wc_transaction_query( 'start', true );
		try {
			$order = self::make_order( $quote );

			/**
			 * Fires before the order of an accepted quote is stored, to change it.
			 *
			 * It runs inside the database transaction that stores both, so the quote is not accepted where a listener throws. Where an earlier order of the quote matches this one and waits for its payment, it becomes the quote's and this one is not stored.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   \WC_Order           $order The order, which has no id yet.
			 * @param   \Tiparna_QRWC_Quote $quote The quote.
			 */
			do_action( 'quote_requests_for_woocommerce/order_from_quote/before_save', $order, $quote );

			$order = self::store_order( $order, $quote->get_id() );
			$quote->update_meta_data( OrderType::META_ACCEPTED_ORDER, (string) $order->get_id() );
			/* translators: %s: The order's number. */
			$quote->set_status( OrderType::STATUS_ACCEPTED, \sprintf( __( 'Order #%s created from this quote.', 'quote-requests-for-woocommerce' ), $order->get_order_number() ) );
			$quote->save();
			if ( ! self::is_stored( $quote->get_id(), $order->get_id() ) || ! $lock->refresh( $owner ) ) {
				throw new \RuntimeException( 'The quote was not stored with its order.' );
			}

			wc_transaction_query( 'commit', true );
			return true;
		} catch ( \Throwable $error ) {
			wc_transaction_query( 'rollback', true );
			wp_cache_flush(); // Any plugin's hooks can have cached what the rollback takes back.
			self::log_error( 'Quote {quote} was not accepted: {reason}', $quote, $error );
			return false;
		} finally {
			$wpdb->reconnect_retries = $retries;
			if ( $autocommits ) {
				$wpdb->query( 'SET autocommit = 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As it was.
			}
		}
	}

	/**
	 * Stores the order of a quote and returns it as the database holds it.
	 *
	 * An earlier order can be there although the quote is open, where the database has no transactions and a request ended between the two, or where v1 let staff reopen the quote. It takes the place of the new one while it waits for its payment, has the same customer, addresses and customer's note and contains the same.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order    The order.
	 * @param   int       $quote_id The quote's id.
	 *
	 * @throws  \RuntimeException Thrown when what was stored is not what the order contained.
	 *
	 * @return  \WC_Order
	 */
	protected static function store_order( \WC_Order $order, int $quote_id ): \WC_Order {
		$contents     = self::get_contents( $order );
		$get_customer = static fn ( \WC_Order $order ): array => array(
			wp_kses_post( $order->get_customer_note( 'edit' ) ), // The posts hold a guest's note as WordPress filters it.
			map_deep( \array_intersect_key( \array_replace_recursive( $order->get_base_data(), $order->get_changes() ), \array_flip( array( 'customer_id', 'billing', 'shipping' ) ) ), 'strval' ),
		);
		$pending      = wc_get_orders(
			array(
				'type'       => 'shop_order',
				'status'     => OrderStatus::PENDING,
				'limit'      => 1,
				'return'     => 'ids',
				'meta_key'   => self::META_ORIGIN, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One query for each accepted quote.
				'meta_value' => (string) $quote_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One query for each accepted quote.
			)
		);
		foreach ( (array) $pending as $id ) {
			$earlier = \is_int( $id ) ? self::read( $id ) : null;
			if ( ! \is_null( $earlier ) && $get_customer( $order ) === $get_customer( $earlier ) && self::has_contents( $earlier, $contents ) ) {
				return $earlier;
			}
		}

		$stored = self::read( $order->save() );
		if ( \is_null( $stored ) || (string) $quote_id !== $stored->get_meta( self::META_ORIGIN ) || ! self::has_contents( $stored, $contents ) ) {
			throw new \RuntimeException( 'The order does not contain what the quote does.' );
		}

		return $stored;
	}

	/**
	 * Returns a new order that contains what a quote does, as it stands there, so that no price, tax rate or setting of today changes an amount.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @throws  \RuntimeException Thrown when WooCommerce refuses a part of it.
	 *
	 * @return  \WC_Order
	 */
	protected static function make_order( \Tiparna_QRWC_Quote $quote ): \WC_Order {
		$order = new \WC_Order();
		$props = array( 'customer_id', 'customer_note', 'billing', 'shipping', 'currency', 'prices_include_tax', 'discount_total', 'discount_tax', 'shipping_total', 'shipping_tax', 'cart_tax', 'total' );
		$set   = $order->set_props(
			array(
				'status'      => OrderStatus::PENDING,
				'created_via' => 'quote',
			) + \array_intersect_key( $quote->get_base_data(), \array_flip( $props ) )
		);
		if ( is_wp_error( $set ) ) {
			throw new \RuntimeException( $set->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
		}

		$order->update_meta_data( self::META_ORIGIN, (string) $quote->get_id() );
		foreach ( $quote->get_meta_data() as $meta ) {
			if ( $meta instanceof \WC_Meta_Data && 1 === \preg_match( self::COPIED_META, $meta->key ) ) {
				$order->add_meta_data( $meta->key, $meta->value ); // @phpstan-ignore argument.type (WooCommerce serializes any value, unlike its stubs say.)
			}
		}

		foreach ( self::get_items( $quote ) as $item ) {
			$copy = clone $item;
			$copy->set_id( 0 );
			$copy->delete_meta_data( '_reduced_stock' ); // The order takes its own stock.
			if ( false === $order->add_item( $copy ) ) {
				throw new \RuntimeException( "An order takes no item of the type {$item->get_type()}." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		return $order;
	}

	/**
	 * Completes the payment of a quote's order with nothing to pay, notes on the order where it comes from, and announces it.
	 *
	 * The quote is accepted by now, whatever another plugin throws at this point, so an error is only logged.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  void
	 */
	protected static function announce_order( \Tiparna_QRWC_Quote $quote ): void {
		$order = $quote->get_accepted_order();
		if ( \is_null( $order ) ) {
			return;
		}

		try {
			if ( $order->has_status( OrderStatus::PENDING ) && 0 >= (float) $order->get_total( 'edit' ) ) {
				$order->payment_complete(); // Before the note, whose listeners can throw, since nobody can pay such an order later.
			}

			/* translators: %s: The quote's number. */
			$order->add_order_note( \sprintf( __( 'Order created from quote #%s.', 'quote-requests-for-woocommerce' ), $quote->get_order_number() ) );
		} catch ( \Throwable $error ) {
			self::log_error( 'Quote {quote} was accepted, and an error followed: {reason}', $quote, $error );
		}

		try {
			/**
			 * Fires once an accepted quote and its order are stored.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   \WC_Order           $order The order.
			 * @param   \Tiparna_QRWC_Quote $quote The quote.
			 */
			do_action( 'quote_requests_for_woocommerce/order_from_quote/created', $order, $quote );
		} catch ( \Throwable $error ) {
			self::log_error( 'Quote {quote} was accepted, and an error followed: {reason}', $quote, $error );
		}
	}

	/**
	 * Returns whether the database holds a quote as accepted with an order that is there.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @phpstan-impure
	 *
	 * @param   int $quote_id The quote's id.
	 * @param   int $order_id The order's id.
	 *
	 * @return  bool
	 */
	protected static function is_stored( int $quote_id, int $order_id ): bool {
		$quote = self::read( $quote_id );
		return $quote instanceof \Tiparna_QRWC_Quote && $quote->has_status( OrderType::STATUS_ACCEPTED ) && ! \is_null( self::read( $order_id ) ) && $order_id === $quote->get_accepted_order()?->get_id();
	}

	/**
	 * Returns whether an order holds certain contents, beside which it and its items can have further meta, since other plugins add theirs as an order is stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order                                                                                                   $order    The order.
	 * @param   array{totals: mixed, meta: list<string>, items: list<array{type: string, data: mixed, meta: list<string>}>} $contents The contents, as get_contents() returns them.
	 *
	 * @return  bool
	 */
	protected static function has_contents( \WC_Order $order, array $contents ): bool {
		$stored = self::get_contents( $order );
		if ( array() !== \array_diff( $contents['meta'], $stored['meta'] ) ) {
			return false;
		}

		$contents['meta'] = $stored['meta'];
		foreach ( $contents['items'] as $index => $item ) {
			$meta = $stored['items'][ $index ]['meta'] ?? array();
			if ( array() !== \array_diff( $item['meta'], $meta ) ) {
				return false;
			}

			$contents['items'][ $index ]['meta'] = $meta;
		}

		return $stored === $contents;
	}

	/**
	 * Returns the meta of an order, a quote or an item, each as its key, an equals sign and its value.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Data $data    The order, the quote or the item.
	 * @param   string   $pattern Optional. The pattern the keys match. Default matches each.
	 *
	 * @return  list<string>
	 */
	protected static function get_meta_as_text( \WC_Data $data, string $pattern = '~~' ): array {
		$texts = array();
		foreach ( $data->get_meta_data() as $meta ) {
			if ( $meta instanceof \WC_Meta_Data && 1 === \preg_match( $pattern, $meta->key ) ) {
				$value   = maybe_serialize( $meta->value );
				$texts[] = "$meta->key=" . ( \is_scalar( $value ) ? $value : '' );
			}
		}

		return $texts;
	}

	/**
	 * Returns the items of every type in an order or a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order or the quote.
	 *
	 * @return  array<\WC_Order_Item>
	 */
	protected static function get_items( \WC_Order $order ): array {
		/** This filter is documented in woocommerce/includes/abstracts/abstract-wc-order.php */
		$groups = apply_filters(
			'woocommerce_order_type_to_group', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, through which other plugins add types of items.
			array(
				'line_item' => 'line_items',
				'tax'       => 'tax_lines',
				'shipping'  => 'shipping_lines',
				'fee'       => 'fee_lines',
				'coupon'    => 'coupon_lines',
			)
		);
		return $order->get_items( \array_keys( (array) $groups ) );
	}

	/**
	 * Returns an order or a quote as the database holds it now, past every cache.
	 *
	 * This request can hold it as it was before another one changed it, and a persistent cache can hold what a request that ended early never stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   int $order_id The id of the order or the quote.
	 *
	 * @return  \WC_Order|null
	 */
	protected static function read( int $order_id ): ?\WC_Order {
		global $wpdb;

		clean_post_cache( $order_id );
		wc_get_container()->get( OrderCache::class )->remove( $order_id );
		\WC_Cache_Helper::invalidate_cache_group( "object_$order_id" );
		wp_cache_delete( "order-items-$order_id", 'orders' );
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT order_item_id FROM %i WHERE order_id = %d', "{$wpdb->prefix}woocommerce_order_items", $order_id ) ?? '' ) as $item_id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The cached list can lack items that another request stored.
			\WC_Cache_Helper::invalidate_cache_group( "object_$item_id" );
			wp_cache_delete( "item-$item_id", 'order-items' );
			wp_cache_delete( absint( $item_id ), 'order_item_meta' );
		}

		$no_data_caching = static fn (): string => 'no'; // The order tables' cache can keep the meta of an order whose own entry is gone, and WooCommerce then clears neither.
		add_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching, \PHP_INT_MAX );
		try {
			$order = wc_get_order( $order_id );
		} finally {
			remove_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching, \PHP_INT_MAX );
		}

		return $order instanceof \WC_Order ? $order : null;
	}

	/**
	 * Logs an error that kept a quote from being accepted, or followed it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string              $message The message, which names the quote and the reason.
	 * @param   \Tiparna_QRWC_Quote $quote   The quote.
	 * @param   \Throwable          $error   The error.
	 *
	 * @return  void
	 */
	protected static function log_error( string $message, \Tiparna_QRWC_Quote $quote, \Throwable $error ): void {
		new WooCommerceLogger( new PluginIdentity( TIPARNA_QRWC_FILE, Plugin::SLUG, Plugin::PREFIX ) )->error(
			$message,
			array(
				'quote'     => $quote->get_id(),
				'reason'    => $error->getMessage(),
				'exception' => $error,
			)
		);
	}

	// endregion
}
