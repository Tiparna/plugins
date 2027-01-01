<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use Infection\StreamWrapper\IncludeInterceptor;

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
		// Infection swaps a source file in the test's process alone, so without this a request would run the file as it is.
		if ( \class_exists( IncludeInterceptor::class, false ) ) {
			$mutant  = new \ReflectionClass( IncludeInterceptor::class );
			$flags[] = \sprintf( "--exec=require '%s'; %s::intercept( '%s', '%s' ); %2\$s::enable();", IncludeInterceptor::LOCATION, IncludeInterceptor::class, $mutant->getStaticPropertyValue( 'intercept' ), $mutant->getStaticPropertyValue( 'replacement' ) );
		}

		$arguments = \implode( '', \array_map( static fn ( string $flag ): string => ' ' . \escapeshellarg( $flag ), $flags ) );
		return 'wp --path=' . \escapeshellarg( ABSPATH ) . "$arguments eval " . \escapeshellarg( "add_filter( 'pre_wp_mail', '__return_true' ); $php" ); // The container has no mail server.
	}
}
