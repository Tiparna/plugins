<?php declare( strict_types=1 );
/**
 * Defines the functions through which another plugin answers a quote in the customer's place.
 *
 * They leave it to their caller who may answer.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

use Tiparna\QuoteRequests\Answering;
use Tiparna\QuoteRequests\OrderType;

defined( 'ABSPATH' ) || exit;

/**
 * Accepts a quote and returns the order made from it, which takes over every amount as it stands on the quote. A quote that was accepted before returns the order it has.
 *
 * On a failure it returns an error with the code tiparna_qrwc_not_booted until the plugin has booted, tiparna_qrwc_missing_quote when there is no such quote, tiparna_qrwc_answering_busy when another answer to it holds the lock, tiparna_qrwc_answer_refused when its status or its end date does not let it be accepted, tiparna_qrwc_quote_changed when it is not the offer the hash names, tiparna_qrwc_answer_not_stored when the order or the quote could not be stored, which leaves neither changed, or tiparna_qrwc_missing_order when the order it was accepted with is gone.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-param array{offer_hash?: string} $args
 *
 * @param   int                   $quote_id The quote's id.
 * @param   array<string, string> $args     Optional. The offer_hash of the offer that is accepted, as Tiparna_QRWC_Quote::get_offer_hash() returned it when the customer saw it. Default is the offer as it is stored.
 *
 * @return  WC_Order|WP_Error
 */
function tiparna_qrwc_accept_quote( int $quote_id, array $args = array() ): WC_Order|WP_Error {
	if ( 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) {
		return new WP_Error( 'tiparna_qrwc_not_booted', __( 'Quote Requests is not running.', 'quote-requests-for-woocommerce' ) );
	}

	$quote = Answering::answer( $quote_id, OrderType::STATUS_ACCEPTED, $args );
	return is_wp_error( $quote ) ? $quote : $quote->get_accepted_order() ?? new WP_Error( 'tiparna_qrwc_missing_order', __( 'The order of this quote no longer exists.', 'quote-requests-for-woocommerce' ) );
}

/**
 * Rejects a quote that waits on the customer and returns true, also when it is rejected already.
 *
 * On a failure it returns an error with one of the codes of tiparna_qrwc_accept_quote().
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-param array{offer_hash?: string, reason?: string} $args
 *
 * @param   int                   $quote_id The quote's id.
 * @param   array<string, string> $args     Optional. The offer_hash as tiparna_qrwc_accept_quote() accepts it, and the customer's reason as plain text, which goes into the quote's note. Default is the offer as it is stored and no reason.
 *
 * @return  true|WP_Error
 */
function tiparna_qrwc_reject_quote( int $quote_id, array $args = array() ): true|WP_Error {
	if ( 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) {
		return new WP_Error( 'tiparna_qrwc_not_booted', __( 'Quote Requests is not running.', 'quote-requests-for-woocommerce' ) );
	}

	$quote = Answering::answer( $quote_id, OrderType::STATUS_REJECTED, $args );
	return is_wp_error( $quote ) ? $quote : true;
}

/**
 * Cancels a quote that is not accepted and returns true, also when it is cancelled already.
 *
 * On a failure it returns an error with one of the codes of tiparna_qrwc_accept_quote().
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-param array{offer_hash?: string, reason?: string} $args
 *
 * @param   int                   $quote_id The quote's id.
 * @param   array<string, string> $args     Optional. The offer_hash and the reason, as tiparna_qrwc_reject_quote() accepts them. Default is the offer as it is stored and no reason.
 *
 * @return  true|WP_Error
 */
function tiparna_qrwc_cancel_quote( int $quote_id, array $args = array() ): true|WP_Error {
	if ( 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) {
		return new WP_Error( 'tiparna_qrwc_not_booted', __( 'Quote Requests is not running.', 'quote-requests-for-woocommerce' ) );
	}

	$quote = Answering::answer( $quote_id, OrderType::STATUS_CANCELLED, $args );
	return is_wp_error( $quote ) ? $quote : true;
}
