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

use Tiparna\QuoteRequests\Customer\QuoteView;

defined( 'ABSPATH' ) || exit;

?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'woocommerce tiparna-quote-requests' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<?php
	if ( null !== WC()->session ) { // The Site Editor and scheduled jobs render the page too, where WooCommerce loads neither a session nor its notices.
		wc_print_notices();
	}

	$tiparna_qrwc_view = $block->context['tiparna-quote-requests/view'] ?? null;
	if ( $tiparna_qrwc_view instanceof QuoteView && null === $tiparna_qrwc_view->quote ) {
		echo $tiparna_qrwc_view->message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The plugin escapes its text and adds WooCommerce's login form.
	}

	echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each block inside escapes what it prints.
	?>
</div>
