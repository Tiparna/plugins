<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Options::class )]
final class OptionsTest extends TestCase {
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( Options::DELETE_DATA, 'tiparna_lpmwc_unlock_via_user_roles', 'tiparna_lpmwc_full_access_user_roles' );

	public static function stored_bools(): array {
		return array(
			'yes'       => array( Options::DELETE_DATA, 'yes', true ),
			'no'        => array( Options::DELETE_DATA, 'no', false ),
			'one'       => array( Options::DELETE_DATA, '1', true ),
			'malformed' => array( 'tiparna_lpmwc_unlock_via_user_roles', 'maybe', true ),
		);
	}

	public static function stored_lists(): array {
		return array(
			'list'   => array( array( 'a', 'b' ), array( 'a', 'b' ) ),
			'mixed'  => array( array( 'a', 7, 'b' ), array( 'a', 'b' ) ),
			'keyed'  => array( array( 'x' => 'a' ), array( 'a' ) ),
			'string' => array( 'a', array( 'administrator', 'shop_manager' ) ),
		);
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
	public function test_a_list_reads_the_stored_strings_in_order_or_its_default( mixed $stored, array $expected ): void {
		update_option( 'tiparna_lpmwc_full_access_user_roles', $stored );

		self::assertSame( $expected, Options::get_list( 'tiparna_lpmwc_full_access_user_roles' ) );
	}
}
