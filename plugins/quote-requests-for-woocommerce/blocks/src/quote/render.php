<?php declare( strict_types=1 );
/**
 * Prints a quote as far as the visitor may see it, or the form that looks one up.
 *
 * Its blocks have already printed what the context allows, so it adds what stands above them.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block   The block, whose context the plugin sets.
 * @var     string   $content The rendered blocks inside.
 */

use Tiparna\QuoteRequests\Customer\QuotePage;
use Tiparna\QuoteRequests\Customer\QuoteView;

defined( 'ABSPATH' ) || exit;

?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => is_account_page() ? 'tiparna-quote-requests' : 'woocommerce tiparna-quote-requests' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<?php
	if ( null !== WC()->session ) { // The Site Editor and scheduled jobs render the page too, where WooCommerce loads neither a session nor its notices.
		echo QuotePage::escape_shortcodes( (string) wc_print_notices( true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce escapes its notices, which can repeat what a visitor typed.
	}

	$tiparna_qrwc_view = $block->context['tiparna-quote-requests/view'] ?? null;
	if ( $tiparna_qrwc_view instanceof QuoteView && null === $tiparna_qrwc_view->quote ) {
		echo $tiparna_qrwc_view->message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- QuotePage escapes its text and adds WooCommerce's login form.
	}

	echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each block inside escapes what it prints.
	?>
</div>
