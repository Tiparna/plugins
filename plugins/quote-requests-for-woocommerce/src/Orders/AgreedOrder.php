<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Orders;

\defined( 'ABSPATH' ) || exit;

/**
 * The order of an accepted quote while the customer pays it through WooCommerce's Store API, which works out taxes, coupons and totals again by the settings of the day.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class AgreedOrder extends \WC_Order {
	// region INHERITED METHODS

	/**
	 * Returns the total the customer agreed to and changes no amount.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   bool $and_taxes Optional. Whether the taxes would be worked out too. Default is true.
	 *
	 * @return  float
	 */
	#[\Override]
	public function calculate_totals( $and_taxes = true ): float {
		return (float) $this->get_total( 'edit' );
	}

	/**
	 * Leaves the discounts as the customer agreed to them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	#[\Override]
	public function recalculate_coupons(): void {}

	/**
	 * Keeps a coupon, also one that was used up since the quote was made, and returns that none was removed.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $code The coupon's code.
	 *
	 * @return  bool
	 */
	#[\Override]
	public function remove_coupon( $code ): bool {
		return false;
	}

	// endregion
}
