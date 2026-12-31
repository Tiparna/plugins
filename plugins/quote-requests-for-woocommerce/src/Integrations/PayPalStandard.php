<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Integrations;

use Tiparna\QuoteRequests\Quotes\Answering;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Keeps the agreed shipping of an order made from a quote when WooCommerce's own PayPal Standard takes the payment.
 *
 * Where an order needs shipping, that gateway can let the customer choose another address at PayPal, and then replaces the order's shipping with a rate of the shop.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class PayPalStandard implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'woocommerce_order_needs_shipping', array( $this, 'keep_shipping' ), 10, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Tells the gateway that an unpaid order made from a quote needs no shipping.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool               $needs_shipping Whether the order needs shipping.
	 * @param   \WC_Abstract_Order $order          The order.
	 *
	 * @return  bool
	 */
	public function keep_shipping( bool $needs_shipping, \WC_Abstract_Order $order ): bool {
		if ( WC()->is_store_api_request() && ! doing_action( 'woocommerce_rest_checkout_process_payment_with_context' ) ) {
			return $needs_shipping; // The Store API asks before it takes the payment, to refuse another address.
		}

		$keeps_shipping = $order instanceof \WC_Order && \WC_Gateway_Paypal::ID === $order->get_payment_method() && ! $order->is_paid() && $order->meta_exists( Answering::META_ORIGIN );
		return $needs_shipping && ! $keeps_shipping;
	}

	// endregion
}
