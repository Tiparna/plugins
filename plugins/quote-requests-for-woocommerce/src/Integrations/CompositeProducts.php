<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Integrations;

use Tiparna\QuoteRequests\AdminScreens;
use Tiparna\QuoteRequests\OrderType;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Lets staff configure a composite of WooCommerce Composite Products in a quote as in an order.
 *
 * That plugin registers its script on every admin screen and loads it on a fixed list of them.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CompositeProducts implements ComponentInterface, ConditionalComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public static function should_load(): bool {
		return \class_exists( 'WC_CP_Admin' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_order_script' ), 20 ); // After that plugin registers it.
	}

	// endregion

	// region HOOKS

	/**
	 * Loads the script and its style on the quotes' screens.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function enqueue_order_script(): void {
		if ( get_current_screen()?->id !== ( AdminScreens::get_screen_ids( OrderType::NAME )['editor'] ?? null ) ) {
			return;
		}

		wp_enqueue_style( 'wc-composite-edit-order-css' );
		wp_enqueue_script( 'wc-composite-admin-order-panel' );
		wp_localize_script(
			'wc-composite-admin-order-panel',
			'wc_composite_admin_order_params',
			array(
				'edit_composite_nonce'           => wp_create_nonce( 'wc_bto_edit_composite' ),
				'i18n_configure'                 => __( 'Configure', 'quote-requests-for-woocommerce' ),
				'i18n_edit'                      => __( 'Edit', 'quote-requests-for-woocommerce' ),
				'i18n_form_error'                => __( 'The form could not be opened. Please reload the page and try again.', 'quote-requests-for-woocommerce' ),
				'i18n_validation_error'          => __( 'The configuration could not be checked. Please reload the page and try again.', 'quote-requests-for-woocommerce' ),
				'i18n_selection_request_timeout' => __( 'The selection could not be updated. Please reload the page and try again.', 'quote-requests-for-woocommerce' ),
			)
		);
	}

	// endregion
}
