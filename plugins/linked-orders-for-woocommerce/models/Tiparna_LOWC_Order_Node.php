<?php declare( strict_types=1 );

use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\ChildCreation;
use Tiparna\LinkedOrders\Linking;
use Tiparna\LinkedOrders\OrderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps an order of a supported type with its place in a tree of linked orders.
 *
 * It reads the place from the order's meta once, and loads its parent's and children's orders only when asked for them. Calls to it that name no method of its own reach the order.
 *
 * @api
 *
 * @since   1.0.0
 * @version 2.1.0
 *
 * @mixin   WC_Order
 */
final class Tiparna_LOWC_Order_Node {
	// region FIELDS AND CONSTANTS

	/**
	 * The order the node wraps.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     WC_Order
	 */
	protected WC_Order $order;

	/**
	 * The post type object of the order's type, which also exists where orders are stored in WooCommerce's order tables.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @var     WP_Post_Type
	 */
	protected WP_Post_Type $post_type;

	/**
	 * Whether the node has read its place in the tree from the order's meta.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @var     bool
	 */
	protected bool $is_read = false;

	/**
	 * The node's level in its tree, where a root is level 0.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     int
	 */
	protected int $depth = 0;

	/**
	 * The id the order's meta names as its parent's.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     int|null
	 */
	protected ?int $parent_id = null;

	/**
	 * The ids the order's meta names as its children's.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<int>
	 */
	protected array $child_ids = array();

	/**
	 * The node of the order's parent, null for a root or a child whose parent was deleted, or false until it is first asked for.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     Tiparna_LOWC_Order_Node|false|null
	 */
	protected Tiparna_LOWC_Order_Node|false|null $parent = false;

	/**
	 * The nodes of the order's children that still exist, or null until they are first asked for.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<Tiparna_LOWC_Order_Node>|null
	 */
	protected ?array $children = null;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $order The order or its id.
	 *
	 * @throws  InvalidArgumentException Thrown when the order is missing or of an unsupported type, or the plugin has not booted.
	 */
	public function __construct( mixed $order ) {
		$order     = OrderTypes::get_order( $order );
		$post_type = $order instanceof WC_Order && in_array( $order->get_type(), tiparna_lowc_get_supported_order_types(), true ) ? get_post_type_object( $order->get_type() ) : null;
		if ( ! $order instanceof WC_Order || is_null( $post_type ) ) {
			throw new InvalidArgumentException( 'The order is missing or of an unsupported type.' );
		}

		$this->order     = $order;
		$this->post_type = $post_type;
	}

	/**
	 * Returns a property of the order, or null when the order has none of that name.
	 *
	 * WooCommerce's legacy getter reads every order property.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @param   string $name The property's name.
	 *
	 * @return  mixed
	 */
	public function __get( string $name ): mixed {
		return property_exists( $this->order, $name ) ? $this->order->__get( $name ) : null;
	}

	/**
	 * Calls a public method of the order, or returns null when the order has none of that name.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @param   string       $name      The method's name.
	 * @param   array<mixed> $arguments The method's arguments.
	 *
	 * @return  mixed
	 */
	public function __call( string $name, array $arguments ): mixed {
		$method = array( $this->order, $name );
		return is_callable( $method ) ? $method( ...$arguments ) : null;
	}

	// endregion

	// region GETTERS

	/**
	 * Returns the order the node wraps.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  WC_Order
	 */
	public function get_order(): WC_Order {
		return $this->order;
	}

	/**
	 * Returns the post type object of the order's type.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  WP_Post_Type
	 */
	public function get_post_type(): WP_Post_Type {
		return $this->post_type;
	}

	/**
	 * Returns the node's level in its tree, where a root is level 0.
	 *
	 * @since   1.0.0
	 * @version 1.0.0
	 *
	 * @return  int
	 */
	public function get_depth(): int {
		$this->maybe_read();
		return $this->depth;
	}

	/**
	 * Returns the node of the order's parent, or null for a root or a child whose parent was deleted.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  Tiparna_LOWC_Order_Node|null
	 */
	public function get_parent(): ?Tiparna_LOWC_Order_Node {
		$this->maybe_read();
		if ( false === $this->parent ) {
			$this->parent = $this->depth > 0 ? tiparna_lowc_get_order_node( $this->parent_id ) : null;
		}

		return $this->parent;
	}

	/**
	 * Returns whether the order's parent exists.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public function has_parent(): bool {
		return ! is_null( $this->get_parent() );
	}

	/**
	 * Returns the nodes of the order's children that still exist.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  list<Tiparna_LOWC_Order_Node>
	 */
	public function get_children(): array {
		$this->maybe_read();
		$this->children ??= array_values( array_filter( array_map( 'tiparna_lowc_get_order_node', $this->child_ids ) ) );

		return $this->children;
	}

	/**
	 * Returns whether any of the order's children exists.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public function has_children(): bool {
		return array() !== $this->get_children();
	}

	/**
	 * Returns the order's name as its type, number and status, such as "Order #123 - Processing".
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_formatted_name(): string {
		/**
		 * Filters the status name in an order's formatted name.
		 *
		 * @since   1.0.0
		 * @version 2.0.0
		 *
		 * @param   string                  $status_name The status name.
		 * @param   WP_Post_Type            $post_type   The post type object of the order's type.
		 * @param   WC_Order                $order       The order.
		 * @param   Tiparna_LOWC_Order_Node $node        The order's node.
		 */
		$status_name = apply_filters( 'linked_orders_for_woocommerce/node/status_name', wc_get_order_status_name( $this->order->get_status() ), $this->post_type, $this->order, $this );
		$name        = sprintf(
			/* translators: 1: The order type's singular name. 2: The order number. 3: The order status's name. */
			__( '%1$s #%2$s - %3$s', 'linked-orders-for-woocommerce' ),
			OrderTypes::get_singular_name( $this->post_type ),
			$this->order->get_order_number(),
			$status_name
		);

		/**
		 * Filters an order's formatted name.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/node/formatted_name.
		 *
		 * @param       string                  $name The formatted name.
		 * @param       Tiparna_LOWC_Order_Node $node The order's node.
		 */
		$name = apply_filters_deprecated( 'linked_orders_for_woocommerce/node/get_formatted_name', array( $name, $this ), '2.0.0', 'linked_orders_for_woocommerce/node/formatted_name' );

		/**
		 * Filters an order's formatted name.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   string                  $name The formatted name.
		 * @param   Tiparna_LOWC_Order_Node $node The order's node.
		 */
		return apply_filters( 'linked_orders_for_woocommerce/node/formatted_name', $name, $this );
	}

	/**
	 * Returns the unescaped URL, with the current user's nonce, of the plugin's admin-post action that creates a linked child of the order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_create_child_url(): string {
		return ChildCreation::get_url( $this->order->get_id() );
	}

	// endregion

	// region SETTERS

	/**
	 * Sets the node's level in its tree, which is saved with the node.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use tiparna_lowc_link_orders() or tiparna_lowc_unlink_order().
	 *
	 * @param       int $depth The level, where a root is level 0.
	 *
	 * @return      void
	 */
	public function set_depth( int $depth ): void {
		_deprecated_function( __METHOD__, '2.0.0', 'tiparna_lowc_link_orders() or tiparna_lowc_unlink_order()' );
		$this->maybe_read();
		$this->depth = $depth;
	}

	/**
	 * Sets the node's parent, and its level to the one below the parent's.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use tiparna_lowc_link_orders().
	 *
	 * @param       Tiparna_LOWC_Order_Node $parent_node The parent's node.
	 *
	 * @return      void
	 */
	public function set_parent( Tiparna_LOWC_Order_Node $parent_node ): void {
		_deprecated_function( __METHOD__, '2.0.0', 'tiparna_lowc_link_orders()' );
		$this->maybe_read();
		$this->parent = $parent_node;
		$this->depth  = $parent_node->get_depth() + 1;
	}

	/**
	 * Sets the node's children, keeping only nodes.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use tiparna_lowc_link_orders() or tiparna_lowc_unlink_order().
	 *
	 * @param       array<mixed> $children The children's nodes.
	 *
	 * @return      void
	 */
	public function set_children( array $children ): void {
		_deprecated_function( __METHOD__, '2.0.0', 'tiparna_lowc_link_orders() or tiparna_lowc_unlink_order()' );
		$this->maybe_read();
		$this->children = array_values( array_filter( $children, static fn ( mixed $child ): bool => $child instanceof self ) );
	}

	// endregion

	// region METHODS

	/**
	 * Adds a child to the node, returning false unless the child is another order with neither a parent nor children.
	 *
	 * A lone root keeps every tree free of cycles, since an ancestor has children, and leaves no descendant with a stale depth.
	 *
	 * @since       1.0.0
	 * @version     2.0.0
	 * @deprecated  2.0.0 Use tiparna_lowc_link_orders().
	 *
	 * @param       Tiparna_LOWC_Order_Node $child The child's node.
	 *
	 * @return      bool
	 */
	public function add_child( Tiparna_LOWC_Order_Node $child ): bool {
		_deprecated_function( __METHOD__, '2.0.0', 'tiparna_lowc_link_orders()' );
		$this->maybe_read();
		if ( $child->has_parent() || $child->has_children() || $child->get_order()->get_id() === $this->order->get_id() ) {
			return false;
		}

		$child->parent  = $this;
		$child->depth   = $this->get_depth() + 1;
		$this->children = array( ...$this->get_children(), $child );

		return true;
	}

	/**
	 * Returns whether a user may create a child of the order.
	 *
	 * The user may edit the order and create linked children, the order is above the maximum depth, and its status allows a new child.
	 *
	 * @since   1.0.0
	 * @version 2.0.0
	 *
	 * @param   int|null $user_id Optional. The user's id. Default is the current user.
	 *
	 * @return  bool
	 */
	public function can_create_child( ?int $user_id = null ): bool {
		$user       = $user_id ?? wp_get_current_user(); // By id, WordPress reads the user afresh, without the capabilities a plugin adds to the current one at run time.
		$edit       = $this->post_type->cap->edit_post;
		$permission = user_can( $user, Capabilities::CREATE_LINKED_CHILDREN, $this->order->get_id() ) && ( ( is_string( $edit ) && user_can( $user, $edit, $this->order->get_id() ) ) || user_can( $user, 'manage_woocommerce' ) );
		$depth      = Linking::get_max_depth() > $this->get_depth();
		$status     = $this->order->has_status( tiparna_lowc_get_valid_statuses_for_new_child( $this->post_type->name, $this->order ) );

		/**
		 * Filters whether a user may create a child of an order.
		 *
		 * @since   1.0.0
		 * @version 2.0.0
		 *
		 * @param   bool                    $can_create Whether the user may create a child.
		 * @param   int|null                $user_id    The user's id, or null for the current user.
		 * @param   WC_Order                $order      The order.
		 * @param   Tiparna_LOWC_Order_Node $node       The order's node.
		 */
		return (bool) apply_filters( 'linked_orders_for_woocommerce/node/can_create_child', $permission && $depth && $status, $user_id, $this->order, $this );
	}

	/**
	 * Saves the node's depth, parent and children to the order's meta, as v1 stored them, and saves the order.
	 *
	 * The node's children replace the stored ones, so an order whose type is switched off, which has no node, is no longer among them.
	 *
	 * @since       1.0.0
	 * @version     2.1.0
	 * @deprecated  2.0.0 Use tiparna_lowc_link_orders() or tiparna_lowc_unlink_order().
	 *
	 * @return      void
	 */
	public function save(): void {
		_deprecated_function( __METHOD__, '2.0.0', 'tiparna_lowc_link_orders() or tiparna_lowc_unlink_order()' );
		Linking::store_links( $this->order, $this->get_depth(), $this->get_parent(), array_map( static fn ( self $child ): int => $child->order->get_id(), $this->get_children() ) );
	}

	// endregion

	// region HELPERS

	/**
	 * Reads the node's depth and the ids of its parent and children from the order's meta, once.
	 *
	 * @since   1.0.0
	 * @version 2.1.0
	 *
	 * @return  void
	 */
	protected function maybe_read(): void {
		if ( $this->is_read ) {
			return;
		}

		$this->is_read   = true;
		$this->depth     = filter_var( $this->order->get_meta( Linking::META_DEPTH ), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) ?? 0;
		$this->parent_id = filter_var( $this->order->get_meta( Linking::META_PARENT ), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE );
		$this->child_ids = Linking::parse_child_ids( $this->order->get_meta( Linking::META_CHILDREN ) );
	}

	// endregion
}
