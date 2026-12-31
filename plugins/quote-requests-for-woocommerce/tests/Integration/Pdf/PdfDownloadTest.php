<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Pdf;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Pdf\PdfDownload;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\CreatesUsersTrait;
use Tiparna\QuoteRequests\Tests\Support\OpensScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;
use Tiparna\QuoteRequests\Tests\Support\VisitsQuotesTrait;

#[CoversClass( PdfDownload::class )]
final class PdfDownloadTest extends TestCase {
	use CreatesOffersTrait;
	use CreatesUsersTrait;
	use OpensScreensTrait;
	use RunsRequestsTrait;
	use VisitsQuotesTrait;

	#[DataProvider( 'storages' )]
	public function test_the_customer_downloads_the_offer_from_its_page( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$user    = $this->create_user( 'grace', 'customer' );
		$guests  = $this->create_offer();
		$account = $this->create_offer( $user );

		self::assertNotNull( self::get_link( $this->visit_with_key( $guests ) ) );
		self::assertNotNull( self::get_link( $this->visit_with_key( $account, $user ) ) );
		self::assertStringNotContainsString( $account->get_order_key(), (string) self::get_link( $this->visit_with_key( $account, $user ) )?->getAttribute( 'href' ) );

		foreach ( array( $this->visit_with_key( $account ), $this->look_up( (string) $guests->get_id(), 'grace@example.com' ), $this->visit_with_key( $this->create_offer( 0, 'quote-request' ) ) ) as $page ) {
			self::assertNull( self::get_link( $page ) );
		}
	}

	public function test_the_links_of_customers_and_staff_answer_with_a_pdf(): void {
		$user    = $this->create_user( 'grace', 'customer' );
		$guests  = $this->create_offer();
		$account = $this->create_offer( $user );
		$request = $this->create_offer( 0, 'quote-request' );
		$links   = array(
			'guest'    => array( 0, self::get_link( $this->visit_with_key( $guests ) ) ),
			'customer' => array( $user, self::get_link( $this->visit_with_key( $account, $user ) ) ),
			'staff'    => array( 1, $this->get_staff_link( $request ) ),
		);

		foreach ( $links as $visitor => list( $user_id, $link ) ) {
			self::assertNotNull( $link, $visitor );
			$query = \var_export( self::get_query( $link ), true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- The code of a request.
			$sent  = self::request( "wp_set_current_user( $user_id ); \$_GET = $query; ob_start( static fn ( string \$pdf ): string => substr( \$pdf, 0, 5 ) . ( str_contains( \$pdf, '%%EOF' ) ? ' whole' : ' torn' ) ); do_action( 'woocommerce_api_tiparna_qrwc_pdf' );" );
			self::assertSame( array( 0, '%PDF- whole' ), array( $sent['status'], $sent['output'] ), $visitor );
		}
	}

	public function test_nobody_else_gets_the_offer(): void {
		$user    = $this->create_user( 'grace', 'customer' );
		$other   = $this->create_user( 'mallory', 'customer' );
		$guests  = $this->create_offer();
		$account = $this->create_offer( $user );
		$request = $this->create_offer( 0, 'quote-request' );
		$order   = $this->create_order();
		$get     = static fn ( \WC_Order $quote, bool $with_key ): array => array( 'quote_id' => (string) $quote->get_id() ) + ( $with_key ? array( 'quote_key' => $quote->get_order_key() ) : array() );
		$rows    = array(
			'no-key'                => array( 0, $get( $guests, false ) ),
			'other-key'             => array( 0, array( 'quote_key' => $account->get_order_key() ) + $get( $guests, false ) ),
			'account-logged-out'    => array( 0, $get( $account, false ) ),
			'account-key-alone'     => array( 0, $get( $account, true ) ),
			'other-customer'        => array( $other, $get( $account, true ) ),
			'request-without-offer' => array( 0, $get( $request, true ) ),
			'order'                 => array( 0, $get( $order, true ) ),
			'list-in-place-of-text' => array( 0, array( 'quote_key' => array( $guests->get_order_key() ) ) + $get( $guests, false ) ),
		);

		foreach ( $rows as $row => list( $user_id, $query ) ) {
			wp_set_current_user( $user_id );
			$_GET = $query;
			$die  = static fn (): \Closure => static fn ( string $message, string $title, array $args ) => throw new \UnexpectedValueException( (string) $args['response'] );
			add_filter( 'wp_die_handler', $die );
			try {
				do_action( 'woocommerce_api_tiparna_qrwc_pdf' );
				self::fail( "$row got a PDF." );
			} catch ( \UnexpectedValueException $refused ) {
				self::assertSame( '403', $refused->getMessage(), $row );
			} finally {
				remove_filter( 'wp_die_handler', $die );
			}
		}
	}

	protected static function get_link( \Dom\HTMLDocument $page ): ?\Dom\Element {
		return $page->querySelector( '.wp-block-tiparna-quote-requests-quote-pdf a' );
	}

	protected function get_staff_link( \Tiparna_QRWC_Quote $quote ): ?\Dom\Element {
		wp_set_current_user( 1 );
		$this->open_editor( $quote );
		return $this->render_box( array( \WC_Meta_Box_Order_Actions::class, 'output' ), $quote )->querySelector( 'a[href*="tiparna_qrwc_pdf"]' );
	}

	protected static function get_query( \Dom\Element $link ): array {
		\parse_str( (string) wp_parse_url( (string) $link->getAttribute( 'href' ), \PHP_URL_QUERY ), $query );
		return $query;
	}
}
