<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the list of a customer's quotes, and the page of each, to WooCommerce's account.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class AccountPages implements ComponentInterface {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Templates $templates The renderer of the plugin's templates.
	 */
	public function __construct( protected Templates $templates ) {}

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
	 * @return  array<string, string>
	 */
	public function add_endpoints( array $endpoints ): array {
		foreach ( array( 'quotes', 'view-quote' ) as $endpoint ) {
			$address                = get_option( "woocommerce_myaccount_{$endpoint}_endpoint", $endpoint );
			$endpoints[ $endpoint ] = \is_string( $address ) ? $address : $endpoint;
		}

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

		$page                       = \max( 1, \filter_var( $value, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 1 );
		list( $quotes, $max_pages ) = $this->get_quotes( $page );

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

		$args = array(
			'quotes'       => $quotes,
			'columns'      => $columns,
			'actions'      => $actions,
			'current_page' => $page,
			'max_pages'    => $max_pages,
			'button_class' => Templates::get_button_class(),
		);
		echo $this->templates->render( 'quotes', $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes what it prints.
	}

	/**
	 * Prints the page of a quote for its customer, and for anyone else that it was not found.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $value The quote's id, as the address holds it.
	 *
	 * @return  void
	 */
	public function render_quote( string $value ): void {
		$quote = OrderType::get_quote( \filter_var( $value, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0 );
		echo '<div class="tiparna-quote-requests">' . $this->templates->render_quote( $quote, Permissions::get_access( $quote ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The templates escape what they print.
	}

	// endregion

	// region HELPERS

	/**
	 * Returns a page of the current customer's quotes, without those the customer may not know of, and the number of pages.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $page The page's number, from 1.
	 *
	 * @return  array{list<\Tiparna_QRWC_Quote>, int}
	 */
	protected function get_quotes( int $page ): array {
		$query  = array(
			'type'     => OrderType::NAME,
			'customer' => get_current_user_id(),
		);
		$hidden = array();
		$drafts = wc_get_orders(
			array(
				'status' => array( 'wc-' . OrderType::STATUS_REQUEST, 'wc-' . OrderType::STATUS_CANCELLED ),
				'limit'  => -1,
			) + $query
		);
		foreach ( \is_array( $drafts ) ? $drafts : array() as $draft ) {
			if ( $draft instanceof \Tiparna_QRWC_Quote && ! $draft->is_visible_to_customer() ) {
				$hidden[] = $draft->get_id();
			}
		}

		$result = wc_get_orders(
			array(
				'status'   => \array_keys( OrderType::get_statuses() ),
				'exclude'  => $hidden,
				'orderby'  => 'ID',
				'order'    => 'DESC',
				'page'     => $page,
				'paginate' => true,
			) + $query
		);
		$quotes = \is_array( $result ) ? array() : \array_filter( (array) $result->orders, static fn ( mixed $quote ): bool => $quote instanceof \Tiparna_QRWC_Quote );
		return array( \array_values( $quotes ), \is_array( $result ) || ! \is_int( $result->max_num_pages ) ? 1 : $result->max_num_pages );
	}

	// endregion
}
