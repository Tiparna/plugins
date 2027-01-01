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
	 * The customer at the addresses of the quote that this request becomes, or null where the session's customer counts.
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
	 * Constructor.
	 *
	 * It leaves out WooCommerce's own, whose hooks would store this cart as the customer's.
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

	/**
	 * Returns no package. With one, a pickup chosen for the customer's own cart would tax the request where the shop is.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<mixed>
	 */
	#[\Override]
	public function get_shipping_packages(): array {
		return array();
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
	 * Works out the totals again with the taxes of a quote's addresses. Where there is no shipping address, the billing address counts, and where the quote has none that counts, that of the session's customer.
	 *
	 * The quote's addresses stay out of the session, since the customer's own cart goes by those there.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Order $quote The quote.
	 *
	 * @return  void
	 */
	public function calculate_totals_for( \WC_Order $quote ): void {
		$own_customer   = WC()->customer;
		$this->customer = clone $own_customer;
		if ( '' !== $quote->get_billing_country() ) {
			// The shipping location too, since WooCommerce taxes an order without a shipping address by its billing address.
			$this->customer->set_location( $quote->get_billing_country(), $quote->get_billing_state(), $quote->get_billing_postcode(), $quote->get_billing_city() );
		}

		if ( '' !== $quote->get_shipping_country() ) {
			$this->customer->set_shipping_location( $quote->get_shipping_country(), $quote->get_shipping_state(), $quote->get_shipping_postcode(), $quote->get_shipping_city() );
		}

		WC()->customer = $this->customer; // Plugins that exempt a customer go by this one, as does WooCommerce for the tax on a discount.
		try {
			$this->calculate_totals();
		} finally {
			WC()->customer = $own_customer;
		}
	}

	/**
	 * Returns whether a product of a cart is only a part of another one, such as a product in a bundle.
	 *
	 * The rules for requests do not ask a part itself, and a customer cannot take it out alone.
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
	 * Returns a fingerprint of the products, their quantities, the total and the currency, by which the plugin notices that a request has changed since the customer saw it.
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
