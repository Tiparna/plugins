<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Integrations;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Has WooCommerce Sequential Order Numbers Pro before 1.21.7 number a linked child when it is created. Later versions number every new order themselves.
 *
 * @since   2.0.0
 * @version 2.1.0
 */
final class SequentialOrderNumbersPro implements ComponentInterface, ConditionalComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 */
	#[\Override]
	public static function should_load(): bool {
		return \function_exists( 'wc_seq_order_number_pro' ) && \version_compare( wc_seq_order_number_pro()->get_version(), '1.21.7', '<' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'linked_orders_for_woocommerce/linked_order/created', array( $this, 'set_order_number' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Gives a linked child its sequential number before it is saved.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $child The linked child.
	 *
	 * @return  void
	 */
	public function set_order_number( \WC_Order $child ): void {
		wc_seq_order_number_pro()->set_sequential_order_number( $child );
	}

	// endregion
}
