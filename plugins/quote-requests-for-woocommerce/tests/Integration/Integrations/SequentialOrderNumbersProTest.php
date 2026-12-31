<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Integrations;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Integrations\SequentialOrderNumbersPro;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( SequentialOrderNumbersPro::class )]
final class SequentialOrderNumbersProTest extends TestCase {
	use CreatesOffersTrait;
	use VisitsQuotesTrait;

	public function test_the_integration_loads_only_beside_the_plugin(): void {
		self::assertFalse( SequentialOrderNumbersPro::should_load() );
	}

	// The stand-in defines a global function, which only a separate process can drop.
	#[DataProvider( 'storages' )]
	#[RunInSeparateProcess]
	public function test_a_customer_finds_a_quote_by_the_number_it_shows( bool $hpos, bool $sync ): void {
		require_once \dirname( __DIR__, 2 ) . '/Fixtures/sequential-order-numbers-pro.php';
		self::assertTrue( SequentialOrderNumbersPro::should_load() );
		new SequentialOrderNumbersPro()->register_hooks();
		$this->use_storage( $hpos, $sync );
		$order = $this->create_order();
		$order->set_billing_email( 'grace@example.com' );
		$order->update_meta_data( '_order_number_formatted', 'RE-0815' );
		$order->save();
		$quote = $this->create_offer();
		$quote->update_meta_data( '_order_number_formatted', 'RE-0815' );
		$quote->save();
		$plain = $this->create_offer();

		self::assertStringContainsString( 'Engine', self::text( $this->look_up( ' #RE-0815 ', 'grace@example.com' )->body ) );
		self::assertStringContainsString( 'Engine', self::text( $this->look_up( (string) $plain->get_id(), 'grace@example.com' )->body ) );
		self::assertStringNotContainsString( 'Engine', self::text( $this->look_up( 'RE-0816', 'grace@example.com' )->body ) );
		self::assertStringNotContainsString( 'Engine', self::text( $this->look_up( 'RE-0815', 'mallory@example.com' )->body ) );
	}

	// The plugin numbers the new order itself once it is stored, unless it has a number.
	public function test_the_order_does_not_take_the_quotes_number(): void {
		$quote = $this->create_offer();
		foreach ( array( '_order_number', '_order_number_formatted', '_order_number_free' ) as $key ) {
			$quote->update_meta_data( $key, '815' );
		}
		$quote->save();

		$order = tiparna_qrwc_accept_quote( $quote->get_id() );

		self::assertInstanceOf( \WC_Order::class, $order );
		foreach ( array( '_order_number', '_order_number_formatted', '_order_number_free' ) as $key ) {
			self::assertFalse( $order->meta_exists( $key ) );
		}
	}
}
