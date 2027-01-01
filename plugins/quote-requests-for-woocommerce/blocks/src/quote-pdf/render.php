<?php declare( strict_types=1 );
/**
 * Prints the link to the PDF of a quote, for its customer once there is an offer.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block The block, whose context the plugin sets.
 */

use Tiparna\QuoteRequests\Customer\QuoteView;
use Tiparna\QuoteRequests\Pdf\PdfDownload;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/view'] ?? null;
if ( ! $tiparna_qrwc_view instanceof QuoteView || ! $tiparna_qrwc_view->is_customer || true !== $tiparna_qrwc_view->quote?->has_offer() ) {
	return;
}

?>
<p <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>><a href="<?php echo esc_url( PdfDownload::get_url( $tiparna_qrwc_view->quote ) ); ?>"><?php esc_html_e( 'Open the quote as a PDF', 'quote-requests-for-woocommerce' ); ?></a></p>
