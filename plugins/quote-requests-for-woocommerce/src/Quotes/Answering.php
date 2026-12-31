<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Quotes;

use Automattic\WooCommerce\Enums\OrderStatus;
use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger;

\defined( 'ABSPATH' ) || exit;

/**
 * Accepts, rejects, cancels and expires quotes, one change at a time for each quote, and makes the one order of an accepted quote.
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
	 * The pattern of the meta keys an order takes over from its quote: whether the customer pays no tax, and the fields that other plugins add to WooCommerce's checkout and addresses.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string COPIED_META = '~^(is_vat_exempt$|_(billing|shipping)_|_wc_(billing|shipping|other)/)~';

	/**
	 * The types of the items in an order and in a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<string>
	 */
	public const array ITEM_TYPES = array( 'line_item', 'tax', 'shipping', 'fee', 'coupon' );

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
	 * Gives a quote the status its answer leads to and returns it, also where it was answered this way before, or the error that says why it does not take the answer.
	 *
	 * Two answers at once would both find the quote waiting, so an answer takes WooCommerce's lock on the quote, which the request keeps until it ends, and reads the quote again under it.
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
		if ( 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) {
			return new \WP_Error( 'tiparna_qrwc_not_booted', __( 'Quote Requests is not running.', 'quote-requests-for-woocommerce' ) );
		}

		if ( ! OrderController::lock_order( $quote_id ) ) {
			return new \WP_Error( 'tiparna_qrwc_answering_busy', __( 'Another answer to this quote was being saved at the same time. Please try again.', 'quote-requests-for-woocommerce' ) );
		}

		$quote = self::read( $quote_id );
		if ( \is_null( $quote ) ) {
			/* translators: %d: The quote's id. */
			return new \WP_Error( 'tiparna_qrwc_missing_quote', \sprintf( __( 'There is no quote %d.', 'quote-requests-for-woocommerce' ), $quote_id ) );
		}

		$present = $quote->get_customer_status(); // Accepted once the quote names its order, whatever its own status says.
		if ( $status === $present ) {
			return $quote;
		}

		if ( OrderType::STATUS_ACCEPTED === $present || ! $quote->can_change_status_to( $status ) ) {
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

		$reason = $args['reason'] ?? '';
		/* translators: %s: The reason a customer gave. */
		$note   = '' === $reason ? '' : \sprintf( __( 'Reason given: %s', 'quote-requests-for-woocommerce' ), esc_html( $reason ) );
		$stored = OrderType::STATUS_ACCEPTED === $status ? self::store_accepted( $quote ) : $quote->update_status( $status, $note );
		if ( ! $stored ) {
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
		} else {
			/**
			 * Fires once a customer or another plugin has cancelled a request, but not where staff set its status, which quote_requests_for_woocommerce/quote/status_changed tells.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   \Tiparna_QRWC_Quote $quote The quote.
			 */
			do_action( 'quote_requests_for_woocommerce/quote/cancelled', $quote );
		}

		return $quote;
	}

	/**
	 * Sets a quote that has ended to expired, unless its customer is answering it at this moment or a plugin keeps its status.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $quote_id The quote's id.
	 *
	 * @return  void
	 */
	public static function expire( int $quote_id ): void {
		if ( ! OrderController::lock_order( $quote_id, 0 ) ) {
			return;
		}

		$quote = self::read( $quote_id );
		if ( OrderType::STATUS_EXPIRED === $quote?->get_customer_status() && $quote->can_change_status_to( OrderType::STATUS_EXPIRED ) ) {
			$quote->update_status( OrderType::STATUS_EXPIRED );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns a quote as it is stored now, since this request can have loaded it before another one answered it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $quote_id The quote's id.
	 *
	 * @return  \Tiparna_QRWC_Quote|null
	 */
	protected static function read( int $quote_id ): ?\Tiparna_QRWC_Quote {
		clean_post_cache( $quote_id );
		\WC_Cache_Helper::invalidate_cache_group( 'orders' ); // As WooCommerce does whenever it saves an order.

		$no_data_caching = static fn (): string => 'no';
		add_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching );
		$quote           = OrderType::get_quote( $quote_id );
		remove_filter( 'pre_option_woocommerce_hpos_datastore_caching_enabled', $no_data_caching );

		return $quote;
	}

	/**
	 * Stores the order of a quote and the quote as accepted, both or neither, and returns whether they are stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  bool
	 */
	protected static function store_accepted( \Tiparna_QRWC_Quote $quote ): bool {
		$order = self::make_order( $quote );
		wc_transaction_query( 'start', true );
		try {
			/**
			 * Fires before the order of an accepted quote is stored, to change it.
			 *
			 * It runs inside the database transaction that stores both, so the quote is not accepted where a listener throws.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   \WC_Order           $order The order, which has no id yet.
			 * @param   \Tiparna_QRWC_Quote $quote The quote.
			 */
			do_action( 'quote_requests_for_woocommerce/order_from_quote/before_save', $order, $quote );

			$order->save();
			$error = $order->get_last_save_error(); // WooCommerce catches what is thrown while it saves.
			if ( \is_null( $error ) ) {
				$quote->update_meta_data( OrderType::META_ACCEPTED_ORDER, (string) $order->get_id() );
				/* translators: %s: The order's number. */
				if ( $quote->update_status( OrderType::STATUS_ACCEPTED, \sprintf( __( 'Order #%s created from this quote.', 'quote-requests-for-woocommerce' ), $order->get_order_number() ) ) ) {
					wc_transaction_query( 'commit', true );
					return true;
				}

				$error = $quote->get_last_save_error();
			}
		} catch ( \Throwable $exception ) {
			$error = $exception;
		}

		wc_transaction_query( 'rollback', true );
		wp_cache_flush(); // Any plugin's hooks can have cached what the rollback takes back.
		new WooCommerceLogger( new PluginIdentity( TIPARNA_QRWC_FILE, Plugin::SLUG, Plugin::PREFIX ) )->error(
			'Quote {quote} was not accepted: {reason}',
			array(
				'quote'     => $quote->get_id(),
				'reason'    => $error?->getMessage() ?? 'it did not take the status.',
				'exception' => $error,
			)
		);

		return false;
	}

	/**
	 * Returns a new order that contains what a quote does, as it stands there, so that no price, tax rate or setting of today changes an amount.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  \WC_Order
	 */
	protected static function make_order( \Tiparna_QRWC_Quote $quote ): \WC_Order {
		$order = new \WC_Order();
		$props = array( 'customer_id', 'customer_note', 'billing', 'shipping', 'currency', 'prices_include_tax', 'discount_total', 'discount_tax', 'shipping_total', 'shipping_tax', 'cart_tax', 'total' );
		$order->set_props(
			array(
				'status'      => OrderStatus::PENDING,
				'created_via' => 'quote',
			) + \array_intersect_key( $quote->get_base_data(), \array_flip( $props ) )
		);
		$order->update_meta_data( self::META_ORIGIN, (string) $quote->get_id() );
		foreach ( $quote->get_meta_data() as $meta ) {
			if ( $meta instanceof \WC_Meta_Data && 1 === \preg_match( self::COPIED_META, $meta->key ) ) {
				$order->add_meta_data( $meta->key, $meta->value ); // @phpstan-ignore argument.type (WooCommerce serializes any value, unlike its stubs say.)
			}
		}

		foreach ( $quote->get_items( self::ITEM_TYPES ) as $item ) {
			$copy = clone $item;
			$copy->set_id( 0 );
			$copy->delete_meta_data( '_reduced_stock' ); // The order takes its own stock.
			$order->add_item( $copy );
		}

		return $order;
	}

	/**
	 * Completes the payment of a quote's order with nothing to pay, notes on the order where it comes from, and announces it.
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

		if ( $order->has_status( OrderStatus::PENDING ) && 0 >= (float) $order->get_total() ) {
			$order->payment_complete();
		}

		/* translators: %s: The quote's number. */
		$order->add_order_note( \sprintf( __( 'Order created from quote #%s.', 'quote-requests-for-woocommerce' ), $quote->get_order_number() ) );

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
	}

	// endregion
}
