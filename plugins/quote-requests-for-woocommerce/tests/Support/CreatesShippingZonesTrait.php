<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;

trait CreatesShippingZonesTrait {
	protected array $zones = array();

	#[After]
	protected function delete_zones(): void {
		foreach ( $this->zones as $zone ) {
			$zone->delete( true );
		}

		$this->zones = array();
	}

	protected function create_zone(): \WC_Shipping_Zone {
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( 'United States' );
		$zone->add_location( 'US', 'country' );
		$zone->save();
		$this->zones[] = $zone;

		return $zone;
	}
}
