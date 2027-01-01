<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

trait CreatesOffersTrait {
	use CreatesQuotesTrait;

	protected array $products = array();

	// The quote each order named when WooCommerce announced it, right after its first write.
	protected array $origins = array();

	// Neither the shop's price, tax rates and currency nor the sum of its own lines leads to the offer's amounts, so whatever shows them took them over.
	protected function create_offer( int $customer_id = 0, string $status = 'quote-waiting' ): \Tiparna_QRWC_Quote {
		$quote = $this->create_quote( $status );
		$quote->set_props(
			array(
				'customer_id'        => $customer_id,
				'customer_note'      => 'Please call first.',
				'created_via'        => 'admin',
				'currency'           => 'JPY',
				'prices_include_tax' => true,
			)
		);
		$quote->set_address(
			array(
				'first_name' => 'Grace',
				'last_name'  => 'Hopper',
				'company'    => 'Navy Yard',
				'address_1'  => '1 Main Street',
				'city'       => 'Arlington',
				'state'      => 'VA',
				'postcode'   => '22201',
				'country'    => 'US',
				'phone'      => '555-0100',
			),
			'billing'
		);
		$quote->set_address(
			array(
				'first_name' => 'Howard',
				'last_name'  => 'Aiken',
				'address_1'  => '2 Side Street',
				'city'       => 'Philadelphia',
				'state'      => 'PA',
				'postcode'   => '19103',
				'country'    => 'US',
			),
			'shipping'
		);
		$quote->set_conditions( "Half in advance.\nThe rest on delivery." );
		$quote->update_meta_data( 'is_vat_exempt', 'yes' );
		$quote->update_meta_data( '_wc_other/acme/reference', 'PO-77' );

		$line = new \WC_Order_Item_Product();
		$line->set_props(
			array(
				'name'         => 'Engine',
				'product_id'   => $this->create_product( 5 )->get_id(),
				'quantity'     => 3,
				'subtotal'     => '301.5',
				'subtotal_tax' => '57.29',
				'total'        => '250.25',
				'total_tax'    => '47.55',
				'taxes'        => array(
					'subtotal' => array( 7 => '57.29' ),
					'total'    => array( 7 => '47.55' ),
				),
			)
		);
		$line->add_meta_data( 'Colour', 'Blue' );
		$line->add_meta_data( 'Colour', 'Grey' );
		$line->add_meta_data( '_acme_parts', array( 'bolt' => 4 ) );
		$quote->add_item( $line );

		$shipping = new \WC_Order_Item_Shipping();
		$shipping->set_props(
			array(
				'method_title' => 'Courier',
				'method_id'    => 'flat_rate',
				'total'        => '9.99',
				'taxes'        => array( 'total' => array( 7 => '1.9' ) ),
			)
		);
		$quote->add_item( $shipping );

		$tax = new \WC_Order_Item_Tax();
		$tax->set_props(
			array(
				'name'               => 'VAT-7',
				'rate_id'            => 7,
				'label'              => 'VAT',
				'rate_percent'       => 19,
				'tax_total'          => '47.55',
				'shipping_tax_total' => '1.9',
			)
		);
		$quote->add_item( $tax );

		$coupon = new \WC_Order_Item_Coupon();
		$coupon->set_props(
			array(
				'code'         => 'spring',
				'discount'     => '51.25',
				'discount_tax' => '9.74',
			)
		);
		$quote->add_item( $coupon );

		$quote->set_props(
			array(
				'discount_total' => '51.25',
				'discount_tax'   => '9.74',
				'shipping_total' => '9.99',
				'shipping_tax'   => '1.9',
				'cart_tax'       => '47.55',
				'total'          => '333.33',
			)
		);
		$quote->save();

		return tiparna_qrwc_get_quote( $quote->get_id() ) ?? $quote;
	}

	protected function create_product( int $stock ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Machine' );
		$product->set_regular_price( '999' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock );
		$this->products[] = $product->save();

		return $product;
	}

	// A variation for each size, or with an empty one for any.
	protected function create_variable_product( array $sizes = array( 'S', 'L' ) ): \WC_Product_Variable {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'L' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$product = new \WC_Product_Variable();
		$product->set_name( 'Shirt' );
		$product->set_attributes( array( $attribute ) );
		$this->products[] = $product->save();
		foreach ( $sizes as $size ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( '20' );
			$this->products[] = $variation->save();
		}

		\WC_Product_Variable::sync( $product->get_id() );
		$product = wc_get_product( $product->get_id() );
		self::assertInstanceOf( \WC_Product_Variable::class, $product );
		return $product;
	}

	// Every amount, name and note of an order's items, without the ids that differ from one order to the next.
	protected static function get_amounts( \WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items( array( 'line_item', 'fee', 'shipping', 'tax', 'coupon' ) ) as $item ) {
			$data              = \array_diff_key( $item->get_data(), \array_flip( array( 'id', 'order_id', 'meta_data' ) ) );
			$data['meta_data'] = \array_map( static fn ( \WC_Meta_Data $meta ): array => array( $meta->key, $meta->value ), \array_values( $item->get_meta_data() ) );
			$items[]           = array( $item->get_type(), $data );
		}

		return array( $order->get_currency(), $order->get_prices_include_tax(), $order->get_discount_total(), $order->get_discount_tax(), $order->get_shipping_total(), $order->get_shipping_tax(), $order->get_cart_tax(), $order->get_total_tax(), $order->get_total(), $items );
	}

	protected static function get_orders_from( \Tiparna_QRWC_Quote $quote ): array {
		$orders = wc_get_orders(
			array(
				'type'  => 'shop_order',
				'limit' => -1,
			)
		);

		return \array_values( \array_filter( $orders, static fn ( \WC_Order $order ): bool => (string) $quote->get_id() === (string) $order->get_meta( '_origin_quote_id' ) ) );
	}

	#[Before]
	protected function start_recording_orders(): void {
		add_action( 'woocommerce_new_order', array( $this, 'record_order' ), 10, 2 );
	}

	#[After]
	protected function stop_recording_orders(): void {
		remove_action( 'woocommerce_new_order', array( $this, 'record_order' ) );
	}

	// The orders made from a row's offers go with them, whatever became of the call that made them.
	public function record_order( int $id, \WC_Order $order ): void {
		$this->orders[]       = $id;
		$this->origins[ $id ] = (string) $order->get_meta( '_origin_quote_id' );
	}

	#[After]
	protected function delete_products(): void {
		foreach ( $this->products as $id ) {
			$product = wc_get_product( $id ); // A product takes its variations with it, and a row can delete its own.
			false !== $product && $product->delete( true );
		}

		$this->products = array();
	}
}
