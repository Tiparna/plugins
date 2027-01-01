<?php declare( strict_types=1 );
/**
 * Prints an email about a quote as plain text. All of the plugin's emails share this file.
 *
 * A theme changes all of them with a copy at woocommerce/quote-requests-for-woocommerce/email-plain.php in its folder. WooCommerce takes the tags and entities out of what it prints.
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

$tiparna_qrwc_line = "\n\n----------------------------------------\n\n";

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n" . esc_html( wp_strip_all_tags( $email_heading ) ) . "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

if ( ! $sent_to_admin && $show_entries && '' !== $quote->get_billing_first_name() ) {
	/* translators: %s: The customer's first name. */
	echo esc_html( sprintf( __( 'Hi %s,', 'quote-requests-for-woocommerce' ), $quote->get_billing_first_name() ) ) . "\n\n";
}

echo wp_kses_post( trim( $introduction ) ) . "\n\n";

if ( '' !== $button['url'] ) {
	echo esc_html( $button['label'] ) . ":\n" . esc_url( $button['url'] ) . "\n\n";
}

if ( $show_amounts ) {
	WC()->mailer()->order_details( $quote, $sent_to_admin, $plain_text, $email );
} elseif ( $show_items ) {
	foreach ( $quote->get_items() as $tiparna_qrwc_item ) {
		/** This filter is documented in woocommerce/templates/order/order-details-item.php */
		if ( true !== apply_filters( 'woocommerce_order_item_visible', true, $tiparna_qrwc_item ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
			continue;
		}

		echo esc_html( $tiparna_qrwc_item->get_name() . ' x ' . $tiparna_qrwc_item->get_quantity() ) . "\n";
	}

	if ( $show_entries && '' !== $quote->get_customer_note() ) {
		echo "\n" . esc_html__( 'Your note', 'quote-requests-for-woocommerce' ) . ":\n" . esc_html( $quote->get_customer_note() ) . "\n";
	}
}

if ( $show_amounts && '' !== $quote->get_conditions() ) {
	echo "\n" . esc_html__( 'Conditions', 'quote-requests-for-woocommerce' ) . ":\n" . esc_html( $quote->get_conditions() ) . "\n";
}

if ( $show_items && $show_entries ) {
	WC()->mailer()->email_addresses( $quote, $sent_to_admin, $plain_text );
}

echo $tiparna_qrwc_line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A line.

if ( '' !== $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . $tiparna_qrwc_line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A line.
}

/** This filter is documented in woocommerce/templates/emails/email-footer.php */
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ), $email ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
