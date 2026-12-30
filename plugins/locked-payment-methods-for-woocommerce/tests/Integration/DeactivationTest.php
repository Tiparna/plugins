<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Infrastructure\Scheduling\ScheduledHook;

#[CoversNothing]
final class DeactivationTest extends TestCase {
	// The migration runner's hook, which the framework adds to every footprint, and the plugin's own.
	protected const array HOOKS = array( 'locked_payment_methods_for_woocommerce/migration/run', ...( Plugin::FOOTPRINT['scheduled_hooks'] ?? array() ) );

	#[After]
	protected function unschedule_hooks(): void {
		foreach ( self::HOOKS as $hook ) {
			tiparna_lpmwc_plugin()->scheduler->unschedule_hook( $hook );
		}
	}

	public function test_deactivation_unschedules_the_frameworks_hook_and_every_hook_of_the_footprint(): void {
		wp_cache_flush(); // A test that uninstalls in a process of its own can have deleted a job that this process's cache still lists.

		$scheduler = tiparna_lpmwc_plugin()->scheduler;
		$hooks     = \array_map( static fn ( string $hook ): ScheduledHook => new ScheduledHook( $hook ), self::HOOKS );
		foreach ( $hooks as $hook ) {
			self::assertTrue( $scheduler->schedule_single( $hook, \time() + \HOUR_IN_SECONDS ) );
		}

		do_action( 'deactivate_' . plugin_basename( TIPARNA_LPMWC_FILE ), false );

		foreach ( $hooks as $hook ) {
			self::assertFalse( $scheduler->is_scheduled( $hook ), "The hook $hook->hook is still scheduled." );
		}
	}
}
