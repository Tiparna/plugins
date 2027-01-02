<?php declare( strict_types=1 );

// Stands in for the function by which WooCommerce Composite Products tells the parts of a composite in a cart.
function wc_cp_maybe_is_composited_cart_item( array $item ): bool {
	return isset( $item['composite_parent'] );
}
