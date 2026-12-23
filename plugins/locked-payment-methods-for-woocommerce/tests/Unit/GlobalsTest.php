<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Unit;

use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Const_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Plugin;

#[CoversNothing]
final class GlobalsTest extends TestCase {
	protected const string ROOT = __DIR__ . '/../..';

	// Any code can call a global, so the plugin declares only its contract there.
	public function test_every_global_is_tagged_api(): void {
		$includes = \glob( self::ROOT . '/includes/*.php' );
		$models   = \glob( self::ROOT . '/models/*.php' );
		self::assertIsArray( $includes );
		self::assertIsArray( $models );

		// The loader skips the includes whose names start with an underscore.
		$loaded = \array_filter( $includes, static fn ( string $file ): bool => ! \str_starts_with( \basename( $file ), '_' ) );

		$untagged = array();
		foreach ( array( self::ROOT . '/' . Plugin::SLUG . '.php', self::ROOT . '/functions.php', ...$loaded, ...$models ) as $file ) {
			$nodes = new ParserFactory()->createForHostVersion()->parse( (string) \file_get_contents( $file ) );
			foreach ( new NodeFinder()->find( $nodes, self::declares_global( ... ) ) as $node ) {
				if ( 1 !== \preg_match( '/^[ \t]*\/?\*+[ \t]*@api\s/m', (string) $node->getDocComment()?->getText() ) ) {
					$untagged[] = \basename( $file ) . ':' . $node->getStartLine();
				}
			}
		}

		self::assertSame( array(), $untagged );
	}

	protected static function declares_global( Node $node ): bool {
		if ( $node instanceof Expression ) {
			$call = $node->expr instanceof BinaryOp ? $node->expr->right : $node->expr; // defined( … ) || define( … ) is one statement.
			return $call instanceof FuncCall && $call->name instanceof Name && 'define' === $call->name->toLowerString();
		}

		return $node instanceof Function_ || $node instanceof Const_ || ( $node instanceof ClassLike && ! \is_null( $node->name ) );
	}
}
