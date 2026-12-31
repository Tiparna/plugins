<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

trait CreatesQuotesTrait {
	use OrderStorageTrait;

	// An accepted quote names its order, which most rows do not need to exist.
	protected function create_quote( string $status = 'quote-request' ): \Tiparna_QRWC_Quote {
		$quote = new \Tiparna_QRWC_Quote();
		if ( 'quote-accepted' === $status ) {
			$quote->update_meta_data( '_accepted_order_id', '1' );
		}

		'auto-draft' === $status ? $quote->set_props( array( 'status' => $status ) ) : $quote->set_status( $status ); // WordPress makes a draft past the quote's rules.
		$quote->set_billing_email( 'grace@example.com' );
		$this->orders[] = $quote->save();
		self::assertSame( $status, $quote->get_status() );

		$item = new \WC_Order_Item_Fee();
		$item->set_name( 'Repair' );
		$item->set_total( '20' );
		$quote->add_item( $item );
		$quote->calculate_totals();

		return $quote;
	}

	protected function get_error_code( mixed $result ): string|int|null {
		return is_wp_error( $result ) ? $result->get_error_code() : null;
	}
}
