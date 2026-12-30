<?php declare( strict_types=1 );
/**
 * Defines the plugin's accessor and loads the files in includes/, which hold more of its functions.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

use Tiparna\QuoteRequests\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the plugin's composition root, built on first use.
 *
 * Only the function is contract, not the composition root it returns.
 *
 * @api
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @return  Plugin
 */
function tiparna_qrwc_plugin(): Plugin {
	static $plugin = null;
	if ( ! $plugin instanceof Plugin ) {
		$plugin = new Plugin();
	}

	return $plugin;
}

$tiparna_qrwc_includes = glob( __DIR__ . '/includes/*.php' );
if ( false === $tiparna_qrwc_includes ) {
	throw new RuntimeException( 'The includes directory could not be read.' );
}

sort( $tiparna_qrwc_includes );
foreach ( $tiparna_qrwc_includes as $tiparna_qrwc_include ) {
	if ( ! str_starts_with( basename( $tiparna_qrwc_include ), '_' ) ) { // An underscore prefix keeps a file from loading.
		require_once $tiparna_qrwc_include;
	}
}
