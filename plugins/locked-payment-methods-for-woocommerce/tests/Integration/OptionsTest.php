<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Plugin;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Options::class )]
final class OptionsTest extends TestCase {
	use RestoresOptionsTrait;

	protected const string KEY = Plugin::PREFIX . '_options_test';

	protected const array OPTIONS = array( Options::DELETE_DATA, Options::UNLOCK_VIA_USER_ROLES );

	public static function stored_bools(): array {
		return array(
			'yes'       => array( Options::DELETE_DATA, 'yes', true ),
			'no'        => array( Options::DELETE_DATA, 'no', false ),
			'one'       => array( Options::DELETE_DATA, '1', true ),
			'malformed' => array( Options::UNLOCK_VIA_USER_ROLES, 'maybe', true ),
		);
	}

	public static function stored_lists(): array {
		return array(
			'list'   => array( array( 'a', 'b' ), array( 'a', 'b' ) ),
			'mixed'  => array( array( 'a', 7, 'b' ), array( 'a', 'b' ) ),
			'keyed'  => array( array( 'x' => 'a' ), array( 'a' ) ),
			'string' => array( 'a', array() ),
		);
	}

	#[After]
	protected function delete_the_test_option(): void {
		delete_option( self::KEY );
	}

	#[DataProvider( 'stored_bools' )]
	public function test_a_bool_reads_the_stored_checkbox_value_or_its_default( string $key, string $stored, bool $expected ): void {
		update_option( $key, $stored );

		self::assertSame( $expected, Options::get_bool( $key ) );
	}

	public function test_a_missing_option_reads_its_default(): void {
		delete_option( Options::DELETE_DATA );

		self::assertFalse( Options::get_bool( Options::DELETE_DATA ) );
	}

	#[DataProvider( 'stored_lists' )]
	public function test_a_list_reads_the_stored_strings_in_order( mixed $stored, array $expected ): void {
		update_option( self::KEY, $stored );

		self::assertSame( $expected, Options::get_list( self::KEY ) );
	}
}
