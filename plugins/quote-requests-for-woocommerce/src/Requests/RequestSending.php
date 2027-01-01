<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Transaction;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Stores a customer's request as a quote, and announces it.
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
		// Anybody can write the headers in which a proxy names the visitor.
		$visitor = \is_string( $_SERVER['REMOTE_ADDR'] ?? null ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$limit   = 'tiparna_qrwc_request_' . \md5( is_user_logged_in() ? (string) get_current_user_id() : $visitor );
		if ( \WC_Rate_Limiter::retried_too_soon( $limit ) ) {
			wc_add_notice( esc_html__( 'Your request is not sent yet, because another one came from your connection just before. Please send it again in a few seconds.', 'quote-requests-for-woocommerce' ), 'error' );
			return null;
		}

		$quote = new \Tiparna_QRWC_Quote();
		Transaction::start();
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

		$error = Transaction::end( $quote, $error );
		if ( \is_null( $error ) ) {
			\WC_Rate_Limiter::set_rate_limit( $limit, 10 );
			$cart->set_cart_contents( array() );
			return $quote;
		}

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
	 * Thanks the customer and fires the action for a stored request.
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
	 * Fills the quote with the customer, the products and the amounts.
	 *
	 * WooCommerce's checkout turns the products of a cart into items, so what other plugins add to an item of an order stands on the quote too. Its method for the whole cart would also take the coupons and shipping of the customer's own.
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
		$quote->set_customer_note( $values['order_comments'] ?? '' );

		// An address that the form asks for takes nothing over from the account, which can hold a line or a company that the form has no field for.
		$requested = RequestCheckout::get_requested_address();
		if ( 'billing' !== $requested ) {
			$quote->set_billing_address( $account->get_billing() );
		}

		if ( 'shipping' !== $requested && array() !== WC()->countries->get_shipping_countries() ) {
			$quote->set_shipping_address( $account->get_shipping() );
		}

		foreach ( $values as $key => $value ) {
			if ( 1 !== \preg_match( '/^(?:billing|shipping)_/', $key ) ) {
				continue;
			}

			// Where an order has no property for it, WooCommerce's checkout stores it under this name, such as a VAT number.
			$set = array( $quote, "set_$key" );
			\is_callable( $set ) ? $set( $value ) : $quote->update_meta_data( "_$key", $value );
		}

		if ( wc_ship_to_billing_address_only() ) { // WooCommerce shows the billing address alone in such a shop, and its checkout ships to it.
			$quote->set_shipping_address( $quote->get_address( 'billing' ) );
		}

		$cart->calculate_totals_for( $quote );
		$quote->add_meta_data( 'is_vat_exempt', $cart->get_customer()->get_is_vat_exempt() ? 'yes' : 'no' ); // WooCommerce goes by it when staff work out the totals again.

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
