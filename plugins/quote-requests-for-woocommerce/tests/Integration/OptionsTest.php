<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Options::class )]
final class OptionsTest extends TestCase {
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_validity_days', Options::DELETE_DATA );

	public static function stored_days(): array {
		return array(
			'thirty'   => array( '30', 30 ),
			'zero'     => array( '0', 0 ),
			'negative' => array( '-1', 0 ),
			'above'    => array( '1000', 365 ),
			'word'     => array( 'long', 14 ),
			'missing'  => array( null, 14 ),
		);
	}

	public static function stored_bools(): array {
		return array(
			'yes'       => array( 'yes', true ),
			'no'        => array( 'no', false ),
			'malformed' => array( 'maybe', false ),
		);
	}

	#[DataProvider( 'stored_days' )]
	public function test_the_days_a_quote_is_valid_read_within_the_fields_limits( ?string $stored, int $expected ): void {
		\is_null( $stored ) ? delete_option( 'tiparna_qrwc_validity_days' ) : update_option( 'tiparna_qrwc_validity_days', $stored );

		self::assertSame( $expected, Options::get_int( 'tiparna_qrwc_validity_days' ) );
	}

	#[DataProvider( 'stored_bools' )]
	public function test_a_bool_reads_the_stored_checkbox_value_or_its_default( string $stored, bool $expected ): void {
		update_option( Options::DELETE_DATA, $stored );

		self::assertSame( $expected, Options::get_bool( Options::DELETE_DATA ) );
	}
}
