<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Options;

\defined( 'ABSPATH' ) || exit;

/**
 * Says which products the customers can request a quote for, and which customers.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class RequestRules {
	// region FIELDS AND CONSTANTS

	/**
	 * The types of products that can be requested.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<string>
	 */
	protected const array TYPES = array( 'simple', 'variable', 'bundle', 'composite' );

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Returns whether a customer can request a quote for a product, whatever its stock.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 * @param   int         $user_id The customer's id, or 0 for a visitor who is not logged in.
	 *
	 * @return  bool
	 */
	public static function can_request_product( \WC_Product $product, int $user_id ): bool {
		if ( ! Options::get_bool( 'tiparna_qrwc_requests_enabled' ) ) {
			return false;
		}

		$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
		$can    = $parent instanceof \WC_Product && $parent->is_type( self::TYPES ) && $product->is_purchasable() && self::is_requestable( $parent ) && self::is_customer( $parent, $user_id );

		/**
		 * Filters whether a customer can request a quote for a product, while the shop takes requests.
		 *
		 * It runs for each button, each time the customer's request is read and before it is stored. WooCommerce still refuses a product that cannot be bought.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   bool        $can     Whether the customer can request it.
		 * @param   \WC_Product $product The product or one of its variations.
		 * @param   int         $user_id The customer's id, or 0 for a visitor who is not logged in.
		 */
		return (bool) apply_filters( 'quote_requests_for_woocommerce/request/can_request_product', $can, $product, $user_id );
	}

	/**
	 * Returns the kinds of groups by which a shop can choose the products that can be requested: categories, tags, brands and those other plugins add, by taxonomy.
	 *
	 * The attributes are left out, since a product has them to describe it and a shop can have hundreds.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, \WP_Taxonomy>
	 */
	public static function get_product_groups(): array {
		return \array_filter( get_object_taxonomies( 'product', 'objects' ), static fn ( \WP_Taxonomy $taxonomy ): bool => $taxonomy->show_ui && ! taxonomy_is_product_attribute( $taxonomy->name ) );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether the product itself says that it can be requested, or else whether the shop chose it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  bool
	 */
	protected static function is_requestable( \WC_Product $product ): bool {
		$exception = $product->get_meta( '_tiparna_qrwc_requestable' );
		if ( \in_array( $exception, array( 'yes', 'no' ), true ) || 'all' === Options::get_choice( 'tiparna_qrwc_requests_products' ) ) {
			return 'no' !== $exception;
		}

		foreach ( \array_keys( self::get_product_groups() ) as $taxonomy ) {
			$chosen = Options::get_request_terms( $taxonomy );
			$terms  = array() === $chosen ? array() : wp_parse_id_list( wc_get_product_term_ids( $product->get_id(), $taxonomy ) );
			foreach ( $terms as $term ) {
				if ( array() !== \array_intersect( $chosen, array( $term, ...wp_parse_id_list( get_ancestors( $term, $taxonomy, 'taxonomy' ) ) ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Returns whether the customer is among those the product names, or else those the shop chose.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 * @param   int         $user_id The customer's id, or 0 for a visitor who is not logged in.
	 *
	 * @return  bool
	 */
	protected static function is_customer( \WC_Product $product, int $user_id ): bool {
		$exception = $product->get_meta( '_tiparna_qrwc_request_customers' );
		$is_own    = \in_array( $exception, Options::SETTINGS['choice']['tiparna_qrwc_requests_customers']['values'], true );
		switch ( $is_own ? $exception : Options::get_choice( 'tiparna_qrwc_requests_customers' ) ) {
			case 'all':
				return true;
			case 'guests':
				return 0 === $user_id;
			case 'logged_in':
				return 0 !== $user_id;
		}

		$roles = $is_own ? \array_filter( (array) $product->get_meta( '_tiparna_qrwc_request_roles' ), 'is_string' ) : Options::get_list( 'tiparna_qrwc_requests_roles' );
		$user  = get_current_user_id() === $user_id ? wp_get_current_user() : get_userdata( $user_id ); // By id, WordPress reads the user afresh, without the roles a plugin adds to the current one at run time.
		return $user instanceof \WP_User && array() !== \array_intersect( $user->roles, $roles );
	}

	// endregion
}
