<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Options;

#[CoversNothing]
final class OptionsTest extends TestCase {
	public function test_each_setting_has_a_row_of_its_own_named_whole(): void {
		self::assertSame( 'tiparna_ic_post_types', Options::POST_TYPES );
		self::assertSame( 'tiparna_ic_private_comments_enabled', Options::PRIVATE_COMMENTS );
		self::assertSame( 'tiparna_ic_delete_data', Options::DELETE_DATA );
	}

	public function test_each_row_starts_with_the_value_v1_stored_as_its_default(): void {
		self::assertSame(
			array(
				Options::POST_TYPES       => array(),
				Options::PRIVATE_COMMENTS => 'no',
				Options::DELETE_DATA      => 'no',
			),
			Options::DEFAULTS
		);
	}

	public function test_v1s_groups_map_each_of_their_fields_to_its_row(): void {
		self::assertSame( Options::POST_TYPES, Options::find_v1_setting( 'post-types', 'general' )['key'] ?? null );
		self::assertSame( Options::PRIVATE_COMMENTS, Options::find_v1_setting( 'enable-private-comments', 'general' )['key'] ?? null );
		self::assertSame( Options::DELETE_DATA, Options::find_v1_setting( 'remove-data-uninstall', 'plugin' )['key'] ?? null );
	}
}
