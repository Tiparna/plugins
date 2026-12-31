<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Quotes\QuoteAccess;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the list of a customer's quotes, and the page of each, to WooCommerce's account.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class AccountPages implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'woocommerce_get_query_vars', array( $this, 'add_endpoints' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_menu_item' ) );
		add_filter( 'woocommerce_account_menu_item_classes', array( $this, 'mark_menu_item' ), 10, 2 );
		add_filter( 'woocommerce_endpoint_quotes_title', array( $this, 'set_list_title' ) );
		add_filter( 'woocommerce_endpoint_view-quote_title', array( $this, 'set_quote_title' ) );
		add_action( 'woocommerce_account_quotes_endpoint', array( $this, 'render_list' ) );
		add_action( 'woocommerce_account_view-quote_endpoint', array( $this, 'render_quote' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the addresses of the two pages to WooCommerce's endpoints.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $endpoints The address of each endpoint, by its name.
	 *
	 * @return  array<string, mixed>
	 */
	public function add_endpoints( array $endpoints ): array {
		$endpoints['quotes']     = get_option( 'woocommerce_myaccount_quotes_endpoint', 'quotes' );
		$endpoints['view-quote'] = get_option( 'woocommerce_myaccount_view-quote_endpoint', 'view-quote' );
		return $endpoints;
	}

	/**
	 * Adds the list after the orders to the account's menu, while it has an address.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $items The menu's labels, by endpoint.
	 *
	 * @return  array<string, string>
	 */
	public function add_menu_item( array $items ): array {
		if ( '' === get_option( 'woocommerce_myaccount_quotes_endpoint', 'quotes' ) ) {
			return $items;
		}

		$position = \array_search( 'orders', \array_keys( $items ), true );
		return \array_slice( $items, 0, (int) $position + 1, true ) + array( 'quotes' => __( 'Quotes', 'quote-requests-for-woocommerce' ) ) + $items;
	}

	/**
	 * Marks the list as the menu's current item while one of its quotes is open, as WooCommerce does for its orders.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \WP $wp The current request.
	 *
	 * @param   list<string> $classes  The item's classes.
	 * @param   string       $endpoint The item's endpoint.
	 *
	 * @return  list<string>
	 */
	public function mark_menu_item( array $classes, string $endpoint ): array {
		global $wp;

		return 'quotes' === $endpoint && isset( $wp->query_vars['view-quote'] ) ? array( ...$classes, 'is-active' ) : $classes;
	}

	/**
	 * Returns the title of the list.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \WP $wp The current request.
	 *
	 * @return  string
	 */
	public function set_list_title(): string {
		global $wp;

		$page = \filter_var( $wp->query_vars['quotes'] ?? '', \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0;
		/* translators: %d: The number of the list's page. */
		return $page > 0 ? \sprintf( __( 'Quotes (page %d)', 'quote-requests-for-woocommerce' ), $page ) : __( 'Quotes', 'quote-requests-for-woocommerce' );
	}

	/**
	 * Returns the title of a quote's page, with its number only for its customer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \WP $wp The current request.
	 *
	 * @return  string
	 */
	public function set_quote_title(): string {
		global $wp;

		$quote = OrderType::get_quote( $wp->query_vars['view-quote'] ?? 0 );
		/* translators: %s: The quote's number. */
		return ! \is_null( $quote ) && QuoteAccess::Full === Permissions::get_access( $quote ) ? \sprintf( __( 'Quote #%s', 'quote-requests-for-woocommerce' ), $quote->get_order_number() ) : __( 'Quote', 'quote-requests-for-woocommerce' );
	}

	/**
	 * Prints a page of the list, from the newest quote on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $value The page's number, as the address holds it.
	 *
	 * @return  void
	 */
	public function render_list( string $value ): void {
		if ( ! is_user_logged_in() ) { // The quotes of all guests belong to the user 0.
			return;
		}

		$current_page = \max( 1, \filter_var( $value, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 1 );
		$per_page     = \max( 1, \filter_var( get_option( 'posts_per_page' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 10 ); // As many rows as WooCommerce's list of orders.
		$pages        = \array_chunk( $this->get_quotes(), $per_page );
		$max_pages    = \count( $pages );
		$quotes       = $pages[ $current_page - 1 ] ?? array();

		/**
		 * Filters the columns of the list of quotes in the customer's account.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   array<string, string> $columns The columns' headings, by column.
		 */
		$columns = apply_filters(
			'quote_requests_for_woocommerce/account/columns',
			array(
				'order-number'   => __( 'Quote', 'quote-requests-for-woocommerce' ),
				'order-date'     => __( 'Date', 'quote-requests-for-woocommerce' ),
				'order-status'   => __( 'Status', 'quote-requests-for-woocommerce' ),
				'quote-expiring' => __( 'Valid until', 'quote-requests-for-woocommerce' ),
				'order-total'    => __( 'Total', 'quote-requests-for-woocommerce' ),
				'order-actions'  => __( 'Actions', 'quote-requests-for-woocommerce' ),
			)
		);

		$actions = array();
		foreach ( $quotes as $quote ) {
			/**
			 * Filters what a customer can open from a quote's row in their account.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   array<string, array{url: string, name: string}> $actions The address and the name of each action, by action.
			 * @param   \Tiparna_QRWC_Quote                             $quote   The quote.
			 */
			$actions[ $quote->get_id() ] = apply_filters(
				'quote_requests_for_woocommerce/account/actions',
				array(
					'view' => array(
						'url'  => $quote->get_view_order_url(),
						'name' => __( 'View', 'quote-requests-for-woocommerce' ),
					),
				),
				$quote
			);
		}

		$button_class = wc_wp_theme_get_element_class_name( 'button' );
		require \dirname( TIPARNA_QRWC_FILE ) . '/templates/quotes.php';
	}

	/**
	 * Prints the page of a quote as the shop arranged it on its page for quotes, or in the plugin's own order where visitors may not see that page or it holds no such block.
	 *
	 * The quote is the one the address names, and anybody but its customer reads that it was not found.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function render_quote(): void {
		$page  = get_post( Options::get_tracking_page() );
		$block = 'publish' === $page?->post_status && '' === $page->post_password ? wp_get_first_block( parse_blocks( $page->post_content ), QuotePage::BLOCK ) : array();
		echo do_shortcode( shortcode_unautop( render_block( array() === $block ? QuotePage::DEFAULT_BLOCK : $block ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The blocks escape what they print. @phpstan-ignore argument.type (Core's parser returns such a block.)
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the current customer's quotes that they may know of, from the newest on.
	 *
	 * It reads all of them, since no query leaves out the others on both order storages.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<\Tiparna_QRWC_Quote>
	 */
	protected function get_quotes(): array {
		$quotes = wc_get_orders(
			array(
				'type'     => OrderType::NAME,
				'customer' => get_current_user_id(),
				'status'   => \array_keys( OrderType::get_statuses() ),
				'orderby'  => 'ID',
				'order'    => 'DESC',
				'limit'    => -1,
			)
		);
		return \array_filter( (array) $quotes, static fn ( mixed $quote ): bool => $quote instanceof \Tiparna_QRWC_Quote && $quote->is_visible_to_customer() );
	}

	// endregion
}
