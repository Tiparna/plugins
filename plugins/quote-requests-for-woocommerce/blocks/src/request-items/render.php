<?php declare( strict_types=1 );
/**
 * Prints the products of a request, whose quantities the customer changes here, and what they cost as it stands.
 *
 * The table has the classes of WooCommerce's cart, so a theme's style of that one fits it.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     WP_Block $block The block, whose context the plugin sets.
 */

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Requests\RequestForm;
use Tiparna\QuoteRequests\Requests\RequestView;

defined( 'ABSPATH' ) || exit;

$tiparna_qrwc_view = $block->context['tiparna-quote-requests/request'] ?? null;
if ( ! $tiparna_qrwc_view instanceof RequestView ) {
	return;
}

$tiparna_qrwc_has_prices = array_any( $tiparna_qrwc_view->rows, static fn ( array $row ): bool => $row['has_price'] );

?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress escapes every attribute it returns. ?>>
	<div data-region="items" tabindex="-1" role="group" aria-label="<?php esc_attr_e( 'Products on your quote request', 'quote-requests-for-woocommerce' ); ?>">
		<?php if ( array() === $tiparna_qrwc_view->rows ) : ?>
			<p><?php esc_html_e( 'There are no products on your quote request.', 'quote-requests-for-woocommerce' ); ?></p>
			<p><a class="button <?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ); ?>" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Look for products', 'quote-requests-for-woocommerce' ); ?></a></p>
		<?php else : ?>
			<?php wp_nonce_field( RequestForm::ACTION, '_wpnonce', false ); ?>
			<input type="hidden" name="request_hash" value="<?php echo esc_attr( $tiparna_qrwc_view->hash ); ?>" />

			<table class="shop_table shop_table_responsive cart woocommerce-cart-form__contents tiparna-quote-requests__products">
				<thead>
					<tr>
						<th scope="col" class="product-thumbnail"><span class="screen-reader-text"><?php esc_html_e( 'Image', 'quote-requests-for-woocommerce' ); ?></span></th>
						<th scope="col" class="product-name"><?php esc_html_e( 'Product', 'quote-requests-for-woocommerce' ); ?></th>
						<?php if ( $tiparna_qrwc_has_prices ) : ?>
							<th scope="col" class="product-price"><?php esc_html_e( 'Price', 'quote-requests-for-woocommerce' ); ?></th>
						<?php endif; ?>
						<th scope="col" class="product-quantity"><?php esc_html_e( 'Quantity', 'quote-requests-for-woocommerce' ); ?></th>
						<?php if ( $tiparna_qrwc_has_prices ) : ?>
							<th scope="col" class="product-subtotal"><?php esc_html_e( 'Subtotal', 'quote-requests-for-woocommerce' ); ?></th>
						<?php endif; ?>
						<th scope="col" class="product-remove"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'quote-requests-for-woocommerce' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- RequestPage escapes what it puts into the columns, and WooCommerce's filters return HTML. ?>
					<?php foreach ( $tiparna_qrwc_view->rows as $tiparna_qrwc_row ) : ?>
						<tr class="woocommerce-cart-form__cart-item <?php echo esc_attr( $tiparna_qrwc_row['class'] ); ?>">
							<td class="product-thumbnail"><?php echo $tiparna_qrwc_row['image']; ?></td>
							<td class="product-name" data-title="<?php esc_attr_e( 'Product', 'quote-requests-for-woocommerce' ); ?>"><?php echo $tiparna_qrwc_row['name']; ?></td>
							<?php if ( $tiparna_qrwc_has_prices ) : ?>
								<td class="product-price" data-title="<?php esc_attr_e( 'Price', 'quote-requests-for-woocommerce' ); ?>"><?php echo $tiparna_qrwc_row['price']; ?></td>
							<?php endif; ?>
							<td class="product-quantity" data-title="<?php esc_attr_e( 'Quantity', 'quote-requests-for-woocommerce' ); ?>"><?php echo $tiparna_qrwc_row['quantity']; ?></td>
							<?php if ( $tiparna_qrwc_has_prices ) : ?>
								<td class="product-subtotal" data-title="<?php esc_attr_e( 'Subtotal', 'quote-requests-for-woocommerce' ); ?>"><?php echo $tiparna_qrwc_row['subtotal']; ?></td>
							<?php endif; ?>
							<td class="product-remove">
								<?php if ( ! $tiparna_qrwc_row['is_part'] ) : ?>
									<?php /* translators: %s: The product's name. */ ?>
									<button type="submit" class="tiparna-quote-requests__remove" name="<?php echo esc_attr( RequestForm::BUTTON ); ?>" value="remove-<?php echo esc_attr( $tiparna_qrwc_row['key'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Remove &ldquo;%s&rdquo; from your quote request', 'quote-requests-for-woocommerce' ), $tiparna_qrwc_row['title'] ) ); ?>" formnovalidate>&times;</button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<dl class="tiparna-quote-requests__totals">
				<?php foreach ( $tiparna_qrwc_view->totals ?? array() as $tiparna_qrwc_total ) : ?>
					<div>
						<dt><?php echo esc_html( $tiparna_qrwc_total['label'] ); ?></dt>
						<dd><?php echo wp_kses_post( $tiparna_qrwc_total['value'] ); ?></dd>
					</div>
				<?php endforeach; ?>
			</dl>
			<?php // phpcs:enable ?>
			<?php if ( ! $tiparna_qrwc_has_prices ) : ?>
				<div class="tiparna-quote-requests__disclaimer"><p><?php esc_html_e( 'You get the prices with our quote.', 'quote-requests-for-woocommerce' ); ?></p></div>
			<?php elseif ( '' !== Options::get_price_disclaimer() ) : ?>
				<div class="tiparna-quote-requests__disclaimer"><?php echo wp_kses_post( wpautop( Options::get_price_disclaimer() ) ); ?></div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>
