<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Quotes;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Registers the quotes' order type and statuses with WooCommerce.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class OrderType implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The quotes' order type, which is also their post type.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string NAME = 'tiparna_shop_quote';

	/**
	 * The status of a quote that staff have yet to answer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string STATUS_REQUEST = 'quote-request';

	/**
	 * The status of a quote that waits on the customer, who can accept or reject it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string STATUS_WAITING = 'quote-waiting';

	/**
	 * The status of a quote whose end date passed without an answer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string STATUS_EXPIRED = 'quote-expired';

	/**
	 * The status of a quote the customer turned down.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string STATUS_REJECTED = 'quote-rejected';

	/**
	 * The status of a quote the customer accepted, which it keeps.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string STATUS_ACCEPTED = 'quote-accepted';

	/**
	 * The status of a quote that staff or the customer called off.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string STATUS_CANCELLED = 'quote-cancelled';

	/**
	 * The meta key that holds the id of the order made from an accepted quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_ACCEPTED_ORDER = '_accepted_order_id';

	/**
	 * The meta key that holds the conditions a quote is offered under.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_CONDITIONS = '_conditions';

	/**
	 * The meta key of each of a quote's dates, stored in UTC.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, string>
	 */
	public const array META_DATES = array(
		'accepted'  => '_date_accepted',
		'rejected'  => '_date_rejected',
		'expired'   => '_date_expired',
		'cancelled' => '_date_cancelled',
		'expiring'  => '_date_expiring',
	);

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
		add_action( 'woocommerce_after_register_post_type', array( $this, 'register_order_type' ) );
		add_filter( 'woocommerce_register_shop_order_post_statuses', array( $this, 'add_statuses' ) );
		add_filter( 'wp_untrash_post_status', array( $this, 'restore_status' ), 10, 3 );
		add_filter( 'wc_order_types', array( $this, 'add_type_to_clean_up' ), 10, 2 );
		add_filter( 'woocommerce_prevent_adjust_line_item_product_stock', array( $this, 'keep_stock' ), 10, 2 );
		add_filter( 'woocommerce_order_needs_shipping_address', array( $this, 'show_shipping_address' ), 5, 3 );
	}

	// endregion

	// region METHODS

	/**
	 * Returns a quote, or null when there is none or the plugin has not booted.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $quote The quote, its post or its id.
	 *
	 * @return  \Tiparna_QRWC_Quote|null
	 */
	public static function get_quote( mixed $quote ): ?\Tiparna_QRWC_Quote {
		if ( false === $quote || 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) ) { // wc_get_order() reads the global order for false.
			return null;
		}

		$quote = $quote instanceof \Tiparna_QRWC_Quote ? $quote : wc_get_order( $quote );
		return $quote instanceof \Tiparna_QRWC_Quote ? $quote : null;
	}

	/**
	 * Returns the label of each status a quote can have, by the status with its 'wc-' prefix.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, string>
	 */
	public static function get_statuses(): array {
		$statuses = array(
			'wc-' . self::STATUS_REQUEST   => _x( 'New request', 'quote status', 'quote-requests-for-woocommerce' ),
			'wc-' . self::STATUS_WAITING   => _x( 'Waiting on customer', 'quote status', 'quote-requests-for-woocommerce' ),
			'wc-' . self::STATUS_EXPIRED   => _x( 'Expired', 'quote status', 'quote-requests-for-woocommerce' ),
			'wc-' . self::STATUS_REJECTED  => _x( 'Rejected by customer', 'quote status', 'quote-requests-for-woocommerce' ),
			'wc-' . self::STATUS_ACCEPTED  => _x( 'Accepted by customer', 'quote status', 'quote-requests-for-woocommerce' ),
			'wc-' . self::STATUS_CANCELLED => _x( 'Cancelled', 'quote status', 'quote-requests-for-woocommerce' ),
		);

		/**
		 * Filters the statuses a quote can have, to rename them or to add others under names of their own.
		 *
		 * The plugin's own statuses stay, in their order and before any other, where a callback moves or leaves them out, since stored quotes have them and a new quote's field starts at the first. The quote's rules bind only those, so quote_requests_for_woocommerce/quote/can_change_status sets the rules for others.
		 *
		 * @since   1.0.0
		 * @version 2.0.0
		 *
		 * @param   array<string, string> $statuses The label of each status by the status with its 'wc-' prefix, of 20 characters at most.
		 */
		return \array_replace( $statuses, apply_filters( 'quote_requests_for_woocommerce/quote/statuses', $statuses ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Registers the order type, whose quotes stay out of WooCommerce's orders screen, counts, reports and webhooks.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function register_order_type(): void {
		wc_register_order_type(
			self::NAME,
			array(
				'labels'                           => array(
					'name'                  => __( 'Quotes', 'quote-requests-for-woocommerce' ),
					'singular_name'         => __( 'Quote', 'quote-requests-for-woocommerce' ),
					'add_new'               => __( 'Add quote', 'quote-requests-for-woocommerce' ),
					'add_new_item'          => __( 'Add new quote', 'quote-requests-for-woocommerce' ),
					'edit_item'             => __( 'Edit quote', 'quote-requests-for-woocommerce' ),
					'new_item'              => __( 'New quote', 'quote-requests-for-woocommerce' ),
					'view_item'             => __( 'View quote', 'quote-requests-for-woocommerce' ),
					'search_items'          => __( 'Search quotes', 'quote-requests-for-woocommerce' ),
					'not_found'             => __( 'No quotes found', 'quote-requests-for-woocommerce' ),
					'not_found_in_trash'    => __( 'No quotes found in the trash', 'quote-requests-for-woocommerce' ),
					'filter_items_list'     => __( 'Filter quotes', 'quote-requests-for-woocommerce' ),
					'items_list_navigation' => __( 'Quotes navigation', 'quote-requests-for-woocommerce' ),
					'items_list'            => __( 'Quotes list', 'quote-requests-for-woocommerce' ),
					'linked_orders_for_woocommerce_add_new_child' => __( 'Add new child quote', 'quote-requests-for-woocommerce' ),
				),
				'description'                      => __( 'This is where quotes are stored.', 'quote-requests-for-woocommerce' ),
				'public'                           => false,
				'show_ui'                          => true,
				'show_in_menu'                     => current_user_can( 'edit_others_shop_orders' ) ? 'woocommerce' : true,
				'capability_type'                  => 'shop_order',
				'map_meta_cap'                     => true,
				'hierarchical'                     => false,
				'rewrite'                          => false,
				'query_var'                        => false,
				'supports'                         => array( 'title', 'comments', 'custom-fields' ),
				'exclude_from_orders_screen'       => true,
				'exclude_from_order_count'         => true,
				'exclude_from_order_views'         => true,
				'exclude_from_order_webhooks'      => true,
				'exclude_from_order_reports'       => true,
				'exclude_from_order_sales_reports' => true,
				'class_name'                       => \Tiparna_QRWC_Quote::class,
			)
		);
	}

	/**
	 * Adds the quotes' statuses to those WooCommerce registers.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, array<string, mixed>> $statuses The arguments of each status by its name.
	 *
	 * @return  array<string, array<string, mixed>>
	 */
	public function add_statuses( array $statuses ): array {
		foreach ( self::get_statuses() as $status => $label ) {
			$count               = \str_replace( '%', '%%', $label ) . ' <span class="count">(%s)</span>';
			$statuses[ $status ] = array(
				'label'                     => $label,
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => array( // What _n_noop() returns, for a label that is translated already and may be another plugin's.
					'singular' => $count,
					'plural'   => $count,
					'context'  => null,
					'domain'   => null,
				),
			);
		}

		return $statuses;
	}

	/**
	 * Restores a quote stored as a post with the status it had, where WordPress makes it a draft.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $status          The status WordPress restores.
	 * @param   int    $post_id         The post's id.
	 * @param   string $previous_status The status the post had.
	 *
	 * @return  string
	 */
	public function restore_status( string $status, int $post_id, string $previous_status ): string {
		return self::NAME === get_post_type( $post_id ) ? $previous_status : $status;
	}

	/**
	 * Adds quotes to the types of WooCommerce's order views while it empties the trash and deletes abandoned drafts, since both jobs query those types when the orders are in its order tables.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<string> $order_types The order types.
	 * @param   string       $purpose     What WooCommerce asks for the types for.
	 *
	 * @return  list<string>
	 */
	public function add_type_to_clean_up( array $order_types, string $purpose ): array {
		return 'view-orders' === $purpose && ( doing_action( 'wp_scheduled_delete' ) || doing_action( 'wp_scheduled_auto_draft_delete' ) ) ? array( ...$order_types, self::NAME ) : $order_types;
	}

	/**
	 * Keeps WooCommerce from moving stock where staff change or delete a quote's item, since only the order made from a quote takes any.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool           $prevent Whether other code prevents it.
	 * @param   \WC_Order_Item $item    The item.
	 *
	 * @return  bool
	 */
	public function keep_stock( bool $prevent, \WC_Order_Item $item ): bool {
		return $prevent || $item->get_order() instanceof \Tiparna_QRWC_Quote;
	}

	/**
	 * Shows the shipping address of a quote that has no shipping method yet, by which WooCommerce goes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool          $is_shown Whether WooCommerce shows the order's shipping address.
	 * @param   array<string> $methods  The shipping methods whose orders do without one, such as a pickup.
	 * @param   \WC_Order     $order    The order.
	 *
	 * @return  bool
	 */
	public function show_shipping_address( bool $is_shown, array $methods, \WC_Order $order ): bool {
		return $is_shown || ( $order instanceof \Tiparna_QRWC_Quote && array() === $order->get_shipping_methods() && $order->has_shipping_address() );
	}

	// endregion
}
