<?php declare( strict_types=1 );
/**
 * Removes the plugin's data where the site consents, through the framework's uninstall engine, once the site meets the plugin's floors.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Quotes\QuoteDeletion;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Bootstrap\Requirements;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Uninstallation\MetaTypes;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$tiparna_qrwc_file = __DIR__ . '/quote-requests-for-woocommerce.php';
try {
	$tiparna_qrwc_bootstrap = __DIR__ . '/vendor-prefixed/tiparna/framework-bootstrap/load.php';
	if ( ! is_readable( $tiparna_qrwc_bootstrap ) ) {
		throw new RuntimeException( 'its bootstrap package is missing.' );
	}

	require_once $tiparna_qrwc_bootstrap;
	if ( ! Requirements::check_floors( $tiparna_qrwc_file ) ) {
		throw new RuntimeException( 'the site is below its PHP or WordPress floor.' );
	}

	require_once __DIR__ . '/vendor/autoload.php';
	// Read here, so a class whose file is missing keeps the data through this block's catch.
	$tiparna_qrwc_footprint  = Plugin::FOOTPRINT;
	$tiparna_qrwc_consent    = array(
		'option'   => Options::DELETE_DATA,
		'constant' => QuoteDeletion::CONSENT,
	);
	$tiparna_qrwc_meta_types = MetaTypes::DEFINITIONS;
	if ( ! class_exists( Uninstaller::class ) ) {
		throw new RuntimeException( 'its uninstall engine is missing.' );
	}

	$tiparna_qrwc_identity = new PluginIdentity( $tiparna_qrwc_file, Plugin::SLUG, Plugin::PREFIX );
} catch ( Throwable $error ) {
	// WP-CLI then fails and keeps the files for a rerun on a complete build, while a web request deletes them and leaves the data.
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $error;
	}

	error_log( 'Quote Requests for WooCommerce kept its data on uninstall, because ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The uninstall request has no other channel.
	return;
}

try {
	Uninstaller::run(
		$tiparna_qrwc_identity,
		$tiparna_qrwc_footprint,
		array(
			'consent'    => $tiparna_qrwc_consent,
			'meta_types' => $tiparna_qrwc_meta_types,
			'cleanup'    => array( QuoteDeletion::class, 'run' ),
		)
	);
} catch ( RuntimeException $exception ) {
	if ( defined( 'WP_CLI' ) && true === WP_CLI ) {
		throw $exception;
	}

	// wp_die() ends the request before WordPress deletes the files, so the next uninstall retries, and shows the reason where a throw shows only the critical-error page.
	wp_die( esc_html( $exception->getMessage() ), '', array( 'response' => 500 ) );
}
