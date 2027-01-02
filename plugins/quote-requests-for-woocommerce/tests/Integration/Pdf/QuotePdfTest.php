<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Pdf;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Pdf\QuotePdf;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsEmailsTrait;
use Tiparna\QuoteRequests\Tests\Support\RecordsMessagesTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( QuotePdf::class )]
final class QuotePdfTest extends TestCase {
	use CreatesOffersTrait;
	use RecordsEmailsTrait;
	use RecordsMessagesTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_pdf_logo', 'tiparna_qrwc_pdf_footer', 'tiparna_qrwc_pdf_paper', 'woocommerce_email_header_image', 'woocommerce_ship_to_destination' );

	// One pixel without transparency, for which the PDF library would need ImageMagick's formats, which the container lacks.
	protected const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';

	protected array $images = array();

	#[After]
	protected function delete_images(): void {
		foreach ( $this->images as $id ) {
			wp_delete_attachment( $id, true );
		}
	}

	public function test_the_pdf_holds_the_offer_and_the_shops_footer(): void {
		update_option( 'tiparna_qrwc_pdf_footer', "Acme Ltd.\nIBAN <DE00>" );
		$quote = $this->create_offer();

		list( $html, $pdf ) = $this->make( $quote );

		foreach ( array( 'Engine', '333.33', 'Colour', 'The rest on delivery.', 'Navy Yard', 'Please call first.', $quote->get_order_number(), 'IBAN &lt;DE00&gt;' ) as $text ) {
			self::assertStringContainsString( $text, $html );
		}

		self::assertStringStartsWith( '%PDF-', (string) $pdf );
		self::assertSame( array(), $this->logged );
	}

	public static function deliveries(): array {
		return array(
			'by-courier'             => array( 'flat_rate', 'shipping', true ),
			'not-settled'            => array( null, 'shipping', true ),
			'kept-back-by-the-shop'  => array( null, 'shipping', false, true ),
			'picked-up'              => array( 'local_pickup', 'shipping', false ),
			'to-the-billing-address' => array( 'flat_rate', 'billing_only', false ),
		);
	}

	// As on the quote's page and in the emails.
	#[DataProvider( 'deliveries' )]
	public function test_the_pdf_names_the_shipping_address_where_it_counts( ?string $method, string $destination, bool $is_named, bool $is_kept_back = false ): void {
		update_option( 'woocommerce_ship_to_destination', $destination );
		$quote = $this->create_offer();
		\is_null( $method ) ? $quote->remove_order_items( 'shipping' ) : \current( $quote->get_shipping_methods() )->set_method_id( $method );
		$is_kept_back && add_filter( 'woocommerce_order_needs_shipping_address', '__return_false' );

		try {
			list( $html, $pdf ) = $this->make( $quote );
		} finally {
			remove_filter( 'woocommerce_order_needs_shipping_address', '__return_false' );
		}

		self::assertNotNull( $pdf );
		self::assertStringContainsString( '1 Main Street', $html );
		self::assertSame( $is_named, \str_contains( $html, '2 Side Street' ) );
	}

	public static function papers(): array {
		return array(
			'a4'      => array( 'a4', '595.280 841.890' ),
			'letter'  => array( 'letter', '612.000 792.000' ),
			'unknown' => array( 'napkin', '595.280 841.890' ),
		);
	}

	#[DataProvider( 'papers' )]
	public function test_the_shop_chooses_the_paper( string $paper, string $size ): void {
		update_option( 'tiparna_qrwc_pdf_paper', $paper );

		self::assertStringContainsString( "/MediaBox [0.000 0.000 $size]", (string) $this->make( $this->create_offer() )[1] );
	}

	// The PDF is made on the server, so an address in it would read the server's files or its network.
	public function test_only_an_image_of_the_media_library_becomes_the_logo(): void {
		$quote = $this->create_offer();
		$image = $this->create_image();
		update_option( 'tiparna_qrwc_pdf_logo', '' );
		update_option( 'woocommerce_email_header_image', '' );
		self::assertSame( 0, $this->count_images( $quote ) );

		update_option( 'woocommerce_email_header_image', $image );
		self::assertSame( 1, $this->count_images( $quote ) );

		update_option( 'woocommerce_email_header_image', '' );
		update_option( 'tiparna_qrwc_pdf_logo', $image );
		self::assertSame( 1, $this->count_images( $quote ) );

		foreach ( array( WC()->plugin_path() . '/assets/images/icons/credit-cards/visa.png', 'file://' . WC()->plugin_path() . '/assets/images/icons/credit-cards/visa.png', includes_url( 'images/media/default.png' ) ) as $address ) {
			update_option( 'tiparna_qrwc_pdf_logo', $address );
			self::assertSame( 0, $this->count_images( $quote ), $address );
		}
	}

	public function test_a_quote_whose_text_is_too_long_gets_no_pdf(): void {
		$quote = $this->create_offer();
		$quote->set_customer_note( \str_repeat( 'Bolt. ', 20000 ) );

		self::assertNull( $this->get_pdf()->make( $quote ) );
		self::assertSame( array( 'error' ), \array_values( $this->logged ) );
	}

	// PHP cannot catch that it ran out of memory, and the request would end without the email.
	public function test_a_long_quote_gets_no_pdf_where_other_plugins_left_too_little_memory(): void {
		if ( '-1' === \ini_get( 'memory_limit' ) ) {
			self::markTestSkipped( 'PHP has no limit here.' );
		}

		$quote = $this->create_offer();
		$quote->set_customer_note( 'First.' . \str_repeat( "\n", 2000 ) . 'Last.' );
		self::assertNotNull( $this->get_pdf()->make( $quote ) );

		$taken = \str_repeat( '.', wp_convert_hr_to_bytes( (string) \ini_get( 'memory_limit' ) ) - \memory_get_usage() - 50 * \MB_IN_BYTES );
		self::assertNull( $this->get_pdf()->make( $quote ) );
		self::assertSame( array( 'error' ), \array_values( $this->logged ) );
		unset( $taken );
	}

	public function test_an_option_of_an_item_prints_as_text_without_its_link(): void {
		$quote = $this->create_offer();
		foreach ( $quote->get_items() as $item ) {
			$item->add_meta_data( 'Drawing', '<a href="wp-config.php">plan.png</a>' );
			$item->save();
		}

		list( $html, $pdf ) = $this->make( tiparna_qrwc_get_quote( $quote->get_id() ) ?? $quote );

		self::assertMatchesRegularExpression( '~Drawing:</strong>\s*(<p>)?plan\.png~', $html );
		self::assertStringNotContainsString( '/URI', (string) $pdf );
	}

	public static function addresses(): array {
		return array(
			'file'       => array( '<img src="%s">' ),
			'file-url'   => array( '<img src="file://%s">' ),
			'style'      => array( '<style>body { background: url("%s"); }</style>' ),
			'stylesheet' => array( '<link rel="stylesheet" href="%s">' ), // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- The template of a PDF.
		);
	}

	#[DataProvider( 'addresses' )]
	public function test_what_a_themes_template_names_is_not_loaded( string $html ): void {
		$path     = WC()->plugin_path() . '/assets/images/icons/credit-cards/visa.png';
		$template = get_temp_dir() . 'tiparna-qrwc-pdf.php';
		\file_put_contents( $template, '<html><body>' . \sprintf( $html, $path ) . 'Offer</body></html>' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A theme's template of this row.
		$replace = static fn ( string $found, string $name ): string => \str_ends_with( $name, '/pdf.php' ) ? $template : $found;
		add_filter( 'wc_get_template', $replace, 10, 2 );

		try {
			$pdf = (string) $this->make( $this->create_offer() )[1];
		} finally {
			remove_filter( 'wc_get_template', $replace );
			wp_delete_file( $template );
		}

		self::assertStringStartsWith( '%PDF-', $pdf );
		self::assertStringNotContainsString( '/Subtype /Image', $pdf );
	}

	public static function replacements(): array {
		return array(
			'another-library' => array( '%PDF-1.4 of another library', '%PDF-1.4 of another library' ),
			'nothing'         => array( null, null ),
			'no-pdf'          => array( '<html></html>', null ),
		);
	}

	#[DataProvider( 'replacements' )]
	public function test_another_library_can_make_the_pdf( ?string $contents, ?string $expected ): void {
		$replace = static fn (): ?string => $contents;
		add_filter( 'quote_requests_for_woocommerce/quote_pdf/contents', $replace );
		try {
			$pdf = $this->get_pdf()->make( $this->create_offer() );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote_pdf/contents', $replace );
		}

		\is_null( $expected ) ? self::assertStringContainsString( '%%EOF', (string) $pdf ) : self::assertSame( $expected, $pdf );
	}

	// The HTML the PDF is made from, and the PDF.
	protected function make( \Tiparna_QRWC_Quote $quote ): array {
		$html = '';
		$read = static function ( ?string $pdf, string $contents ) use ( &$html ): ?string {
			$html = $contents;
			return $pdf;
		};
		add_filter( 'quote_requests_for_woocommerce/quote_pdf/contents', $read, 10, 2 );
		try {
			$pdf = $this->get_pdf()->make( $quote );
		} finally {
			remove_filter( 'quote_requests_for_woocommerce/quote_pdf/contents', $read );
		}

		return array( $html, $pdf );
	}

	protected function get_pdf(): QuotePdf {
		return new QuotePdf( new \Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Logging\WooCommerceLogger( new \Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity( TIPARNA_QRWC_FILE, 'quote-requests-for-woocommerce', 'tiparna_qrwc' ) ) );
	}

	protected function count_images( \Tiparna_QRWC_Quote $quote ): int {
		return \substr_count( (string) $this->make( $quote )[1], '/Subtype /Image' );
	}

	protected function create_image(): string {
		$upload = wp_upload_bits( 'logo.png', null, \base64_decode( self::PNG, true ) . \str_repeat( "\0", 100000 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- An image.
		$id     = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		self::assertIsInt( $id );
		$this->images[] = $id;
		return $upload['url'];
	}
}
