<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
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

	#[DataProvider( 'stored_days' )]
	public function test_the_days_a_quote_is_valid_read_within_the_fields_limits( ?string $stored, int $expected ): void {
		\is_null( $stored ) ? delete_option( 'tiparna_qrwc_validity_days' ) : update_option( 'tiparna_qrwc_validity_days', $stored );

		self::assertSame( $expected, Options::get_int( 'tiparna_qrwc_validity_days' ) );
	}

	public function test_a_switch_reads_as_its_default_where_it_holds_neither_yes_nor_no(): void {
		foreach ( array(
			'yes'   => true,
			'no'    => false,
			'maybe' => false,
		) as $stored => $expected ) {
			update_option( Options::DELETE_DATA, $stored );
			self::assertSame( $expected, Options::get_bool( Options::DELETE_DATA ) );
		}
	}
}
