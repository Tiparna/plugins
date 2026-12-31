<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

trait RestoresOptionsTrait {
	protected array $stored_options = array();

	#[Before]
	protected function store_options(): void {
		wp_cache_flush(); // An uninstall runs in a child process, so this process can still cache the rows it deleted, and WordPress would update a row that is gone.
		foreach ( self::OPTIONS as $key ) {
			$this->stored_options[ $key ] = get_option( $key );
		}
	}

	#[After]
	protected function restore_options(): void {
		foreach ( $this->stored_options as $key => $value ) {
			false === $value ? delete_option( $key ) : update_option( $key, $value );
		}
	}
}
