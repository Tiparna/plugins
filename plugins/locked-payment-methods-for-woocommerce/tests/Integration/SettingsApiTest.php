<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class SettingsApiTest extends TestCase {
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_lpmwc_locked_payment_methods', 'tiparna_lpmwc_unlock_via_user_roles', 'tiparna_lpmwc_full_access_user_roles', 'tiparna_lpmwc_unlock_via_groups', 'tiparna_lpmwc_unlock_via_wc_memberships', Options::DELETE_DATA, 'tiparna_lpmwc_general_extra' );

	public static function stored_settings(): array {
		return array(
			'switch-on'         => array( 'tiparna_lpmwc_unlock_via_user_roles', 'yes', 'unlock-via-user-role', 'general', true ),
			'switch-off'        => array( 'tiparna_lpmwc_unlock_via_user_roles', 'no', 'unlock-via-user-role', 'general', false ),
			'list'              => array( 'tiparna_lpmwc_full_access_user_roles', array( 'shop_manager', 7 ), 'full-access-user-roles', 'general', array( 'shop_manager' ) ),
			'not-a-list'        => array( 'tiparna_lpmwc_full_access_user_roles', 'shop_manager', 'full-access-user-roles', 'general', array( 'administrator', 'shop_manager' ) ),
			'integration-on'    => array( 'tiparna_lpmwc_unlock_via_groups', 'yes', 'unlock-via-groups', 'integrations', true ),
			'memberships-on'    => array( 'tiparna_lpmwc_unlock_via_wc_memberships', 'yes', 'unlock-via-wc-memberships', 'integrations', true ),
			'consent-malformed' => array( Options::DELETE_DATA, 'maybe', 'remove-data-uninstall', 'plugin', false ),
			'group-with-suffix' => array( Options::DELETE_DATA, 'yes', 'remove-data-uninstall', 'plugin-settings', true ),
			'group-in-field-id' => array( 'tiparna_lpmwc_unlock_via_user_roles', 'yes', 'general/unlock-via-user-role', null, true ),
		);
	}

	public static function paths(): array {
		return array(
			'group'           => array(
				'unlock-via-user-role',
				'general',
				array( array( 'group', true, 'unlock-via-user-role' ) ),
				'group',
				array( 'locked_payment_methods_for_woocommerce/general_settings/get_validated_option_value' ),
			),
			'group-in-the-id' => array(
				'general/unlock-via-user-role',
				null,
				array(
					array( 'group', true, 'unlock-via-user-role' ),
					array( 'section', 'group', 'general/unlock-via-user-role' ),
				),
				'section',
				array( 'locked_payment_methods_for_woocommerce/general_settings/get_validated_option_value', 'locked_payment_methods_for_woocommerce/settings/get_validated_option_value' ),
			),
		);
	}

	#[DataProvider( 'stored_settings' )]
	public function test_a_setting_reads_validated_by_its_v1_field_and_group( string $key, mixed $stored, string $field_id, ?string $group, array|bool $expected ): void {
		update_option( $key, $stored );

		self::assertSame( $stored, dws_lpmwc_get_raw_setting( $field_id, $group ) );
		self::assertSame( $expected, dws_lpmwc_get_validated_setting( $field_id, $group ) );
		self::assertSame( array( array( 'dws_lpmwc_get_raw_setting', "get_option() on $key" ), array( 'dws_lpmwc_get_validated_setting', "get_option() on $key" ) ), $this->deprecated );
	}

	public function test_missing_settings_read_as_v1_defaults(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		self::assertSame( array(), dws_lpmwc_get_validated_setting( 'locked-payment-methods', 'general' ) );
		self::assertTrue( dws_lpmwc_get_validated_setting( 'unlock-via-user-role', 'general' ) );
		self::assertSame( array( 'administrator', 'shop_manager' ), dws_lpmwc_get_validated_setting( 'full-access-user-roles', 'general' ) );
		self::assertFalse( dws_lpmwc_get_validated_setting( 'remove-data-uninstall', 'plugin' ) );
	}

	public function test_an_unknown_field_reads_as_null(): void {
		self::assertNull( dws_lpmwc_get_raw_setting( 'unknown', 'general' ) );
		self::assertNull( dws_lpmwc_get_validated_setting( 'unknown', 'general' ) );
		self::assertNull( dws_lpmwc_get_validated_setting( 'unlock-via-user-role', 'unknown' ) );
		self::assertNull( dws_lpmwc_get_validated_setting( 'unlock-via-user-role' ) );
		self::assertSame( array( 'dws_lpmwc_get_validated_setting', 'get_option()' ), \end( $this->deprecated ) );
	}

	// v1 read any field of a known group from its option, such as one an extension adds through the group's field filter.
	public function test_a_field_an_extension_added_to_a_group_reads_from_its_option(): void {
		update_option( 'tiparna_lpmwc_general_extra', 'kept' );

		self::assertSame( 'kept', dws_lpmwc_get_raw_setting( 'extra', 'general' ) );
		self::assertSame( 'kept', dws_lpmwc_get_validated_setting( 'extra', 'general-settings' ) );
		self::assertSame( 'kept', dws_lpmwc_get_validated_setting( 'general/extra' ) );
		self::assertNull( dws_lpmwc_get_raw_setting( 'extra', 'unknown' ) );
	}

	public function test_a_value_validates_against_its_fields_routine(): void {
		self::assertTrue( dws_lpmwc_validate_setting( null, 'unlock-via-user-meta', 'general' ) );
		self::assertFalse( dws_lpmwc_validate_setting( 'maybe', 'remove-data-uninstall', 'plugin' ) );
		self::assertSame( array( 'bacs' ), dws_lpmwc_validate_setting( array( 'bacs', 7 ), 'general/locked-payment-methods' ) );
		self::assertSame( array( 'administrator', 'shop_manager' ), dws_lpmwc_validate_setting( null, 'full-access-user-roles', 'general' ) );
		self::assertSame( 'yes', dws_lpmwc_validate_setting( 'yes', 'unlock-via-user-role', 'unknown' ) );
		self::assertSame( \array_fill( 0, 5, array( 'dws_lpmwc_validate_setting', '' ) ), $this->deprecated );
	}

	public function test_a_read_of_the_locked_list_names_what_answers_for_it(): void {
		$group = 'locked_payment_methods_for_woocommerce/general_settings/get_validated_option_value';
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( 'cod' ) );
		$this->listen_on( $group );

		self::assertSame( array( 'cod' ), dws_lpmwc_get_validated_general_setting( 'locked-payment-methods' ) );
		self::assertSame(
			array(
				array( 'dws_lpmwc_get_validated_general_setting', 'tiparna_lpmwc_get_locked_payment_method_ids(), the locked_payment_methods_for_woocommerce/payment_method/locked_ids filter or tiparna_lpmwc_is_payment_method_locked()' ),
				array( $group, 'locked_payment_methods_for_woocommerce/payment_method/locked_ids' ),
			),
			$this->deprecated
		);
	}

	// v1 fired its section filter only for a read through the section, which names the group in the field id.
	#[DataProvider( 'paths' )]
	public function test_a_validated_value_passes_the_v1_filters_of_its_path_alone( string $field_id, ?string $group, array $expected, string $filtered, array $deprecated ): void {
		update_option( 'tiparna_lpmwc_unlock_via_user_roles', 'yes' );
		$seen    = array();
		$filters = array(
			'locked_payment_methods_for_woocommerce/general_settings/get_validated_option_value' => static function ( mixed $value, string $field_id ) use ( &$seen ): mixed {
				$seen[] = array( 'group', $value, $field_id );
				return 'group';
			},
			'locked_payment_methods_for_woocommerce/settings/get_validated_option_value'         => static function ( mixed $value, string $field_id ) use ( &$seen ): mixed {
				$seen[] = array( 'section', $value, $field_id );
				return 'section';
			},
		);
		foreach ( $filters as $hook => $filter ) {
			add_filter( $hook, $filter, 10, 2 );
		}

		try {
			$value = dws_lpmwc_get_validated_setting( $field_id, $group );
		} finally {
			foreach ( $filters as $hook => $filter ) {
				remove_filter( $hook, $filter );
			}
		}

		self::assertSame( $filtered, $value );
		self::assertSame( $expected, $seen );
		self::assertSame( array( array( 'dws_lpmwc_get_validated_setting', 'get_option() on tiparna_lpmwc_unlock_via_user_roles' ), ...\array_map( static fn ( string $hook ): array => array( $hook, 'option_tiparna_lpmwc_unlock_via_user_roles' ), $deprecated ) ), $this->deprecated );
	}

	// v1 read every id through the section's filter, so an extension answered for an id no group maps.
	public function test_a_section_read_of_an_id_no_group_maps_passes_the_v1_section_filter(): void {
		$seen    = array();
		$section = static function ( mixed $value, string $field_id ) use ( &$seen ): mixed {
			$seen[] = array( $value, $field_id );
			return "extension:$field_id";
		};
		add_filter( 'locked_payment_methods_for_woocommerce/settings/get_validated_option_value', $section, 10, 2 );

		try {
			$values = array( dws_lpmwc_get_validated_setting( 'extension-field' ), dws_lpmwc_get_validated_setting( 'other/field' ), dws_lpmwc_get_validated_setting( 'field', 'other' ) );
		} finally {
			remove_filter( 'locked_payment_methods_for_woocommerce/settings/get_validated_option_value', $section );
		}

		self::assertSame( array( 'extension:extension-field', 'extension:other/field', null ), $values );
		self::assertSame( array( array( null, 'extension-field' ), array( null, 'other/field' ) ), $seen );
		$read = array( 'dws_lpmwc_get_validated_setting', 'get_option()' );
		self::assertSame( array( $read, array( 'locked_payment_methods_for_woocommerce/settings/get_validated_option_value', 'get_option' ), $read, array( 'locked_payment_methods_for_woocommerce/settings/get_validated_option_value', 'get_option' ), $read ), $this->deprecated );
	}
}
