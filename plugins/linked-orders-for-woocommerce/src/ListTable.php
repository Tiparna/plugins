<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds a depth column, filters by depth, guest email and tree, and row actions to the orders list, on either order storage.
 *
 * @since   2.0.0
 * @version 2.1.0
 */
final class ListTable implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The id of the orders list's column of each order's depth.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string COLUMN = 'tiparna_lowc_depth';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Assets $assets The registrar of the plugin's built scripts and styles.
	 */
	public function __construct( protected Assets $assets ) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'current_screen', array( $this, 'add_depth_column' ) );
		add_action( 'restrict_manage_posts', array( $this, 'render_filters' ), 20 );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this, 'render_filters' ), 20 );
		add_action( 'pre_get_posts', array( $this, 'filter_posts_query' ), 999 );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( $this, 'filter_orders_query' ), 999 );
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'add_row_actions' ), 999, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Hooks the depth column into the list of a supported order type, for a user who may see it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \WP_Screen $screen The current screen.
	 *
	 * @return  void
	 */
	public function add_depth_column( \WP_Screen $screen ): void {
		$type = $this->can_see() ? $this->get_list_type( $screen ) : null;
		if ( \is_null( $type ) ) {
			return;
		}

		add_filter( "manage_{$screen->id}_columns", array( $this, 'insert_depth_column' ) );
		add_action( OrderUtil::custom_orders_table_usage_is_enabled() ? "manage_{$screen->id}_custom_column" : "manage_{$type}_posts_custom_column", array( $this, 'render_depth_cell' ), 10, 2 );
	}

	/**
	 * Inserts the depth column after the order total, or after the column a filter names.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $columns The list's columns, keyed by id.
	 *
	 * @return  array<string, string>
	 */
	public function insert_depth_column( array $columns ): array {
		$type = $this->get_list_type( get_current_screen() );

		/**
		 * Filters the id of the column the depth column follows.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/list_table/preceding_column.
		 *
		 * @param       string                $column  The column's id.
		 * @param       string|null           $type    The listed order type.
		 * @param       array<string, string> $columns The list's columns, keyed by id.
		 */
		$preceding = apply_filters_deprecated( 'linked_orders_for_woocommerce/list_table_output/column/insert_after', array( 'order_total', $type, $columns ), '2.0.0', 'linked_orders_for_woocommerce/list_table/preceding_column' );

		/**
		 * Filters the id of the column the depth column follows.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   string                $column  The column's id.
		 * @param   string|null           $type    The listed order type.
		 * @param   array<string, string> $columns The list's columns, keyed by id.
		 */
		$preceding = apply_filters( 'linked_orders_for_woocommerce/list_table/preceding_column', $preceding, $type, $columns );
		$position  = \array_search( $preceding, \array_keys( $columns ), true );
		$position  = false === $position ? \count( $columns ) : $position + 1;

		return \array_slice( $columns, 0, $position, true ) + array( self::COLUMN => _x( 'Depth', 'list table heading', 'linked-orders-for-woocommerce' ) ) + \array_slice( $columns, $position, null, true );
	}

	/**
	 * Prints an order's depth as a root or a child level, counting the root as level 1.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $column        The column's id.
	 * @param   mixed  $post_or_order The row's order id, where orders are stored as posts, or its order.
	 *
	 * @return  void
	 */
	public function render_depth_cell( string $column, mixed $post_or_order ): void {
		$node = self::COLUMN === $column ? tiparna_lowc_get_order_node( $post_or_order ) : null;
		if ( \is_null( $node ) ) {
			return;
		}

		$depth = $node->get_depth();
		$label = 0 === $depth ? _x( 'Root', 'list table content', 'linked-orders-for-woocommerce' ) : \sprintf(
			/* translators: %d: The order's level, where the root is level 1. */
			_x( 'Child (level %d)', 'list table content', 'linked-orders-for-woocommerce' ),
			$depth + 1
		);

		/**
		 * Filters an order's depth label in the orders list.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/list_table/column_content.
		 *
		 * @param       string                   $label The label.
		 * @param       \Tiparna_LOWC_Order_Node $node  The order's node.
		 */
		$label = apply_filters_deprecated( 'linked_orders_for_woocommerce/list_table_output/column/content', array( $label, $node ), '2.0.0', 'linked_orders_for_woocommerce/list_table/column_content' );

		/**
		 * Filters an order's depth label in the orders list.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   string                   $label The label.
		 * @param   \Tiparna_LOWC_Order_Node $node  The order's node.
		 */
		echo esc_html( apply_filters( 'linked_orders_for_woocommerce/list_table/column_content', $label, $node ) );
	}

	/**
	 * Prints the depth filter, up to the deepest level stored or allowed, keeps the guest and tree filters across the list's form, and links to the lists of the other order types in the filtered tree.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   string $type The listed order type.
	 *
	 * @return  void
	 */
	public function render_filters( string $type ): void {
		if ( ! $this->can_see() || ! \in_array( $type, tiparna_lowc_get_supported_order_types(), true ) ) {
			return;
		}

		// The Trash view lists trashed orders, and another plugin's order type may have statuses of its own, so the deepest stored order counts in any status.
		$ids      = wc_get_orders(
			array(
				'type'     => $type,
				'status'   => 'all',
				'limit'    => 1,
				'return'   => 'ids',
				'meta_key' => Linking::META_DEPTH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The query reads one row.
				'orderby'  => 'meta_value_num',
				'order'    => 'DESC',
			)
		);
		$stored   = \is_array( $ids ) && array() !== $ids ? tiparna_lowc_get_order_node( \reset( $ids ) )?->get_depth() : null;
		$deepest  = \max( Linking::get_max_depth(), $stored ?? 0 );
		$selected = $this->get_depth_filter();
		$email    = $this->get_guest_email();
		$pivot    = $this->get_tree_pivot();
		?>
		<label class="screen-reader-text" for="tiparna_lowc_depth_filter_dropdown"><?php esc_html_e( 'Filter by depth', 'linked-orders-for-woocommerce' ); ?></label>
		<input type="hidden" name="_guest_customer_user" value="<?php echo esc_attr( $email ); ?>"/>
		<input type="hidden" name="_tiparna_linked_order_id" value="<?php echo esc_attr( (string) $pivot ); ?>"/>
		<select name="_tiparna_lowc_depth" id="tiparna_lowc_depth_filter_dropdown">
			<option value=""><?php esc_html_e( 'All depths', 'linked-orders-for-woocommerce' ); ?></option>
			<option value="0" <?php selected( 0, $selected ); ?>><?php echo esc_html_x( 'Roots', 'list table filter', 'linked-orders-for-woocommerce' ); ?></option>
			<?php for ( $depth = 1; $depth <= $deepest; $depth++ ) : ?>
				<option value="<?php echo esc_attr( (string) $depth ); ?>" <?php selected( $depth, $selected ); ?>><?php echo esc_html( \sprintf( /* translators: %d: The level, where the root is level 1. */ _x( 'Children (level %d)', 'list table filter', 'linked-orders-for-woocommerce' ), $depth + 1 ) ); ?></option>
			<?php endfor; ?>
		</select>
		<?php
		$lines = array();
		if ( '' !== $email ) {
			$lines['_guest_customer_user'] = \sprintf(
				/* translators: %s: The billing email address. */
				__( 'Billed to %s.', 'linked-orders-for-woocommerce' ),
				$email
			);
		}

		if ( ! \is_null( $pivot ) ) {
			$lines['_tiparna_linked_order_id'] = \sprintf(
				/* translators: %s: The order number. */
				__( 'Linked to #%s.', 'linked-orders-for-woocommerce' ),
				OrderTypes::get_order( $pivot )?->get_order_number() ?? $pivot
			);
		}

		foreach ( $lines as $key => $line ) {
			?>
			<span class="tiparna-linked-orders__filter">
				<?php echo esc_html( $line ); ?>
				<a href="<?php echo esc_url( remove_query_arg( array( $key, 'paged' ) ) ); ?>"><?php esc_html_e( 'Remove this filter', 'linked-orders-for-woocommerce' ); ?></a>
			</span>
			<?php
		}

		$others = \is_null( $pivot ) ? array() : $this->get_other_lists( $pivot, $type );
		if ( array() !== $others ) {
			?>
			<span class="tiparna-linked-orders__other-lists">
				<?php
				/* translators: %l: The names of other order types, each with the number of linked orders and a link to its list. */
				echo wp_kses_post( wp_sprintf( __( 'Also linked: %l.', 'linked-orders-for-woocommerce' ), $others ) );
				?>
			</span>
			<?php
		}
	}

	/**
	 * Narrows the posts list of a supported order type by the depth, guest and tree filters, once WooCommerce has set the ids of the orders a search found.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   \WP_Query $query The query about to run, which is the request's main one where it is the list's.
	 *
	 * @return  void
	 */
	public function filter_posts_query( \WP_Query $query ): void {
		if ( ! $query->is_main_query() || ! $this->can_see() || ! \in_array( $GLOBALS['typenow'] ?? null, tiparna_lowc_get_supported_order_types(), true ) ) {
			return;
		}

		$clauses = $this->get_depth_clauses();
		$email   = $this->get_guest_email();
		if ( '' !== $email ) {
			$clauses[] = array(
				'key'   => '_billing_email',
				'value' => $email,
			);
		}

		$query->query_vars = $this->narrow_query( $query->query_vars, $clauses, 'post__in' );
	}

	/**
	 * Narrows the order-tables list of a supported order type by the depth, guest and tree filters.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   array<int|string, mixed> $args The list's order query arguments.
	 *
	 * @return  array<int|string, mixed>
	 */
	public function filter_orders_query( array $args ): array {
		if ( ! $this->can_see() || ! \in_array( $args['type'] ?? 'shop_order', tiparna_lowc_get_supported_order_types(), true ) ) {
			return $args;
		}

		$email = $this->get_guest_email();
		if ( '' !== $email ) {
			$args['billing_email'] = $email;
		}

		return $this->narrow_query( $args, $this->get_depth_clauses(), 'id' );
	}

	/**
	 * Adds the actions that list the customer's orders, list the order's tree, and create a child, before the row's other actions.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   array<string, array<string, string>> $actions The row's actions, keyed by id.
	 * @param   \WC_Order                            $order   The row's order.
	 *
	 * @return  array<string, array<string, string>>
	 */
	public function add_row_actions( array $actions, \WC_Order $order ): array {
		$node = $this->can_see() ? tiparna_lowc_get_order_node( $order ) : null;
		if ( \is_null( $node ) ) {
			return $actions;
		}

		$added          = array();
		$new_tab        = __( '(opens in a new tab)' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's translation of the cue.
		$list           = OrderTypes::get_list_url( $node->get_post_type() );
		$customer_key   = 0 !== $order->get_customer_id() ? '_customer_user' : '_guest_customer_user';
		$customer_value = 0 !== $order->get_customer_id() ? (string) $order->get_customer_id() : \rawurlencode( $order->get_billing_email() );
		if ( '' !== $customer_value && ( ! isset( $_GET[ $customer_key ] ) || '' === $_GET[ $customer_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, which changes nothing.
			$name                              = __( 'View all from this customer', 'linked-orders-for-woocommerce' );
			$added['view_all_customer_orders'] = array(
				'url'    => add_query_arg( $customer_key, $customer_value, $list ),
				'name'   => $name,
				'title'  => "$name $new_tab",
				'action' => 'view-all-customer-orders',
			);
		}

		// A list page builds every row, so the stored links decide, and a tree whose related order was deleted shows as one order.
		$children = $order->get_meta( Linking::META_CHILDREN );
		if ( \is_null( $this->get_tree_pivot() ) && ( 0 < $node->get_depth() || ( \is_array( $children ) && array() !== $children ) ) ) {
			$name                            = __( 'View all linked', 'linked-orders-for-woocommerce' );
			$added['view_all_linked_orders'] = array(
				'url'    => add_query_arg( '_tiparna_linked_order_id', $order->get_id(), $list ),
				'name'   => $name,
				'title'  => "$name $new_tab",
				'action' => 'view-all-linked-orders',
			);
		}

		if ( $node->can_create_child() ) {
			$added['create_empty_linked_child'] = array(
				'url'    => ChildCreation::get_url( $order->get_id() ),
				'name'   => OrderTypes::get_add_child_phrase( $node->get_post_type() ),
				'action' => 'create-empty-linked-child',
			);
		}

		return \array_merge( $added, $actions );
	}

	/**
	 * Loads the script that opens the list actions in a new tab and the actions' icons, on the list of a supported order type.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @return  void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->can_see() || \is_null( $this->get_list_type( get_current_screen() ) ) ) {
			return;
		}

		$this->assets->register_script( Plugin::SLUG . '-orders-list-table', 'assets/build/orders-list-table.js', array(), array( 'strategy' => 'defer' ) );
		wp_enqueue_script( Plugin::SLUG . '-orders-list-table' );

		$this->assets->register_style( Plugin::SLUG . '-orders-list-table-icons', 'assets/build/orders-list-table-icons.css' );
		wp_enqueue_style( Plugin::SLUG . '-orders-list-table-icons' );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether the current user may see the plugin's additions to the orders list.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected function can_see(): bool {
		return current_user_can( Capabilities::SEE_ORDER_LINKS ) && current_user_can( Capabilities::SEE_COLUMN );
	}

	/**
	 * Returns the supported order type a screen lists, or null for any other screen.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @param   \WP_Screen|null $screen The screen.
	 *
	 * @return  string|null
	 */
	protected function get_list_type( ?\WP_Screen $screen ): ?string {
		// WooCommerce defines the function only in wp-admin, where its orders lists are, while another plugin may set a screen outside it.
		if ( \is_null( $screen ) || ! \function_exists( 'wc_get_page_screen_id' ) ) {
			return null;
		}

		// The order tables' editor shares its list's screen, and WooCommerce tells the two apart by the action.
		$is_hpos = OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $is_hpos && \in_array( $_GET['action'] ?? null, array( 'edit', 'new' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- It only names the screen.
			return null;
		}

		foreach ( tiparna_lowc_get_supported_order_types() as $type ) {
			if ( ( $is_hpos ? wc_get_page_screen_id( $type ) : "edit-$type" ) === $screen->id ) {
				return $type;
			}
		}

		return null;
	}

	/**
	 * Returns the depth the list is filtered by, or null when it is not filtered by depth.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @return  int|null
	 */
	protected function get_depth_filter(): ?int {
		return \filter_var( wp_unslash( $_GET['_tiparna_lowc_depth'] ?? '' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, which changes nothing.
	}

	/**
	 * Returns the meta query clauses of the depth filter, where a root also matches an order that was never linked.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<array<int|string, mixed>>
	 */
	protected function get_depth_clauses(): array {
		$depth = $this->get_depth_filter();
		if ( \is_null( $depth ) ) {
			return array();
		}

		$clause = array(
			'key'   => Linking::META_DEPTH,
			'value' => (string) $depth,
		);
		return array(
			0 === $depth ? array(
				'relation' => 'OR',
				$clause,
				array(
					'key'     => Linking::META_DEPTH,
					'compare' => 'NOT EXISTS',
				),
			) : $clause,
		);
	}

	/**
	 * Returns a list's query narrowed by the clauses of its filters and, where it is filtered by a tree, to the orders of the tree.
	 *
	 * A search or another plugin may have narrowed the query already, so its meta query stays a clause of its own, whatever relation it uses, and the tree keeps only the ids it found.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   array<int|string, mixed>       $query   The list's query.
	 * @param   list<array<int|string, mixed>> $clauses The meta query clauses of the list's filters.
	 * @param   string                         $id_key  The key under which the query takes the ids to list.
	 *
	 * @return  array<int|string, mixed>
	 */
	protected function narrow_query( array $query, array $clauses, string $id_key ): array {
		// WooCommerce counts the order tables' list from its cache only when the query holds none but its own arguments, so an unfiltered list gets no meta query.
		if ( array() !== $clauses ) {
			$query['meta_query'] = array( $query['meta_query'] ?? array(), ...$clauses ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The filters are meta values.
		}

		$pivot = $this->get_tree_pivot();
		if ( \is_null( $pivot ) ) {
			return $query;
		}

		$tree  = $this->get_tree( $pivot );
		$found = $query[ $id_key ] ?? null;
		if ( \is_array( $found ) && array() !== $found ) {
			$tree = \array_intersect( $tree, wp_parse_id_list( $found ) );
		}

		// An empty list would drop the filter, so an id no order has keeps the list empty.
		$query[ $id_key ] = $tree ?: array( 0 );
		return $query;
	}

	/**
	 * Returns the id of the order whose tree the list is filtered by, or null when it is not filtered by a tree.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @return  int|null
	 */
	protected function get_tree_pivot(): ?int {
		return \filter_var( wp_unslash( $_GET['_tiparna_linked_order_id'] ?? '' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, which changes nothing.
	}

	/**
	 * Returns the ids of the orders in an order's whole tree, or none for an id no order has.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   int $pivot The id of any order in the tree.
	 *
	 * @return  int[]
	 */
	protected function get_tree( int $pivot ): array {
		return tiparna_lowc_get_orders_tree( tiparna_lowc_get_root_order( $pivot )?->get_order() ) ?? array();
	}

	/**
	 * Returns a link to the list of each other order type in an order's tree, filtered by that tree and named with the number of its orders outside the trash.
	 *
	 * @since   2.1.0
	 * @version 2.1.0
	 *
	 * @param   int    $pivot The id of any order in the tree.
	 * @param   string $type  The listed order type.
	 *
	 * @return  list<string>
	 */
	protected function get_other_lists( int $pivot, string $type ): array {
		$counts = array();
		foreach ( $this->get_tree( $pivot ) as $id ) {
			$order = OrderTypes::get_order( $id );
			if ( ! \is_null( $order ) && $type !== $order->get_type() && 'trash' !== $order->get_status() ) {
				$counts[ $order->get_type() ] = ( $counts[ $order->get_type() ] ?? 0 ) + 1;
			}
		}

		$links = array();
		foreach ( $counts as $other => $count ) {
			$post_type = get_post_type_object( $other );
			if ( ! \is_null( $post_type ) ) {
				$url     = add_query_arg( '_tiparna_linked_order_id', $pivot, OrderTypes::get_list_url( $post_type ) );
				$links[] = \sprintf( '<a href="%s">%s (%s)</a>', esc_url( $url ), esc_html( $post_type->label ), esc_html( number_format_i18n( $count ) ) );
			}
		}

		return $links;
	}

	/**
	 * Returns the billing email the list is filtered by, or an empty string when it is not filtered by one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	protected function get_guest_email(): string {
		return \is_string( $_GET['_guest_customer_user'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['_guest_customer_user'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, which changes nothing.
	}

	// endregion
}
