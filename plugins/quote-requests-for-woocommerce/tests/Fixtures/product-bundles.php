<?php declare( strict_types=1 );

// Stands in for the function by which WooCommerce Product Bundles tells the parts of a bundle in a cart.
function wc_pb_maybe_is_bundled_cart_item( array $item ): bool {
	return isset( $item['bundled_by'] );
}
