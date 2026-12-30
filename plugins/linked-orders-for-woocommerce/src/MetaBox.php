<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Shows an order's parent and children beside its editor, with a button that creates a child, on either order storage.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class MetaBox implements ComponentInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 999, 2 );
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the box beside the editor of an order of a supported type, for a user who may see it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $screen_id     The editor's screen id, which is the post type where orders are stored as posts.
	 * @param   mixed  $post_or_order The edited post or order.
	 *
	 * @return  void
	 */
	public function add_meta_box( string $screen_id, mixed $post_or_order ): void {
		if ( ! current_user_can( Capabilities::SEE_ORDER_LINKS ) || ! current_user_can( Capabilities::SEE_METABOX ) ) {
			return;
		}

		$node = tiparna_lowc_get_order_node( $post_or_order );
		if ( \is_null( $node ) ) {
			return;
		}

		add_meta_box(
			'tiparna-linked-orders',
			esc_html_x( 'Linked orders', 'metabox heading', 'linked-orders-for-woocommerce' ),
			array( $this, 'render_meta_box' ),
			$screen_id,
			'side'
		);
	}

	/**
	 * Prints the order's parent, its children or a note that it has none, and the button that creates a child where the user may create one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed $post_or_order The edited post or order.
	 *
	 * @return  void
	 */
	public function render_meta_box( mixed $post_or_order ): void {
		$node = tiparna_lowc_get_order_node( $post_or_order );
		if ( \is_null( $node ) ) {
			return;
		}

		$parent     = $node->get_parent();
		$can_create = $node->can_create_child();
		$new_tab    = __( '(opens in a new tab)' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's translation of the cue.
		if ( ! \is_null( $parent ) ) {
			?>
			<div class="tiparna-linked-orders__parent">
				<?php echo esc_html_x( 'Parent:', 'metabox', 'linked-orders-for-woocommerce' ); ?>
				<a href="<?php echo esc_url( $parent->get_order()->get_edit_order_url() ); ?>" target="_blank">
					<?php echo wp_kses_post( $parent->get_formatted_name() ); ?>
					<span class="screen-reader-text"><?php echo esc_html( $new_tab ); ?></span>
				</a>
			</div>
			<hr/>
			<?php
		}

		if ( ! $node->has_children() ) {
			?>
			<div class="tiparna-linked-orders__no-children">
				<?php esc_html_e( 'There are no attached children.', 'linked-orders-for-woocommerce' ); ?>
				<?php if ( ! $can_create ) : ?>
					<?php echo esc_html( ChildCreation::get_refusal( $node ) ); ?>
				<?php endif; ?>
			</div>
			<?php
		} else {
			?>
			<div class="tiparna-linked-orders__children">
				<?php esc_html_e( 'Attached children:', 'linked-orders-for-woocommerce' ); ?>
				<ul class="tiparna-linked-orders__children-list">
					<?php foreach ( $node->get_children() as $child ) : ?>
						<li id="linked-order-<?php echo esc_attr( (string) $child->get_order()->get_id() ); ?>" class="tiparna-linked-order">
							<a href="<?php echo esc_url( $child->get_order()->get_edit_order_url() ); ?>" target="_blank">
								<?php echo wp_kses_post( $child->get_formatted_name() ); ?>
								<span class="screen-reader-text"><?php echo esc_html( $new_tab ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<?php
		}

		if ( ! \is_null( $parent ) || $node->has_children() ) {
			?>
			<p>
				<a class="tiparna-linked-orders__tree" href="<?php echo esc_url( add_query_arg( '_tiparna_linked_order_id', $node->get_order()->get_id(), OrderTypes::get_list_url( $node->get_post_type() ) ) ); ?>" target="_blank">
					<?php esc_html_e( 'View all linked', 'linked-orders-for-woocommerce' ); ?>
					<span class="screen-reader-text"><?php echo esc_html( $new_tab ); ?></span>
				</a>
			</p>
			<?php
		}

		if ( ! $can_create ) {
			return;
		}

		// The buttons other plugins add on the two hooks wrap onto lines of their own in the narrow box, so the gap covers both directions.
		?>
		<div class="tiparna-linked-orders__actions" style="display: flex; flex-wrap: wrap; gap: 8px;">
			<a class="button button-alt" href="<?php echo esc_url( ChildCreation::get_url( $node->get_order()->get_id() ) ); ?>">
				<?php echo esc_html( OrderTypes::get_add_child_phrase( $node->get_post_type() ) ); ?>
			</a>
		<?php

		/**
		 * Fires after the meta box's button that creates a child.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use linked_orders_for_woocommerce/meta_box/after_add_new_child_button.
		 *
		 * @param       \Tiparna_LOWC_Order_Node $node The edited order's node.
		 */
		do_action_deprecated( 'linked_orders_for_woocommerce/metabox_output/after_add_new_child_button', array( $node ), '2.0.0', 'linked_orders_for_woocommerce/meta_box/after_add_new_child_button' );

		/**
		 * Fires after the meta box's button that creates a child.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   \Tiparna_LOWC_Order_Node $node The edited order's node.
		 */
		do_action( 'linked_orders_for_woocommerce/meta_box/after_add_new_child_button', $node );

		echo '</div>';
	}

	// endregion
}
