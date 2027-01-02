<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration\Admin;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Admin\RequestSettings;
use Tiparna\QuoteRequests\Tests\Support\CreatesOffersTrait;
use Tiparna\QuoteRequests\Tests\Support\LoadsAdminScreensTrait;
use Tiparna\QuoteRequests\Tests\Support\ReadsPagesTrait;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( RequestSettings::class )]
final class RequestSettingsTest extends TestCase {
	use CreatesOffersTrait;
	use LoadsAdminScreensTrait;
	use ReadsPagesTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_requests_enabled' );

	protected const string TAB = 'tiparna_qrwc_requests';

	#[Before]
	protected function turn_requests_on(): void {
		require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		update_option( 'tiparna_qrwc_requests_enabled', 'yes' );
	}

	#[After]
	protected function leave_editor(): void {
		$_POST = array();
		unset( $GLOBALS['product_object'] );
	}

	protected function render( \WC_Product $product ): \Dom\HTMLDocument {
		$GLOBALS['product_object'] = $product;
		\ob_start();
		do_action( 'woocommerce_product_data_panels' );

		return self::parse( (string) \ob_get_clean() );
	}

	protected function submit( \WC_Product $product, array $fields ): \WC_Product {
		$_POST = wp_slash( $fields );
		do_action( 'woocommerce_admin_process_product_object', $product );
		$product->save();

		return wc_get_product( $product->get_id() );
	}

	public function test_a_products_exceptions_round_trip_through_its_editor(): void {
		$fields  = array(
			'_tiparna_qrwc_requestable'         => 'yes',
			'_tiparna_qrwc_request_customers'   => 'roles',
			'_tiparna_qrwc_request_roles'       => array( 'customer' ),
			'_tiparna_qrwc_request_button_text' => 'Ask for "bulk" prices',
			'_tiparna_qrwc_disable_purchase'    => 'yes',
			'_tiparna_qrwc_hide_price'          => 'no',
			'_tiparna_qrwc_allow_out_of_stock'  => 'yes',
		);
		$product = $this->submit( $this->create_product( 5 ), $fields );

		self::assertSame( $fields, \array_combine( \array_keys( $fields ), \array_map( $product->get_meta( ... ), \array_keys( $fields ) ) ) );
		$chosen = \array_map( static fn ( \Dom\Element $option ): ?string => $option->getAttribute( 'value' ), \iterator_to_array( $this->render( $product )->querySelectorAll( '#' . self::TAB . '_product_data option[selected]' ) ) );
		self::assertSame( array( 'yes', 'roles', 'customer', 'yes', 'no', 'yes' ), $chosen );
		self::assertSame( 'Ask for "bulk" prices', $this->render( $product )->getElementById( '_tiparna_qrwc_request_button_text' )?->getAttribute( 'value' ) );

		$product = $this->submit(
			$product,
			array(
				'_tiparna_qrwc_requestable'         => 'maybe',
				'_tiparna_qrwc_request_customers'   => '',
				'_tiparna_qrwc_request_roles'       => '',
				'_tiparna_qrwc_request_button_text' => '',
				'_tiparna_qrwc_disable_purchase'    => 'maybe',
				'_tiparna_qrwc_hide_price'          => '',
				'_tiparna_qrwc_allow_out_of_stock'  => '',
			)
		);
		self::assertSame( array( 'yes', '', array(), '', 'yes', '', '' ), \array_map( $product->get_meta( ... ), \array_keys( $fields ) ) );
	}

	public function test_the_tab_stays_away_while_requests_are_off_and_leaves_the_exceptions_alone(): void {
		$product = $this->create_product( 5 );
		$product->update_meta_data( '_tiparna_qrwc_requestable', 'no' );
		$GLOBALS['product_object'] = $product;
		self::assertArrayHasKey( self::TAB, apply_filters( 'woocommerce_product_data_tabs', array() ) );

		update_option( 'tiparna_qrwc_requests_enabled', 'no' );
		$other                     = $this->create_product( 5 ); // The tab asks once per product.
		$GLOBALS['product_object'] = $other;
		$other->update_meta_data( '_tiparna_qrwc_requestable', 'no' );

		self::assertArrayNotHasKey( self::TAB, apply_filters( 'woocommerce_product_data_tabs', array() ) );
		self::assertSame( 'no', $this->submit( $other, array( '_tiparna_qrwc_requestable' => 'yes' ) )->get_meta( '_tiparna_qrwc_requestable' ) );
	}
}
