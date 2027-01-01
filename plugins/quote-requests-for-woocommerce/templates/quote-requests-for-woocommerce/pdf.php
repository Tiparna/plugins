<?php declare( strict_types=1 );
/**
 * Prints the document a quote's PDF is made from.
 *
 * A theme changes it with a copy at woocommerce/quote-requests-for-woocommerce/pdf.php in its folder. The document has one font, DejaVu Sans in normal and bold, and loads no file and no address, so an image has to be a data: address.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     Tiparna_QRWC_Quote $quote  The quote.
 * @var     string             $logo   The shop's logo as a data: address, or an empty string.
 * @var     string             $footer The shop's text for the bottom of each page.
 */

use Tiparna\QuoteRequests\Options;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_shop      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
$tiparna_qrwc_validity  = Options::get_end_date_message( $quote );
$tiparna_qrwc_shipping  = ! wc_ship_to_billing_address_only() && $quote->needs_shipping_address() ? $quote->get_formatted_shipping_address() : '';
$tiparna_qrwc_countries = WC()->countries;
$tiparna_qrwc_meta_tags = array_fill_keys( array( 'ul', 'li', 'p', 'strong', 'br' ), array( 'class' => true ) ); // In a PDF, the link of an option would lead to a file of the server.

?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
	<meta charset="UTF-8" />
	<?php /* translators: %s: The quote's number. */ ?>
	<title><?php echo esc_html( sprintf( __( 'Quote #%s', 'quote-requests-for-woocommerce' ), $quote->get_order_number() ) ); ?></title>
	<style>
		@page { margin: 20mm 18mm 30mm; }
		body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; line-height: 1.4; color: #1e1e1e; }
		h1 { font-size: 18pt; line-height: 1.2; margin: 8mm 0 1mm; }
		h2 { font-size: 10.5pt; margin: 7mm 0 1.5mm; }
		p { margin: 0 0 2mm; }
		table { width: 100%; border-collapse: collapse; }
		td, th { padding: 0; text-align: left; vertical-align: top; }
		.logo { max-width: 60mm; max-height: 22mm; }
		.shop { text-align: right; }
		.addresses td { width: 50%; padding-right: 6mm; }
		.items { margin-top: 7mm; }
		.items thead { display: table-header-group; }
		.items th, .items td { padding: 2mm 1.5mm; border-bottom: 0.2mm solid #c8c8c8; }
		.items thead th { border-bottom: 0.4mm solid #1e1e1e; }
		.items tr { page-break-inside: avoid; }
		.items .number { text-align: right; white-space: nowrap; }
		.items ul { margin: 0.5mm 0 0; padding: 0; list-style: none; font-size: 8pt; }
		.items ul p { display: inline; margin: 0; }
		.footer { position: fixed; bottom: -22mm; left: 0; right: 0; height: 18mm; font-size: 7.5pt; text-align: center; color: #555; }
	</style>
</head>
<body>
	<div class="footer"><?php echo nl2br( esc_html( $footer ), false ); ?></div>

	<table>
		<tr>
			<td>
				<?php if ( '' !== $logo ) : ?>
					<img class="logo" src="<?php echo esc_attr( $logo ); ?>" alt="<?php echo esc_attr( $tiparna_qrwc_shop ); ?>" />
				<?php endif; ?>
			</td>
			<td class="shop">
				<strong><?php echo esc_html( $tiparna_qrwc_shop ); ?></strong><br />
				<?php
				echo wp_kses_post(
					$tiparna_qrwc_countries->get_formatted_address(
						array(
							'address_1' => $tiparna_qrwc_countries->get_base_address(),
							'address_2' => $tiparna_qrwc_countries->get_base_address_2(),
							'city'      => $tiparna_qrwc_countries->get_base_city(),
							'state'     => $tiparna_qrwc_countries->get_base_state(),
							'postcode'  => $tiparna_qrwc_countries->get_base_postcode(),
							'country'   => $tiparna_qrwc_countries->get_base_country(),
						)
					)
				);
				?>
			</td>
		</tr>
	</table>

	<?php /* translators: %s: The quote's number. */ ?>
	<h1><?php echo esc_html( sprintf( __( 'Quote #%s', 'quote-requests-for-woocommerce' ), $quote->get_order_number() ) ); ?></h1>
	<p><?php echo esc_html( wc_format_datetime( $quote->get_date_created() ) ); // @phpstan-ignore argument.type (WooCommerce prints nothing for a quote without a date.) ?></p>
	<?php echo wp_kses_post( wpautop( $tiparna_qrwc_validity ) ); ?>

	<table class="addresses">
		<tr>
			<td>
				<h2><?php esc_html_e( 'Billing address', 'quote-requests-for-woocommerce' ); ?></h2>
				<?php echo wp_kses_post( $quote->get_formatted_billing_address( esc_html( $quote->get_billing_email() ) ) ); ?>
			</td>
			<td>
				<?php if ( '' !== $tiparna_qrwc_shipping ) : ?>
					<h2><?php esc_html_e( 'Shipping address', 'quote-requests-for-woocommerce' ); ?></h2>
					<?php echo wp_kses_post( $tiparna_qrwc_shipping ); ?>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<table class="items">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Product', 'quote-requests-for-woocommerce' ); ?></th>
				<th class="number"><?php esc_html_e( 'Quantity', 'quote-requests-for-woocommerce' ); ?></th>
				<th class="number"><?php esc_html_e( 'Total', 'quote-requests-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $quote->get_items() as $tiparna_qrwc_item ) : ?>
				<?php
				/** This filter is documented in woocommerce/templates/order/order-details-item.php */
				if ( ! $tiparna_qrwc_item instanceof WC_Order_Item_Product || true !== apply_filters( 'woocommerce_order_item_visible', true, $tiparna_qrwc_item ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
					continue;
				}
				?>
				<tr>
					<td>
						<?php echo esc_html( $tiparna_qrwc_item->get_name() ); ?>
						<?php echo wp_kses( wc_display_item_meta( $tiparna_qrwc_item, array( 'echo' => false ) ), $tiparna_qrwc_meta_tags ); ?>
					</td>
					<td class="number"><?php echo esc_html( (string) $tiparna_qrwc_item->get_quantity() ); ?></td>
					<td class="number"><?php echo wp_kses_post( $quote->get_formatted_line_subtotal( $tiparna_qrwc_item ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php foreach ( $quote->get_order_item_totals() as $tiparna_qrwc_total ) : ?>
				<tr>
					<th colspan="2" class="number"><?php echo esc_html( $tiparna_qrwc_total['label'] ); // @phpstan-ignore argument.type, offsetAccess.nonOffsetAccessible (WooCommerce documents no type for its rows.) ?></th>
					<td class="number"><?php echo wp_kses_post( $tiparna_qrwc_total['value'] ); // @phpstan-ignore argument.type, offsetAccess.nonOffsetAccessible (WooCommerce documents no type for its rows.) ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( '' !== $quote->get_customer_note() ) : ?>
		<h2><?php esc_html_e( 'Note', 'quote-requests-for-woocommerce' ); ?></h2>
		<p><?php echo nl2br( esc_html( $quote->get_customer_note() ), false ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $quote->get_conditions() ) : ?>
		<h2><?php esc_html_e( 'Conditions', 'quote-requests-for-woocommerce' ); ?></h2>
		<p><?php echo nl2br( esc_html( $quote->get_conditions() ), false ); ?></p>
	<?php endif; ?>
</body>
</html>
