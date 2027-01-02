<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Integrations;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Requests\RequestRules;
use Tiparna\QuoteRequests\Safeguards;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Lets staff configure a bundle of WooCommerce Product Bundles in a quote as in an order, and keeps its parts together on a customer's request.
 *
 * That plugin registers its script on every admin screen and loads it on a fixed list of them.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class ProductBundles implements ComponentInterface, ConditionalComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public static function should_load(): bool {
		return \function_exists( 'wc_pb_maybe_is_bundled_cart_item' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_filter( 'quote_requests_for_woocommerce/request/is_part', array( $this, 'find_part' ), 10, 2 );
		add_filter( 'woocommerce_bundled_item_hash', array( $this, 'tell_lifts_apart' ) );
		add_filter( 'woocommerce_bundle_empty_price_html', array( $this, 'show_price' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_order_script' ), 20 ); // After that plugin registers it.
	}

	// endregion

	// region HOOKS

	/**
	 * Names the products in a bundle on a customer's request, which come and go with it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool         $is_part Whether the product is already known to be a part of another one.
	 * @param   array<mixed> $item    The product as WooCommerce's cart holds it.
	 *
	 * @return  bool
	 */
	public function find_part( bool $is_part, array $item ): bool {
		return $is_part || wc_pb_maybe_is_bundled_cart_item( $item );
	}

	/**
	 * Has the parts of a bundle that can only be requested judged anew for its form, since that plugin keeps its first answer about them under this key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $hash What tells the key apart from others.
	 *
	 * @return  array<mixed>
	 */
	public function tell_lifts_apart( array $hash ): array {
		return array( ...$hash, Safeguards::get_lift() );
	}

	/**
	 * Shows the price of a bundle that can only be requested, or the shop's text where it is hidden, since that plugin shows none of a bundle that cannot be bought.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $html   What the bundle shows in place of a price.
	 * @param   \WC_Product $bundle The bundle.
	 *
	 * @return  string
	 */
	public function show_price( string $html, \WC_Product $bundle ): string {
		if ( ! \is_null( Safeguards::get_lift() ) || ! Safeguards::is_requestable( $bundle ) ) {
			return $html;
		}

		RequestRules::lift_for( $bundle );
		try {
			return RequestRules::read_again( $bundle )->get_price_html();
		} finally {
			Safeguards::restore();
		}
	}

	/**
	 * Loads the script and its style in the quotes' editor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function enqueue_order_script(): void {
		if ( wc_get_page_screen_id( OrderType::NAME ) !== get_current_screen()?->id ) {
			return;
		}

		wp_enqueue_style( 'wc-pb-admin-edit-order-css' );
		wp_enqueue_script( 'wc-pb-admin-order-panel' );
		wp_localize_script(
			'wc-pb-admin-order-panel',
			'wc_bundles_admin_order_params',
			array(
				'edit_bundle_nonce'     => wp_create_nonce( 'wc_bundles_edit_bundle' ),
				'i18n_configure'        => __( 'Configure', 'quote-requests-for-woocommerce' ),
				'i18n_edit'             => __( 'Edit', 'quote-requests-for-woocommerce' ),
				'i18n_form_error'       => __( 'The form could not be opened. Please reload the page and try again.', 'quote-requests-for-woocommerce' ),
				'i18n_validation_error' => __( 'The configuration could not be checked. Please reload the page and try again.', 'quote-requests-for-woocommerce' ),
			)
		);

		if ( \method_exists( 'WC_PB_Admin', 'admin_variation_template' ) ) { // @phpstan-ignore function.alreadyNarrowedType (That plugin has the template since its version 8.7.0.)
			add_action( 'admin_footer', array( 'WC_PB_Admin', 'admin_variation_template' ) );
		}
	}

	// endregion
}
