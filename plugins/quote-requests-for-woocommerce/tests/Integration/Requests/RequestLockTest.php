<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Requests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Requests\RequestLock;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\Lock;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\LockClaim;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( RequestLock::class )]
final class RequestLockTest extends TestCase {
	use CreatesUsersTrait;
	use VisitsQuotesTrait;

	protected PluginIdentity $identity;

	protected array $locks = array();

	#[Before]
	protected function identify_plugin(): void {
		$this->identity = new PluginIdentity( TIPARNA_QRWC_FILE, Plugin::SLUG, Plugin::PREFIX );
	}

	#[After]
	protected function forget_request(): void {
		foreach ( $this->locks as $lock ) {
			$lock->release();
		}

		$this->locks = array();
		$_POST       = array();
		wp_set_current_user( 0 );
	}

	protected function start_request( array $fields, int $user_id ): RequestLock {
		wp_set_current_user( $user_id );
		$_POST = $fields;
		$lock  = new RequestLock( $this->identity );
		$lock->acquire();
		$this->locks[] = $lock;

		return $lock;
	}

	// What another request of the customer meets in the meantime.
	protected function claim( int|string $customer_id ): LockClaim {
		$lock  = new Lock( $this->identity, 'request_lock_' . \md5( (string) $customer_id ), 30 );
		$claim = $lock->acquire( 'another' );
		LockClaim::Busy === $claim || $lock->release( 'another' );

		return $claim;
	}

	public static function buttons(): array {
		return array(
			'product' => array( 'tiparna_qrwc_request_product' ),
			'page'    => array( 'tiparna_qrwc_request' ),
		);
	}

	#[DataProvider( 'buttons' )]
	public function test_a_customers_requests_take_turns_and_other_customers_do_not_wait( string $button ): void {
		$grace = $this->create_user( 'grace', 'customer' );
		$ada   = $this->create_user( 'ada', 'customer' );

		$lock = $this->start_request( array( $button => '1' ), $grace );

		self::assertSame( array( LockClaim::Busy, LockClaim::Acquired ), array( $this->claim( $grace ), $this->claim( $ada ) ) );
		$lock->release();
		self::assertSame( LockClaim::Acquired, $this->claim( $grace ) );
	}

	// WooCommerce knows a guest by the cookie of their session.
	public function test_a_guests_requests_take_turns_by_the_registered_lock(): void {
		$keep = static function ( bool $enabled, string $name, string $value ): bool {
			$_COOKIE[ $name ] = $value;
			return false;
		};
		add_filter( 'woocommerce_set_cookie_enabled', $keep, 10, 3 );
		( clone WC()->session )->set_customer_session_cookie( true ); // The session itself remembers its cookie.
		remove_filter( 'woocommerce_set_cookie_enabled', $keep );
		$guest = WC()->session->get_customer_id();
		$_POST = array( 'tiparna_qrwc_request_product' => '1' );

		try {
			$this->run_hooked( 'init', RequestLock::class );
			self::assertSame( array( LockClaim::Busy, LockClaim::Acquired ), array( $this->claim( $guest ), $this->claim( 't_another' ) ) );
			$this->run_hooked( 'shutdown', RequestLock::class );
			self::assertSame( LockClaim::Acquired, $this->claim( $guest ) );
		} finally {
			$_COOKIE = \array_filter( $_COOKIE, static fn ( string $name ): bool => ! \str_starts_with( $name, 'wp_woocommerce_session_' ), \ARRAY_FILTER_USE_KEY );
		}
	}

	public function test_other_posts_and_visitors_without_a_session_take_no_lock(): void {
		$grace = $this->create_user( 'grace', 'customer' );

		$this->start_request( array( 'add-to-cart' => '1' ), $grace );
		self::assertSame( LockClaim::Acquired, $this->claim( $grace ) );
		$this->start_request( array( 'tiparna_qrwc_request' => 'send' ), 0 );
		self::assertSame( LockClaim::Acquired, $this->claim( 0 ) );
	}

	// A request that crashed gives no lock back.
	public function test_a_request_waits_until_the_one_before_it_is_over(): void {
		$grace = $this->create_user( 'grace', 'customer' );
		new Lock( $this->identity, 'request_lock_' . \md5( (string) $grace ), 1 )->acquire( 'another' );

		$lock = $this->start_request( array( 'tiparna_qrwc_request' => 'send' ), $grace );

		self::assertSame( LockClaim::Busy, $this->claim( $grace ) );
		$lock->release();
		self::assertSame( LockClaim::Acquired, $this->claim( $grace ) );
	}

	// WooCommerce reads the session at priority 0 of the one and stores it at 20 of the other.
	public function test_the_lock_spans_the_session(): void {
		$hooked = array();
		foreach ( array( 'init', 'shutdown' ) as $hook ) {
			foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks as $priority => $callbacks ) {
				$locks  = \array_filter( \array_column( $callbacks, 'function' ), static fn ( mixed $callback ): bool => \is_array( $callback ) && $callback[0] instanceof RequestLock );
				$hooked = array( ...$hooked, ...\array_fill( 0, \count( $locks ), "$hook $priority" ) );
			}
		}

		self::assertSame( array( 'init -1', 'shutdown 21' ), $hooked );
		self::assertSame( 20, has_action( 'shutdown', array( WC()->session, 'save_data' ) ) );
	}
}
