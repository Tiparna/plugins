<?php declare( strict_types=1 );
/**
 * Defines the plugin's accessor and loads the files in includes/, which hold more of its functions.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\LockedPaymentMethods
 */

use Tiparna\LockedPaymentMethods\Plugin;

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
function tiparna_lpmwc_plugin(): Plugin {
	static $plugin = null;
	if ( ! $plugin instanceof Plugin ) {
		$plugin = new Plugin();
	}

	return $plugin;
}

$tiparna_lpmwc_includes = glob( __DIR__ . '/includes/*.php' );
if ( false === $tiparna_lpmwc_includes ) {
	throw new RuntimeException( 'The includes directory could not be read.' );
}

sort( $tiparna_lpmwc_includes );
foreach ( $tiparna_lpmwc_includes as $tiparna_lpmwc_include ) {
	if ( ! str_starts_with( basename( $tiparna_lpmwc_include ), '_' ) ) { // An underscore prefix keeps a file from loading.
		require_once $tiparna_lpmwc_include;
	}
}
