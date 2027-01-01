<?php declare( strict_types=1 );
/**
 * Prints an email about a quote. All of the plugin's emails share this file.
 *
 * A theme changes all of them with a copy at woocommerce/quote-requests-for-woocommerce/email.php in its folder.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     Tiparna_QRWC_Quote                 $quote              The quote.
 * @var     string                             $introduction       What the email says before the items, as HTML.
 * @var     array{url: string, label: string}  $button             The button's address, which can be empty, and label.
 * @var     bool                               $show_items         Whether the email shows the items and addresses.
 * @var     bool                               $show_entries       Whether it repeats what the customer entered: their name, note and addresses.
 * @var     bool                               $show_amounts       Whether it shows the amounts and conditions too, which the customer reads only once there is an offer.
 * @var     string                             $email_heading      The heading.
 * @var     string                             $additional_content The text the shop adds to the email.
 * @var     bool                               $sent_to_admin      Whether the email goes to the shop.
 * @var     bool                               $plain_text         Whether the email is plain text.
 * @var     WC_Email                           $email              The email.
 */

defined( 'ABSPATH' ) || exit;

/** This action is documented in woocommerce/templates/emails/customer-processing-order.php */
do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action.

?>
<div class="email-introduction">
	<?php if ( ! $sent_to_admin && $show_entries && '' !== $quote->get_billing_first_name() ) : ?>
		<?php /* translators: %s: The customer's first name. */ ?>
		<p><?php echo esc_html( sprintf( __( 'Hi %s,', 'quote-requests-for-woocommerce' ), $quote->get_billing_first_name() ) ); ?></p>
	<?php endif; ?>
	<?php
	echo wp_kses_post( wpautop( $introduction ) );
	if ( '' !== $button['url'] ) {
		wc_get_template( 'emails/email-button.php', $button );
	}
	?>
</div>
<?php

if ( $show_amounts ) {
	WC()->mailer()->order_details( $quote, $sent_to_admin, $plain_text, $email );
} elseif ( $show_items ) {
	?>
	<h2 class="email-order-detail-heading"><?php esc_html_e( 'Quote details', 'quote-requests-for-woocommerce' ); ?></h2>
	<ul>
		<?php foreach ( $quote->get_items() as $tiparna_qrwc_item ) : ?>
			<?php
			/** This filter is documented in woocommerce/templates/order/order-details-item.php */
			if ( true !== apply_filters( 'woocommerce_order_item_visible', true, $tiparna_qrwc_item ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
				continue;
			}
			?>
			<li><?php echo esc_html( $tiparna_qrwc_item->get_name() ); ?> &times;&nbsp;<?php echo esc_html( (string) $tiparna_qrwc_item->get_quantity() ); ?></li>
		<?php endforeach; ?>
	</ul>
	<?php if ( $show_entries && '' !== $quote->get_customer_note() ) : ?>
		<h2><?php esc_html_e( 'Your note', 'quote-requests-for-woocommerce' ); ?></h2>
		<p><?php echo nl2br( esc_html( $quote->get_customer_note() ), false ); ?></p>
	<?php endif; ?>
	<?php
}

if ( $show_amounts && '' !== $quote->get_conditions() ) {
	?>
	<h2><?php esc_html_e( 'Conditions', 'quote-requests-for-woocommerce' ); ?></h2>
	<p><?php echo nl2br( esc_html( $quote->get_conditions() ), false ); ?></p>
	<?php
}

if ( $show_items && $show_entries ) {
	WC()->mailer()->email_addresses( $quote, $sent_to_admin, $plain_text );
}

if ( '' !== $additional_content ) {
	?>
	<table border="0" cellpadding="0" cellspacing="0" width="100%" role="presentation"><tr><td class="email-additional-content"><?php echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) ); ?></td></tr></table>
	<?php
}

/** This action is documented in woocommerce/templates/emails/customer-processing-order.php */
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action.
