<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use Tiparna\QuoteRequests\Requests\RequestButton;

trait ShowsProductsTrait {
	use VisitsQuotesTrait;

	protected static function render_in_product( \WC_Product $product, string $block ): string {
		return do_blocks( '<!-- wp:woocommerce/single-product {"productId":' . $product->get_id() . '} -->' . $block . '<!-- /wp:woocommerce/single-product -->' );
	}

	// The places WooCommerce shows a product to buy, each as its page prints it.
	protected function show( string $place, \WC_Product $product ): \Dom\HTMLDocument {
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As a page sets it.
		\ob_start();
		match ( $place ) {
			'form'      => woocommerce_template_single_add_to_cart(),
			'list'      => woocommerce_template_loop_add_to_cart(),
			'new-form'  => print self::render_in_product( $product, '<!-- wp:woocommerce/add-to-cart-with-options /-->' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The row parses it.
			'new-list'  => print self::render_in_product( $product, '<!-- wp:woocommerce/product-button {"textAlign":"center","fontSize":"small","style":{"spacing":{"margin":{"bottom":"1rem"}}}} /-->' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The row parses it.
		};
		$this->run_hooked( 'wp_footer', RequestButton::class );
		return self::parse( (string) \ob_get_clean() );
	}
}
