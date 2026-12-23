<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\CompositeComponentInterface;

#[CoversNothing]
final class ComponentTreeTest extends TestCase {
	public function test_no_component_appears_twice_in_the_tree_whatever_its_gates(): void {
		$walked  = array();
		$pending = Plugin::COMPONENTS;
		while ( array() !== $pending ) {
			$class = \array_shift( $pending );
			self::assertNotContains( $class, $walked, "$class appears twice in the component tree." );
			$walked[] = $class;
			if ( \is_a( $class, CompositeComponentInterface::class, true ) ) {
				\array_unshift( $pending, ...$class::get_child_component_classes() );
			}
		}
	}
}
