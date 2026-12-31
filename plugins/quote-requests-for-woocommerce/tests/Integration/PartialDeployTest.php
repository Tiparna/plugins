<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class PartialDeployTest extends TestCase {
	use RunsRequestsTrait;

	protected const string NOTICE = 'Quote Requests for WooCommerce is missing some of its files, so its features stay off until the plugin is reinstalled.';

	// Prints whether the plugin booted and what an administrator and a visitor see of the admin notices.
	protected const string PROBE = <<<'PHP'
		require_once ABSPATH . 'wp-admin/includes/plugin.php'; // The framework's notices read the plugin's header.
		$seen = array( 'booted' => did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) );
		foreach ( array( 'administrator' => 1, 'visitor' => 0 ) as $viewer => $user_id ) {
			wp_set_current_user( $user_id );
			ob_start();
			do_action( 'all_admin_notices' );
			$seen[ $viewer ] = html_entity_decode( wp_strip_all_tags( (string) ob_get_clean() ) );
		}

		echo wp_json_encode( $seen );
		PHP;

	public static function missing_build_files(): array {
		return array(
			'bootstrap-package' => array( 'vendor-prefixed/tiparna/framework-bootstrap/load.php' ),
			'blocks-manifest'   => array( 'blocks/build/blocks-manifest.php' ),
			'style-build'       => array( 'assets/build/quotes-screens.asset.php' ),
		);
	}

	public function test_a_complete_build_boots_and_shows_no_build_notice(): void {
		$request = self::request( self::PROBE );

		self::assertSame( 0, $request['status'], $request['output'] );
		$seen = \json_decode( $request['last'], true );
		self::assertSame( 1, $seen['booted'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['administrator'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['visitor'] );
	}

	#[DataProvider( 'missing_build_files' )]
	#[Group( 'changes-files' )]
	public function test_a_missing_build_file_shows_the_build_notice_to_plugin_managers_and_boots_nothing( string $file ): void {
		$path = \dirname( TIPARNA_QRWC_FILE ) . "/$file";
		\rename( $path, "$path.hidden" );
		try {
			$request = self::request( self::PROBE );
		} finally {
			\rename( "$path.hidden", $path );
		}

		self::assertSame( 0, $request['status'], $request['output'] );
		$seen = \json_decode( $request['last'], true );
		self::assertSame( 0, $seen['booted'] );
		self::assertStringContainsString( self::NOTICE, $seen['administrator'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['visitor'] );
	}
}
