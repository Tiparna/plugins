<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Quotes;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Decides who may see and answer a quote, and keeps the customers' pages of WooCommerce, which open an order by its number and key, from opening one.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Permissions implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'map_meta_cap', array( $this, 'deny_capability' ), 10, 4 );
		add_filter( 'woocommerce_thankyou_order_id', array( $this, 'hide_quote' ) );
		add_filter( 'woocommerce_shortcode_order_tracking_order_id', array( $this, 'hide_quote' ), \PHP_INT_MAX ); // After the plugins that turn an order's number into its id.
		add_action( 'template_redirect', array( $this, 'hide_quote_from_blocks' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'hide_quote_from_store_api' ), 10, 3 );
	}

	// endregion

	// region METHODS

	/**
	 * Returns how far the current visitor may go with a quote.
	 *
	 * An account's quote needs its login for everything but a look at the offer. The number and the email address only show an offer, since both can be guessed or known to others.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote|null $quote The quote, or null where there is none.
	 * @param   string                   $key   Optional. The key the visitor has. Default is none.
	 * @param   string                   $email Optional. The email address the visitor entered. Default is none.
	 *
	 * @return  QuoteAccess
	 */
	public static function get_access( ?\Tiparna_QRWC_Quote $quote, string $key = '', string $email = '' ): QuoteAccess {
		if ( \is_null( $quote ) || ! $quote->is_visible_to_customer() ) {
			return QuoteAccess::None;
		}

		$customer_id = $quote->get_customer_id();
		return match ( true ) {
			0 !== $customer_id && get_current_user_id() === $customer_id => QuoteAccess::Full,
			'' !== $key && $quote->key_is_valid( $key ) => 0 === $customer_id ? QuoteAccess::Full : QuoteAccess::LoginToAnswer,
			'' !== $email && \hash_equals( \strtolower( $quote->get_billing_email() ), \strtolower( $email ) ) => 0 === $customer_id ? QuoteAccess::LinkToAnswer : QuoteAccess::LoginToSee,
			default => QuoteAccess::None,
		};
	}

	/**
	 * Returns whether the current user may create orders and quotes, by the rights WooCommerce asks for before it opens the editor of a new one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public static function can_create_orders(): bool {
		return current_user_can( 'publish_shop_orders' ) || current_user_can( 'manage_woocommerce' );
	}

	// endregion

	// region HOOKS

	/**
	 * Denies everyone what WooCommerce lets an order's customer do with it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<string> $capabilities The capabilities the user needs.
	 * @param   string       $capability   The capability that is asked for.
	 * @param   int          $user_id      The user's id.
	 * @param   array<mixed> $args         What it is asked for, the order's id first.
	 *
	 * @return  list<string>
	 */
	public function deny_capability( array $capabilities, string $capability, int $user_id, array $args ): array {
		return \in_array( $capability, array( 'view_order', 'pay_for_order', 'order_again', 'cancel_order' ), true ) && ! \is_null( OrderType::get_quote( $args[0] ?? 0 ) ) ? array( 'do_not_allow' ) : $capabilities;
	}

	/**
	 * Replaces a quote's id with none where WooCommerce looks up the order to show.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $order_id The order's id.
	 *
	 * @return  mixed
	 */
	public function hide_quote( mixed $order_id ): mixed {
		return \is_null( OrderType::get_quote( $order_id ) ) ? $order_id : 0;
	}

	/**
	 * Takes a quote's id from the request for WooCommerce's page of a received order, whose blocks read it without a filter.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function hide_quote_from_blocks(): void {
		$order_id = get_query_var( 'order-received' );
		if ( ! \is_null( OrderType::get_quote( absint( \is_scalar( $order_id ) ? $order_id : 0 ) ) ) ) { // The blocks read the id this way too.
			set_query_var( 'order-received', 0 );
		}
	}

	/**
	 * Answers WooCommerce's Store API, which reads and pays an order by its key, as for an order that is not there.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @template TResponse
	 *
	 * @param   TResponse                              $response The answer so far.
	 * @param   array<mixed>                           $handler  The route's handler.
	 * @param   \WP_REST_Request<array<string, mixed>> $request  The request.
	 *
	 * @return  TResponse|\WP_Error
	 */
	public function hide_quote_from_store_api( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		if ( 1 !== \preg_match( '~^/wc/store(/v\d+)?/(order|checkout)/~i', $request->get_route() ) || \is_null( OrderType::get_quote( absint( \is_scalar( $request['id'] ) ? $request['id'] : 0 ) ) ) ) { // As WordPress finds the route and WooCommerce reads the id.
			return $response;
		}

		return new \WP_Error( 'woocommerce_rest_invalid_order', __( 'Invalid order ID.', 'woocommerce' ), array( 'status' => 404 ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own answer for an order that does not exist.
	}

	// endregion
}
