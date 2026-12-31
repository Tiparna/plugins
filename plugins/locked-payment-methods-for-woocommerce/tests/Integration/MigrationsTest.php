<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Capabilities;
use Tiparna\LockedPaymentMethods\Migrations;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\LockedPaymentMethods\Tests\Support\CreatesUsersTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	use CreatesUsersTrait;
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( ...self::KEYS, ...self::V1_KEYS, 'locked_payment_methods_for_woocommerce_version', 'tiparna_lpmwc_capabilities' );

	// v1.3.5's settings, as its free build stored them.
	protected const array V1_KEYS = array(
		'dws-wc-lpm_general_locked-payment-methods',
		'dws-wc-lpm_general_unlock-via-user-role',
		'dws-wc-lpm_general_full-access-user-roles',
		'dws-wc-lpm_general_unlock-via-user-meta',
		'dws-wc-lpm_plugin_remove-data-uninstall',
	);

	protected const array KEYS = array(
		'tiparna_lpmwc_locked_payment_methods',
		'tiparna_lpmwc_unlock_via_user_roles',
		'tiparna_lpmwc_full_access_user_roles',
		'tiparna_lpmwc_unlock_via_user_profiles',
		'tiparna_lpmwc_unlock_via_orders',
		'tiparna_lpmwc_unlock_via_groups',
		'tiparna_lpmwc_unlock_via_wc_memberships',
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

		tiparna_lpmwc_plugin()->migrations?->run();

		self::assertSame( \count( Migrations::get_steps() ), MigrationRunner::get_revision( Plugin::PREFIX . '_revision' ) );
		$defaults = Options::get_defaults();
		self::assertEqualsCanonicalizing( \array_keys( $defaults ), self::KEYS, 'KEYS lists every setting in Options::SETTINGS.' );
		self::assertSame( $defaults, \array_combine( \array_keys( $defaults ), \array_map( 'get_option', \array_keys( $defaults ) ) ) );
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
			'dws-wc-lpm_plugin_remove-data-uninstall'   => 'yes',
		);
		foreach ( self::KEYS as $key ) {
			delete_option( $key );
		}

		foreach ( $v1 as $key => $value ) {
			update_option( $key, $value );
		}

		Migrations::get_steps()[1]();

		self::assertSame(
			array(
				'tiparna_lpmwc_locked_payment_methods'    => array( 'cod', 'bacs' ),
				'tiparna_lpmwc_unlock_via_user_roles'     => 'no',
				'tiparna_lpmwc_full_access_user_roles'    => array( 'administrator' ),
				'tiparna_lpmwc_unlock_via_user_profiles'  => 'no',
				'tiparna_lpmwc_unlock_via_orders'         => false,
				'tiparna_lpmwc_unlock_via_groups'         => false,
				'tiparna_lpmwc_unlock_via_wc_memberships' => false,
				Options::DELETE_DATA                      => 'yes',
			),
			\array_combine( self::KEYS, \array_map( 'get_option', self::KEYS ) )
		);
		self::assertSame( $v1, \array_combine( \array_keys( $v1 ), \array_map( 'get_option', \array_keys( $v1 ) ) ) );
	}

	// An extension could add a field to one of v1's groups, while a row outside them is no setting. The names sort the row to pass over first, as the database answers them.
	public function test_the_step_copies_a_field_an_extension_added_to_a_v1_group(): void {
		update_option( 'dws-wc-lpm_groups-settings_7', array( 'cod' ) );
		update_option( 'dws-wc-lpm_plugin_extra', array( 'kept' => 7 ) );

		try {
			Migrations::get_steps()[1]();

			self::assertSame( array( 'kept' => 7 ), get_option( 'tiparna_lpmwc_plugin_extra' ) );
			self::assertSame( array( 'kept' => 7 ), get_option( 'dws-wc-lpm_plugin_extra' ) );
			self::assertFalse( get_option( 'tiparna_lpmwc_groups-settings_7' ) );
		} finally {
			\array_map( 'delete_option', array( 'dws-wc-lpm_groups-settings_7', 'dws-wc-lpm_plugin_extra', 'tiparna_lpmwc_plugin_extra' ) );
		}
	}

	// When WooCommerce is updated, it stores the default of each setting whose field does not opt out, which comes before the migrations where one run updates both plugins.
	public function test_v1s_settings_are_copied_where_woocommerce_was_updated_first(): void {
		foreach ( self::KEYS as $key ) {
			delete_option( $key );
		}

		update_option( 'dws-wc-lpm_general_locked-payment-methods', array( 'bacs' ) );
		update_option( 'dws-wc-lpm_plugin_extra', 'kept' );
		$extra = static fn ( array $fields ): array => $fields + array(
			'extra' => array(
				'type'    => 'text',
				'default' => 'new',
			),
		);
		add_filter( 'locked_payment_methods_for_woocommerce/plugin_settings/get_group_fields', $extra );

		try {
			new \ReflectionMethod( \WC_Install::class, 'create_options' )->invoke( null );
			Migrations::get_steps()[1]();

			self::assertSame( array( array( 'bacs' ), 'kept' ), \array_map( 'get_option', array( 'tiparna_lpmwc_locked_payment_methods', 'tiparna_lpmwc_plugin_extra' ) ) );
		} finally {
			remove_filter( 'locked_payment_methods_for_woocommerce/plugin_settings/get_group_fields', $extra );
			\array_map( 'delete_option', array( 'dws-wc-lpm_plugin_extra', 'tiparna_lpmwc_plugin_extra' ) );
		}
	}

	// A site can hand v1's capabilities to roles of its own and deny them to a role, and v1's names stay in no role.
	public function test_the_capabilities_step_carries_each_v1_capability_every_role_holds_or_denies_to_its_new_name(): void {
		wp_cache_flush(); // The uninstall tests change the roles in processes of their own, and this test stores back the copy it reads.
		wp_roles()->for_site();
		$stored = get_option( wp_roles()->role_key );
		add_role(
			'tiparna_lpmwc_auditor',
			'Auditor',
			array(
				'read'                             => true,
				'unlock_dws_lpm_via_orders'        => true,
				'unlock_dws_lpm_via_user_profiles' => false,
			)
		);
		get_role( 'shop_manager' )?->add_cap( 'unlock_dws_lpm_via_orders', false );

		try {
			Migrations::get_steps()[0]();
			$auditor = get_role( 'tiparna_lpmwc_auditor' )?->capabilities;
			$manager = get_role( 'shop_manager' )?->capabilities;
			$row     = get_option( wp_roles()->role_key );
		} finally {
			update_option( wp_roles()->role_key, $stored );
			wp_roles()->for_site();
		}

		self::assertSame(
			array(
				'read'                                 => true,
				Capabilities::UNLOCK_VIA_ORDERS        => true,
				Capabilities::UNLOCK_VIA_USER_PROFILES => false,
			),
			$auditor
		);
		self::assertSame( $auditor, $row['tiparna_lpmwc_auditor']['capabilities'] );
		self::assertFalse( $manager[ Capabilities::UNLOCK_VIA_ORDERS ] ?? null );
		self::assertArrayNotHasKey( 'unlock_dws_lpm_via_orders', $manager );
	}

	public function test_the_capabilities_step_renames_what_a_user_was_given_or_denied_directly(): void {
		self::create_users( 'lpm-migrations', 'shop_manager' );
		$user = get_userdata( self::$users['shop_manager'] );
		$user->add_cap( 'unlock_dws_lpm_via_orders' );
		$user->add_cap( 'unlock_dws_lpm_via_user_profiles', false );

		Migrations::get_steps()[0]();

		self::assertSame(
			array(
				'shop_manager'                         => true,
				Capabilities::UNLOCK_VIA_ORDERS        => true,
				Capabilities::UNLOCK_VIA_USER_PROFILES => false,
			),
			get_userdata( $user->ID )->caps
		);
	}

	// A request killed right after the rename leaves v1's names in a persistent cache.
	public function test_the_capabilities_step_cleans_the_cached_users_an_interrupted_run_had_renamed(): void {
		global $wpdb;
		self::create_users( 'lpm-interrupted', 'subscriber' );
		$user = get_userdata( self::$users['subscriber'] );
		$user->add_cap( 'unlock_dws_lpm_via_orders' );
		get_user_meta( $user->ID );
		$row = array(
			'user_id'  => $user->ID,
			'meta_key' => $user->cap_key,
		);
		$wpdb->update( $wpdb->usermeta, array( 'meta_value' => maybe_serialize( array( Capabilities::UNLOCK_VIA_ORDERS => true ) ) ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stands in for the rename whose request was killed.

		Migrations::get_steps()[0]();

		self::assertTrue( get_userdata( $user->ID )->has_cap( Capabilities::UNLOCK_VIA_ORDERS ) );
	}

	public static function failing_capability_queries(): array {
		return array(
			'roles' => array( 'SET option_value = REPLACE(' ),
			'users' => array( 'SET meta_value = REPLACE(' ),
		);
	}

	#[DataProvider( 'failing_capability_queries' )]
	public function test_the_capabilities_step_throws_when_a_query_fails( string $part ): void {
		global $wpdb;
		$fail     = static fn ( string $query ): string => \str_contains( $query, $part ) ? 'broken' : $query;
		add_filter( 'query', $fail );
		$suppress = $wpdb->suppress_errors();

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The capability unlock_dws_lpm_via_user_profiles could not be renamed.' ) );
			Migrations::get_steps()[0]();
		} finally {
			$wpdb->suppress_errors( $suppress );
			remove_filter( 'query', $fail );
		}
	}

	public function test_the_capabilities_step_throws_when_v1s_grants_cannot_be_recorded(): void {
		global $wpdb;
		update_option( 'locked_payment_methods_for_woocommerce_version', array( 'v1' => '["unlock_dws_lpm_via_user_profiles"]' ) );
		delete_option( 'tiparna_lpmwc_capabilities' );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'tiparna_lpmwc_capabilities'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option tiparna_lpmwc_capabilities could not be stored.' ) );
			Migrations::get_steps()[0]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public function test_the_step_keeps_the_values_a_site_stored(): void {
		update_option( Options::DELETE_DATA, 'yes' );
		update_option( 'tiparna_lpmwc_locked_payment_methods', array() );
		update_option( 'dws-wc-lpm_plugin_remove-data-uninstall', 'no' );
		update_option( 'dws-wc-lpm_general_locked-payment-methods', array( 'cod' ) );

		Migrations::get_steps()[1]();

		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertSame( array(), get_option( 'tiparna_lpmwc_locked_payment_methods' ) );
	}

	public function test_the_step_reads_a_lone_v1_string_as_a_list_and_stores_every_switch_as_yes_or_no(): void {
		foreach ( self::KEYS as $key ) {
			delete_option( $key );
		}

		update_option( 'dws-wc-lpm_general_unlock-via-user-role', '1' );
		update_option( 'dws-wc-lpm_general_unlock-via-user-meta', 'off' );
		update_option( 'dws-wc-lpm_general_locked-payment-methods', 'cod' );

		Migrations::get_steps()[1]();

		self::assertSame( 'yes', get_option( 'tiparna_lpmwc_unlock_via_user_roles' ) );
		self::assertSame( 'no', get_option( 'tiparna_lpmwc_unlock_via_user_profiles' ) );
		self::assertSame( array( 'cod' ), get_option( 'tiparna_lpmwc_locked_payment_methods' ) );
	}

	// The seeding step would store an empty list of locked payment methods over v1's, which the lock reads until then.
	public function test_the_settings_step_throws_when_v1s_settings_cannot_be_read(): void {
		global $wpdb;
		$fail       = static fn ( string $query ): string => \str_contains( $query, 'option_name LIKE' ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( "v1's settings could not be read." ) );
			Migrations::get_steps()[1]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public function test_the_settings_step_throws_when_a_field_cannot_be_stored(): void {
		global $wpdb;
		update_option( 'dws-wc-lpm_plugin_remove-data-uninstall', 'yes' );
		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_lpmwc_missing" : $query;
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

	public function test_the_seeding_step_throws_when_a_default_cannot_be_stored(): void {
		global $wpdb;
		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_lpmwc_missing" : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option ' . Options::DELETE_DATA . ' could not be stored.' ) );
			Migrations::get_steps()[2]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}
}
