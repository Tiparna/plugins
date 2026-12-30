<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Migrations;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	use RestoresOptionsTrait;

	protected const string REVISION = Plugin::PREFIX . '_revision';

	protected const array OPTIONS = array( 'tiparna_qrwc_greeting_enabled', 'tiparna_qrwc_greeting', 'tiparna_qrwc_greeting_orders', Options::DELETE_DATA );

	#[After]
	protected function restore_the_revision(): void {
		update_option( self::REVISION, \count( Migrations::get_steps() ) );
	}

	// The runner's time budget lasts for its request, and this process's bootstrap spends it when it migrates a new site, so the row runs as a request of its own.
	#[RunInSeparateProcess]
	public function test_the_runner_brings_a_new_site_to_revision_one_with_every_default_autoloaded(): void {
		global $wpdb;
		self::assertEqualsCanonicalizing( \array_keys( Options::get_defaults() ), self::OPTIONS, 'OPTIONS lists every setting in Options::SETTINGS.' );
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		update_option( self::REVISION, 0 );

		tiparna_qrwc_plugin()->migrations?->run();

		self::assertSame( 1, MigrationRunner::get_revision( self::REVISION ) );
		foreach ( Options::get_defaults() as $key => $default ) {
			self::assertSame( $default, get_option( $key ) );
			self::assertSame( 'on', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $key ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored autoload flag.
		}
	}

	public function test_the_first_step_keeps_the_values_a_site_stored(): void {
		update_option( 'tiparna_qrwc_greeting_enabled', 'yes' );
		update_option( 'tiparna_qrwc_greeting_orders', '5' );

		Migrations::get_steps()[0]();

		self::assertSame( 'yes', get_option( 'tiparna_qrwc_greeting_enabled' ) );
		self::assertSame( '5', get_option( 'tiparna_qrwc_greeting_orders' ) );
	}

	public function test_the_first_step_throws_when_a_default_cannot_be_stored(): void {
		global $wpdb;
		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_qrwc_missing" : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option ' . Options::DELETE_DATA . ' could not be stored.' ) );
			Migrations::get_steps()[0]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}
}
