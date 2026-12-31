<?php declare( strict_types=1 );
/**
 * Shows a customer the list of their quotes in their account.
 *
 * A theme replaces this template with a copy of its own at woocommerce/quote-requests/quotes.php.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 *
 * @var     list<Tiparna_QRWC_Quote>                                  $quotes       The quotes of the page.
 * @var     array<string, string>                                     $columns      The columns' headings, by column.
 * @var     array<int, array<string, array{url: string, name: string}>> $actions      The actions of each quote, by its id.
 * @var     int                                                       $current_page The page's number, from 1.
 * @var     int                                                       $max_pages    The number of pages.
 * @var     string                                                    $button_class The class of the theme's buttons with a space before it, or an empty string.
 */

defined( 'ABSPATH' ) || exit;

if ( array() === $quotes ) {
	wc_print_notice( esc_html__( 'There are no quotes yet.', 'quote-requests-for-woocommerce' ), 'notice' );
	return;
}

?>
<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table">
	<thead>
		<tr>
			<?php foreach ( $columns as $tiparna_qrwc_id => $tiparna_qrwc_label ) : ?>
				<th scope="col" class="woocommerce-orders-table__header woocommerce-orders-table__header-<?php echo esc_attr( $tiparna_qrwc_id ); ?>"><span class="nobr"><?php echo esc_html( $tiparna_qrwc_label ); ?></span></th>
			<?php endforeach; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $quotes as $tiparna_qrwc_quote ) : ?>
			<tr class="woocommerce-orders-table__row woocommerce-orders-table__row--status-<?php echo esc_attr( $tiparna_qrwc_quote->get_customer_status() ); ?> order">
				<?php foreach ( $columns as $tiparna_qrwc_id => $tiparna_qrwc_label ) : ?>
					<?php if ( 'order-number' === $tiparna_qrwc_id ) : ?>
						<th scope="row" class="woocommerce-orders-table__cell woocommerce-orders-table__cell-order-number" data-title="<?php echo esc_attr( $tiparna_qrwc_label ); ?>">
							<?php /* translators: %s: The quote's number. */ ?>
							<a href="<?php echo esc_url( $tiparna_qrwc_quote->get_view_order_url() ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'View quote number %s', 'quote-requests-for-woocommerce' ), $tiparna_qrwc_quote->get_order_number() ) ); ?>">#<?php echo esc_html( $tiparna_qrwc_quote->get_order_number() ); ?></a>
						</th>
					<?php else : ?>
						<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-<?php echo esc_attr( $tiparna_qrwc_id ); ?>" data-title="<?php echo esc_attr( $tiparna_qrwc_label ); ?>">
							<?php
							switch ( $tiparna_qrwc_id ) {
								case 'order-date':
									echo esc_html( wc_format_datetime( $tiparna_qrwc_quote->get_date_created() ) );
									break;
								case 'order-status':
									echo esc_html( $tiparna_qrwc_quote->get_customer_status_label() );
									break;
								case 'quote-expiring':
									$tiparna_qrwc_date = $tiparna_qrwc_quote->get_date( 'expiring' );
									echo null !== $tiparna_qrwc_date && $tiparna_qrwc_quote->has_offer() ? esc_html( wc_format_datetime( $tiparna_qrwc_date ) ) : '&ndash;';
									break;
								case 'order-total':
									echo $tiparna_qrwc_quote->has_offer() ? wp_kses_post( $tiparna_qrwc_quote->get_formatted_order_total() ) : '&ndash;';
									break;
								case 'order-actions':
									foreach ( $actions[ $tiparna_qrwc_quote->get_id() ] ?? array() as $tiparna_qrwc_key => $tiparna_qrwc_action ) {
										/* translators: 1: The action's name. 2: The quote's number. */
										echo '<a class="woocommerce-button button ' . sanitize_html_class( $tiparna_qrwc_key ) . esc_attr( $button_class ) . '" href="' . esc_url( $tiparna_qrwc_action['url'] ) . '" aria-label="' . esc_attr( sprintf( __( '%1$s quote number %2$s', 'quote-requests-for-woocommerce' ), $tiparna_qrwc_action['name'], $tiparna_qrwc_quote->get_order_number() ) ) . '">' . esc_html( $tiparna_qrwc_action['name'] ) . '</a>';
									}
									break;
								default:
									/**
									 * Prints a quote's cell in a column that other code added to the list of quotes in the customer's account.
									 *
									 * @since   2.0.0
									 * @version 2.0.0
									 *
									 * @param   string             $column_id The column, as it was added.
									 * @param   Tiparna_QRWC_Quote $quote     The quote.
									 */
									do_action( 'quote_requests_for_woocommerce/account/render_column', $tiparna_qrwc_id, $tiparna_qrwc_quote );
							}
							?>
						</td>
					<?php endif; ?>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<?php if ( $max_pages > 1 ) : ?>
	<div class="woocommerce-pagination woocommerce-pagination--without-numbers woocommerce-Pagination">
		<?php if ( $current_page > 1 ) : ?>
			<a class="woocommerce-button woocommerce-button--previous woocommerce-Button woocommerce-Button--previous button<?php echo esc_attr( $button_class ); ?>" href="<?php echo esc_url( wc_get_endpoint_url( 'quotes', (string) ( $current_page - 1 ), wc_get_page_permalink( 'myaccount' ) ) ); ?>"><?php esc_html_e( 'Previous', 'quote-requests-for-woocommerce' ); ?></a>
		<?php endif; ?>
		<?php if ( $current_page < $max_pages ) : ?>
			<a class="woocommerce-button woocommerce-button--next woocommerce-Button woocommerce-Button--next button<?php echo esc_attr( $button_class ); ?>" href="<?php echo esc_url( wc_get_endpoint_url( 'quotes', (string) ( $current_page + 1 ), wc_get_page_permalink( 'myaccount' ) ) ); ?>"><?php esc_html_e( 'Next', 'quote-requests-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</div>
<?php endif; ?>
