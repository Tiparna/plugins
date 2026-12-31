<?php declare( strict_types=1 );
/**
 * Prints the conditions of a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block The block, whose context the plugin sets.
 */

use Tiparna\QuoteRequests\Customer\QuoteView;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view       = $block->context['tiparna-quote-requests/view'] ?? null;
$tiparna_qrwc_conditions = $tiparna_qrwc_view instanceof QuoteView && true === $tiparna_qrwc_view->quote?->has_offer() ? $tiparna_qrwc_view->quote->get_conditions() : '';
if ( '' === $tiparna_qrwc_conditions ) {
	return;
}

?>
<section <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<h2><?php esc_html_e( 'Conditions', 'quote-requests-for-woocommerce' ); ?></h2>
	<p><?php echo nl2br( esc_html( $tiparna_qrwc_conditions ), false ); ?></p>
</section>
