<?php declare( strict_types=1 );
/**
 * Prints the answers a customer can give to a quote, the way to the order made from it, or why the visitor cannot answer.
 *
 * Each form sends all the hidden fields, which name the offer it answers and hold a guest's key.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block The block, whose context the plugin sets.
 */

use Tiparna\QuoteRequests\Customer\CustomerAnswers;
use Tiparna\QuoteRequests\Customer\QuoteView;
use Tiparna\QuoteRequests\Options;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/view'] ?? null;
if ( ! $tiparna_qrwc_view instanceof QuoteView || null === $tiparna_qrwc_view->quote ) {
	return;
}

if ( ! $tiparna_qrwc_view->is_customer ) {
	echo '<div ' . get_block_wrapper_attributes() . '>' . $tiparna_qrwc_view->message . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes the attributes, and the plugin its text, to which it adds WooCommerce's login form.
	return;
}

$tiparna_qrwc_quote  = $tiparna_qrwc_view->quote;
$tiparna_qrwc_order  = $tiparna_qrwc_quote->get_accepted_order();
$tiparna_qrwc_status = $tiparna_qrwc_quote->get_customer_status();
if ( null === $tiparna_qrwc_order && ! in_array( $tiparna_qrwc_status, array( 'quote-waiting', 'quote-request' ), true ) ) {
	return;
}

$tiparna_qrwc_fields       = CustomerAnswers::get_fields( $tiparna_qrwc_quote );
$tiparna_qrwc_needs_reason = Options::get_bool( 'tiparna_qrwc_require_decline_reason' );
$tiparna_qrwc_button       = wc_wp_theme_get_element_class_name( 'button' );

echo '<div ' . get_block_wrapper_attributes() . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns.

if ( null !== $tiparna_qrwc_order ) {
	?>
	<p><a class="button <?php echo esc_attr( $tiparna_qrwc_button ); ?>" href="<?php echo esc_url( $tiparna_qrwc_order->needs_payment() ? $tiparna_qrwc_order->get_checkout_payment_url() : $tiparna_qrwc_order->get_checkout_order_received_url() ); ?>"><?php echo $tiparna_qrwc_order->needs_payment() ? esc_html__( 'Pay for the order', 'quote-requests-for-woocommerce' ) : esc_html__( 'View the order', 'quote-requests-for-woocommerce' ); ?></a></p>
	<?php
}

if ( 'quote-waiting' === $tiparna_qrwc_status ) {
	?>
	<form method="post" class="tiparna-quote-requests__accept">
		<?php wc_query_string_form_fields( $tiparna_qrwc_fields ); ?>
		<p><?php echo (float) $tiparna_qrwc_quote->get_total() > 0 ? esc_html__( 'If you accept, the quote becomes an order with the amounts and conditions on this page, which you can pay right away.', 'quote-requests-for-woocommerce' ) : esc_html__( 'If you accept, the quote becomes an order with the amounts and conditions on this page.', 'quote-requests-for-woocommerce' ); ?></p>
		<p><button type="submit" class="button alt <?php echo esc_attr( $tiparna_qrwc_button ); ?>" name="tiparna_qrwc_answer" value="accept"><?php esc_html_e( 'Accept quote', 'quote-requests-for-woocommerce' ); ?></button></p>
	</form>
	<details class="tiparna-quote-requests__decline">
		<summary><?php esc_html_e( 'Decline this quote', 'quote-requests-for-woocommerce' ); ?></summary>
		<form method="post">
			<?php wc_query_string_form_fields( $tiparna_qrwc_fields ); ?>
			<p class="form-row form-row-wide">
				<label for="tiparna-qrwc-reason"><?php echo $tiparna_qrwc_needs_reason ? esc_html__( 'Why do you decline?', 'quote-requests-for-woocommerce' ) : esc_html__( 'Why do you decline? (optional)', 'quote-requests-for-woocommerce' ); ?></label>
				<textarea id="tiparna-qrwc-reason" class="input-text" name="reason" rows="3"<?php echo $tiparna_qrwc_needs_reason ? ' required' : ''; ?>></textarea>
			</p>
			<p><button type="submit" class="button <?php echo esc_attr( $tiparna_qrwc_button ); ?>" name="tiparna_qrwc_answer" value="reject"><?php esc_html_e( 'Decline quote', 'quote-requests-for-woocommerce' ); ?></button></p>
		</form>
	</details>
	<?php
}

if ( 'quote-request' === $tiparna_qrwc_status ) {
	?>
	<form method="post" class="tiparna-quote-requests__cancel">
		<?php wc_query_string_form_fields( $tiparna_qrwc_fields ); ?>
		<p><button type="submit" class="button <?php echo esc_attr( $tiparna_qrwc_button ); ?>" name="tiparna_qrwc_answer" value="cancel"><?php esc_html_e( 'Cancel request', 'quote-requests-for-woocommerce' ); ?></button></p>
	</form>
	<?php
}

echo '</div>';
