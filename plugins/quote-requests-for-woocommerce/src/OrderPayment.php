<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Lets the customer pay an order made from a quote whatever is in stock, since the shop has promised to deliver it.
 *
 * WooCommerce checks the stock only once a payment has failed.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class OrderPayment implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'woocommerce_pay_order_product_in_stock', array( $this, 'skip_stock_check' ), 10, 3 );
		add_filter( 'woocommerce_pay_order_product_has_enough_stock', array( $this, 'skip_stock_check' ), 10, 3 );
	}

	// endregion

	// region HOOKS

	/**
	 * Lets the products of an order made from a quote pass WooCommerce's check.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool        $passes  Whether the product passes.
	 * @param   \WC_Product $product The product.
	 * @param   \WC_Order   $order   The order.
	 *
	 * @return  bool
	 */
	public function skip_stock_check( bool $passes, \WC_Product $product, \WC_Order $order ): bool {
		return $passes || $order->meta_exists( Answering::META_ORIGIN );
	}

	// endregion
}
