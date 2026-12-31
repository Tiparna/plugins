<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Integrations;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Lets quotes join the trees of Linked Orders for WooCommerce, as far as the shop's settings allow it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class LinkedOrders implements ComponentInterface, ConditionalComponentInterface {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   AdminNotices       $notices The notices that report what could not be linked.
	 * @param   PsrLoggerInterface $logger  The plugin's logger, which records what could not be linked.
	 */
	public function __construct(
		protected AdminNotices $notices,
		protected PsrLoggerInterface $logger
	) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public static function should_load(): bool {
		return \function_exists( 'tiparna_lowc_link_orders' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'linked_orders_for_woocommerce/post_type/supported_order_types', array( $this, 'add_order_type' ) );
		add_filter( 'linked_orders_for_woocommerce/post_type/valid_statuses_for_new_child', array( $this, 'set_parent_statuses' ), 10, 2 );
		add_filter( 'linked_orders_for_woocommerce/linked_order/creation_args', array( $this, 'create_child_as_quote' ), 10, 2 );
		add_filter( 'linked_orders_for_woocommerce/node/status_name', array( $this, 'set_status_name' ), 10, 3 );
		add_action( 'quote_requests_for_woocommerce/quote_from_order/created', array( $this, 'link_quote' ), 1, 2 ); // Before other plugins, whose changes to the quote the link would drop.
		add_action( 'quote_requests_for_woocommerce/order_from_quote/created', array( $this, 'link_order' ), 1, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the quotes to the order types that can be linked where either setting is on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<string> $order_types The order types.
	 *
	 * @return  list<string>
	 */
	public function add_order_type( array $order_types ): array {
		return Options::get_bool( 'tiparna_qrwc_linked_orders_link_quotes' ) || Options::get_bool( 'tiparna_qrwc_linked_orders_quotes_as_children' ) ? array( ...$order_types, OrderType::NAME ) : $order_types;
	}

	/**
	 * Lets a quote have children in any of its statuses where the shop links quotes to each other, and in none otherwise.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<string> $statuses   The statuses, without their 'wc-' prefix.
	 * @param   string       $order_type The parent's order type.
	 *
	 * @return  list<string>
	 */
	public function set_parent_statuses( array $statuses, string $order_type ): array {
		if ( OrderType::NAME !== $order_type ) {
			return $statuses;
		}

		return Options::get_bool( 'tiparna_qrwc_linked_orders_link_quotes' ) ? \array_map( OrderUtil::remove_status_prefix( ... ), \array_keys( OrderType::get_statuses() ) ) : array();
	}

	/**
	 * Sets what a new child of a quote is created with, so it is a new request in the quote's currency and has its addresses before it is announced.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $args  The creator's arguments.
	 * @param   \WC_Order            $order The parent.
	 *
	 * @return  array<string, mixed>
	 */
	public function create_child_as_quote( array $args, \WC_Order $order ): array {
		return $order instanceof \Tiparna_QRWC_Quote ? array(
			'status'          => OrderType::STATUS_REQUEST,
			'currency'        => $order->get_currency(),
			'billing'         => $order->get_address( 'billing' ),
			'shipping'        => $order->get_address( 'shipping' ),
			'create_function' => 'tiparna_qrwc_create_quote',
		) + $args : $args;
	}

	/**
	 * Names a quote's status, which WooCommerce knows on the quotes' screens alone, wherever a tree shows it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string        $name  The status's name.
	 * @param   \WP_Post_Type $type  The post type object of the order's type.
	 * @param   \WC_Order     $order The order.
	 *
	 * @return  string
	 */
	public function set_status_name( string $name, \WP_Post_Type $type, \WC_Order $order ): string {
		return OrderType::NAME === $type->name ? OrderType::get_statuses()[ "wc-{$order->get_status()}" ] ?? $name : $name;
	}

	/**
	 * Makes a quote created from an order a child of that order where the shop's setting allows it.
	 *
	 * For staff, Linked Orders' rules on who may create a child of which order apply, and a notice says why a quote is not linked. Code that runs without them, such as a job, links as through Linked Orders' own function, which leaves those rules to its caller.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 * @param   \WC_Order           $order The order.
	 *
	 * @return  void
	 */
	public function link_quote( \Tiparna_QRWC_Quote $quote, \WC_Order $order ): void {
		if ( ! Options::get_bool( 'tiparna_qrwc_linked_orders_quotes_as_children' ) ) {
			return;
		}

		$is_staff = current_user_can( 'edit_shop_orders' );
		$can_link = ! $is_staff || ( tiparna_lowc_get_order_node( $order )?->can_create_child() ?? false );
		$linked   = $can_link ? tiparna_lowc_link_orders( $order->get_id(), $quote->get_id() ) : new \WP_Error( 'tiparna_qrwc_no_child_allowed', __( 'The order cannot have a new linked child.', 'quote-requests-for-woocommerce' ) );
		$this->finish_link( $linked, $quote, $order );
	}

	/**
	 * Makes the order from an accepted quote a child of the order that the quote's tree begins with, where the shop's setting lets quotes be children of orders.
	 *
	 * Linked Orders' rules on who may create a child do not apply, since it is the customer who accepts.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order           $order The order.
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  void
	 */
	public function link_order( \WC_Order $order, \Tiparna_QRWC_Quote $quote ): void {
		$root = Options::get_bool( 'tiparna_qrwc_linked_orders_quotes_as_children' ) ? tiparna_lowc_get_root_order( $quote )?->get_order() : null;
		if ( ! \is_null( $root ) && ! $root instanceof \Tiparna_QRWC_Quote ) {
			$this->finish_link( tiparna_lowc_link_orders( $root->get_id(), $order->get_id() ), $order, $root );
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Reads the link into the child, or logs why there is none and tells staff.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   true|\WP_Error $linked Whether the two were linked, or why not.
	 * @param   \WC_Order      $child  The quote or the order that was to become the child.
	 * @param   \WC_Order      $order  The order that was to become the parent.
	 *
	 * @return  void
	 */
	protected function finish_link( true|\WP_Error $linked, \WC_Order $child, \WC_Order $order ): void {
		if ( ! is_wp_error( $linked ) ) {
			$child->read_meta_data( true ); // Linked Orders stored the link through an object of its own.
			return;
		}

		/* translators: 1: The quote's number. 2: The order's number. 3: Why they were not linked. */
		$message = $child instanceof \Tiparna_QRWC_Quote ? __( 'Quote #%1$s was not linked to order #%2$s: %3$s', 'quote-requests-for-woocommerce' )
			/* translators: 1: The new order's number. 2: The other order's number. 3: Why they were not linked. */
			: __( 'Order #%1$s was not linked to order #%2$s: %3$s', 'quote-requests-for-woocommerce' );
		$this->logger->error(
			'{type} {child} was not linked to order {order}: {reason}',
			array(
				'type'   => $child->get_type(),
				'child'  => $child->get_id(),
				'order'  => $order->get_id(),
				'reason' => $linked->get_error_message(),
			)
		);
		if ( current_user_can( 'edit_shop_orders' ) ) {
			$this->notices->add( new Notice( "not-linked-{$child->get_id()}", esc_html( \sprintf( $message, $child->get_order_number(), $order->get_order_number(), $linked->get_error_message() ) ) ) );
		}
	}

	// endregion
}
