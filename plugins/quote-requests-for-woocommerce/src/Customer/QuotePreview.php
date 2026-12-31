<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows a sample quote in the blocks of a quote while a shop arranges them in the editor.
 *
 * The editor asks WordPress's block renderer for each of them alone, without the block around them that finds the visitor's quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuotePreview implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'rest_request_before_callbacks', array( $this, 'start' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'stop' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Lets the sample in before the editor's request for one of the blocks.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed                                  $response The response so far, which stays as it is.
	 * @param   array<string, mixed>                   $handler  The route's handler.
	 * @param   \WP_REST_Request<array<string, mixed>> $request  The request.
	 *
	 * @return  mixed
	 */
	public function start( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		if ( \str_starts_with( $request->get_route(), '/wp/v2/block-renderer/tiparna-quote-requests/' ) ) {
			add_filter( 'render_block_context', array( $this, 'add_sample' ) );
			add_filter( 'woocommerce_order_number', array( $this, 'number_sample' ), 10, 2 );
		}

		return $response;
	}

	/**
	 * Keeps the sample out of whatever else the same process renders.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $response The response, which stays as it is.
	 *
	 * @return  mixed
	 */
	public function stop( mixed $response ): mixed {
		remove_filter( 'render_block_context', array( $this, 'add_sample' ) );
		remove_filter( 'woocommerce_order_number', array( $this, 'number_sample' ) );

		return $response;
	}

	/**
	 * Hands the sample to the block, with its message beside it.
	 *
	 * The sample has no id, and WooCommerce returns the messages of all orders for an order without one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $context The block's context.
	 *
	 * @return  array<string, mixed>
	 */
	public function add_sample( array $context ): array {
		$message = array(
			'comment_content' => __( 'We can deliver in two weeks.', 'quote-requests-for-woocommerce' ),
			'comment_date'    => current_time( 'mysql' ),
		);

		$context['tiparna-quote-requests/view'] = new QuoteView(
			quote: self::create_sample(),
			is_customer: true,
			notes: array( new \WP_Comment( (object) $message ) ),
			lookup: array(
				'number' => '',
				'email'  => '',
			)
		);
		return $context;
	}

	/**
	 * Gives the sample a number, in place of the id it does not have.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed     $number The order's number.
	 * @param   \WC_Order $order  The order.
	 *
	 * @return  mixed
	 */
	public function number_sample( mixed $number, \WC_Order $order ): mixed {
		return 0 === $order->get_id() ? '1234' : $number;
	}

	// endregion

	// region HELPERS

	/**
	 * Returns a quote that waits for its customer, which nothing saves.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  \Tiparna_QRWC_Quote
	 */
	protected static function create_sample(): \Tiparna_QRWC_Quote {
		$quote = new \Tiparna_QRWC_Quote();
		$quote->set_props(
			array(
				'status'        => OrderType::STATUS_WAITING,
				'date_created'  => \time(),
				'customer_note' => __( 'Please call before the delivery.', 'quote-requests-for-woocommerce' ),
				'total'         => '250',
			)
		);
		$quote->set_address(
			array(
				'first_name' => 'Jane',
				'last_name'  => 'Doe',
				'address_1'  => '1 Main Street',
				'city'       => 'Springfield',
				'email'      => 'jane@example.com',
				'phone'      => '555-0100',
			),
			'billing'
		);
		$quote->set_conditions( __( 'Half in advance, the rest on delivery.', 'quote-requests-for-woocommerce' ) );
		$quote->set_date_expiring( new \DateTimeImmutable( '+14 days' ) );

		foreach ( array( '100', '150' ) as $i => $total ) {
			$item = new \WC_Order_Item_Product();
			$item->set_props(
				array(
					/* translators: %d: A number, which tells the sample's products apart. */
					'name'     => \sprintf( __( 'Product %d', 'quote-requests-for-woocommerce' ), $i + 1 ),
					'quantity' => 1,
					'subtotal' => $total,
					'total'    => $total,
				)
			);
			$quote->add_item( $item );
		}

		return $quote;
	}

	// endregion
}
