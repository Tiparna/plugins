<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Admin\EditScreen;
use Tiparna\QuoteRequests\Tests\Support\CreatesQuotesTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;

#[CoversClass( EditScreen::class )]
final class EditScreenTest extends TestCase {
	use CreatesQuotesTrait;
	use OpensScreensTrait;

	protected const array OFFERED = array(
		'auto-draft'      => array( 'wc-quote-request', 'wc-quote-waiting' ),
		'quote-request'   => array( 'wc-quote-request', 'wc-quote-waiting', 'wc-quote-cancelled' ),
		'quote-waiting'   => array( 'wc-quote-request', 'wc-quote-waiting', 'wc-quote-expired', 'wc-quote-rejected', 'wc-quote-cancelled' ),
		'quote-expired'   => array( 'wc-quote-request', 'wc-quote-waiting', 'wc-quote-expired', 'wc-quote-cancelled' ),
		'quote-rejected'  => array( 'wc-quote-request', 'wc-quote-waiting', 'wc-quote-rejected', 'wc-quote-cancelled' ),
		'quote-accepted'  => array( 'wc-quote-accepted' ),
		'quote-cancelled' => array( 'wc-quote-request', 'wc-quote-waiting', 'wc-quote-cancelled' ),
		'pending'         => array( 'wc-pending', 'wc-quote-request', 'wc-quote-waiting' ),
	);

	protected const array ACTIONS = array(
		'send_order_details'              => 'Send order details to customer',
		'send_order_details_admin'        => 'Resend new order notification',
		'regenerate_download_permissions' => 'Regenerate download permissions',
	);

	#[DataProvider( 'storages' )]
	public function test_the_boxes_that_cannot_apply_to_a_quote_are_gone( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$for_orders = array( 'woocommerce-order-downloads', 'woocommerce-order-source-data' );

		$quote = $this->get_boxes( $this->create_quote() );
		$order = $this->get_boxes( $this->create_order() );

		self::assertSame( array(), \array_intersect( $for_orders, \array_keys( $quote ) ) );
		self::assertSame( array(), \array_diff( array( 'woocommerce-order-data', 'woocommerce-order-items', 'woocommerce-order-notes', 'woocommerce-order-actions' ), \array_keys( $quote ) ) );
		self::assertSame( 'Quote data', $quote['woocommerce-order-data']['title'] );
		self::assertContains( 'woocommerce-order-downloads', \array_keys( $order ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_has_no_refund_button_and_none_of_woocommerces_order_actions( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$acme  = static fn ( array $actions ): array => $actions + array( 'acme' => 'Acme' );
		$items = array( \WC_Meta_Box_Order_Items::class, 'output' );
		$quote = $this->create_quote( 'quote-waiting' );
		$order = $this->create_order( array( 'status' => 'completed' ) );
		$order->set_total( '20' );
		$order->save();
		$this->open_editor( $quote );
		add_filter( 'woocommerce_order_actions', $acme );

		$options = $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $quote )->querySelectorAll( 'select[name="wc_order_action"] option' );

		self::assertSame( array( '', 'acme' ), \array_map( static fn ( \Dom\Element $option ): ?string => $option->getAttribute( 'value' ), \iterator_to_array( $options ) ) );
		self::assertNull( $this->render_box( $items, $quote )->querySelector( '.refund-items' ) );
		self::assertNotNull( $this->render_box( $items, $order )->querySelector( '.refund-items' ) );
		self::assertSame( self::ACTIONS, \array_intersect_key( apply_filters( 'woocommerce_order_actions', self::ACTIONS, $order ), self::ACTIONS ) );
	}

	// A shop can do without order notes at its checkout, but a request still asks for a message.
	public function test_staff_read_the_customers_message_where_the_checkout_has_no_field_for_one(): void {
		foreach ( array( array( $this->create_order(), false ), array( $this->create_quote(), true ) ) as list( $order, $is_shown ) ) {
			$order->set_customer_note( 'Please deliver to the workshop.' );
			$order->save();
			$this->open_editor( $order );
			add_filter( 'woocommerce_enable_order_notes_field', '__return_false', 99 );

			self::assertSame( $is_shown, \str_contains( (string) $this->render_box( array( \WC_Meta_Box_Order_Data::class, 'output' ), $order )->querySelector( '.order_note' )?->textContent, 'Please deliver to the workshop.' ) );
		}
	}

	// Accepting a quote makes its order, so no status field offers it.
	#[DataProvider( 'storages' )]
	public function test_the_status_field_offers_the_statuses_the_quote_can_take_now( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		foreach ( self::OFFERED as $status => $expected ) {
			$quote = $this->create_quote();
			if ( 'quote-request' !== $status ) {
				$quote->set_props( array( 'status' => $status ) );
				$quote->save();
			}

			$options = $this->render_statuses( $quote );

			self::assertSame( $expected, \array_keys( $options ), $status );
			self::assertSame( 'auto-draft' === $status ? array() : array( "wc-$status" ), \array_keys( $options, true, true ) );
		}
	}

	public function test_the_status_field_offers_another_plugins_status(): void {
		$add = static fn ( array $statuses ): array => array(
			'wc-quote-workshop' => 'In the workshop',
			'wc-quote-waiting'  => 'Sent',
		) + $statuses;
		add_filter( 'quote_requests_for_woocommerce/quote/statuses', $add );

		try {
			self::assertContains( 'wc-quote-workshop', \array_keys( $this->render_statuses( $this->create_quote() ) ) );

			$options = $this->render_statuses( $this->create_quote( 'auto-draft' ) );
			self::assertContains( 'wc-quote-workshop', \array_keys( $options ) );
			self::assertSame( 'wc-quote-request', \array_key_first( $options ) ); // A browser selects the first where a new quote's status is none of them.
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote/statuses', $add );
		}
	}

	// Other plugins' boxes read or change orders while the page prints.
	#[DataProvider( 'storages' )]
	public function test_an_order_handled_on_the_quotes_screen_keeps_its_own_statuses( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order();
		$seen  = array();
		$read  = static function ( mixed $filtered = null ) use ( $order, &$seen ): mixed {
			$order->set_status( 'on-hold' );
			$seen[] = array( $order->get_status(), wc_get_order_status_name( 'processing' ) );
			$order->set_status( 'pending' );

			return $filtered;
		};
		$quote = $this->create_quote();
		$quote->set_customer_id( 1 );
		$quote->save();
		$this->open_editor( $quote );
		add_action( 'woocommerce_admin_order_data_after_order_details', $read, 99 );
		add_action( 'woocommerce_admin_order_data_header_right', $read );
		add_filter( 'woocommerce_json_search_found_customers', $read );

		$this->render_box( array( \WC_Meta_Box_Order_Data::class, 'output' ), $quote );

		self::assertSame( \array_fill( 0, 3, array( 'on-hold', 'Processing' ) ), $seen );
	}

	#[DataProvider( 'storages' )]
	public function test_the_form_saves_a_new_quote_and_sends_it( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_quote( 'auto-draft' );

		$this->submit(
			$quote,
			array(
				'order_status'        => 'wc-quote-waiting',
				'_billing_first_name' => 'Ada',
				'customer_note'       => 'Please call first.',
			)
		);

		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		self::assertSame( array( 'quote-waiting', 'Ada', 'Please call first.' ), array( $quote?->get_status(), $quote?->get_billing_first_name(), $quote?->get_customer_note() ) );
		self::assertFalse( $quote->is_editable() );
	}

	// WooCommerce deletes drafts, and its editor confirms the save whatever became of the status.
	#[DataProvider( 'storages' )]
	public function test_a_new_quote_whose_status_is_refused_is_kept_as_a_request( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_quote( 'auto-draft' );
		add_filter( 'quote_requests_for_woocommerce/quote/can_change_status', '__return_false' );

		try {
			self::assertSame( array( 'wc-quote-request' ), \array_keys( $this->render_statuses( $quote ) ) );
			$this->submit( $quote, array( 'order_status' => 'wc-quote-waiting' ) );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote/can_change_status', '__return_false' );
		}

		self::assertSame( 'quote-request', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}

	// A request can name a status the field does not offer.
	#[DataProvider( 'storages' )]
	public function test_the_form_neither_accepts_a_quote_nor_changes_an_accepted_one( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$waiting  = $this->create_quote( 'quote-waiting' );
		$accepted = $this->create_quote( 'quote-accepted' );

		$this->submit( $waiting, array( 'order_status' => 'wc-quote-accepted' ) );
		$this->submit( $accepted, array( 'order_status' => 'wc-quote-cancelled' ) );

		$waiting = tiparna_qrwc_get_quote( $waiting->get_id() );
		self::assertSame( array( 'quote-waiting', '' ), array( $waiting?->get_status(), $waiting?->get_meta( '_accepted_order_id' ) ) );
		self::assertSame( 'quote-accepted', tiparna_qrwc_get_quote( $accepted->get_id() )?->get_status() );
	}

	protected function render_statuses( \Tiparna_QRWC_Quote $quote ): array {
		$this->open_editor( $quote );
		$box     = $this->render_box( array( \WC_Meta_Box_Order_Data::class, 'output' ), $quote );
		$options = array();
		foreach ( $box->querySelectorAll( 'select[name="order_status"] option' ) as $option ) {
			$options[ (string) $option->getAttribute( 'value' ) ] = $option->hasAttribute( 'selected' );
		}

		return $options;
	}
}
