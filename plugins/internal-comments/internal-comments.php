<?php declare( strict_types=1 );
/**
 * Loads the plugin's safeguards and, once the site meets its floors, loads its autoloader and functions, boots it on plugins_loaded, declares its WooCommerce feature compatibility and unschedules its jobs on deactivation, showing a notice where its bootstrap package or built script is missing.
 *
 * Plugin Name:          Internal Comments
 * Plugin URI:           https://github.com/tiparna/internal-comments
 * Description:          Lets the people who run a site leave comments on its posts, pages, products and orders that only they can read.
 * Version:              2.0.0-rc.3
 * Requires at least:    7.2
 * Requires PHP:         8.5
 * WC requires at least: 11.4
 * WC tested up to:      11.4
 * Author:               Tiparna
 * Author URI:           https://github.com/tiparna
 * License:              GPL-3.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:          internal-comments
 * Domain Path:          /languages
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\InternalComments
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
define( 'TIPARNA_IC_FILE', __FILE__ );

require_once __DIR__ . '/Safeguards.php'; // Before the floor gate, so the restrictions hold on any runtime that parses the plugin.
Tiparna\InternalComments\Safeguards::register();

$tiparna_ic_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
if ( ! is_readable( $tiparna_ic_bootstrap ) || ! is_readable( __DIR__ . '/assets/build/meta-box.asset.php' ) ) { // The floor gate lives in the bootstrap package, and a checkout that skipped the script build lacks its scripts, so nothing built may load.
	add_action(
		'all_admin_notices',
		static function (): void {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html__( 'Internal Comments is missing some of its files, so its features stay off until the plugin is reinstalled.', 'internal-comments' ) );
			}
		}
	);
	return;
}

require_once $tiparna_ic_bootstrap;
if ( ! Tiparna\InternalComments\Scoped\Tiparna\Framework\Bootstrap\Requirements::check_floors( __FILE__ ) ) {
	return;
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/functions.php';

add_action(
	'plugins_loaded',
	static function (): void {
		tiparna_ic_plugin()->boot();
	},
	15
);
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) { // WooCommerce fires the hook in releases older than the class, and the plugin checks no WooCommerce version.
			Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	static function (): void {
		tiparna_ic_plugin()->deactivate();
	}
);
