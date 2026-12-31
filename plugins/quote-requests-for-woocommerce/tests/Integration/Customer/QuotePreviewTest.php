<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Customer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Customer\QuotePreview;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\ReadsPagesTrait;

#[CoversClass( QuotePreview::class )]
final class QuotePreviewTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use ReadsPagesTrait;

	protected const array TEXTS = array(
		'status'     => 'Waiting for your answer',
		'items'      => 'Quote details',
		'conditions' => 'Conditions',
		'answer'     => 'Accept quote',
		'messages'   => 'Messages',
		'addresses'  => 'Billing address',
		'lookup'     => 'Show quote',
	);

	// WooCommerce answers some questions about an order without an id, such as the sample, with what all orders hold.
	#[DataProvider( 'storages' )]
	public function test_the_editor_shows_a_sample_in_place_of_a_real_quote( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$quote = $this->create_offer();
		$quote->add_order_note( 'We found the part.', 1 );
		$order = $this->create_order();
		$order->set_total( '10' );
		$order->save();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => '4.44',
			)
		);
		self::assertInstanceOf( \WC_Order_Refund::class, $refund );
		$count  = static fn (): array => wc_get_orders(
			array(
				'type'   => array( 'shop_order', 'tiparna_shop_quote' ),
				'status' => 'any',
				'limit'  => -1,
				'return' => 'ids',
			)
		);
		$before = $count();
		$editor = $this->create_user( 'evelyn', 'editor' );

		foreach ( self::TEXTS as $name => $text ) {
			$preview = self::text( self::parse( $this->preview( $name, $editor )->get_data()['rendered'] ?? '' )->body );

			self::assertStringContainsString( $text, $preview, $name );
			foreach ( array( 'Engine', '333.33', 'Hopper', 'We found the part.', '4.44', '#0' ) as $part ) {
				self::assertStringNotContainsString( $part, $preview, $name );
			}
		}

		self::assertSame( $before, $count() );
	}

	public static function users(): array {
		return array(
			'an-editor'  => array( 'editor', 200 ),
			'a-customer' => array( 'customer', 403 ),
		);
	}

	#[DataProvider( 'users' )]
	public function test_the_sample_is_gone_after_its_request( string $role, int $status ): void {
		$quote = $this->create_quote();

		self::assertSame( $status, $this->preview( 'status', $this->create_user( 'evelyn', $role ) )->get_status() );

		self::assertSame( '', do_blocks( '<!-- wp:tiparna-quote-requests/quote-status /-->' ) );
		self::assertSame( (string) $quote->get_id(), (string) $quote->get_order_number() );
		self::assertSame( '0', (string) new \Tiparna_QRWC_Quote()->get_order_number() );
	}

	public function test_the_preview_of_another_block_gets_no_sample(): void {
		$seen   = array();
		$record = static function ( array $context ) use ( &$seen ): array {
			$seen[] = $context;
			return $context;
		};
		add_filter( 'render_block_context', $record, \PHP_INT_MAX );
		try {
			$this->request( 'core/archives', $this->create_user( 'evelyn', 'editor' ) );
		} finally {
			remove_filter( 'render_block_context', $record, \PHP_INT_MAX );
		}

		self::assertNotSame( array(), $seen );
		self::assertSame( array(), \array_filter( \array_merge( ...$seen ), static fn ( string $key ): bool => \str_starts_with( $key, 'tiparna-quote-requests/' ), \ARRAY_FILTER_USE_KEY ) );
	}

	protected function preview( string $name, int $user_id ): \WP_REST_Response {
		return $this->request( "tiparna-quote-requests/quote-$name", $user_id );
	}

	protected function request( string $block, int $user_id ): \WP_REST_Response {
		wp_set_current_user( $user_id );
		try {
			$request = new \WP_REST_Request( 'GET', "/wp/v2/block-renderer/$block" );
			$request->set_query_params( array( 'context' => 'edit' ) );
			return rest_do_request( $request );
		} finally {
			wp_set_current_user( 0 );
		}
	}
}
