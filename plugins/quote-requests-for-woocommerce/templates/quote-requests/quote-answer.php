<?php declare( strict_types=1 );
/**
 * Shows a quote's customer the answers they can give, or the way to the order made from an accepted quote.
 *
 * A theme replaces this template with a copy of its own at woocommerce/quote-requests/quote-answer.php. Each form sends all of $fields, without which its answer is refused.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     Tiparna_QRWC_Quote    $quote        The quote.
 * @var     WC_Order|null         $order        The order made from the quote, or null where there is none.
 * @var     string                $status       The status the customer reads.
 * @var     array<string, string> $fields       The hidden fields of each form, by name.
 * @var     bool                  $needs_reason Whether the customer must give a reason to decline.
 * @var     string                $button_class The class of the theme's buttons with a space before it, or an empty string.
 */

defined( 'ABSPATH' ) || exit;

if ( null !== $order ) {
	?>
	<p><a class="button<?php echo esc_attr( $button_class ); ?>" href="<?php echo esc_url( $order->needs_payment() ? $order->get_checkout_payment_url() : $order->get_checkout_order_received_url() ); ?>"><?php echo $order->needs_payment() ? esc_html__( 'Pay for the order', 'quote-requests-for-woocommerce' ) : esc_html__( 'View the order', 'quote-requests-for-woocommerce' ); ?></a></p>
	<?php
}

if ( 'quote-waiting' === $status ) {
	?>
	<form method="post" class="tiparna-quote-requests__accept">
		<?php foreach ( $fields as $tiparna_qrwc_name => $tiparna_qrwc_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $tiparna_qrwc_name ); ?>" value="<?php echo esc_attr( $tiparna_qrwc_value ); ?>" />
		<?php endforeach; ?>
		<p><?php echo (float) $quote->get_total() > 0 ? esc_html__( 'If you accept, the quote becomes an order with the amounts and conditions on this page, which you can pay right away.', 'quote-requests-for-woocommerce' ) : esc_html__( 'If you accept, the quote becomes an order with the amounts and conditions on this page.', 'quote-requests-for-woocommerce' ); ?></p>
		<p><button type="submit" class="button alt<?php echo esc_attr( $button_class ); ?>" name="tiparna_qrwc_answer" value="accept"><?php esc_html_e( 'Accept quote', 'quote-requests-for-woocommerce' ); ?></button></p>
	</form>
	<details class="tiparna-quote-requests__decline">
		<summary><?php esc_html_e( 'Decline this quote', 'quote-requests-for-woocommerce' ); ?></summary>
		<form method="post">
			<?php foreach ( $fields as $tiparna_qrwc_name => $tiparna_qrwc_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $tiparna_qrwc_name ); ?>" value="<?php echo esc_attr( $tiparna_qrwc_value ); ?>" />
			<?php endforeach; ?>
			<p class="form-row form-row-wide">
				<label for="tiparna-qrwc-reason"><?php echo $needs_reason ? esc_html__( 'Why do you decline?', 'quote-requests-for-woocommerce' ) : esc_html__( 'Why do you decline? (optional)', 'quote-requests-for-woocommerce' ); ?></label>
				<textarea id="tiparna-qrwc-reason" class="input-text" name="reason" rows="3"<?php echo $needs_reason ? ' required' : ''; ?>></textarea>
			</p>
			<p><button type="submit" class="button<?php echo esc_attr( $button_class ); ?>" name="tiparna_qrwc_answer" value="reject"><?php esc_html_e( 'Decline quote', 'quote-requests-for-woocommerce' ); ?></button></p>
		</form>
	</details>
	<?php
}

if ( 'quote-request' === $status ) {
	?>
	<form method="post" class="tiparna-quote-requests__cancel">
		<?php foreach ( $fields as $tiparna_qrwc_name => $tiparna_qrwc_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $tiparna_qrwc_name ); ?>" value="<?php echo esc_attr( $tiparna_qrwc_value ); ?>" />
		<?php endforeach; ?>
		<p><button type="submit" class="button<?php echo esc_attr( $button_class ); ?>" name="tiparna_qrwc_answer" value="cancel"><?php esc_html_e( 'Cancel request', 'quote-requests-for-woocommerce' ); ?></button></p>
	</form>
	<?php
}
