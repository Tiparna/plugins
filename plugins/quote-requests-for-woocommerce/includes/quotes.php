<?php declare( strict_types=1 );
/**
 * Defines the function through which another plugin reaches a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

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
