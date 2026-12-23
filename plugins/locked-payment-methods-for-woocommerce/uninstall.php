<?php declare( strict_types=1 );
/**
 * Removes the plugin's data where the site consents, through the framework's uninstall engine, once the site meets the plugin's floors.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\LockedPaymentMethods
 */

use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Bootstrap\Requirements;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\WooCommerce\Uninstallation\MetaTypes;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$tiparna_lpmwc_file = __DIR__ . '/locked-payment-methods-for-woocommerce.php';
try {
	$tiparna_lpmwc_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
	if ( ! is_readable( $tiparna_lpmwc_bootstrap ) ) {
		throw new RuntimeException( 'its bootstrap package is missing.' );
	}

	require_once $tiparna_lpmwc_bootstrap;
	if ( ! Requirements::check_floors( $tiparna_lpmwc_file ) ) {
		throw new RuntimeException( 'the site is below its PHP or WordPress floor.' );
	}

	require_once __DIR__ . '/vendor/autoload.php';
	// Read here, so a class whose file is missing keeps the data through this block's catch.
	$tiparna_lpmwc_footprint  = Plugin::FOOTPRINT;
	$tiparna_lpmwc_consent    = Options::DELETE_DATA;
	$tiparna_lpmwc_meta_types = MetaTypes::DEFINITIONS;
	if ( ! class_exists( Uninstaller::class ) ) {
		throw new RuntimeException( 'its uninstall engine is missing.' );
	}

	$tiparna_lpmwc_identity = new PluginIdentity( $tiparna_lpmwc_file, Plugin::SLUG, Plugin::PREFIX );
} catch ( Throwable $error ) {
	// WP-CLI then fails and keeps the files for a rerun on a complete build, while a web request deletes them and leaves the data.
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $error;
	}

	error_log( 'Locked Payment Methods for WooCommerce kept its data on uninstall, because ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The uninstall request has no other channel.
	return;
}

try {
	Uninstaller::run(
		$tiparna_lpmwc_identity,
		$tiparna_lpmwc_footprint,
		array(
			'consent'    => array( 'option' => $tiparna_lpmwc_consent ),
			'meta_types' => $tiparna_lpmwc_meta_types,
		)
	);
} catch ( RuntimeException $exception ) {
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $exception;
	}

	// wp_die() ends the request before WordPress deletes the files, so the next uninstall retries, and shows the reason where a throw shows only the critical-error page.
	wp_die( esc_html( $exception->getMessage() ), '', array( 'response' => 500 ) );
}
