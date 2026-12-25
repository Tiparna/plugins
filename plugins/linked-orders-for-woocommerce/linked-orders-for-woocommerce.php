<?php declare( strict_types=1 );
/**
 * Once the site meets the plugin's floors, loads its autoloader and functions, boots it on plugins_loaded, declares its WooCommerce feature compatibility and unschedules its jobs on deactivation, showing a notice where its bootstrap package or built script is missing.
 *
 * Plugin Name:          Linked Orders for WooCommerce
 * Plugin URI:           https://github.com/tiparna/linked-orders-for-woocommerce
 * Description:          A WooCommerce extension for creating orders that are logically connected to existing ones.
 * Version:              2.0.0-rc.1
 * Requires at least:    7.2
 * Requires PHP:         8.5
 * Requires Plugins:     woocommerce
 * WC requires at least: 11.4
 * WC tested up to:      11.4
 * Author:               Tiparna
 * Author URI:           https://github.com/tiparna
 * License:              GPL-3.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:          linked-orders-for-woocommerce
 * Domain Path:          /languages
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\LinkedOrders
 */

defined( 'ABSPATH' ) || exit;

/**
 * The path of the plugin's main file.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 */
define( 'TIPARNA_LOWC_FILE', __FILE__ );

$tiparna_lowc_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $tiparna_lowc_bootstrap ) || ! is_readable( __DIR__ . '/assets/build/orders-list-table.asset.php' ) ) { // The floor gate lives in the bootstrap package, and a checkout that skipped the script build lacks its scripts, so nothing built may load.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Linked Orders for WooCommerce is missing some of its files, so its features stay off until the plugin is reinstalled.', 'linked-orders-for-woocommerce' ) );
			}
		}
	);
	return;
}

require_once $tiparna_lowc_bootstrap;
if ( ! Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/functions.php';

add_action(
	'plugins_loaded',
	static function (): void {
		tiparna_lowc_plugin()->boot();
	},
	15
);
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) { // WooCommerce fires the hook in releases older than the class, below the floor the boot checks later.
			Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	static function (): void {
		tiparna_lowc_plugin()->deactivate();
	}
);
