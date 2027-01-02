<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Safeguards;

\defined( 'ABSPATH' ) || exit;

/**
 * Decides which customers can request a quote for which products.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class RequestRules {
	// region FIELDS AND CONSTANTS

	/**
	 * The meta key in which a product says 'yes' or 'no' to whether it can be requested, where it does not follow the shop's settings.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_REQUESTABLE = '_tiparna_qrwc_requestable';

	/**
	 * The meta key that holds who can request a product, as the shop's setting names them, where the product does not follow it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_CUSTOMERS = '_tiparna_qrwc_request_customers';

	/**
	 * The meta key that holds the user roles that can request a product, where it names roles of its own.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_ROLES = '_tiparna_qrwc_request_roles';

	/**
	 * The product meta that holds whether the product is sold only by quote: yes, no, or nothing to follow the shop's setting.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_DISABLE_PURCHASE = '_tiparna_qrwc_disable_purchase';

	/**
	 * The product meta that holds whether the product's price is hidden where it is sold only by quote: yes, no, or nothing to follow the shop's setting.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_HIDE_PRICE = '_tiparna_qrwc_hide_price';

	/**
	 * The product meta that holds whether the product can be requested while it is not in stock: yes, no, or nothing to follow the shop's setting.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string META_ALLOW_OUT_OF_STOCK = '_tiparna_qrwc_allow_out_of_stock';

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
		$can    = $parent instanceof \WC_Product && Safeguards::is_requestable( $product ) && self::is_customer( $parent, $user_id ) && self::is_sellable( $product );

		/**
		 * Filters whether a customer can request a quote for a product, while the shop takes requests.
		 *
		 * It runs for each button and each time the customer's request is read, which is also how it is sent. WooCommerce still refuses a product that cannot be bought.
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
	 * Returns whether a visitor could request a quote for a product once they are logged in, as far as the shop's rules tell beforehand.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	public static function needs_login( \WC_Product $product ): bool {
		$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
		return ! is_user_logged_in()
			&& $parent instanceof \WC_Product
			&& Safeguards::is_requestable( $product )
			&& \in_array( self::get_customers( $parent ), array( 'logged_in', 'roles' ), true )
			&& ( $product->is_in_stock() || self::allows_out_of_stock( $product ) );
	}

	/**
	 * Returns whether customers see a price for a product.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	public static function shows_price( \WC_Product $product ): bool {
		return ! Safeguards::should_hide_price( $product ) && ( '' !== $product->get_price() || self::adds_up_parts( $product ) );
	}

	/**
	 * Returns whether the price of a bundle or composite adds up prices of its parts, unlike one fixed price for the whole.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  bool
	 */
	public static function adds_up_parts( \WC_Product $product ): bool {
		return \method_exists( $product, 'contains' ) && true === $product->contains( 'priced_individually' );
	}

	/**
	 * Returns whether a product can be requested while it is not in stock.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	public static function allows_out_of_stock( \WC_Product $product ): bool {
		return Safeguards::is_chosen( $product, 'allow_out_of_stock' ) && Safeguards::is_requestable( $product );
	}

	/**
	 * Lifts what keeps WooCommerce from selling a product until the matching Safeguards::restore().
	 *
	 * A part of a bundle stays refused where its own price is hidden and the bundle shows a price that adds up its parts, since the difference would tell it. One fixed price tells nothing about a part.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  void
	 */
	public static function lift_for( \WC_Product $product ): void {
		$is_fixed = \method_exists( $product, 'contains' ) && ! self::adds_up_parts( $product );
		Safeguards::lift(
			array(
				'priceless' => $is_fixed || ! self::shows_price( $product ),
				'prices'    => false,
			)
		);
	}

	/**
	 * Returns a product to ask again once something was lifted, since bundles and composites keep their first answer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  \WC_Product
	 */
	public static function read_again( \WC_Product $product ): \WC_Product {
		return $product->is_type( array( 'bundle', 'composite' ) ) ? new ( \get_class( $product ) )( $product->get_id() ) : $product;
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
	 * Returns whether WooCommerce would sell a product if the shop had not turned that off and every price were set.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	protected static function is_sellable( \WC_Product $product ): bool {
		self::lift_for( $product );
		try {
			return self::read_again( $product )->is_purchasable();
		} finally {
			Safeguards::restore();
		}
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
		switch ( self::get_customers( $product ) ) {
			case 'all':
				return true;
			case 'guests':
				return 0 === $user_id;
			case 'logged_in':
				return 0 !== $user_id;
		}

		$roles = Options::is_choice( 'tiparna_qrwc_requests_customers', $product->get_meta( self::META_CUSTOMERS ) ) ? \array_filter( (array) $product->get_meta( self::META_ROLES ), 'is_string' ) : Options::get_list( 'tiparna_qrwc_requests_roles' );
		$user  = get_current_user_id() === $user_id ? wp_get_current_user() : get_userdata( $user_id ); // By id, WordPress reads the user afresh, without the roles a plugin adds to the current one at run time.
		return $user instanceof \WP_User && array() !== \array_intersect( $user->roles, $roles );
	}

	/**
	 * Returns which customers can request a product, by its own choice or else the shop's.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product.
	 *
	 * @return  string One of the choices of the setting for customers.
	 */
	protected static function get_customers( \WC_Product $product ): string {
		$exception = $product->get_meta( self::META_CUSTOMERS );
		return Options::is_choice( 'tiparna_qrwc_requests_customers', $exception ) ? $exception : Options::get_choice( 'tiparna_qrwc_requests_customers' );
	}

	// endregion
}
