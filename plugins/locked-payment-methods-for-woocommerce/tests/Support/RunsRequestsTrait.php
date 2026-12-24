<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Support;

trait RunsRequestsTrait {
	protected static function request( string $php, string ...$flags ): array {
		\exec( self::command( $php, ...$flags ) . ' 2>&1', $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Each row needs a fresh request that loads the plugin.
		$output = \array_values( \array_filter( $output, static fn ( string $line ): bool => '' !== \trim( $line ) ) );

		self::assertSame( array(), \array_slice( $output, 0, \max( 0, \count( $output ) - 1 ) ), \implode( "\n", $output ) );
		return array(
			'status' => $status,
			'output' => \implode( "\n", $output ),
			'last'   => (string) \end( $output ),
		);
	}

	protected static function command( string $php, string ...$flags ): string {
		$arguments = \implode( '', \array_map( static fn ( string $flag ): string => ' ' . \escapeshellarg( $flag ), $flags ) );
		return 'wp --path=' . \escapeshellarg( ABSPATH ) . "$arguments eval " . \escapeshellarg( $php );
	}
}
