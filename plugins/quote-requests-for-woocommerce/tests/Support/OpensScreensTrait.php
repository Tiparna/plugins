<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use Automattic\WooCommerce\Internal\Admin\Orders\Edit;
use Automattic\WooCommerce\Utilities\OrderUtil;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

// A screen hooks what it changes for the rest of its request, which the suite's process outlives, so a closing screen takes back the hooks added since it opened.
trait OpensScreensTrait {
	use LoadsAdminScreensTrait;

	protected ?array $hooks = null;

	// WooCommerce names its screens after the menu the current user sees.
	#[Before]
	protected function log_in(): void {
		wp_set_current_user( 1 );
	}

	protected function open_list( string $type = 'tiparna_shop_quote' ): string {
		return $this->open_screen( OrderUtil::custom_orders_table_usage_is_enabled() ? wc_get_page_screen_id( $type ) : "edit-$type", $type );
	}

	// WooCommerce hooks its boxes and their saves in admin requests only.
	protected function open_editor( \WC_Order $order ): string {
		$screen = $this->open_screen( wc_get_page_screen_id( $order->get_type() ), $order->get_type() );
		require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-meta-boxes.php';
		new \WC_Admin_Meta_Boxes();

		return $screen;
	}

	protected function open_screen( string $screen, string $type ): string {
		$this->leave_screen();
		$this->hooks        = \array_map( static fn ( \WP_Hook $hook ): array => $hook->callbacks, $GLOBALS['wp_filter'] );
		$GLOBALS['typenow'] = $type;
		set_current_screen( $screen );

		return $screen;
	}

	protected function get_boxes( \WC_Order $order ): array {
		$screen = $this->open_editor( $order );
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			Edit::add_order_meta_boxes( $screen, __( 'Order', 'woocommerce' ) );
		}

		do_action( 'add_meta_boxes', $screen, self::get_edited( $order ) );

		$boxes = array();
		foreach ( $GLOBALS['wp_meta_boxes'][ $screen ] ?? array() as $context ) {
			$boxes += \array_filter( \array_merge( ...\array_values( $context ) ) );
		}

		return $boxes;
	}

	protected function render_box( callable $box, \WC_Order $order ): \Dom\HTMLDocument {
		$edited              = self::get_edited( $order );
		$GLOBALS['post']     = $edited instanceof \WP_Post ? $edited : null;
		$GLOBALS['theorder'] = null;
		\ob_start();
		$box( $edited );

		return self::parse( (string) \ob_get_clean() );
	}

	protected function submit( \WC_Order $order, array $fields ): void {
		$this->open_editor( $order );
		$_POST = wp_slash( $fields ) + array(
			'order_status'    => 'wc-' . $order->get_status(),
			'customer_user'   => (string) $order->get_customer_id(),
			'_payment_method' => '',
		);
		do_action( 'woocommerce_process_shop_order_meta', $order->get_id(), self::get_edited( $order ) );
	}

	// The posts editor hands on its post and the order-tables editor its order.
	protected static function get_edited( \WC_Order $order ): \WC_Order|\WP_Post|null {
		return OrderUtil::custom_orders_table_usage_is_enabled() ? $order : get_post( $order->get_id() );
	}

	protected static function parse( string $html ): \Dom\HTMLDocument {
		return \Dom\HTMLDocument::createFromString( "<!DOCTYPE html><html><body>$html</body></html>", \LIBXML_NOERROR );
	}

	protected static function text( ?\Dom\Node $node ): string {
		return \trim( (string) \preg_replace( '/\s+/', ' ', (string) $node?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	#[After]
	protected function leave_screen(): void {
		foreach ( \is_null( $this->hooks ) ? array() : $GLOBALS['wp_filter'] as $name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( \array_diff_key( $callbacks, $this->hooks[ $name ][ $priority ] ?? array() ) as $callback ) {
					remove_filter( $name, $callback['function'], $priority );
				}
			}
		}

		$this->hooks              = null;
		$_POST                    = array();
		$GLOBALS['wp_meta_boxes'] = array();
		unset( $GLOBALS['current_screen'], $GLOBALS['typenow'], $GLOBALS['post'], $GLOBALS['theorder'], $GLOBALS['thepostid'] );
	}
}
