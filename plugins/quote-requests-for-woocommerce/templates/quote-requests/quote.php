<?php declare( strict_types=1 );
/**
 * Shows a quote to its customer, in their account and on the shop's page for quotes.
 *
 * A theme replaces this template with a copy of its own at woocommerce/quote-requests/quote.php. What a visitor may not see is decided before the template runs, except for the customer's data, which it prints only where $is_customer is true.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     Tiparna_QRWC_Quote $quote       The quote.
 * @var     bool               $is_customer Whether the visitor is known to be the quote's customer.
 * @var     string             $validity    The shop's text on the end date, or an empty string.
 * @var     string             $answer      The rendered answers, or the message that says why the visitor cannot answer.
 */

defined( 'ABSPATH' ) || exit;

?>
<p class="tiparna-quote-requests__status">
	<?php
	echo wp_kses_post(
		sprintf(
			/* translators: 1: The quote's number. 2: Its date. 3: Its status. */
			__( 'Quote #%1$s of %2$s: %3$s', 'quote-requests-for-woocommerce' ),
			'<strong class="order-number">' . esc_html( $quote->get_order_number() ) . '</strong>',
			'<strong class="order-date">' . esc_html( wc_format_datetime( $quote->get_date_created() ) ) . '</strong>',
			'<strong class="order-status">' . esc_html( $quote->get_customer_status_label() ) . '</strong>'
		)
	);
	?>
</p>

<?php if ( '' !== $validity ) : ?>
	<div class="tiparna-quote-requests__validity"><?php echo wp_kses_post( wpautop( $validity ) ); ?></div>
<?php endif; ?>

<section class="woocommerce-order-details">
	<h2 class="woocommerce-order-details__title"><?php esc_html_e( 'Quote details', 'quote-requests-for-woocommerce' ); ?></h2>

	<?php if ( $quote->has_offer() ) : ?>
		<table class="woocommerce-table woocommerce-table--order-details shop_table order_details">
			<thead>
				<tr>
					<th scope="col" class="woocommerce-table__product-name product-name"><?php esc_html_e( 'Product', 'quote-requests-for-woocommerce' ); ?></th>
					<th scope="col" class="woocommerce-table__product-table product-total"><?php esc_html_e( 'Total', 'quote-requests-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $quote->get_items() as $tiparna_qrwc_item_id => $tiparna_qrwc_item ) {
					wc_get_template(
						'order/order-details-item.php',
						array(
							'order'              => $quote,
							'item_id'            => $tiparna_qrwc_item_id,
							'item'               => $tiparna_qrwc_item,
							'show_purchase_note' => false,
							'purchase_note'      => '',
							'product'            => $tiparna_qrwc_item instanceof WC_Order_Item_Product ? $tiparna_qrwc_item->get_product() : false,
						)
					);
				}
				?>
			</tbody>
			<tfoot>
				<?php foreach ( $quote->get_order_item_totals() as $tiparna_qrwc_total ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $tiparna_qrwc_total['label'] ); ?></th>
						<td><?php echo wp_kses_post( $tiparna_qrwc_total['value'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tfoot>
		</table>
	<?php else : ?>
		<ul class="tiparna-quote-requests__items">
			<?php foreach ( $quote->get_items() as $tiparna_qrwc_item ) : ?>
				<li><?php echo esc_html( $tiparna_qrwc_item->get_name() ); ?> <strong class="product-quantity">&times;&nbsp;<?php echo esc_html( (string) $tiparna_qrwc_item->get_quantity() ); ?></strong></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $is_customer && '' !== $quote->get_customer_note() ) : ?>
		<h3><?php esc_html_e( 'Your note', 'quote-requests-for-woocommerce' ); ?></h3>
		<p class="tiparna-quote-requests__note"><?php echo nl2br( esc_html( $quote->get_customer_note() ), false ); ?></p>
	<?php endif; ?>
</section>

<?php if ( $quote->has_offer() && '' !== $quote->get_conditions() ) : ?>
	<section class="tiparna-quote-requests__conditions">
		<h2><?php esc_html_e( 'Conditions', 'quote-requests-for-woocommerce' ); ?></h2>
		<p><?php echo nl2br( esc_html( $quote->get_conditions() ), false ); ?></p>
	</section>
<?php endif; ?>

<?php if ( '' !== $answer ) : ?>
	<div class="tiparna-quote-requests__answer"><?php echo $answer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The output of the plugin's own template, which holds a form. ?></div>
<?php endif; ?>

<?php $tiparna_qrwc_notes = $is_customer ? $quote->get_customer_order_notes() : array(); ?>
<?php if ( array() !== $tiparna_qrwc_notes ) : ?>
	<h2><?php esc_html_e( 'Messages', 'quote-requests-for-woocommerce' ); ?></h2>
	<ol class="woocommerce-OrderUpdates commentlist notes">
		<?php foreach ( $tiparna_qrwc_notes as $tiparna_qrwc_note ) : ?>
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
<?php endif; ?>

<?php
if ( $is_customer ) {
	wc_get_template( 'order/order-details-customer.php', array( 'order' => $quote ) );
}
