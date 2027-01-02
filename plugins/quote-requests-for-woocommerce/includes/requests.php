<?php declare( strict_types=1 );
/**
 * Defines the functions through which another plugin asks whether a customer can request a product, and tells a request from a cart.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

use Tiparna\QuoteRequests\Requests\RequestCart;
use Tiparna\QuoteRequests\Requests\RequestRules;

defined( 'ABSPATH' ) || exit;

/**
 * Returns whether a customer can request a quote for a product, by the shop's settings and the product's own, whatever its stock. Until the plugin has booted, they cannot.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   mixed    $product The product or one of its variations, its post or its id.
 * @param   int|null $user_id Optional. The customer's id, or 0 for a visitor who is not logged in. Default is the current visitor.
 *
 * @return  bool
 */
function tiparna_qrwc_can_request_product( mixed $product, ?int $user_id = null ): bool {
	$product = 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ? null : wc_get_product( $product );
	return $product instanceof WC_Product && RequestRules::can_request_product( $product, $user_id ?? get_current_user_id() );
}

/**
 * Returns whether a cart holds the products a customer wants a quote for, so that a plugin which adds gifts or fees to every cart can leave it out.
 *
 * WooCommerce's hooks for a cart also fire for a request, which takes the place of the customer's own cart for that time.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @param   mixed $cart The cart.
 *
 * @return  bool
 */
function tiparna_qrwc_is_request_cart( mixed $cart ): bool {
	return $cart instanceof RequestCart;
}
