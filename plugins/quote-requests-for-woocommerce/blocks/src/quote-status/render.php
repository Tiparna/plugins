<?php declare( strict_types=1 );
/**
 * Prints the number, date and status of a quote, and until when its customer can answer it.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block The block, whose context the plugin sets.
 */

use Tiparna\QuoteRequests\Customer\QuoteView;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Quotes\OrderType;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/view'] ?? null;
if ( ! $tiparna_qrwc_view instanceof QuoteView || null === $tiparna_qrwc_view->quote ) {
	return;
}

$tiparna_qrwc_quote   = $tiparna_qrwc_view->quote;
$tiparna_qrwc_created = $tiparna_qrwc_quote->get_date_created();
$tiparna_qrwc_date    = OrderType::STATUS_WAITING === $tiparna_qrwc_quote->get_customer_status() ? $tiparna_qrwc_quote->get_date( 'expiring' ) : null;
$tiparna_qrwc_text    = null === $tiparna_qrwc_date ? '' : strtr(
	Options::get_end_date_message(),
	array(
		'{expiration_date}' => wc_format_datetime( $tiparna_qrwc_date ),
		'{expiration_time}' => wc_format_datetime( $tiparna_qrwc_date, wc_time_format() ),
	)
);

?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<p>
		<?php
		echo wp_kses_post(
			sprintf(
				/* translators: 1: The quote's number. 2: Its date. 3: Its status. */
				__( 'Quote #%1$s of %2$s: %3$s', 'quote-requests-for-woocommerce' ),
				'<strong class="order-number">' . esc_html( $tiparna_qrwc_quote->get_order_number() ) . '</strong>',
				'<strong class="order-date">' . ( null === $tiparna_qrwc_created ? '' : esc_html( wc_format_datetime( $tiparna_qrwc_created ) ) ) . '</strong>',
				'<strong class="order-status">' . esc_html( $tiparna_qrwc_quote->get_customer_status_label() ) . '</strong>'
			)
		);
		?>
	</p>
	<?php if ( '' !== $tiparna_qrwc_text ) : ?>
		<div class="tiparna-quote-requests__validity"><?php echo wp_kses_post( wpautop( $tiparna_qrwc_text ) ); ?></div>
	<?php endif; ?>
</div>
