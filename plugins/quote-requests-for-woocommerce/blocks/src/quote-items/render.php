<?php declare( strict_types=1 );
/**
 * Prints the items of a quote, with their amounts once it has an offer, and the note of its customer.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block The block, whose context the plugin sets.
 */

use Tiparna\QuoteRequests\Customer\QuoteView;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/view'] ?? null;
if ( ! $tiparna_qrwc_view instanceof QuoteView || null === $tiparna_qrwc_view->quote ) {
	return;
}

$tiparna_qrwc_quote = $tiparna_qrwc_view->quote;

?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'woocommerce-order-details' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<h2 class="woocommerce-order-details__title"><?php esc_html_e( 'Quote details', 'quote-requests-for-woocommerce' ); ?></h2>

	<?php if ( $tiparna_qrwc_quote->has_offer() ) : ?>
		<table class="woocommerce-table woocommerce-table--order-details shop_table order_details">
			<thead>
				<tr>
					<th scope="col" class="woocommerce-table__product-name product-name"><?php esc_html_e( 'Product', 'quote-requests-for-woocommerce' ); ?></th>
					<th scope="col" class="woocommerce-table__product-table product-total"><?php esc_html_e( 'Total', 'quote-requests-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $tiparna_qrwc_quote->get_items() as $tiparna_qrwc_item_id => $tiparna_qrwc_item ) {
					wc_get_template(
						'order/order-details-item.php',
						array(
							'order'              => $tiparna_qrwc_quote,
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
				<?php foreach ( $tiparna_qrwc_quote->get_order_item_totals() as $tiparna_qrwc_total ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $tiparna_qrwc_total['label'] ); // @phpstan-ignore argument.type, offsetAccess.nonOffsetAccessible (WooCommerce documents no type for its rows.) ?></th>
						<td><?php echo wp_kses_post( $tiparna_qrwc_total['value'] ); // @phpstan-ignore argument.type, offsetAccess.nonOffsetAccessible (WooCommerce documents no type for its rows.) ?></td>
					</tr>
				<?php endforeach; ?>
			</tfoot>
		</table>
	<?php else : ?>
		<ul class="tiparna-quote-requests__items">
			<?php foreach ( $tiparna_qrwc_quote->get_items() as $tiparna_qrwc_item ) : ?>
				<?php
				/** This filter is documented in woocommerce/templates/order/order-details-item.php */
				if ( true !== apply_filters( 'woocommerce_order_item_visible', true, $tiparna_qrwc_item ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
					continue;
				}
				?>
				<li><?php echo esc_html( $tiparna_qrwc_item->get_name() ); ?> <strong class="product-quantity">&times;&nbsp;<?php echo esc_html( (string) $tiparna_qrwc_item->get_quantity() ); ?></strong></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $tiparna_qrwc_view->is_customer && '' !== $tiparna_qrwc_quote->get_customer_note() ) : ?>
		<h3><?php esc_html_e( 'Your note', 'quote-requests-for-woocommerce' ); ?></h3>
		<p class="tiparna-quote-requests__note"><?php echo nl2br( esc_html( $tiparna_qrwc_quote->get_customer_note() ), false ); ?></p>
	<?php endif; ?>
</section>
