<?php declare( strict_types=1 );
/**
 * Defines the functions through which another plugin reaches and creates quotes.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\OrderType;

defined( 'ABSPATH' ) || exit;

/**
 * Returns a quote, or null when the value names none or the plugin has not booted.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   mixed $quote The quote, its post or its id.
 *
 * @return  Tiparna_QRWC_Quote|null
 */
function tiparna_qrwc_get_quote( mixed $quote ): ?Tiparna_QRWC_Quote {
	return OrderType::get_quote( $quote );
}

/**
 * Creates a quote.
 *
 * On a failure it returns an error with the code tiparna_qrwc_not_booted until the plugin has booted, tiparna_qrwc_invalid_status when a new quote cannot have the status, tiparna_qrwc_quote_not_stored when the save fails, or WooCommerce's own when it refuses another argument.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-param array{status?: string, customer_id?: int, customer_note?: string, created_via?: string, currency?: string, billing?: array<mixed>, shipping?: array<mixed>} $args
 *
 * @param   array<string, mixed> $args Optional. The quote's status without its 'wc-' prefix, customer_id, customer_note, created_via and currency, and its billing and shipping address as WC_Order::get_address() returns them. Default is a new request in the shop's currency without a customer.
 *
 * @return  Tiparna_QRWC_Quote|WP_Error
 */
function tiparna_qrwc_create_quote( array $args = array() ): Tiparna_QRWC_Quote|WP_Error {
	if ( 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) {
		return new WP_Error( 'tiparna_qrwc_not_booted', __( 'Quote Requests is not running.', 'quote-requests-for-woocommerce' ) );
	}

	$args   = wp_parse_args(
		$args,
		array(
			'status'        => OrderType::STATUS_REQUEST,
			'customer_id'   => 0,
			'customer_note' => '',
			'created_via'   => '',
			'currency'      => get_woocommerce_currency(),
			'billing'       => array(),
			'shipping'      => array(),
		)
	);
	$quote  = new Tiparna_QRWC_Quote();
	$status = OrderUtil::remove_status_prefix( $args['status'] );
	try {
		$quote->set_prices_include_tax( wc_prices_include_tax() );
		$quote->set_currency( $args['currency'] );
		$quote->set_customer_id( $args['customer_id'] );
		$quote->set_customer_note( $args['customer_note'] );
		$quote->set_created_via( $args['created_via'] );
		$quote->set_address( $args['billing'], 'billing' );
		$quote->set_address( $args['shipping'], 'shipping' );
		$quote->set_status( $status );
	} catch ( WC_Data_Exception $exception ) {
		return new WP_Error( $exception->getErrorCode(), $exception->getMessage() );
	}

	if ( ! isset( OrderType::get_statuses()[ "wc-$status" ] ) || ! $quote->has_status( $status ) ) {
		/* translators: %s: The status. */
		return new WP_Error( 'tiparna_qrwc_invalid_status', sprintf( __( 'A new quote cannot have the status %s.', 'quote-requests-for-woocommerce' ), $status ) );
	}

	$quote->save();
	if ( ( $quote->get_changes()['status'] ?? null ) === $status ) { // Another status is one a callback set once the quote was stored.
		$quote->delete( true ); // The order tables can hold its first rows.
		return new WP_Error( 'tiparna_qrwc_quote_not_stored', $quote->get_last_save_error()?->getMessage() ?? __( 'The quote could not be stored.', 'quote-requests-for-woocommerce' ) );
	}

	return $quote;
}

/**
 * Creates a quote for an order's customer, without the order's items, and leaves a note on each that names the other.
 *
 * On a failure it returns an error with the code tiparna_qrwc_not_booted until the plugin has booted, tiparna_qrwc_missing_order when there is no such order or it is a quote, or tiparna_qrwc_create_quote()'s.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-param array{status?: string, customer_id?: int, customer_note?: string, created_via?: string, currency?: string, billing?: array<mixed>, shipping?: array<mixed>} $args
 *
 * @param   int                  $order_id The order's id.
 * @param   array<string, mixed> $args     Optional. Data that replaces what the quote takes from the order, as tiparna_qrwc_create_quote() accepts it. Default is none.
 *
 * @return  Tiparna_QRWC_Quote|WP_Error
 */
function tiparna_qrwc_create_quote_from_order( int $order_id, array $args = array() ): Tiparna_QRWC_Quote|WP_Error {
	if ( 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) {
		return new WP_Error( 'tiparna_qrwc_not_booted', __( 'Quote Requests is not running.', 'quote-requests-for-woocommerce' ) );
	}

	$order = wc_get_order( $order_id );
	if ( ! $order instanceof WC_Order || $order instanceof Tiparna_QRWC_Quote ) {
		/* translators: %d: The order's id. */
		return new WP_Error( 'tiparna_qrwc_missing_order', sprintf( __( 'There is no order %d to create a quote from.', 'quote-requests-for-woocommerce' ), $order_id ) );
	}

	/**
	 * Filters the arguments a quote is created from an order with.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @phpstan-param array{status?: string, customer_id?: int, customer_note?: string, created_via?: string, currency?: string, billing?: array<mixed>, shipping?: array<mixed>} $args
	 *
	 * @param   array<string, mixed> $args  The arguments, as tiparna_qrwc_create_quote() accepts them.
	 * @param   WC_Order             $order The order.
	 */
	$args  = apply_filters(
		'quote_requests_for_woocommerce/quote_from_order/creation_args',
		wp_parse_args(
			$args,
			array(
				'customer_id' => $order->get_customer_id(),
				'currency'    => $order->get_currency(),
				'billing'     => $order->get_address( 'billing' ),
				'shipping'    => $order->get_address( 'shipping' ),
			)
		),
		$order
	);
	$quote = tiparna_qrwc_create_quote( $args );
	if ( is_wp_error( $quote ) ) {
		return $quote;
	}

	/* translators: %s: The order's number. */
	$quote->add_order_note( sprintf( __( 'Quote created from order #%s.', 'quote-requests-for-woocommerce' ), $order->get_order_number() ) );
	/* translators: %s: The quote's number. */
	$order->add_order_note( sprintf( __( 'Quote #%s created from this order.', 'quote-requests-for-woocommerce' ), $quote->get_order_number() ) );

	/**
	 * Fires once a quote created from an order is stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Tiparna_QRWC_Quote $quote The quote.
	 * @param   WC_Order           $order The order.
	 */
	do_action( 'quote_requests_for_woocommerce/quote_from_order/created', $quote, $order );

	return $quote;
}
