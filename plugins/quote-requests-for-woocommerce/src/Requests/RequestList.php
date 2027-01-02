<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Safeguards;

\defined( 'ABSPATH' ) || exit;

/**
 * Keeps the requested products in WooCommerce's session, and puts them in the place of the customer's own cart while something works on them.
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
	 * The session's key for the address of the quote that the customer's last request became, with the fingerprint of its products, until they request something else. The address keeps the quote's key as it was then, so sending again never tells the key of a quote whose email address the shop has changed since.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string SENT_KEY = 'tiparna_qrwc_sent_request';

	/**
	 * The hooks that the customer's own cart leaves while the request stands in its place, each with the cart's method and the priority.
	 *
	 * WooCommerce would otherwise drop the coupons of that cart which do not fit the requested products.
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
	 * @param   bool $with_prices Whether the code that runs in between gets hidden prices too. Other plugins read a cart as it fills, and the session keeps what WooCommerce worked out from it.
	 *
	 * @return  RequestCart
	 */
	public function open( bool $with_prices = false ): RequestCart {
		$this->own_cart = WC()->cart;
		$this->own_cart->get_cart(); // Loads the cart if nothing has yet, since WooCommerce loads only the first one that is asked.
		foreach ( self::CART_HOOKS as list( $hook, $method, $priority ) ) {
			remove_action( $hook, array( $this->own_cart, $method ), $priority );
		}

		Safeguards::lift(
			array(
				'priceless' => true,
				'prices'    => $with_prices,
			)
		);

		$cart      = new RequestCart();
		WC()->cart = $cart;
		$this->load( $cart );

		return $cart;
	}

	/**
	 * Stores the request where its products or quantities have changed, and puts the customer's own cart back. Where nothing has changed it stores nothing, since another tab can have added a product meanwhile.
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

		$items  = (array) WC()->cart->get_cart_for_session();
		$stored = (array) WC()->session->get( self::SESSION_KEY, array() );
		if ( \array_column( $items, 'quantity', 'key' ) !== \array_column( $stored, 'quantity', 'key' ) ) {
			WC()->session->set( self::SESSION_KEY, array() === $items ? null : $items );
			WC()->session->set( self::SENT_KEY, null );
		}

		if ( array() !== $items && WC()->session instanceof \WC_Session_Handler && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true ); // WooCommerce does this for a visitor only once something is in the cart.
		}

		Safeguards::restore();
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
				wc_add_notice( __( 'A product has been removed from your quote request because it no longer exists.', 'quote-requests-for-woocommerce' ), 'notice' );
				continue;
			}

			$can = RequestCart::is_part( $values ) || RequestRules::can_request_product( $product, get_current_user_id() );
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
