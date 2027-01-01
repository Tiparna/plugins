<?php declare( strict_types=1 );
/**
 * Prints the fields of a request and the button that sends it.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block The block, whose context the plugin sets.
 */

use Tiparna\QuoteRequests\Requests\RequestForm;
use Tiparna\QuoteRequests\Requests\RequestView;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/request'] ?? null;
if ( ! $tiparna_qrwc_view instanceof RequestView || array() === $tiparna_qrwc_view->rows ) {
	return;
}

$tiparna_qrwc_shipping = array_filter( $tiparna_qrwc_view->fields, static fn ( string $tiparna_qrwc_name ): bool => str_starts_with( $tiparna_qrwc_name, 'shipping_' ), ARRAY_FILTER_USE_KEY );
if ( array() !== $tiparna_qrwc_shipping ) {
	wp_enqueue_script( 'wc-country-select' );
	wp_enqueue_script( 'wc-address-i18n' );
}

?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'tiparna-quote-requests__fields' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<h2><?php esc_html_e( 'Your details', 'quote-requests-for-woocommerce' ); ?></h2>
	<div class="woocommerce-billing-fields">
		<?php
		foreach ( array_diff_key( $tiparna_qrwc_view->fields, $tiparna_qrwc_shipping ) as $tiparna_qrwc_name => $tiparna_qrwc_field ) {
			woocommerce_form_field( $tiparna_qrwc_name, $tiparna_qrwc_field );
		}
		?>
	</div>

	<?php if ( array() !== $tiparna_qrwc_shipping ) : ?>
		<h2><?php esc_html_e( 'Shipping address', 'quote-requests-for-woocommerce' ); ?></h2>
		<div class="woocommerce-shipping-fields">
			<?php
			foreach ( $tiparna_qrwc_shipping as $tiparna_qrwc_name => $tiparna_qrwc_field ) {
				// WooCommerce's button for browsers without scripts asks its checkout for the fields of another country.
				echo preg_replace( '/name="woocommerce_checkout_update_totals" value="[^"]*"/', 'name="' . esc_attr( RequestForm::BUTTON ) . '" value="update" formnovalidate', (string) woocommerce_form_field( $tiparna_qrwc_name, array( 'return' => true ) + $tiparna_qrwc_field ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce escapes the field.
			}
			?>
		</div>
	<?php endif; ?>

	<?php
	/**
	 * Fires before the button that sends a request, inside its form, such as for a captcha.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	do_action( 'quote_requests_for_woocommerce/request_form/before_submit' );
	?>

	<?php if ( '' !== get_the_privacy_policy_link() ) : ?>
		<?php /* translators: %s: A link to the shop's privacy policy. */ ?>
		<p class="form-row form-row-wide"><?php echo wp_kses_post( sprintf( __( 'We use these details to answer your request. Read more in our %s.', 'quote-requests-for-woocommerce' ), get_the_privacy_policy_link() ) ); ?></p>
	<?php endif; ?>
	<p class="form-row form-row-wide"><button type="submit" class="button alt <?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ); ?>" name="<?php echo esc_attr( RequestForm::BUTTON ); ?>" value="send"><?php esc_html_e( 'Send request', 'quote-requests-for-woocommerce' ); ?></button></p>
</section>
