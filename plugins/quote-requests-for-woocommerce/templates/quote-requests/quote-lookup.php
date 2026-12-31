<?php declare( strict_types=1 );
/**
 * Shows the form that looks up a quote by its number and the customer's email address.
 *
 * A theme replaces this template with a copy of its own at woocommerce/quote-requests/quote-lookup.php.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     string $number       The number that fills in the form.
 * @var     string $email        The email address that fills in the form.
 * @var     string $button_class The class of the theme's buttons with a space before it, or an empty string.
 */

use Tiparna\QuoteRequests\QuotePage;

defined( 'ABSPATH' ) || exit;

?>
<form action="<?php echo esc_url( remove_query_arg( array( 'quote_id', 'quote_key', 'quote_email' ) ) ); ?>" method="post" class="woocommerce-form tiparna-quote-requests__lookup">
	<p><?php esc_html_e( 'To see your quote, open the link we sent you, or enter the quote number and your email address.', 'quote-requests-for-woocommerce' ); ?></p>
	<p class="form-row form-row-first">
		<label for="tiparna-qrwc-number"><?php esc_html_e( 'Quote number', 'quote-requests-for-woocommerce' ); ?></label>
		<input type="text" id="tiparna-qrwc-number" class="input-text" name="quote_id" value="<?php echo esc_attr( $number ); ?>" autocomplete="off" required />
	</p>
	<p class="form-row form-row-last">
		<label for="tiparna-qrwc-email"><?php esc_html_e( 'Email address', 'quote-requests-for-woocommerce' ); ?></label>
		<input type="email" id="tiparna-qrwc-email" class="input-text" name="quote_email" value="<?php echo esc_attr( $email ); ?>" autocomplete="email" required />
	</p>
	<div class="clear"></div>
	<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( QuotePage::LOOKUP_ACTION ) ); ?>" />
	<p class="form-row"><button type="submit" class="button<?php echo esc_attr( $button_class ); ?>"><?php esc_html_e( 'Show quote', 'quote-requests-for-woocommerce' ); ?></button></p>
</form>
