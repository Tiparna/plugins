<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds an end date column to the quotes list and takes out what WooCommerce offers for orders alone, on either order storage.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class ListTable implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The id of the quotes list's column of each quote's end date.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string COLUMN = 'tiparna_qrwc_valid_until';

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'current_screen', array( $this, 'set_up_list' ) );
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'remove_status_actions' ), 10, 2 );
		add_filter( 'woocommerce_admin_order_preview_actions', array( $this, 'remove_status_actions' ), 10, 2 );
		add_filter( 'woocommerce_admin_order_preview_get_order_details', array( $this, 'set_preview_status' ), 10, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Hooks the quotes list's columns and bulk actions and, in the posts storage, gives it WooCommerce's list of orders, which the order tables show for every order type.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WP_Screen $screen The current screen.
	 *
	 * @return  void
	 */
	public function set_up_list( \WP_Screen $screen ): void {
		// WooCommerce defines the function only in wp-admin, where its orders lists are, while another plugin may set a screen outside it.
		$is_posts = ! OrderUtil::custom_orders_table_usage_is_enabled();
		if ( ! \function_exists( 'wc_get_page_screen_id' ) || ( $is_posts ? 'edit-' . OrderType::NAME : wc_get_page_screen_id( OrderType::NAME ) ) !== $screen->id ) {
			return;
		}

		if ( $is_posts ) {
			require_once WC()->plugin_path() . '/includes/admin/list-tables/class-wc-admin-list-table-orders.php';
			new PostsListTable();
		} else {
			add_filter( 'default_hidden_columns', array( $this, 'hide_columns' ) );
		}

		add_filter( "manage_{$screen->id}_columns", array( $this, 'insert_end_date_column' ) );
		add_action( $is_posts ? 'manage_' . OrderType::NAME . '_posts_custom_column' : "manage_{$screen->id}_custom_column", array( $this, 'render_end_date_cell' ), 10, 2 );
		add_filter( "bulk_actions-{$screen->id}", array( $this, 'remove_status_bulk_actions' ), 999 );
	}

	/**
	 * Hides the columns WooCommerce hides in its list of orders until the user shows them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<string> $columns The ids of the hidden columns.
	 *
	 * @return  list<string>
	 */
	public function hide_columns( array $columns ): array {
		return array( ...$columns, 'shipping_address', 'billing_address', 'wc_actions' );
	}

	/**
	 * Inserts the end date column after the status.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $columns The list's columns, keyed by id.
	 *
	 * @return  array<string, string>
	 */
	public function insert_end_date_column( array $columns ): array {
		$position = \array_search( 'order_status', \array_keys( $columns ), true );
		$position = false === $position ? \count( $columns ) : $position + 1;

		return \array_slice( $columns, 0, $position, true ) + array( self::COLUMN => _x( 'Valid until', 'list table heading', 'quote-requests-for-woocommerce' ) ) + \array_slice( $columns, $position, null, true );
	}

	/**
	 * Prints a quote's end date, that it has none, or that it has yet to get one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $column        The column's id.
	 * @param   mixed  $post_or_order The row's order id, where orders are stored as posts, or its order.
	 *
	 * @return  void
	 */
	public function render_end_date_cell( string $column, mixed $post_or_order ): void {
		$quote = self::COLUMN === $column ? OrderType::get_quote( $post_or_order ) : null;
		if ( \is_null( $quote ) ) {
			return;
		}

		$date = $quote->get_date( 'expiring' );
		if ( ! \is_null( $date ) ) {
			echo esc_html( wc_format_datetime( $date ) );
		} elseif ( $quote->meta_exists( '_date_expiring' ) || ! MetaBox::has_default_end_date( $quote ) ) {
			echo esc_html_x( 'No end date', 'list table content', 'quote-requests-for-woocommerce' );
		} else {
			echo '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html_x( 'Not set yet', 'list table content', 'quote-requests-for-woocommerce' ) . '</span>';
		}
	}

	/**
	 * Removes the bulk actions that set an order's status, none of which a quote takes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $actions The label of each action by its name.
	 *
	 * @return  array<string, string>
	 */
	public function remove_status_bulk_actions( array $actions ): array {
		return \array_filter( $actions, static fn ( string $action ): bool => ! \str_starts_with( $action, 'mark_' ), \ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Removes the actions that set an order's status from a quote's row and preview.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, array<string, mixed>> $actions The actions, keyed by id.
	 * @param   \WC_Order                           $order   The order.
	 *
	 * @return  array<string, array<string, mixed>>
	 */
	public function remove_status_actions( array $actions, \WC_Order $order ): array {
		return $order instanceof \Tiparna_QRWC_Quote ? \array_diff_key( $actions, \array_flip( array( 'processing', 'complete', 'status' ) ) ) : $actions;
	}

	/**
	 * Names a quote's status in its preview, which an AJAX request fills, where WooCommerce does not know the quotes' statuses.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $details The preview's contents.
	 * @param   \WC_Order            $order   The order.
	 *
	 * @return  array<string, mixed>
	 */
	public function set_preview_status( array $details, \WC_Order $order ): array {
		$label = $order instanceof \Tiparna_QRWC_Quote ? OrderType::get_statuses()[ "wc-{$order->get_status()}" ] ?? null : null;
		return \is_null( $label ) ? $details : array( 'status_name' => $label ) + $details;
	}

	// endregion
}
