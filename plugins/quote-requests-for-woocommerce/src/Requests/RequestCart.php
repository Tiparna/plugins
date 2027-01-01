<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the products a customer wants a quote for, as a WooCommerce cart beside the customer's own, so that what other plugins do with a cart works for it too.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type Item array{key: string, data: \WC_Product, quantity: int|float, ...}
 */
final class RequestCart extends \WC_Cart {
	// region FIELDS AND CONSTANTS

	/**
	 * The customer with the shipping address entered for this request, or null where the session's customer counts.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     \WC_Customer|null
	 */
	protected ?\WC_Customer $customer = null;

	// endregion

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
	 * Returns the customer whose address and exemption the taxes follow.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  \WC_Customer
	 */
	#[\Override]
	public function get_customer(): \WC_Customer {
		return $this->customer ?? WC()->customer;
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

	// region METHODS

	/**
	 * Returns the products by their key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, array<string, mixed>>
	 *
	 * @phpstan-return array<string, Item>
	 */
	public function get_products(): array {
		return $this->get_cart(); // @phpstan-ignore return.type (WooCommerce documents no type for what a cart holds.)
	}

	/**
	 * Works out the totals with the taxes of a shipping address, which stays out of the session, since the customer's own cart goes by the one there.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $country  The country's code.
	 * @param   string $state    The state's code or name.
	 * @param   string $postcode The postcode.
	 * @param   string $city     The city.
	 *
	 * @return  void
	 */
	public function ship_to( string $country, string $state, string $postcode, string $city ): void {
		$this->customer = clone WC()->customer;
		$this->customer->set_shipping_location( $country, $state, $postcode, $city );
		$this->calculate_totals();
	}

	/**
	 * Returns whether a product of a cart is only a part of another one, such as a product in a bundle, so that it is neither asked whether it can be requested nor taken out by itself.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<mixed> $item The product as WooCommerce's cart holds it.
	 *
	 * @return  bool
	 */
	public static function is_part( array $item ): bool {
		/**
		 * Filters whether a requested product is only a part of another one, such as a product in a bundle.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   bool         $is_part Whether it is a part.
		 * @param   array<mixed> $item    The product as WooCommerce's cart holds it.
		 */
		return (bool) apply_filters( 'quote_requests_for_woocommerce/request/is_part', false, $item );
	}

	/**
	 * Returns a fingerprint of the products, their quantities and the total, by which a request that changed since the customer saw it is told from one that did not.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_hash(): string {
		return \md5( (string) wp_json_encode( array( \array_column( $this->get_products(), 'quantity', 'key' ), $this->get_total( 'edit' ), get_woocommerce_currency() ) ) );
	}

	// endregion
}
