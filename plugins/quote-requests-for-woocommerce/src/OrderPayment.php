<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Automattic\WooCommerce\Caches\OrderCache;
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
	// region FIELDS AND CONSTANTS

	/**
	 * The id of the order that the Store API request pays, where it was made from a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     int|null
	 */
	protected ?int $paid_id = null;

	// endregion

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
		add_filter( 'rest_request_before_callbacks', array( $this, 'note_paid_order' ), 10, 3 );
		add_filter( 'woocommerce_order_class', array( $this, 'keep_amounts' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'forget_paid_order' ) );
		add_filter( 'woocommerce_order_needs_shipping', array( $this, 'keep_shipping' ), 10, 2 );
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

	/**
	 * Notes which order made from a quote a request to WooCommerce's Store API pays, as the wallet buttons of the pay page send one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @template TResponse
	 *
	 * @param   TResponse                              $response The answer so far.
	 * @param   array<mixed>                           $handler  The route's handler.
	 * @param   \WP_REST_Request<array<string, mixed>> $request  The request.
	 *
	 * @return  TResponse
	 */
	public function note_paid_order( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		$order         = 1 === \preg_match( '~^/wc/store(/v\d+)?/checkout/~i', $request->get_route() ) ? wc_get_order( absint( \is_scalar( $request['id'] ) ? $request['id'] : 0 ) ) : null;
		$this->paid_id = $order instanceof \WC_Order && $order->meta_exists( Answering::META_ORIGIN ) ? $order->get_id() : null;

		return $response;
	}

	/**
	 * Lets WooCommerce load the order that the request pays as one whose amounts stay as the customer agreed to them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string|false $class_name The name of the order's class.
	 * @param   string       $type       The order's type.
	 * @param   int|string   $order_id   The order's id.
	 *
	 * @return  string|false
	 */
	public function keep_amounts( string|false $class_name, string $type, int|string $order_id ): string|false {
		return (int) $order_id === $this->paid_id ? AgreedOrder::class : $class_name;
	}

	/**
	 * Lets WooCommerce load the paid order as any other once the request is answered, also where a persistent cache holds it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @template TResponse
	 *
	 * @param   TResponse $response The answer.
	 *
	 * @return  TResponse
	 */
	public function forget_paid_order( mixed $response ): mixed {
		if ( ! \is_null( $this->paid_id ) ) {
			wc_get_container()->get( OrderCache::class )->remove( $this->paid_id );
			$this->paid_id = null;
		}

		return $response;
	}

	/**
	 * Tells WooCommerce's PayPal Standard that an unpaid order made from a quote needs no shipping, since it would otherwise let the customer choose another address at PayPal and replace the agreed shipping with a rate of the shop.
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
		if ( $order->get_id() === $this->paid_id && ! doing_action( 'woocommerce_rest_checkout_process_payment_with_context' ) ) {
			return $needs_shipping; // The Store API asks before it takes the payment, to refuse another address.
		}

		$keeps_shipping = $order instanceof \WC_Order && \WC_Gateway_Paypal::ID === $order->get_payment_method() && ! $order->is_paid() && $order->meta_exists( Answering::META_ORIGIN );
		return $needs_shipping && ! $keeps_shipping;
	}

	// endregion
}
