<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;

trait CreatesTaxRatesTrait {
	protected array $tax_rates = array();

	protected function create_tax_rate( string $percent, string $country = '', string $postcode = '', string $state = '', string $city = '' ): void {
		$rate = \WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => $country,
				'tax_rate_state'    => $state,
				'tax_rate'          => $percent,
				'tax_rate_name'     => 'VAT',
				'tax_rate_shipping' => 1,
			)
		);
		'' === $postcode || \WC_Tax::_update_tax_rate_postcodes( $rate, $postcode );
		'' === $city || \WC_Tax::_update_tax_rate_cities( $rate, $city );
		$this->tax_rates[] = $rate;
	}

	#[After]
	protected function delete_tax_rates(): void {
		\array_map( \WC_Tax::_delete_tax_rate( ... ), $this->tax_rates );
		$this->tax_rates = array();
	}
}
