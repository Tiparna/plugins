<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Admin;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Admin\QuoteAcceptance;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;

#[CoversClass( QuoteAcceptance::class )]
final class QuoteAcceptanceTest extends TestCase {
	use CreatesOffersTrait;
	use OpensScreensTrait;
	use RecordsMessagesTrait;

	#[After]
	protected function end_request(): void {
		$_GET     = array();
		$_REQUEST = array();
	}

	#[DataProvider( 'storages' )]
	public function test_the_button_is_part_of_the_actions_of_a_quote_that_can_be_accepted( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$ended = $this->create_offer();
		$ended->set_date_expiring( new \DateTimeImmutable( '-1 second' ) );
		$ended->save();

		self::assertSame( 'Accept for the customer', self::text( $this->get_button( $this->create_offer() ) ) );
		foreach ( array( $ended, $this->create_offer( 0, 'quote-request' ), $this->create_offer( 0, 'quote-accepted' ), $this->create_order() ) as $order ) {
			self::assertNull( $this->get_button( $order ) );
		}
	}

	#[DataProvider( 'storages' )]
	public function test_staff_accept_a_quote_as_it_stands_and_see_its_order( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote   = $this->create_offer( 1 );
		$amounts = self::get_amounts( $quote );

		$location = $this->follow( $this->get_button( $quote ) );

		$quote = tiparna_qrwc_get_quote( $quote->get_id() );
		$order = $quote?->get_accepted_order();
		self::assertInstanceOf( \WC_Order::class, $order );
		self::assertSame( $order->get_edit_order_url(), $location );
		self::assertSame( array( $amounts, $amounts ), array( self::get_amounts( $quote ), self::get_amounts( $order ) ) );
		self::assertSame( array( array(), array() ), array( $this->get_messages(), $this->logged ) );
	}

	public static function changes(): array {
		return array(
			'declined'       => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->update_status( 'quote-rejected' ), 'quote-rejected', 'The quote was not accepted: This quote cannot be accepted.' ),
			'other-contents' => array( static fn ( \Tiparna_QRWC_Quote $quote ) => $quote->set_conditions( '' ), 'quote-waiting', 'The quote was not accepted: This quote has changed since you opened it. Please check it again.' ),
		);
	}

	#[DataProvider( 'changes' )]
	public function test_a_quote_that_changed_since_the_editor_was_opened_is_not_accepted( \Closure $change, string $status, string $message ): void {
		$quote  = $this->create_offer();
		$button = $this->get_button( $quote );
		$change( $quote );
		$quote->save();

		self::assertSame( $quote->get_edit_order_url(), $this->follow( $button ) );
		self::assertSame( array( esc_html( $message ) ), $this->get_messages() );
		self::assertSame( $status, tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( array(), self::get_orders_from( $quote ) );
	}

	public function test_nobody_accepts_a_quote_without_its_own_link_or_the_right_to_edit_it_and_create_orders(): void {
		$quote  = $this->create_offer();
		$button = $this->get_button( $quote );
		$second = $this->create_offer();
		$other  = $this->get_button( $second );
		self::assertNotNull( $other );
		$other->setAttribute( 'href', \str_replace( "quote_id={$second->get_id()}", "quote_id={$quote->get_id()}", (string) $other->getAttribute( 'href' ) ) );
		self::assertSame( 'died', $this->follow( $other ) );

		foreach ( array( array( 'publish_shop_orders', 'manage_woocommerce' ), array( 'edit_others_shop_orders', 'edit_shop_orders', 'edit_published_shop_orders' ) ) as $missing ) {
			$this->leave_screen(); // It puts back the hooks from before the screen, without the filter below.
			$deny = static fn ( array $capabilities ): array => \array_fill_keys( $missing, false ) + $capabilities;
			add_filter( 'user_has_cap', $deny );
			try {
				self::assertSame( 'died', $this->follow( $button ), $missing[0] );
				\in_array( 'publish_shop_orders', $missing, true ) && self::assertNull( $this->get_button( $quote ) );
			} finally {
				remove_filter( 'user_has_cap', $deny );
			}
		}

		self::assertSame( 'quote-waiting', tiparna_qrwc_get_quote( $quote->get_id() )?->get_status() );
		self::assertSame( array(), self::get_orders_from( $quote ) );
	}

	protected function get_button( \WC_Order $order ): ?\Dom\Element {
		$this->open_editor( $order );
		return $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $order )->querySelector( 'a[href*="action=tiparna_qrwc_accept_quote"]' );
	}

	// Returns the address the link leads on to. The request ends with exit or a death, which the test replaces with a throw.
	protected function follow( ?\Dom\Element $button ): string {
		self::assertNotNull( $button );
		\parse_str( (string) wp_parse_url( (string) $button->getAttribute( 'href' ), \PHP_URL_QUERY ), $query );
		$_GET     = $query;
		$_REQUEST = $query;
		$leave    = static fn ( string $location ) => throw new \UnexpectedValueException( $location );
		$die      = static fn (): \Closure => static fn () => throw new \UnexpectedValueException( 'died' );
		add_filter( 'wp_redirect', $leave );
		add_filter( 'wp_die_handler', $die );

		try {
			do_action( 'admin_post_tiparna_qrwc_accept_quote' );
			self::fail( 'The request went on.' );
		} catch ( \UnexpectedValueException $left ) {
			return $left->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $leave );
			remove_filter( 'wp_die_handler', $die );
		}
	}
}
