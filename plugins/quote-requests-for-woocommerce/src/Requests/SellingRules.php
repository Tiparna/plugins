<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Admin\RequestSettings;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Settings;

\defined( 'ABSPATH' ) || exit;

/**
 * Answers WooCommerce's questions about products that are only requested: as if they could be bought while the plugin has lifted its safeguards, and with a text in place of a hidden price.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class SellingRules implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * Hooks the answers.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	#[\Override]
	public function register_hooks(): void {
		// Before other plugins, so that what they refuse stays refused.
		add_filter( 'woocommerce_is_purchasable', array( $this, 'allow_without_price' ), 1, 2 );
		add_filter( 'woocommerce_variation_is_visible', array( $this, 'show_without_price' ), 1, 2 );
		add_filter( 'woocommerce_product_is_in_stock', array( $this, 'allow_out_of_stock' ), 1, 2 );
		add_filter( 'woocommerce_product_backorders_allowed', array( $this, 'allow_more_than_in_stock' ), 1, 3 );

		add_filter( 'woocommerce_get_availability', array( $this, 'get_true_availability' ), 10, 2 );
		add_filter( 'woocommerce_get_price_html', array( $this, 'get_price_text' ), \PHP_INT_MAX, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'leave_out_order_again' ), 1 );
		add_filter( 'woocommerce_paypal_payments_product_supports_payment_request_button', array( $this, 'leave_out_paypal' ), 10, 2 );
		foreach ( array( 'bundles', 'composite' ) as $type ) {
			add_filter( "woocommerce_{$type}_update_price_meta", array( $this, 'keep_stored_price' ) );
		}

		add_action( 'woocommerce_update_options_' . Settings::TAB . '_' . RequestSettings::SECTION, 'wc_delete_product_transients', 10, 0 ); // WooCommerce keeps the lowest and highest price of its filters.
	}

	// endregion

	// region HOOKS

	/**
	 * Lets a product without a visible price count as one that can be bought.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool        $is_purchasable Whether it can be bought.
	 * @param   \WC_Product $product        The product.
	 *
	 * @return  bool
	 */
	public function allow_without_price( bool $is_purchasable, \WC_Product $product ): bool {
		return $is_purchasable || ( self::is_lifted_without_price() && '' === $product->get_price() && $product->exists() && $product->is_viewable() );
	}

	/**
	 * Lets a variation without a visible price be chosen.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool $is_visible   Whether it can be chosen.
	 * @param   int  $variation_id The variation's id.
	 *
	 * @return  bool
	 */
	public function show_without_price( bool $is_visible, int $variation_id ): bool {
		return $is_visible || ( self::is_lifted_without_price() && 'publish' === get_post_status( $variation_id ) );
	}

	/**
	 * Lets a product count as in stock where it can be requested without.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool        $is_in_stock Whether it is in stock.
	 * @param   \WC_Product $product     The product.
	 *
	 * @return  bool
	 */
	public function allow_out_of_stock( bool $is_in_stock, \WC_Product $product ): bool {
		return $is_in_stock || ( ! \is_null( Safeguards::get_lift() ) && RequestRules::allows_out_of_stock( $product ) );
	}

	/**
	 * Lets more of a product be requested than there is in stock where it can be requested without.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool        $is_allowed Whether more can be ordered than there is in stock.
	 * @param   int         $product_id The product's id.
	 * @param   \WC_Product $product    The product.
	 *
	 * @return  bool
	 */
	public function allow_more_than_in_stock( bool $is_allowed, int $product_id, \WC_Product $product ): bool {
		return $this->allow_out_of_stock( $is_allowed, $product );
	}

	/**
	 * Keeps telling customers that a product is not in stock while it can be requested all the same.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $availability The text on the stock and its class.
	 * @param   \WC_Product           $product      The product.
	 *
	 * @return  array<string, string>
	 */
	public function get_true_availability( array $availability, \WC_Product $product ): array {
		if ( \is_null( Safeguards::get_lift() ) || ! RequestRules::allows_out_of_stock( $product ) ) {
			return $availability;
		}

		Safeguards::lift( null );
		try {
			return $product->get_availability(); // @phpstan-ignore return.type (WooCommerce documents no type for what it filters.)
		} finally {
			Safeguards::restore();
		}
	}

	/**
	 * Returns the shop's text where a product's price is hidden. WooCommerce works out what a grouped product shows from its parts, without the hidden ones.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $html    The price.
	 * @param   \WC_Product $product The product.
	 *
	 * @return  string
	 */
	public function get_price_text( string $html, \WC_Product $product ): string {
		return ! $product->is_type( 'grouped' ) && Safeguards::hides_price( $product ) ? \sprintf( '<span class="tiparna-quote-requests-hidden-price">%s</span>', esc_html( Options::get_hidden_price_text() ) ) : $html;
	}

	/**
	 * Takes WooCommerce's button to order again from an order whose products are all sold only by quote, where it would empty the cart and put nothing in.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $order The order.
	 *
	 * @return  void
	 */
	public function leave_out_order_again( \WC_Order $order ): void {
		$products = \array_map( static fn ( \WC_Order_Item $item ): mixed => $item instanceof \WC_Order_Item_Product ? $item->get_product() : null, $order->get_items() );
		if ( array() !== $products && \array_all( $products, static fn ( mixed $product ): bool => $product instanceof \WC_Product && Safeguards::is_buying_off( $product ) ) ) {
			remove_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
		}
	}

	/**
	 * Leaves PayPal's button, and its line on paying later, out of the form of a product sold only by quote or without a price, since PayPal Payments does not ask whether a product can be bought.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool        $is_supported Whether the button shows.
	 * @param   \WC_Product $product      The product.
	 *
	 * @return  bool
	 */
	public function leave_out_paypal( bool $is_supported, \WC_Product $product ): bool {
		return $is_supported && ! Safeguards::is_buying_off( $product ) && RequestRules::shows_price( $product );
	}

	/**
	 * Keeps the plugins for bundles and composites from storing a price while something is lifted. They add up the parts a customer can have, and WooCommerce's price filters read the sum, which would then hold hidden prices.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool $should_store Whether to store it.
	 *
	 * @return  bool
	 */
	public function keep_stored_price( bool $should_store ): bool {
		return $should_store && \is_null( Safeguards::get_lift() );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether products without a visible price count as purchasable at the moment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected static function is_lifted_without_price(): bool {
		return Safeguards::get_lift()['priceless'] ?? false;
	}

	// endregion
}
