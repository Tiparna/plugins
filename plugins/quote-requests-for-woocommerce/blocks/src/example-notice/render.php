<?php declare( strict_types=1 );
/**
 * Prints the example notice.
 *
 * It renders on each request, so every visitor reads it in their own language.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

defined( 'ABSPATH' ) || exit;

?>
<p <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>><?php esc_html_e( 'An example notice from Quote Requests for WooCommerce.', 'quote-requests-for-woocommerce' ); ?></p>
