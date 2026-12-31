<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\QuoteAcceptance;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\InterruptsHooksTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;

#[CoversClass( QuoteAcceptance::class )]
final class QuoteAcceptanceTest extends TestCase {
	use CreatesOffersTrait;
	use InterruptsHooksTrait;
	use OpensScreensTrait;
	use RecordsMessagesTrait;

	protected const string ACTION = 'tiparna_qrwc_accept_quote';

	// WooCommerce runs an order action once per request.
	#[After]
	protected function end_request(): void {
		unset( $GLOBALS['wp_actions'][ 'woocommerce_order_action_' . self::ACTION ] );
	}

	#[DataProvider( 'storages' )]
	public function test_the_button_is_part_of_the_actions_of_a_quote_that_can_be_accepted( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$button = function ( \WC_Order $order ): ?\Dom\Element {
			$this->open_editor( $order );
			return $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $order )->querySelector( 'button[value="' . self::ACTION . '"]' );
		};
		$ended  = $this->create_offer();
		$ended->set_date_expiring( new \DateTimeImmutable( '-1 second' ) );
		$ended->save();

		$shown = $button( $this->create_offer() );
		self::assertSame( 'Accept for the customer', self::text( $shown ) );
		self::assertSame( array( 'submit', 'wc_order_action' ), array( $shown?->getAttribute( 'type' ), $shown?->getAttribute( 'name' ) ) );
		foreach ( array( $ended, $this->create_offer( 0, 'quote-request' ), $this->create_offer( 0, 'quote-accepted' ), $this->create_order() ) as $order ) {
			self::assertNull( $button( $order ) );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_staff_accept_a_quote_for_the_customer_and_see_its_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer( 1 );

		$this->submit( $quote, array( 'wc_order_action' => self::ACTION ) );
		$location = $hpos ? apply_filters( 'woocommerce_redirect_order_location', 'quote', $quote->get_id(), $quote ) : apply_filters( 'redirect_post_location', 'quote', $quote->get_id() );

		$order = tiparna_qrwc_get_quote( $quote->get_id() )?->get_accepted_order();
		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( $order->get_edit_order_url(), $location );
		self::assertSame( 'quote-accepted', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( array( array(), array() ), array( $this->get_messages(), $this->logged ) );
	}

	public function test_who_may_not_edit_the_quote_or_create_orders_accepts_nothing(): void {
		$quote  = $this->create_offer();
		$button = fn (): ?\Dom\Element => $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $quote )->querySelector( 'button[value="' . self::ACTION . '"]' );
		$deny   = static fn ( array $capabilities ): array => array(
			'publish_shop_orders' => false,
			'manage_woocommerce'  => false,
		) + $capabilities;
		$this->open_editor( $quote );
		self::assertNotNull( $button() );
		add_filter( 'user_has_cap', $deny );

		try {
			$hidden = $button();
			$this->submit( $quote, array( 'wc_order_action' => self::ACTION ) );
		} finally {
			remove_filter( 'user_has_cap', $deny );
		}

		self::assertNull( $hidden );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( array(), self::get_orders_from( $quote ) );
	}

	#[DataProvider( 'storages' )]
	public function test_a_quote_that_could_not_be_accepted_stays_open_with_the_reason( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$fail  = static fn ( \WC_Data $data ) => $data instanceof \Tiparna_QRWC_Quote ? null : throw new \RuntimeException( 'The disk is full.' );

		self::interrupt( 'woocommerce_before_order_object_save', $fail, fn () => $this->submit( $quote, array( 'wc_order_action' => self::ACTION ) ) );

		self::assertSame( 'quote', $hpos ? apply_filters( 'woocommerce_redirect_order_location', 'quote', $quote->get_id(), $quote ) : apply_filters( 'redirect_post_location', 'quote', $quote->get_id() ) );
		self::assertCount( 1, $this->get_messages() );
		self::assertStringStartsWith( 'The quote was not accepted: ', $this->get_messages()[0] );
		self::assertNotSame( array(), $this->logged );
		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
	}
}
