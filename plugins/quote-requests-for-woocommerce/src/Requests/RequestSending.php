<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Makes a quote of what a customer requests, and tells the rest of the plugin of it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final readonly class RequestSending {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PsrLoggerInterface $logger Records why a request could not be stored.
	 */
	public function __construct( protected PsrLoggerInterface $logger ) {}

	// endregion

	// region METHODS

	/**
	 * Stores the request with all of its products or not at all, empties the cart, and returns the quote. Where the visitor has just sent one or it cannot be stored, it says so and returns null.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart           $cart   The request's products.
	 * @param   array<string, string> $values What the customer entered, by field.
	 *
	 * @return  \Tiparna_QRWC_Quote|null
	 */
	public function store( RequestCart $cart, array $values ): ?\Tiparna_QRWC_Quote {
		$limit = 'tiparna_qrwc_request_' . \md5( \WC_Geolocation::get_ip_address() );
		if ( \WC_Rate_Limiter::retried_too_soon( $limit ) ) {
			wc_add_notice( esc_html__( 'Your request is not sent yet, because another one came from your connection just before. Please send it again in a few seconds.', 'quote-requests-for-woocommerce' ), 'error' );
			return null;
		}

		$quote = new \Tiparna_QRWC_Quote();
		wc_transaction_query( 'start', true );
		try {
			$this->fill( $quote, $cart, $values );

			/**
			 * Fires before a customer's request is stored, to change it, such as by what the shop's own fields hold.
			 *
			 * It runs inside the database transaction that stores the request, so nothing is stored where a listener throws.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   \Tiparna_QRWC_Quote   $quote  The quote, which has no id yet.
			 * @param   array<string, string> $values What the customer entered, by field.
			 */
			do_action( 'quote_requests_for_woocommerce/quote/before_request', $quote, $values );

			$quote->save();
			$error = $quote->get_last_save_error(); // WooCommerce catches what is thrown while it saves.
		} catch ( \Throwable $exception ) {
			$error = $exception;
		}

		if ( \is_null( $error ) ) {
			wc_transaction_query( 'commit', true );
			\WC_Rate_Limiter::set_rate_limit( $limit, 10 );
			$cart->set_cart_contents( array() );
			return $quote;
		}

		wc_transaction_query( 'rollback', true );
		wp_cache_flush(); // Any plugin's hooks can have cached what the rollback takes back.
		$this->logger->error(
			'A request was not stored: {reason}',
			array(
				'reason'    => $error->getMessage(),
				'exception' => $error,
			)
		);
		wc_add_notice( esc_html__( 'Your request could not be sent. Please try again or contact us.', 'quote-requests-for-woocommerce' ), 'error' );

		return null;
	}

	/**
	 * Thanks the customer and tells of a request that is stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote of the request.
	 *
	 * @return  void
	 */
	public function announce( \Tiparna_QRWC_Quote $quote ): void {
		wc_add_notice( esc_html__( 'Thank you. We have received your request and will get back to you with a quote.', 'quote-requests-for-woocommerce' ) );

		/**
		 * Fires once a customer has sent a request on the website and it is stored.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \Tiparna_QRWC_Quote $quote The quote, as a request.
		 */
		do_action( 'quote_requests_for_woocommerce/quote/requested', $quote );
	}

	// endregion

	// region HELPERS

	/**
	 * Fills the quote with the customer, the products and the amounts they saw.
	 *
	 * WooCommerce's checkout turns the products of a cart into items, so what other plugins add to an item of an order stands on the quote too.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote   $quote  The new quote.
	 * @param   RequestCart           $cart   The request's products.
	 * @param   array<string, string> $values What the customer entered, by field.
	 *
	 * @throws  \WC_Data_Exception Thrown when WooCommerce refuses a value.
	 *
	 * @return  void
	 */
	protected function fill( \Tiparna_QRWC_Quote $quote, RequestCart $cart, array $values ): void {
		$account = new \WC_Customer( get_current_user_id() ); // Not the one of the session, which a checkout can have changed.
		$quote->set_customer_id( $account->get_id() );
		$quote->set_created_via( 'checkout' );
		$quote->set_currency( get_woocommerce_currency() );
		$quote->set_prices_include_tax( wc_prices_include_tax() );
		$quote->set_customer_note( $values['order_comments'] ?? '' );
		foreach ( array(
			'billing'  => $account->get_billing(),
			'shipping' => $account->get_shipping(),
		) as $type => $address ) {
			foreach ( $values as $key => $value ) {
				if ( \str_starts_with( $key, "{$type}_" ) ) {
					$address[ \substr( $key, \strlen( $type ) + 1 ) ] = $value;
				}
			}

			$quote->set_address( $address, $type );
		}

		$checkout = WC()->checkout();
		$checkout->create_order_line_items( $quote, $cart );
		$checkout->create_order_fee_lines( $quote, $cart );
		$checkout->create_order_tax_lines( $quote, $cart );
		$quote->set_cart_tax( (string) ( $cart->get_cart_contents_tax() + $cart->get_fee_tax() ) );
		$quote->set_total( (string) $cart->get_total( 'edit' ) );
		$quote->set_status( OrderType::STATUS_REQUEST );
	}

	// endregion
}
