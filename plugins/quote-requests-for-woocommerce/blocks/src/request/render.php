<?php declare( strict_types=1 );
/**
 * Prints the form around the products of a request and the fields that send it.
 *
 * Its blocks have already printed what the context allows, so it adds what stands above them. The script replaces the two parts with a data-region after each change.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block   The block, whose context the plugin sets.
 * @var     string   $content The rendered blocks inside.
 */

use Tiparna\QuoteRequests\Customer\Blocks;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Requests\RequestForm;
use Tiparna\QuoteRequests\Requests\RequestView;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/request'] ?? null;
if ( ! $tiparna_qrwc_view instanceof RequestView ) {
	return;
}

?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'woocommerce tiparna-quote-requests' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<div data-region="notices"><?php echo Blocks::escape_shortcodes( (string) wc_print_notices( true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce escapes its notices, which can repeat what a visitor typed. ?></div>

	<?php if ( array() !== $tiparna_qrwc_view->rows && ! is_user_logged_in() ) : ?>
		<details class="tiparna-quote-requests__login">
			<summary><?php esc_html_e( 'Do you have an account? Log in', 'quote-requests-for-woocommerce' ); ?></summary>
			<?php woocommerce_login_form( array( 'redirect' => Options::get_request_page_url() ) ); ?>
		</details>
	<?php endif; ?>

	<form method="post" class="tiparna-quote-requests__request">
		<?php if ( array() !== $tiparna_qrwc_view->rows ) : ?>
			<?php // The form's first button wherever the shop puts the blocks, so that Enter in a field never takes a product out or sends the request. ?>
			<button type="submit" class="button tiparna-quote-requests__update <?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ); ?>" name="<?php echo esc_attr( RequestForm::BUTTON ); ?>" value="update" formnovalidate><?php esc_html_e( 'Update quantities', 'quote-requests-for-woocommerce' ); ?></button>
		<?php endif; ?>
		<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each block inside escapes what it prints. ?>
	</form>
</div>
