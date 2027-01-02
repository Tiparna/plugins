<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Requests\RequestForm;
use Tiparna\QuoteRequests\Requests\RequestView;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows a sample in the blocks of a quote and of a request while a shop arranges them in the editor.
 *
 * The editor asks WordPress's block renderer for each of them alone, without the block around them that finds what the visitor has.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuotePreview implements ComponentInterface {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestForm $form The form that sends a request, whose fields the sample shows.
	 */
	public function __construct( protected RequestForm $form ) {}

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
		add_filter( 'rest_request_before_callbacks', array( $this, 'start' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'stop' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns a quote that nothing saves, for the previews of the blocks and of the emails.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $status Optional. The quote's status. Default is one that waits for its customer.
	 *
	 * @return  \Tiparna_QRWC_Quote
	 */
	public static function create_sample( string $status = OrderType::STATUS_WAITING ): \Tiparna_QRWC_Quote {
		$quote = new \Tiparna_QRWC_Quote();
		$quote->set_props(
			array(
				'status'        => $status,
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
			add_filter( 'render_block_context', array( $this, 'add_sample' ), 10, 2 );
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
	 * @param   array<string, mixed> $block   The block as WordPress has parsed it.
	 *
	 * @return  array<string, mixed>
	 */
	public function add_sample( array $context, array $block ): array {
		$message = array(
			'comment_content' => __( 'We can deliver in two weeks.', 'quote-requests-for-woocommerce' ),
			'comment_date'    => current_time( 'mysql' ),
		);

		$quote = self::create_sample();

		$context['tiparna-quote-requests/view'] = new QuoteView(
			quote: $quote,
			number: '1234',
			is_customer: true,
			notes: array( new \WP_Comment( (object) $message ) ),
			lookup: array(
				'number' => '',
				'email'  => '',
			)
		);

		$rows = array();
		foreach ( $quote->get_items() as $item ) {
			$amount = $quote->get_formatted_line_subtotal( $item );
			$rows[] = array(
				'key'       => '',
				'class'     => 'cart_item',
				'image'     => wc_placeholder_img(),
				'name'      => esc_html( $item->get_name() ),
				'title'     => $item->get_name(),
				'price'     => $amount,
				'quantity'  => woocommerce_quantity_input( array(), new \WC_Product(), false ),
				'subtotal'  => $amount,
				'has_price' => true,
				'is_part'   => false,
			);
		}

		$total = array(
			'label' => __( 'Total', 'quote-requests-for-woocommerce' ),
			'value' => '<strong>' . $quote->get_formatted_order_total() . '</strong>',
		);

		$has_fields = 'tiparna-quote-requests/request-form' === $block['blockName'];
		if ( $has_fields ) {
			wc_load_cart(); // WooCommerce has none for the editor, and plugins that change the checkout's fields can ask it what is in it.
		}

		$context['tiparna-quote-requests/request'] = new RequestView(
			rows: $rows,
			totals: array( $total ),
			hash: '',
			fields: $has_fields ? $this->form->get_fields() : array()
		);
		return $context;
	}

	// endregion
}
