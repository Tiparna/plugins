<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Options;

\defined( 'ABSPATH' ) || exit;

/**
 * Keeps the products a customer wants a quote for in WooCommerce's session, and puts them in the place of the customer's own cart while something works on them.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class RequestList {
	// region FIELDS AND CONSTANTS

	/**
	 * The session's key for the products.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SESSION_KEY = 'tiparna_qrwc_request';

	/**
	 * What the customer's own cart does on WooCommerce's hooks and must not do for a request, by hook, method and priority. WooCommerce would otherwise drop the coupons of that cart which do not fit the requested products.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<array{string, string, int}>
	 */
	protected const array CART_HOOKS = array(
		array( 'woocommerce_add_to_cart', 'calculate_totals', 20 ),
		array( 'woocommerce_cart_item_removed', 'calculate_totals', 20 ),
		array( 'woocommerce_check_cart_items', 'check_cart_items', 1 ),
		array( 'woocommerce_check_cart_items', 'check_cart_coupons', 1 ),
	);

	/**
	 * The customer's own cart while a request is open.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     \WC_Cart|null
	 */
	protected ?\WC_Cart $own_cart = null;

	// endregion

	// region METHODS

	/**
	 * Puts the customer's request in the place of their own cart and returns it, without the products they can no longer request. Call close() afterwards, also after an exception.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  RequestCart
	 */
	public function open(): RequestCart {
		$this->own_cart = WC()->cart;
		$this->own_cart->get_cart(); // Loads the cart if nothing has yet, since WooCommerce loads only the first one that is asked.
		foreach ( self::CART_HOOKS as list( $hook, $method, $priority ) ) {
			remove_action( $hook, array( $this->own_cart, $method ), $priority );
		}

		$cart      = new RequestCart();
		WC()->cart = $cart;
		$this->load( $cart );

		return $cart;
	}

	/**
	 * Stores the request and puts the customer's own cart back.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function close(): void {
		if ( \is_null( $this->own_cart ) ) {
			return;
		}

		$items = ( new \WC_Cart_Session( WC()->cart ) )->get_cart_for_session();
		WC()->session->set( self::SESSION_KEY, array() === $items ? null : $items );
		if ( array() !== $items && WC()->session instanceof \WC_Session_Handler && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true ); // WooCommerce does this for a visitor only once something is in the cart.
		}

		WC()->cart = $this->own_cart;
		foreach ( self::CART_HOOKS as list( $hook, $method, $priority ) ) {
			add_action( $hook, array( $this->own_cart, $method ), $priority, 0 );
		}

		$this->own_cart = null;
	}

	// endregion

	// region HELPERS

	/**
	 * Fills the cart from the session, as WooCommerce fills the customer's own, and tells the customer which products they can no longer request.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   RequestCart $cart The cart.
	 *
	 * @return  void
	 */
	protected function load( RequestCart $cart ): void {
		$items = array();
		foreach ( \array_filter( (array) WC()->session->get( self::SESSION_KEY, array() ), 'is_array' ) as $key => $values ) {
			$product = wc_get_product( 0 === $values['variation_id'] ? $values['product_id'] : $values['variation_id'] );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			/**
			 * Filters whether an item of a request is only a part of another one, such as a product in a bundle, so that it is neither asked whether it can be requested nor changed or taken out by itself.
			 *
			 * @since   2.0.0
			 * @version 2.0.0
			 *
			 * @param   bool         $is_part Whether it is a part.
			 * @param   array<mixed> $values  The item as WooCommerce's cart holds it.
			 */
			$can = (bool) apply_filters( 'quote_requests_for_woocommerce/request/is_part', false, $values ) || RequestRules::can_request_product( $product, get_current_user_id() );
			if ( ! $can || ! (bool) apply_filters( 'woocommerce_cart_item_is_purchasable', $product->is_purchasable(), $key, $values, $product ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
				wc_add_notice( Options::get_removed_message( $product->get_name() ), 'notice' );
			} elseif ( isset( $values['data_hash'] ) && wc_get_cart_item_data_hash( $product ) !== $values['data_hash'] ) { // Bundles store none for their parts.
				/* translators: 1: product name, 2: the product's address */
				wc_add_notice( \sprintf( __( '%1$s has been removed from your quote request because it has changed since. You can add it again <a href="%2$s">on its page</a>.', 'quote-requests-for-woocommerce' ), $product->get_name(), esc_url( $product->get_permalink() ) ), 'notice' );
			} else {
				$items[ $key ] = apply_filters( 'woocommerce_get_cart_item_from_session', array( 'data' => $product ) + $values, $values, $key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
				$cart->set_cart_contents( $items ); // After each item, since a part looks for its container in the cart.
			}
		}

		if ( array() !== $items ) {
			$cart->set_cart_contents( (array) apply_filters( 'woocommerce_cart_contents_changed', $items ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
		}

		do_action( 'woocommerce_cart_loaded_from_session', $cart ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own action, on which bundles drop parts without their container.
	}

	// endregion
}
