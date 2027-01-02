<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;

// Forgets who sent or asked for something just before, which WooCommerce stores beside the orders.
trait ClearsRateLimitsTrait {
	#[After]
	protected function clear_rate_limits(): void {
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}wc_rate_limits WHERE rate_limit_key LIKE 'tiparna\\_qrwc\\_%'" );
		wp_cache_flush();
	}
}
