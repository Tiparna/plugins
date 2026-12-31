<?php declare( strict_types=1 );
/**
 * Prints the messages the shop sent the customer about a quote.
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
if ( ! $tiparna_qrwc_view instanceof QuoteView || array() === $tiparna_qrwc_view->notes ) {
	return;
}

?>
<section <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<h2><?php esc_html_e( 'Messages', 'quote-requests-for-woocommerce' ); ?></h2>
	<ol class="woocommerce-OrderUpdates commentlist notes">
		<?php foreach ( $tiparna_qrwc_view->notes as $tiparna_qrwc_note ) : ?>
			<li class="woocommerce-OrderUpdate comment note">
				<div class="woocommerce-OrderUpdate-inner comment_container">
					<div class="woocommerce-OrderUpdate-text comment-text">
						<p class="woocommerce-OrderUpdate-meta meta"><?php echo esc_html( get_comment_date( '', $tiparna_qrwc_note ) . ' ' . get_comment_time( '', false, true, $tiparna_qrwc_note ) ); ?></p>
						<div class="woocommerce-OrderUpdate-description description"><?php echo wp_kses_post( wpautop( wptexturize( $tiparna_qrwc_note->comment_content ) ) ); ?></div>
					</div>
				</div>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
