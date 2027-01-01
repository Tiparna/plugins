<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;

trait CreatesTaxRatesTrait {
	protected array $tax_rates = array();

	protected function create_tax_rate( string $percent, string $country = '' ): void {
		$this->tax_rates[] = \WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => $country,
				'tax_rate'          => $percent,
				'tax_rate_name'     => 'VAT',
				'tax_rate_shipping' => 1,
			)
		);
	}

	#[After]
	protected function delete_tax_rates(): void {
		\array_map( \WC_Tax::_delete_tax_rate( ... ), $this->tax_rates );
		$this->tax_rates = array();
	}
}
