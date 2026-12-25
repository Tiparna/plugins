<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Migrations;
use Tiparna\InternalComments\Options;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	// The settings each seeding step adds, in the order Migrations::get_steps() lists the steps, to which a release that adds settings appends its own list.
	protected const array SEEDED_SETTINGS = array(
		array( 'tiparna_ic_delete_data', 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled' ),
	);

	public function test_every_setting_belongs_to_a_seeding_step(): void {
		$seeding = \array_filter( Migrations::get_steps(), static fn ( mixed $step ): bool => $step instanceof \Closure && 'add_settings' === new \ReflectionFunction( $step )->getName() );

		self::assertCount( \count( self::SEEDED_SETTINGS ), $seeding, 'Each seeding step needs its list in SEEDED_SETTINGS.' );
		self::assertEqualsCanonicalizing( \array_keys( Options::get_defaults() ), \array_merge( ...self::SEEDED_SETTINGS ), 'The settings in Options::SETTINGS changed: append self::add_settings( ... ) to Migrations::get_steps() and the new names to SEEDED_SETTINGS.' );
	}
}
