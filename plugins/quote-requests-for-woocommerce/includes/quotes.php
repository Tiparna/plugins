<?php declare( strict_types=1 );
/**
 * Defines the function through which another plugin reaches a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns a quote, or null when the value names none or the plugin has not booted.
 *
 * A new quote is a new Tiparna_QRWC_Quote, which save() stores.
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
	if ( false === $quote || 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) { // wc_get_order() reads the global post for false.
		return null;
	}

	$quote = wc_get_order( $quote );
	return $quote instanceof Tiparna_QRWC_Quote ? $quote : null;
}
