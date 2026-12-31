<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

trait InterruptsHooksTrait {
	// The exception leaves WordPress marking the hook as running, so the hook and the current-filter stack are put back.
	protected static function interrupt( string $name, \Closure $fail, \Closure $run ): mixed {
		$current = $GLOBALS['wp_current_filter'];
		$hook    = isset( $GLOBALS['wp_filter'][ $name ] ) ? clone $GLOBALS['wp_filter'][ $name ] : new \WP_Hook();
		add_filter( $name, $fail );

		try {
			return $run();
		} finally {
			$GLOBALS['wp_current_filter']  = $current;
			$GLOBALS['wp_filter'][ $name ] = $hook;
		}
	}
}
