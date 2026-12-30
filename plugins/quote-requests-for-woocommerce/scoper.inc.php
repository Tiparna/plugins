<?php declare( strict_types=1 );
/**
 * Returns the php-scoper config that prefixes the framework, without its updater, and PHP-DI with the plugin's namespace.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @package Tiparna\QuoteRequests
 */

$tiparna_qrwc_config = ( require __DIR__ . '/vendor/tiparna/configs/php/php-scoper/scoper-base.inc.php' )( __DIR__, 'tiparna/framework-*', 'php-di/php-di' );
foreach ( $tiparna_qrwc_config['finders'] as $tiparna_qrwc_finder ) {
	$tiparna_qrwc_finder->notPath( 'src/Updater.php' ); // wordpress.org delivers the plugin's updates, and its rules forbid a plugin an updater of its own.
}

return $tiparna_qrwc_config;
