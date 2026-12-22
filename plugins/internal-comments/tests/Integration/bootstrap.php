<?php declare( strict_types=1 );

// A row that breaks the plugin on disk repairs it in a finally block, which an aborted run never reaches, so the suite refuses to test what such a run left behind.
$tiparna_ic_leftovers = array();
foreach ( array( 'includes/zz-*.php', 'includes/*_zz-*.php', 'blocks/build/*.hidden', 'assets/build/*.hidden', 'vendor-prefixed/tiparna/*/*.hidden', 'vendor-prefixed/tiparna/*/src/*.hidden' ) as $tiparna_ic_pattern ) {
	$tiparna_ic_found = glob( dirname( __DIR__, 2 ) . '/' . $tiparna_ic_pattern );
	if ( false === $tiparna_ic_found ) {
		throw new RuntimeException( "The plugin's $tiparna_ic_pattern could not be listed." );
	}

	$tiparna_ic_leftovers = array_merge( $tiparna_ic_leftovers, $tiparna_ic_found );
}

if ( array() !== $tiparna_ic_leftovers ) {
	fwrite( STDERR, "An aborted run left the plugin changed on disk; restore or delete these, then run the suite again:\n" . implode( "\n", $tiparna_ic_leftovers ) . "\n" );
	exit( 1 );
}

// WordPress ends the process with exit code 0 when it cannot load, which would otherwise pass the suite.
$tiparna_ic_loaded = false;
register_shutdown_function(
	static function () use ( &$tiparna_ic_loaded ): void {
		if ( ! $tiparna_ic_loaded ) {
			fwrite( STDERR, "WordPress exited while the Integration bootstrap was loading it.\n" );
			exit( 1 );
		}
	}
);

// wp-env maps the repository to wp-content/plugins/internal-comments, three levels below the WordPress root.
require_once dirname( __DIR__, 5 ) . '/wp-load.php';
// The uninstall row runs WordPress's own uninstall_plugin().
require_once ABSPATH . 'wp-admin/includes/plugin.php';
// A batched migration step runs only from the runner's scheduled hook, which the suite runs as the site's scheduler would.
do_action( 'internal_comments/migration/run' );

$tiparna_ic_loaded = true;

// Every row calls the plugin's functions, which an aborted run of UninstallTest's floor row keeps from loading by leaving the entry's Requires PHP header raised; PluginBootTest reports a boot that fails once they have loaded.
if ( ! function_exists( 'tiparna_ic_plugin' ) ) {
	fwrite( STDERR, "The plugin's functions did not load; activate it, restore the entry file's Requires headers and complete the build, then run the suite again.\n" );
	exit( 1 );
}
