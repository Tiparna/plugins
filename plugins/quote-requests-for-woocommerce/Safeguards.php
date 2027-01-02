<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the plugin's safeguards, the restrictions that hold even when the rest of the plugin fails to load: products the shop sells only by quote cannot be bought, and nobody on the website learns a price the shop hides, neither from a page or an API nor from WooCommerce's price filters and sorting.
 *
 * The entry requires it by path before the floor gate, so it parses on PHP 7.4 and calls only what the oldest WordPress the bootstrap package runs on provides.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type Lift array{priceless: bool, prices: bool}|null
 */
final class Safeguards {
	// region FIELDS AND CONSTANTS

	/**
	 * The types of product that can be requested.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string>
	 */
	public const TYPES = array( 'simple', 'variable', 'bundle', 'composite' );

	/**
	 * What the booted plugin lifts at the moment, the newest last.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<array<string, bool>|null>
	 *
	 * @phpstan-var array<Lift>
	 */
	protected static array $lifts = array();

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
	 * Hooks the safeguards, as static closures, so that only the plugin itself and its own filter relax them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public static function register(): void {
		foreach ( array( 'woocommerce_is_purchasable', 'woocommerce_variation_is_purchasable' ) as $hook ) {
			add_filter(
				$hook,
				static function ( $is_purchasable, $product ) {
					return $product instanceof \WC_Product && self::is_refused( $product ) ? false : $is_purchasable;
				},
				\PHP_INT_MAX,
				2
			);
		}

		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $price ) {
			foreach ( array( "woocommerce_product_get_$price", "woocommerce_product_variation_get_$price" ) as $hook ) {
				add_filter(
					$hook,
					static function ( $value, $product ) {
						return $product instanceof \WC_Product && self::hides_price( $product ) ? '' : $value;
					},
					\PHP_INT_MAX,
					2
				);
			}
		}

		// A variation without a price stays out of the range of its product, which WooCommerce keeps under the key below.
		add_filter(
			'woocommerce_variation_prices_price',
			static function ( $value, $variation, $product ) {
				return $product instanceof \WC_Product && self::hides_price( $product ) ? '' : $value;
			},
			\PHP_INT_MAX,
			3
		);
		add_filter(
			'woocommerce_get_variation_prices_hash',
			static function ( $hash, $product ) {
				return \array_merge( (array) $hash, array( $product instanceof \WC_Product && self::hides_price( $product ) ) );
			},
			\PHP_INT_MAX,
			2
		);

		// WooCommerce filters and sorts by the prices in its own table, where a visitor could close in on a hidden one.
		add_filter(
			'posts_clauses',
			static function ( array $clauses ): array {
				return self::keep_out_hidden_prices( $clauses ); // @phpstan-ignore argument.type (WordPress documents no type for the clauses, which are text.)
			},
			\PHP_INT_MAX
		);

		// The lowest and highest price of a price filter come from one query, which WooCommerce's widget, blocks and Store API each send without a filter that fits all three.
		add_filter(
			'query',
			static function ( $query ) {
				if ( ! \is_string( $query ) || 1 !== \preg_match( '/^\s*SELECT\s+min\(\s*min_price\s*\).*?\bWHERE\b/is', $query, $start ) ) {
					return $query;
				}

				$condition = self::get_hidden_condition( 'product_id' );
				return '' === $condition ? $query : $start[0] . " NOT $condition AND " . \substr( $query, \strlen( $start[0] ) );
			}
		);

		// WooCommerce asks for this name before it reads or keeps a finished list of its widgets, so none with a price from before outlives the shop's choice to hide it.
		add_filter(
			'woocommerce_cached_widget_id',
			static function ( $id ) {
				if ( \is_string( $id ) && self::hides_any_price() ) {
					wp_cache_delete( $id, 'widget' );
				}

				return $id;
			},
			\PHP_INT_MAX
		);
	}

	/**
	 * Returns whether a product may be requested at all, by its own setting or else the shop's, whoever asks.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	public static function is_requestable( \WC_Product $product ): bool {
		$owner = self::get_owner_id( $product );
		if ( ! self::is_on( 'tiparna_qrwc_requests_enabled' ) || ! \in_array( $product->is_type( 'variation' ) ? \WC_Product_Factory::get_product_type( $owner ) : $product->get_type(), self::TYPES, true ) ) {
			return false;
		}

		$exception = get_post_meta( $owner, '_tiparna_qrwc_requestable', true );
		if ( \in_array( $exception, array( 'yes', 'no' ), true ) ) {
			return 'yes' === $exception;
		}

		if ( 'groups' !== get_option( 'tiparna_qrwc_requests_products' ) ) {
			return true;
		}

		foreach ( self::get_chosen_terms() as $taxonomy => $terms ) {
			if ( true === is_object_in_term( $owner, $taxonomy, $terms ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns whether the shop sells a product only by quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	public static function is_buying_off( \WC_Product $product ): bool {
		return self::is_chosen( $product, 'disable_purchase' ) && self::is_requestable( $product );
	}

	/**
	 * Returns whether the shop hides a product's price from its customers.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	public static function should_hide_price( \WC_Product $product ): bool {
		if ( ! self::is_chosen( $product, 'hide_price' ) || ! self::is_buying_off( $product ) ) {
			return false;
		}

		/**
		 * Filters whether a product's price stays hidden, such as from everyone but certain customers.
		 *
		 * Only an explicit false, once the plugin has booted, shows it. WooCommerce's price filters and sorting leave the product out either way.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   bool        $should_hide Whether the price stays hidden.
		 * @param   \WC_Product $product     The product or one of its variations.
		 */
		return 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) || false !== apply_filters( 'quote_requests_for_woocommerce/price/should_hide', true, $product );
	}

	/**
	 * Returns whether the code that runs gets no price for a product.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	public static function hides_price( \WC_Product $product ): bool {
		$lift = self::get_lift();
		if ( null !== $lift && $lift['prices'] ) {
			return false;
		}

		$is_hidden = self::should_hide_price( $product );
		foreach ( $product->is_type( 'grouped' ) ? $product->get_children() : array() as $id ) { // The price of a grouped product is the lowest of its parts.
			$part      = wc_get_product( $id );
			$is_hidden = $is_hidden || ( $part instanceof \WC_Product && self::should_hide_price( $part ) );
		}

		return $is_hidden && ! self::is_staff_at_work();
	}

	/**
	 * Returns whether the product's own choice, or else the shop's, turns a rule on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 * @param   string      $rule    The rule as its setting and its product field name it, without their prefix.
	 *
	 * @return  bool
	 */
	public static function is_chosen( \WC_Product $product, string $rule ): bool {
		$exception = get_post_meta( self::get_owner_id( $product ), "_tiparna_qrwc_$rule", true );
		return \in_array( $exception, array( 'yes', 'no' ), true ) ? 'yes' === $exception : self::is_on( "tiparna_qrwc_$rule" );
	}

	/**
	 * Lifts the safeguards until the matching restore(), for the code that runs in between.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, bool>|null $lift Whether to lift the refusal of products whose price is hidden too, and whether to give out prices. Null puts the safeguards back for a moment.
	 *
	 * @phpstan-param Lift $lift
	 *
	 * @return  void
	 */
	public static function lift( ?array $lift ): void {
		self::$lifts[] = $lift;
	}

	/**
	 * Takes back the newest lift.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public static function restore(): void {
		\array_pop( self::$lifts );
	}

	/**
	 * Returns what is lifted at the moment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, bool>|null
	 *
	 * @phpstan-return Lift
	 */
	public static function get_lift(): ?array {
		return array() === self::$lifts ? null : self::$lifts[ \count( self::$lifts ) - 1 ];
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether a product cannot be bought at the moment.
	 *
	 * While the plugin lifts the refusal for a bundle or composite that shows a price made of its parts' prices, a part with a hidden one stays refused, since the whole's price would give it away.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  bool
	 */
	protected static function is_refused( \WC_Product $product ): bool {
		$lift = self::get_lift();
		return null === $lift ? self::is_buying_off( $product ) : ! $lift['priceless'] && self::should_hide_price( $product );
	}

	/**
	 * Returns whether staff work with the shop's data, in the admin area, in WooCommerce's own background calls there, or over its REST API.
	 *
	 * On the website staff see what customers see, so that they can check what the shop hides, and the same holds for what staff make for customers elsewhere: previews of blocks and widgets, and emails. Jobs can carry the login of whoever opened a page at the time, and other plugins can make their feeds in background calls or over the REST API.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  mixed $wp The WordPress request.
	 *
	 * @return  bool
	 */
	protected static function is_staff_at_work(): bool {
		global $wp;

		if ( wp_doing_ajax() ) {
			$action = $_REQUEST['action'] ?? ''; // phpcs:ignore WordPress.Security -- Compared only.
			$is_due = \is_string( $action ) && ( 0 === \strpos( $action, 'woocommerce_' ) || 'inline-save' === $action );
		} elseif ( \defined( 'REST_REQUEST' ) && true === REST_REQUEST ) {
			$is_due = $wp instanceof \WP && 1 === \preg_match( '#^/wc(-admin|-analytics)?/(?!store/)#', $wp->query_vars['rest_route'] ?? '' ); // @phpstan-ignore argument.type (WordPress has read the route from the address as text.)
		} else {
			$is_due = is_admin();
		}

		foreach ( array( 'action_scheduler_run_queue', 'render_block', 'woocommerce_email_stock_notification_product' ) as $hook ) {
			$is_due = $is_due && ! doing_action( $hook );
		}

		return $is_due && ( current_user_can( 'edit_products' ) || current_user_can( 'edit_shop_orders' ) );
	}

	/**
	 * Leaves products with a hidden price out of a query that filters by price, and puts them last in one that sorts by it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   array<string, string> $clauses The query's clauses.
	 *
	 * @return  array<string, string>
	 */
	protected static function keep_out_hidden_prices( array $clauses ): array {
		global $wpdb;

		$pattern      = "/\b(?:min|max)_price\b|'_price'/";
		$is_filtering = 1 === \preg_match( $pattern, $clauses['where'] );
		$is_sorting   = 1 === \preg_match( $pattern, $clauses['orderby'] );
		$condition    = $is_filtering || $is_sorting ? self::get_hidden_condition( "$wpdb->posts.ID" ) : '';
		if ( '' === $condition ) {
			return $clauses;
		}

		if ( $is_filtering ) {
			$clauses['where'] .= " AND NOT $condition";
		}

		if ( $is_sorting ) { // By id, whichever way the prices go.
			$clauses['orderby'] = "$condition ASC, IF( $condition, $wpdb->posts.ID, 0 ) ASC, " . $clauses['orderby'];
		}

		return $clauses;
	}

	/**
	 * Returns the SQL condition that holds for products whose price the shop hides, or an empty text where the query may use every price.
	 *
	 * A grouped product counts as one of them, since its stored prices are those of its parts.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @param   string $column The column that holds the id of the product or variation.
	 *
	 * @return  string
	 */
	protected static function get_hidden_condition( string $column ): string {
		global $wpdb;

		if ( ! self::hides_any_price() || self::is_staff_at_work() ) {
			return '';
		}

		$types = array();
		foreach ( \array_merge( self::TYPES, array( 'grouped' ) ) as $type ) {
			$term           = get_term_by( 'slug', $type, 'product_type' );
			$types[ $type ] = $term instanceof \WP_Term ? $term->term_taxonomy_id : 0;
		}

		$requestable = '1';
		if ( 'groups' === get_option( 'tiparna_qrwc_requests_products' ) ) {
			$groups = array( 0 );
			foreach ( self::get_chosen_terms() as $taxonomy => $terms ) {
				foreach ( $terms as $id ) {
					$term     = get_term( $id, $taxonomy );
					$groups[] = $term instanceof \WP_Term ? $term->term_taxonomy_id : 0;
				}
			}

			$requestable = "EXISTS ( SELECT 1 FROM $wpdb->term_relationships qrwc_group WHERE qrwc_group.object_id = qrwc_type.object_id AND qrwc_group.term_taxonomy_id IN (" . \implode( ',', $groups ) . ') )';
		}

		$rules = array(
			'requestable'      => $requestable,
			'disable_purchase' => self::is_on( 'tiparna_qrwc_disable_purchase' ) ? '1' : '0',
			'hide_price'       => self::is_on( 'tiparna_qrwc_hide_price' ) ? '1' : '0',
		);
		foreach ( $rules as $rule => $shop ) {
			// phpcs:ignore WordPress.DB -- The names come from WordPress and this class, the ids are whole numbers.
			$rules[ $rule ] = "COALESCE( ( SELECT MAX( qrwc_meta.meta_value = 'yes' ) FROM $wpdb->postmeta qrwc_meta WHERE qrwc_meta.post_id = qrwc_type.object_id AND qrwc_meta.meta_key = '_tiparna_qrwc_$rule' AND qrwc_meta.meta_value IN ('yes','no') ), $shop )";
		}

		$grouped = $types['grouped'];
		unset( $types['grouped'] );
		return "EXISTS ( SELECT 1 FROM $wpdb->posts qrwc_post JOIN $wpdb->term_relationships qrwc_type ON qrwc_type.object_id = IF( qrwc_post.post_type = 'product_variation', qrwc_post.post_parent, qrwc_post.ID ) WHERE qrwc_post.ID = $column AND ( qrwc_type.term_taxonomy_id = $grouped OR ( qrwc_type.term_taxonomy_id IN (" . \implode( ',', $types ) . ') AND ' . \implode( ' AND ', $rules ) . ' ) ) )';
	}

	/**
	 * Returns whether the shop, or at least one product, asks for a price to be hidden.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @return  bool
	 */
	protected static function hides_any_price(): bool {
		global $wpdb;

		return self::is_on( 'tiparna_qrwc_requests_enabled' )
			&& ( self::is_on( 'tiparna_qrwc_hide_price' ) || null !== $wpdb->get_var( "SELECT 1 FROM $wpdb->postmeta WHERE meta_key = '_tiparna_qrwc_hide_price' AND meta_value = 'yes' LIMIT 1" ) ); // phpcs:ignore WordPress.DB -- Only the shop's price filters and sorting ask, whose own queries cost far more.
	}

	/**
	 * Returns the terms whose products the shop lets customers request, with their translations and the terms below them, by taxonomy.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, array<int>>
	 */
	protected static function get_chosen_terms(): array {
		$chosen = array();
		foreach ( get_object_taxonomies( 'product' ) as $taxonomy ) {
			$terms = taxonomy_is_product_attribute( $taxonomy ) ? array() : wp_parse_id_list( (array) get_option( "tiparna_qrwc_requests_terms_$taxonomy", array() ) );
			if ( array() === $terms ) {
				continue;
			}

			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters, which Polylang answers too.
			$languages = \array_keys( (array) apply_filters( 'wpml_active_languages', null, 'skip_missing=0' ) );
			foreach ( $terms as $term ) {
				foreach ( $languages as $language ) {
					$terms[] = apply_filters( 'wpml_object_id', $term, $taxonomy, true, $language );
				}
			}
			// phpcs:enable

			$chosen[ $taxonomy ] = wp_parse_id_list( $terms );
			foreach ( is_taxonomy_hierarchical( $taxonomy ) ? $chosen[ $taxonomy ] : array() as $term ) {
				$below               = get_term_children( $term, $taxonomy );
				$chosen[ $taxonomy ] = \array_merge( $chosen[ $taxonomy ], \is_array( $below ) ? wp_parse_id_list( $below ) : array() );
			}
		}

		return $chosen;
	}

	/**
	 * Returns the id of the product that holds the settings, which for a variation is its parent.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WC_Product $product The product or one of its variations.
	 *
	 * @return  int
	 */
	protected static function get_owner_id( \WC_Product $product ): int {
		return $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
	}

	/**
	 * Returns whether one of the shop's settings is on, which they all are not until somebody turns them on.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $option The setting's name.
	 *
	 * @return  bool
	 */
	protected static function is_on( string $option ): bool {
		return 'yes' === get_option( $option );
	}

	// endregion
}
