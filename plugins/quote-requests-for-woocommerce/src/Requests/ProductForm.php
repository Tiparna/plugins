<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows the form of a product that can only be requested, without WooCommerce's button, or says why there is none.
 *
 * WooCommerce prints no form for a product it does not sell, so the plugin lifts that refusal while the form is made and takes the button for the cart out of it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class ProductForm implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * WooCommerce's newer block for a product's form.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string BLOCK = 'woocommerce/add-to-cart-with-options';

	/**
	 * The forms being made, the newest last: each product, whether its form is only for requests, and the product the page showed before.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<array{product: \WC_Product|null, is_lifted: bool, previous: mixed}>
	 */
	protected array $forms = array();

	// endregion

	// region INHERITED METHODS

	/**
	 * Hooks the plugin around WooCommerce's forms.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	#[\Override]
	public function register_hooks(): void {
		foreach ( array( ...Safeguards::TYPES, 'variation' ) as $type ) { // WooCommerce's older form block prints a single variation by a name of its own.
			add_action( "woocommerce_{$type}_add_to_cart", array( $this, 'open_form' ), \PHP_INT_MIN );
			add_action( "woocommerce_{$type}_add_to_cart", array( $this, 'close_form' ), \PHP_INT_MAX );
		}

		add_filter( 'render_block_context', array( $this, 'open_block' ), \PHP_INT_MAX, 2 );
		add_filter( 'render_block_' . self::BLOCK, array( $this, 'close_block' ), 5 ); // Before RequestButton adds its button.

		// In the background, WooCommerce looks up a variation, and Composite Products what a customer can choose.
		foreach ( array( 'get_variation', 'woocommerce_show_composited_product', 'woocommerce_show_component_options' ) as $call ) {
			add_action( "wc_ajax_$call", array( $this, 'lift_for_lookup' ), -1 ); // Before Product Bundles, which drops the name of its bundle.
		}

		// The parts of a bundle or composite go through the checks customers meet when staff put one in an order.
		foreach ( array( 'add_order_item', 'configure_bundle_order_item', 'edit_bundle_in_order', 'configure_composite_order_item', 'edit_composite_in_order', 'get_composited_product_data' ) as $call ) {
			add_action( "wp_ajax_woocommerce_$call", array( $this, 'lift_for_staff' ), 0 );
		}
	}

	// endregion

	// region HOOKS

	/**
	 * Begins the classic form of a product.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  mixed $product The product the page shows.
	 *
	 * @return  void
	 */
	public function open_form(): void {
		global $product;

		$this->open( $product instanceof \WC_Product ? $product : null );
		\ob_start();
	}

	/**
	 * Prints the classic form of a product.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function close_form(): void {
		if ( array() !== $this->forms ) {
			echo $this->close( (string) \ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's own form.
		}
	}

	/**
	 * Begins the form of WooCommerce's newer block.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $context The block's context.
	 * @param   array<string, mixed> $block   The block.
	 *
	 * @return  array<string, mixed>
	 */
	public function open_block( array $context, array $block ): array {
		if ( self::BLOCK === $block['blockName'] ) {
			$product = wc_get_product( $context['postId'] ?? 0 );
			$this->open( $product instanceof \WC_Product ? $product : null );
		}

		return $context;
	}

	/**
	 * Returns the form of WooCommerce's newer block.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $html The form.
	 *
	 * @return  string
	 */
	public function close_block( string $html ): string {
		return $this->close( $html );
	}

	/**
	 * Lets a form look up in the background what belongs to a product that can only be requested, such as one of many variations.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function lift_for_lookup(): void {
		// phpcs:ignore WordPress.Security -- WooCommerce asks for no nonce either, nothing is stored, and only a whole number gets any further.
		$id      = doing_action( 'wc_ajax_get_variation' ) ? ( (array) ( $_POST['custom_data'] ?? array() ) )['bundle_id'] ?? $_POST['product_id'] ?? '' : $_POST['composite_id'] ?? '';
		$product = wc_get_product( \filter_var( $id, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0 );
		if ( $product instanceof \WC_Product && self::is_only_requested( $product ) ) {
			RequestRules::lift_for( $product ); // Until the answer ends the request.
		}
	}

	/**
	 * Lets staff choose the parts of a bundle or composite in a quote or an order, also those the shop sells only by quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function lift_for_staff(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return; // WordPress runs these calls for every customer who is logged in, and Composite Products shows them a part with its price.
		}

		Safeguards::lift(
			array(
				'priceless' => true,
				'prices'    => true,
			)
		); // Until the answer ends the request.
	}

	// endregion

	// region HELPERS

	/**
	 * Begins a form, and lifts what keeps WooCommerce from making it where the product can only be requested.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product|null $product The product.
	 *
	 * @return  void
	 */
	protected function open( ?\WC_Product $product ): void {
		$is_inner      = ! \is_null( Safeguards::get_lift() ); // The newer block makes the form of a bundle or composite by the classic way.
		$is_lifted     = ! $is_inner && ! \is_null( $product ) && self::is_only_requested( $product );
		$this->forms[] = array(
			'product'   => $is_inner ? null : $product,
			'is_lifted' => $is_lifted,
			'previous'  => $GLOBALS['product'] ?? null,
		);

		if ( $is_lifted ) {
			RequestRules::lift_for( $product );
			$GLOBALS['product'] = RequestRules::read_again( $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own global, which its form reads.
		}
	}

	/**
	 * Ends a form.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $html The form as WooCommerce made it.
	 *
	 * @return  string
	 */
	protected function close( string $html ): string {
		list( 'product' => $product, 'is_lifted' => $is_lifted, 'previous' => $previous ) = \array_pop( $this->forms ) ?? array(
			'product'   => null,
			'is_lifted' => false,
			'previous'  => null,
		);
		if ( $is_lifted ) {
			Safeguards::restore();
			$GLOBALS['product'] = $previous; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own global.
			return (string) \preg_replace( '#<button\b[^>]*\bsingle_add_to_cart_button\b.*?</button>#s', '', $html );
		}

		return \is_null( $product ) || ! Safeguards::is_buying_off( $product ) ? $html : self::get_refusal( $product );
	}

	/**
	 * Returns whether a customer can request a product that the shop does not sell them directly.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  bool
	 */
	protected static function is_only_requested( \WC_Product $product ): bool {
		return ! ( $product->is_purchasable() && $product->is_in_stock() ) && RequestButton::can_show( $product );
	}

	/**
	 * Returns what a customer reads who can neither buy nor request a product.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  string
	 */
	protected static function get_refusal( \WC_Product $product ): string {
		$text = esc_html__( 'This product cannot be bought online. Please contact us if you are interested in it.', 'quote-requests-for-woocommerce' );
		if ( RequestRules::needs_login( $product ) ) {
			/* translators: %s: the address of the page to log in */
			$text = \sprintf( __( 'This product cannot be bought online. Please <a href="%s">log in</a> to request a quote for it.', 'quote-requests-for-woocommerce' ), esc_url( wc_get_page_permalink( 'myaccount' ) ) );
		}

		return wc_get_stock_html( $product ) . '<p class="tiparna-quote-requests-refusal">' . wp_kses_post( $text ) . '</p>';
	}

	// endregion
}
