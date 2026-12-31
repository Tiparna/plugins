<?php declare( strict_types=1 );
/**
 * Prints the form that looks up a quote by its number and the email address of its customer.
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

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/view'] ?? null;
if ( ! $tiparna_qrwc_view instanceof QuoteView || null === $tiparna_qrwc_view->lookup ) {
	return;
}

$tiparna_qrwc_button = wc_wp_theme_get_element_class_name( 'button' );

?>
<form action="<?php echo '/' . ltrim( esc_url( remove_query_arg( array( 'quote_id', 'quote_key', 'quote_email' ) ) ), '/' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- An escaped address that starts with two slashes would name another host. ?>" method="post" <?php echo get_block_wrapper_attributes( array( 'class' => 'woocommerce-form' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<p><?php esc_html_e( 'To see your quote, open the link we sent you, or enter the quote number and your email address.', 'quote-requests-for-woocommerce' ); ?></p>
	<p class="form-row form-row-first">
		<label for="tiparna-qrwc-number"><?php esc_html_e( 'Quote number', 'quote-requests-for-woocommerce' ); ?></label>
		<input type="text" id="tiparna-qrwc-number" class="input-text" name="quote_id" value="<?php echo esc_attr( $tiparna_qrwc_view->lookup['number'] ); ?>" autocomplete="off" required />
	</p>
	<p class="form-row form-row-last">
		<label for="tiparna-qrwc-email"><?php esc_html_e( 'Email address', 'quote-requests-for-woocommerce' ); ?></label>
		<input type="email" id="tiparna-qrwc-email" class="input-text" name="quote_email" value="<?php echo esc_attr( $tiparna_qrwc_view->lookup['email'] ); ?>" autocomplete="email" required />
	</p>
	<div class="clear"></div>
	<p class="form-row"><button type="submit" class="button <?php echo esc_attr( $tiparna_qrwc_button ); ?>"><?php esc_html_e( 'Show quote', 'quote-requests-for-woocommerce' ); ?></button></p>
</form>
