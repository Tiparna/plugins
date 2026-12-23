<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Uninstallation\Uninstaller;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RunsRequestsTrait;

#[CoversNothing]
final class PartialDeployTest extends TestCase {
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( Options::LOCKED_METHODS );

	protected const string NOTICE = 'Locked Payment Methods for WooCommerce is missing some of its files, so every locked payment method stays hidden from every customer until the plugin is reinstalled.';

	protected const string HIDDEN = 'While Locked Payment Methods for WooCommerce is not running, every locked payment method stays hidden from every customer.';

	// Prints the texts of the admin notices an administrator sees.
	protected const string NOTICES = <<<'PHP'
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		wp_set_current_user( 1 );
		ob_start();
		do_action( 'all_admin_notices' );
		$html = Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . ob_get_clean() . '</body></html>', LIBXML_NOERROR );
		echo wp_json_encode( array_map( static fn ( Dom\Element $notice ): string => trim( $notice->textContent ), iterator_to_array( $html->querySelectorAll( 'div.notice' ) ) ) );
		PHP;

	// Prints whether the plugin booted and what an administrator and a visitor see of the admin notices, and whether the visitor is offered the locked cash on delivery.
	protected const string PROBE = <<<'PHP'
		require_once ABSPATH . 'wp-admin/includes/plugin.php'; // The framework's notices read the plugin's header.
		$seen = array( 'booted' => did_action( 'locked_payment_methods_for_woocommerce/boot/succeeded' ) );
		foreach ( array( 'administrator' => 1, 'visitor' => 0 ) as $viewer => $user_id ) {
			wp_set_current_user( $user_id );
			ob_start();
			do_action( 'all_admin_notices' );
			$seen[ $viewer ] = html_entity_decode( wp_strip_all_tags( (string) ob_get_clean() ) );
		}

		$seen['offered'] = array_key_exists( 'cod', apply_filters( 'woocommerce_available_payment_gateways', WC()->payment_gateways()->payment_gateways() ) );

		echo wp_json_encode( $seen );
		PHP;


	#[Before]
	protected function lock_cash_on_delivery(): void {
		update_option( Options::LOCKED_METHODS, array( 'cod' ) );
	}

	public static function missing_build_files(): array {
		return array(
			'bootstrap-package' => array( 'vendor-prefixed/tiparna/framework-bootstrap/load.php' ),
		);
	}

	public function test_a_complete_build_boots_and_shows_no_build_notice(): void {
		$request = self::request( self::PROBE );

		self::assertSame( 0, $request['status'], $request['output'] );
		$seen = \json_decode( $request['last'], true );
		self::assertSame( 1, $seen['booted'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['administrator'] );
		self::assertStringNotContainsString( self::NOTICE, $seen['visitor'] );
		self::assertFalse( $seen['offered'] );
	}

	#[DataProvider( 'missing_build_files' )]
	public function test_a_missing_build_file_shows_the_build_notice_to_plugin_managers_and_boots_nothing( string $file ): void {
		$path = \dirname( TIPARNA_LPMWC_FILE ) . "/$file";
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
		self::assertFalse( $seen['offered'] );
	}

	public function test_a_blocked_boot_adds_that_every_locked_method_stays_hidden(): void {
		$request = self::request( self::NOTICES, '--skip-plugins=woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertContains( self::HIDDEN, (array) \json_decode( $request['last'], true ), $request['output'] );
	}

	public function test_a_failed_boot_adds_below_the_frameworks_notice_that_every_locked_method_stays_hidden(): void {
		$request = self::request( self::NOTICES, '--require=' . \dirname( __DIR__ ) . '/Support/fails-the-boot.php' );

		self::assertSame( 0, $request['status'], $request['output'] );
		$notices = (array) \json_decode( $request['last'], true );
		$failed  = \array_key_first( \array_filter( $notices, static fn ( mixed $notice ): bool => \str_contains( (string) $notice, 'could not finish starting' ) ) );
		self::assertIsInt( $failed, $request['output'] );
		self::assertSame( self::HIDDEN, $notices[ $failed + 1 ] ?? null, $request['output'] );
	}

	#[RunInSeparateProcess]
	public function test_an_uninstall_whose_engine_is_missing_keeps_the_data_and_lets_the_web_delete_the_files(): void {
		$consent = get_option( Options::DELETE_DATA );
		update_option( Options::DELETE_DATA, 'yes' );
		$log = (string) \tempnam( \sys_get_temp_dir(), \str_replace( '_', '-', Plugin::PREFIX ) . '-uninstall-' );
		\ini_set( 'error_log', $log ); // The child process's stderr would fail the test.
		\spl_autoload_register(
			static function ( string $class_name ): void {
				if ( Uninstaller::class === $class_name ) {
					throw new \Error( "Failed opening required '$class_name'." ); // Stands in for an engine that cannot load.
				}
			},
			true,
			true
		);

		try {
			self::assertTrue( uninstall_plugin( plugin_basename( TIPARNA_LPMWC_FILE ) ) );
			self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
			self::assertStringContainsString( 'kept its data on uninstall', (string) \file_get_contents( $log ) );
		} finally {
			\unlink( $log );
			false === $consent ? delete_option( Options::DELETE_DATA ) : update_option( Options::DELETE_DATA, $consent );
		}
	}
}
