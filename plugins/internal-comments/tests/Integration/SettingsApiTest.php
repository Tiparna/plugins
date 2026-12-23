<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Options;
use Tiparna\InternalComments\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class SettingsApiTest extends TestCase {
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( Options::POST_TYPES, Options::PRIVATE_COMMENTS, Options::DELETE_DATA, 'tiparna_ic_general_extra' );

	public static function stored_settings(): array {
		return array(
			'post-types'        => array( Options::POST_TYPES, array( 'post', 'page' ), 'post-types', 'general', array( 'post', 'page' ) ),
			'unknown-type'      => array( Options::POST_TYPES, array( 'post', 'tiparna_ic_missing' ), 'post-types', 'general', array( 'post' ) ),
			'types-not-a-list'  => array( Options::POST_TYPES, 'post', 'post-types', 'general', array() ),
			'private-on'        => array( Options::PRIVATE_COMMENTS, 'yes', 'enable-private-comments', 'general', true ),
			'private-off'       => array( Options::PRIVATE_COMMENTS, 'no', 'enable-private-comments', 'general', false ),
			'consent-on'        => array( Options::DELETE_DATA, 'yes', 'remove-data-uninstall', 'plugin', true ),
			'consent-malformed' => array( Options::DELETE_DATA, 'maybe', 'remove-data-uninstall', 'plugin', false ),
			'group-with-suffix' => array( Options::DELETE_DATA, 'yes', 'remove-data-uninstall', 'plugin-settings', true ),
			'group-in-field-id' => array( Options::PRIVATE_COMMENTS, 'yes', 'general/enable-private-comments', null, true ),
		);
	}

	#[DataProvider( 'stored_settings' )]
	public function test_a_setting_reads_from_its_row_by_v1s_ids_validated_by_its_field( string $row, mixed $stored, string $field_id, ?string $group, array|bool $expected ): void {
		update_option( $row, $stored );

		self::assertSame( $stored, dws_ic_get_raw_setting( $field_id, $group ) );
		self::assertSame( $expected, dws_ic_get_validated_setting( $field_id, $group ) );
		self::assertSame( array( array( 'dws_ic_get_raw_setting', "get_option() on $row" ), array( 'dws_ic_get_validated_setting', "get_option() on $row" ) ), $this->deprecated );
	}

	public function test_missing_settings_read_as_v1_defaults(): void {
		foreach ( self::OPTIONS as $row ) {
			delete_option( $row );
		}

		self::assertNull( dws_ic_get_raw_setting( 'post-types', 'general' ) );
		self::assertSame( array(), dws_ic_get_validated_setting( 'post-types', 'general' ) );
		self::assertFalse( dws_ic_get_validated_setting( 'enable-private-comments', 'general' ) );
		self::assertFalse( dws_ic_get_validated_setting( 'remove-data-uninstall', 'plugin' ) );
		self::assertSame( array(), tiparna_ic_get_selected_post_types() );
		self::assertFalse( tiparna_ic_are_enabled_private_comments() );
	}

	public function test_an_unknown_field_or_group_reads_as_null(): void {
		self::assertNull( dws_ic_get_raw_setting( 'unknown', 'general' ) );
		self::assertNull( dws_ic_get_validated_setting( 'unknown', 'general' ) );
		self::assertNull( dws_ic_get_validated_setting( 'post-types', 'unknown' ) );
		self::assertNull( dws_ic_get_validated_setting( 'post-types' ) );
		self::assertSame( array( 'dws_ic_get_validated_setting', 'get_option()' ), \end( $this->deprecated ) );
	}

	// v1 read any field of a known group, such as one an extension adds through the group's field filter, which now has a row of its own.
	public function test_a_field_an_extension_added_to_a_group_reads_from_its_own_row(): void {
		update_option( 'tiparna_ic_general_extra', 'kept' );

		self::assertSame( 'kept', dws_ic_get_raw_setting( 'extra', 'general' ) );
		self::assertSame( 'kept', dws_ic_get_validated_setting( 'extra', 'general-settings' ) );
		self::assertSame( 'kept', dws_ic_get_validated_setting( 'general/extra' ) );
		self::assertSame( array( 'dws_ic_get_validated_setting', 'get_option() on tiparna_ic_general_extra' ), \end( $this->deprecated ) );
	}

	// v1 read the selected post types raw, so a post type registered after plugins_loaded stays selected before it registers.
	public function test_the_selected_post_types_read_the_stored_names_unvalidated(): void {
		update_option( Options::POST_TYPES, array( 'post', 'tiparna_ic_later', 7 ) );

		self::assertSame( array( 'post', 'tiparna_ic_later' ), tiparna_ic_get_selected_post_types() );
		self::assertSame( array(), $this->deprecated );
	}

	public function test_private_comments_read_as_their_validated_setting(): void {
		update_option( Options::PRIVATE_COMMENTS, 'yes' );

		self::assertTrue( tiparna_ic_are_enabled_private_comments() );
		self::assertSame( array(), $this->deprecated );
	}

	// v1 read private comments through its group filter and the selected post types raw, and the plugin's own reads still do.
	public function test_the_private_comments_read_passes_v1s_group_filter_and_the_post_types_read_none(): void {
		$hook   = 'internal_comments/general_settings/get_validated_option_value';
		$answer = static fn ( mixed $value, string $field_id ): mixed => 'post-types' === $field_id ? array( ...$value, 'page' ) : ! $value;
		update_option( Options::POST_TYPES, array( 'post' ) );
		update_option( Options::PRIVATE_COMMENTS, 'no' );
		add_filter( $hook, $answer, 10, 2 );

		try {
			self::assertSame( array( 'post' ), tiparna_ic_get_selected_post_types() );
			self::assertTrue( tiparna_ic_are_enabled_private_comments() );
		} finally {
			remove_filter( $hook, $answer );
		}

		self::assertSame( array( array( $hook, 'option_' . Options::PRIVATE_COMMENTS ) ), $this->deprecated );
	}

	public static function paths(): array {
		return array(
			'group'           => array(
				'enable-private-comments',
				'general',
				array( array( 'group', true, 'enable-private-comments' ) ),
				'group',
				array( 'internal_comments/general_settings/get_validated_option_value' ),
			),
			'group-in-the-id' => array(
				'general/enable-private-comments',
				null,
				array(
					array( 'group', true, 'enable-private-comments' ),
					array( 'section', 'group', 'general/enable-private-comments' ),
				),
				'section',
				array( 'internal_comments/general_settings/get_validated_option_value', 'internal_comments/settings/get_validated_option_value' ),
			),
		);
	}

	// v1 fired its section filter only for a read through the section, which names the group in the field id; each filter still receives v1's ids, though the value comes from its row.
	#[DataProvider( 'paths' )]
	public function test_a_validated_value_passes_the_v1_filters_of_its_path_alone( string $field_id, ?string $group, array $expected, string $filtered, array $deprecated ): void {
		update_option( Options::PRIVATE_COMMENTS, 'yes' );
		$seen    = array();
		$filters = array(
			'internal_comments/general_settings/get_validated_option_value' => static function ( mixed $value, string $field_id ) use ( &$seen ): mixed {
				$seen[] = array( 'group', $value, $field_id );
				return 'group';
			},
			'internal_comments/settings/get_validated_option_value'         => static function ( mixed $value, string $field_id ) use ( &$seen ): mixed {
				$seen[] = array( 'section', $value, $field_id );
				return 'section';
			},
		);
		foreach ( $filters as $hook => $filter ) {
			add_filter( $hook, $filter, 10, 2 );
		}

		try {
			$value = dws_ic_get_validated_setting( $field_id, $group );
		} finally {
			foreach ( $filters as $hook => $filter ) {
				remove_filter( $hook, $filter );
			}
		}

		self::assertSame( $filtered, $value );
		self::assertSame( $expected, $seen );
		self::assertSame( array( array( 'dws_ic_get_validated_setting', 'get_option() on ' . Options::PRIVATE_COMMENTS ), ...\array_map( static fn ( string $hook ): array => array( $hook, 'option_' . Options::PRIVATE_COMMENTS ), $deprecated ) ), $this->deprecated );
	}

	// v1 read every id through the page's filter, so an extension answered for an id no group maps.
	public function test_a_page_read_of_an_id_no_group_maps_passes_the_v1_page_filter(): void {
		$seen = array();
		$page = static function ( mixed $value, string $field_id ) use ( &$seen ): mixed {
			$seen[] = array( $value, $field_id );
			return "extension:$field_id";
		};
		add_filter( 'internal_comments/settings/get_validated_option_value', $page, 10, 2 );

		try {
			$values = array( dws_ic_get_validated_setting( 'extension-field' ), dws_ic_get_validated_setting( 'other/field' ), dws_ic_get_validated_setting( 'field', 'other' ) );
		} finally {
			remove_filter( 'internal_comments/settings/get_validated_option_value', $page );
		}

		self::assertSame( array( 'extension:extension-field', 'extension:other/field', null ), $values );
		self::assertSame( array( array( null, 'extension-field' ), array( null, 'other/field' ) ), $seen );
		$read = array( 'dws_ic_get_validated_setting', 'get_option()' );
		self::assertSame( array( $read, array( 'internal_comments/settings/get_validated_option_value', 'get_option' ), $read, array( 'internal_comments/settings/get_validated_option_value', 'get_option' ), $read ), $this->deprecated );
	}
}
