<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Pdf;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Scoped\Dompdf\Dompdf;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Makes the PDF of a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuotePdf {
	// region FIELDS AND CONSTANTS

	/**
	 * How many bytes of text a document may have, since far longer ones take a minute.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     int
	 */
	protected const int MAX_TEXT = 100000;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PsrLoggerInterface $logger The plugin's logger.
	 */
	public function __construct( protected PsrLoggerInterface $logger ) {}

	// endregion

	// region METHODS

	/**
	 * Returns the PDF of a quote, or null where it could not be made.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string|null
	 */
	public function make( \Tiparna_QRWC_Quote $quote ): ?string {
		$level = \ob_get_level();
		try {
			$html = wc_get_template_html(
				'quote-requests-for-woocommerce/pdf.php',
				array(
					'quote'  => $quote,
					'logo'   => self::get_logo(),
					'footer' => Options::get_text( 'tiparna_qrwc_pdf_footer' ),
				),
				'',
				plugin_dir_path( TIPARNA_QRWC_FILE ) . 'templates/'
			);

			/**
			 * Filters the PDF of a quote, for a plugin that makes it with another library.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   string|null         $contents The PDF, or null to have the plugin make it.
			 * @param   string              $html     The document it is made from.
			 * @param   \Tiparna_QRWC_Quote $quote    The quote.
			 */
			$contents = apply_filters( 'quote_requests_for_woocommerce/quote_pdf/contents', null, $html, $quote );
			return \is_string( $contents ) && \str_starts_with( $contents, '%PDF-' ) ? $contents : self::render( $html );
		} catch ( \Throwable $exception ) {
			while ( \ob_get_level() > $level ) { // A template that stops halfway leaves its text behind, which would show on the page.
				\ob_end_clean();
			}

			$this->logger->error(
				'The PDF of quote {quote} was not made: {reason}',
				array(
					'quote'     => $quote->get_id(),
					'reason'    => $exception->getMessage(),
					'exception' => $exception,
				)
			);
			return null;
		}
	}

	/**
	 * Returns the name under which a customer gets the PDF of a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	public static function get_file_name( \Tiparna_QRWC_Quote $quote ): string {
		return sanitize_file_name( "quote-{$quote->get_order_number()}.pdf" );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the PDF that dompdf makes from a document.
	 *
	 * The document can hold what a customer or a theme wrote, so nothing it names is loaded, neither a file of the server nor an address.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $html The document.
	 *
	 * @throws  \LengthException If the document is so long that PHP could run out of memory or time, which would end the request before the email goes out.
	 *
	 * @return  string
	 */
	protected static function render( string $html ): string {
		wp_raise_memory_limit( 'tiparna_qrwc_pdf' );
		$limit  = wp_convert_hr_to_bytes( (string) \ini_get( 'memory_limit' ) ); // Below zero where PHP has none.
		$needed = 30 * \MB_IN_BYTES + 15 * \KB_IN_BYTES * \substr_count( $html, '<' ); // Measured: 17 MB, and 6 to 15 KB for each tag.
		if ( ( 0 < $limit && $limit - \memory_get_usage() < $needed ) || self::MAX_TEXT < \strlen( wp_strip_all_tags( $html ) ) ) {
			throw new \LengthException( 'The quote is too long for a PDF.' );
		}

		$dompdf = new Dompdf(
			array(
				'isRemoteEnabled'     => false,
				'chroot'              => array(),
				'isJavascriptEnabled' => false,
				'defaultFont'         => 'DejaVu Sans',
				'fontCache'           => '/nonexistent', // Without it, dompdf writes into the plugin's own folder.
				'tempDir'             => get_temp_dir(),
				'defaultPaperSize'    => Options::get_choice( 'tiparna_qrwc_pdf_paper' ),
			)
		);
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->render();

		return $dompdf->output();
	}

	/**
	 * Returns the shop's logo as an address that holds the image itself, or an empty string where the media library does not have it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	protected static function get_logo(): string {
		$url = Options::get_text( 'tiparna_qrwc_pdf_logo' );
		$url = '' === $url ? get_option( 'woocommerce_email_header_image' ) : $url;
		$id  = \is_string( $url ) && '' !== $url ? attachment_url_to_postid( $url ) : 0;
		if ( 0 === $id ) {
			return '';
		}

		$size = image_get_intermediate_size( $id, 'medium_large' ); // Large enough for paper, and an original can take seconds.
		$file = \is_array( $size ) && isset( $size['path'] ) ? path_join( wp_get_upload_dir()['basedir'], $size['path'] ) : get_attached_file( $id );
		$type = \is_string( $file ) && \is_file( $file ) ? wp_get_image_mime( $file ) : false;
		if ( ! \in_array( $type, array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ), true ) ) {
			return '';
		}

		return "data:$type;base64," . \base64_encode( (string) \file_get_contents( (string) $file ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- An image of the media library.
	}

	// endregion
}
