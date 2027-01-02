<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Customer;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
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
		'quote-status'     => 'Quote #1234 of',
		'quote-items'      => 'Quote details',
		'quote-conditions' => 'Conditions',
		'quote-answer'     => 'Accept quote',
		'quote-messages'   => 'Messages',
		'quote-addresses'  => 'Billing address',
		'quote-lookup'     => 'Show quote',
		'request-items'    => 'Product 1 $100.00',
		'request-form'     => 'Send request',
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
				'status' => 'all',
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

	// WooCommerce loads no cart for the editor, and plugins that change the checkout's fields by what is in it expect one. A second cart would overwrite what the first stores.
	#[RunInSeparateProcess]
	public function test_the_sample_form_shows_where_a_plugin_asks_the_cart_about_its_fields(): void {
		$cart = WC()->cart;
		add_filter(
			'woocommerce_checkout_fields',
			static function ( array $fields ): array {
				$fields['billing']['billing_company']['label'] = WC()->cart->is_empty() ? 'Workshop' : 'Company';
				return $fields;
			}
		);
		WC()->cart = null;

		try {
			$this->preview( 'quote-status', $this->create_user( 'vannevar', 'editor' ) );
			self::assertNull( WC()->cart ); // Loading it can change what the editor has in their own.
			$preview = self::text( self::parse( $this->preview( 'request-form', $this->create_user( 'evelyn', 'editor' ) )->get_data()['rendered'] ?? '' )->body );
		} finally {
			WC()->cart = $cart;
		}

		self::assertStringContainsString( 'Workshop', $preview );
	}

	public static function users(): array {
		return array(
			'an-editor'  => array( 'editor', 200 ),
			'a-customer' => array( 'customer', 403 ),
		);
	}

	#[DataProvider( 'users' )]
	public function test_the_sample_is_gone_after_its_request( string $role, int $status ): void {
		self::assertSame( $status, $this->preview( 'quote-status', $this->create_user( 'evelyn', $role ) )->get_status() );

		self::assertSame( '', do_blocks( '<!-- wp:tiparna-quote-requests/quote-status /-->' ) );
	}

	// The editor also loads the page itself over REST, with what its visitors would see.
	public function test_the_page_itself_shows_no_sample_over_rest(): void {
		$page = (int) get_option( 'tiparna_qrwc_tracking_page' );

		$rendered = self::text( self::parse( rest_do_request( new \WP_REST_Request( 'GET', "/wp/v2/pages/$page" ) )->get_data()['content']['rendered'] ?? '' )->body );

		self::assertStringContainsString( 'Quote number', $rendered );
		self::assertStringNotContainsString( 'Quote details', $rendered );
	}

	protected function preview( string $name, int $user_id ): \WP_REST_Response {
		wp_set_current_user( $user_id );
		try {
			$request = new \WP_REST_Request( 'GET', "/wp/v2/block-renderer/tiparna-quote-requests/$name" );
			$request->set_query_params( array( 'context' => 'edit' ) );
			return rest_do_request( $request );
		} finally {
			wp_set_current_user( 0 );
		}
	}
}
