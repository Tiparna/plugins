<?php declare( strict_types=1 );

namespace DeepWebSolutions\LockedPaymentMethods\Tests\Integration;

use DeepWebSolutions\LockedPaymentMethods\Migrations;
use DeepWebSolutions\LockedPaymentMethods\Options;
use DeepWebSolutions\LockedPaymentMethods\Plugin;
use DeepWebSolutions\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use DeepWebSolutions\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( ...self::KEYS, ...self::V1_KEYS );

	// v1.3.5's settings, as its free and premium builds stored them.
	protected const array V1_KEYS = array(
		'dws-wc-lpm_general_locked-payment-methods',
		'dws-wc-lpm_general_unlock-via-user-role',
		'dws-wc-lpm_general_full-access-user-roles',
		'dws-wc-lpm_general_unlock-via-user-meta',
		'dws-wc-lpm_general_unlock-via-order-meta',
		'dws-wc-lpm_integrations_unlock-via-groups',
		'dws-wc-lpm_integrations_unlock-via-wc-memberships',
		'dws-wc-lpm_plugin_remove-data-uninstall',
	);

	protected const array KEYS = array(
		Options::LOCKED_METHODS,
		Options::UNLOCK_VIA_USER_ROLES,
		Options::FULL_ACCESS_ROLES,
		Options::UNLOCK_VIA_USER_PROFILES,
		Options::UNLOCK_VIA_ORDERS,
		Options::UNLOCK_VIA_GROUPS,
		Options::UNLOCK_VIA_WC_MEMBERSHIPS,
		Options::DELETE_DATA,
	);

	#[After]
	protected function restore_the_revision(): void {
		update_option( Plugin::PREFIX . '_revision', \count( Migrations::get_steps() ) );
	}

	// The runner's time budget lasts for its request, and this process's bootstrap spends it when it migrates a new site, so the row runs as a request of its own.
	#[RunInSeparateProcess]
	public function test_the_runner_brings_a_new_site_to_the_latest_revision_with_every_default_autoloaded(): void {
		global $wpdb;

		foreach ( array( ...self::KEYS, ...self::V1_KEYS ) as $key ) {
			delete_option( $key );
		}
		update_option( Plugin::PREFIX . '_revision', 0 );

		dws_lpmwc_plugin()->migrations?->run();

		self::assertSame( \count( Migrations::get_steps() ), MigrationRunner::get_revision( Plugin::PREFIX . '_revision' ) );
		self::assertEqualsCanonicalizing( \array_keys( Options::DEFAULTS ), self::KEYS, 'KEYS lists every key in Options::DEFAULTS.' );
		self::assertSame( Options::DEFAULTS, \array_combine( \array_keys( Options::DEFAULTS ), \array_map( 'get_option', \array_keys( Options::DEFAULTS ) ) ) );
		foreach ( self::KEYS as $key ) {
			self::assertSame( 'on', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $key ) ), $key ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored autoload flag.
		}
	}

	public function test_the_step_copies_v1s_settings_and_leaves_v1s_rows_in_place(): void {
		$v1 = array(
			'dws-wc-lpm_general_locked-payment-methods' => array( 'cod', 'bacs' ),
			'dws-wc-lpm_general_unlock-via-user-role'   => 'no',
			'dws-wc-lpm_general_full-access-user-roles' => array( 'administrator' ),
			'dws-wc-lpm_general_unlock-via-user-meta'   => 'no',
			'dws-wc-lpm_general_unlock-via-order-meta'  => 'yes',
			'dws-wc-lpm_integrations_unlock-via-groups' => 'yes',
			'dws-wc-lpm_integrations_unlock-via-wc-memberships' => 'yes',
			'dws-wc-lpm_plugin_remove-data-uninstall'   => 'yes',
		);
		foreach ( self::KEYS as $key ) {
			delete_option( $key );
		}
		foreach ( $v1 as $key => $value ) {
			update_option( $key, $value );
		}

		Migrations::get_steps()[0]();

		self::assertSame(
			array(
				Options::LOCKED_METHODS            => array( 'cod', 'bacs' ),
				Options::UNLOCK_VIA_USER_ROLES     => 'no',
				Options::FULL_ACCESS_ROLES         => array( 'administrator' ),
				Options::UNLOCK_VIA_USER_PROFILES  => 'no',
				Options::UNLOCK_VIA_ORDERS         => 'yes',
				Options::UNLOCK_VIA_GROUPS         => 'yes',
				Options::UNLOCK_VIA_WC_MEMBERSHIPS => 'yes',
				Options::DELETE_DATA               => 'yes',
			),
			\array_combine( self::KEYS, \array_map( 'get_option', self::KEYS ) )
		);
		self::assertSame( $v1, \array_combine( \array_keys( $v1 ), \array_map( 'get_option', \array_keys( $v1 ) ) ) );
	}

	public function test_the_step_keeps_the_values_a_site_stored(): void {
		update_option( Options::DELETE_DATA, 'yes' );
		update_option( Options::LOCKED_METHODS, array() );
		update_option( 'dws-wc-lpm_plugin_remove-data-uninstall', 'no' );
		update_option( 'dws-wc-lpm_general_locked-payment-methods', array( 'cod' ) );

		Migrations::get_steps()[0]();

		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertSame( array(), get_option( Options::LOCKED_METHODS ) );
	}

	public function test_the_step_reads_a_lone_v1_string_as_a_list_and_stores_the_default_for_a_value_of_the_wrong_kind(): void {
		foreach ( self::KEYS as $key ) {
			delete_option( $key );
		}
		update_option( 'dws-wc-lpm_general_unlock-via-user-role', 'maybe' );
		update_option( 'dws-wc-lpm_general_locked-payment-methods', 'cod' );
		update_option( 'dws-wc-lpm_general_full-access-user-roles', array( 'editor', 7, array( 'nested' ) ) );

		Migrations::get_steps()[0]();
		Migrations::get_steps()[1]();

		self::assertSame( 'yes', get_option( Options::UNLOCK_VIA_USER_ROLES ) );
		self::assertSame( array( 'cod' ), get_option( Options::LOCKED_METHODS ) );
		self::assertSame( array( 'editor' ), get_option( Options::FULL_ACCESS_ROLES ) );
	}

	public function test_v1s_settings_map_onto_the_plugins_settings_one_to_one(): void {
		$v1_keys = array();
		foreach ( Options::V1_SETTINGS as $group => $fields ) {
			foreach ( \array_keys( $fields ) as $id ) {
				$v1_keys[] = "dws-wc-lpm_{$group}_{$id}";
			}
		}

		self::assertEqualsCanonicalizing( self::V1_KEYS, $v1_keys );
		self::assertEqualsCanonicalizing( self::KEYS, \array_merge( ...\array_values( \array_map( 'array_values', Options::V1_SETTINGS ) ) ) );
		self::assertEqualsCanonicalizing( self::KEYS, \array_keys( Options::DEFAULTS ) );
	}

	public function test_the_step_throws_when_a_setting_cannot_be_stored(): void {
		global $wpdb;

		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}dws_lpmwc_missing" : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );
		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option ' . Options::DELETE_DATA . ' could not be stored.' ) );
			Migrations::get_steps()[1]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}
}
