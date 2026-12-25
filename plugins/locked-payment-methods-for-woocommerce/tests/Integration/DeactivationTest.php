<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\ScheduledHook;

#[CoversNothing]
final class DeactivationTest extends TestCase {
	#[After]
	protected function unschedule_hooks(): void {
		foreach ( Plugin::FOOTPRINT['scheduled_hooks'] as $hook ) {
			tiparna_lpmwc_plugin()->scheduler->unschedule_hook( $hook );
		}
	}

	public function test_deactivation_unschedules_every_hook_of_the_footprint(): void {
		$scheduler = tiparna_lpmwc_plugin()->scheduler;
		$hooks     = \array_map( static fn ( string $hook ): ScheduledHook => new ScheduledHook( $hook ), Plugin::FOOTPRINT['scheduled_hooks'] );
		foreach ( $hooks as $hook ) {
			self::assertTrue( $scheduler->enqueue( $hook ) );
		}

		do_action( 'deactivate_' . plugin_basename( TIPARNA_LPMWC_FILE ), false );

		foreach ( $hooks as $hook ) {
			self::assertFalse( $scheduler->is_scheduled( $hook ), "The hook $hook->hook is still scheduled." );
		}
	}
}
