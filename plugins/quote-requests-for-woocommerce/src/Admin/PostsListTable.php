<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Admin;

use Tiparna\QuoteRequests\Quotes\OrderType;

\defined( 'ABSPATH' ) || exit;

/**
 * Lists the quotes stored as posts as WooCommerce lists the orders stored as posts.
 *
 * Three of WooCommerce's methods check for its own order type by name, so each runs here with that type in the quotes' place.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class PostsListTable extends \WC_Admin_List_Table_Orders {
	// region FIELDS AND CONSTANTS

	/**
	 * The listed post type.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	#[\Override]
	protected $list_table_type = OrderType::NAME;

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  string $post_type The listed post type.
	 */
	#[\Override]
	public function bulk_admin_notices(): void {
		global $post_type;

		$listed    = $post_type;
		$post_type = 'shop_order'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back below.
		parent::bulk_admin_notices();
		$post_type = $listed; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts it back.
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  string $typenow The listed post type.
	 */
	#[\Override]
	public function search_label( $query ): mixed {
		global $typenow;

		$listed  = $typenow;
		$typenow = 'shop_order'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back below.
		$label   = parent::search_label( $query );
		$typenow = $listed; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts it back.

		return $label;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function search_custom_fields( $wp ): void {
		if ( OrderType::NAME === ( $wp->query_vars['post_type'] ?? null ) ) {
			$wp->query_vars['post_type'] = 'shop_order';
			parent::search_custom_fields( $wp );
			$wp->query_vars['post_type'] = OrderType::NAME;
		}
	}

	// endregion
}
