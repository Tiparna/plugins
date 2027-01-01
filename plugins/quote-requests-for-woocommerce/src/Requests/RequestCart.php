<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the products a customer wants a quote for, as a WooCommerce cart beside the customer's own, so that what other plugins do with a cart works for it too.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class RequestCart extends \WC_Cart {
	// region MAGIC METHODS

	/**
	 * Constructor, which leaves out WooCommerce's hooks, since they would store this cart as the customer's own.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @phpstan-ignore constructor.missingParentCall (WooCommerce's constructor registers the hooks.)
	 */
	public function __construct() {
		$this->session  = new \WC_Cart_Session( $this );
		$this->fees_api = new \WC_Cart_Fees();
	}

	// endregion

	// region INHERITED METHODS

	/**
	 * Works out the totals. For an empty cart, WooCommerce would also clear the session of the customer's own cart.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	#[\Override]
	public function calculate_totals(): void {
		if ( $this->is_empty() ) {
			$this->set_totals();
			return;
		}

		parent::calculate_totals();
	}

	/**
	 * Returns that nothing is shipped yet, since the shop names the shipping costs in its quote and the chosen shipping method belongs to the customer's own cart.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	#[\Override]
	public function needs_shipping(): bool {
		return false;
	}

	// endregion
}
