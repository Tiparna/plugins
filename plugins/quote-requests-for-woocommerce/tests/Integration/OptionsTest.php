<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Options::class )]
final class OptionsTest extends TestCase {
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( Options::DELETE_DATA, 'tiparna_qrwc_greeting', 'tiparna_qrwc_greeting_orders' );

	protected const string TRANSLATION = 'Translated greeting';

	public static function stored_bools(): array {
		return array(
			'yes'       => array( 'yes', true ),
			'no'        => array( 'no', false ),
			'one'       => array( '1', true ),
			'malformed' => array( 'maybe', false ),
		);
	}

	public static function stored_ints(): array {
		return array(
			'numeric'         => array( '7', 7 ),
			'below-the-limit' => array( '-7', 1 ),
			'float'           => array( '7.5', 1 ),
		);
	}

	public static function stored_strings(): array {
		return array(
			'string' => array( 'kept', 'kept' ),
			'empty'  => array( '', '' ),
			'array'  => array( array( 'kept' ), '' ),
		);
	}

	#[DataProvider( 'stored_bools' )]
	public function test_a_bool_reads_the_stored_checkbox_value_or_false( mixed $stored, bool $expected ): void {
		update_option( Options::DELETE_DATA, $stored );

		self::assertSame( $expected, Options::get_bool( Options::DELETE_DATA ) );
	}

	public function test_a_missing_option_reads_its_default(): void {
		delete_option( Options::DELETE_DATA );

		self::assertFalse( Options::get_bool( Options::DELETE_DATA ) );
	}

	#[DataProvider( 'stored_ints' )]
	public function test_an_int_reads_a_whole_number_within_its_limits_or_its_default( mixed $stored, int $expected ): void {
		update_option( 'tiparna_qrwc_greeting_orders', $stored );

		self::assertSame( $expected, Options::get_int( 'tiparna_qrwc_greeting_orders' ) );
	}

	#[DataProvider( 'stored_strings' )]
	public function test_a_string_reads_a_stored_string_or_the_empty_string( mixed $stored, string $expected ): void {
		update_option( 'tiparna_qrwc_greeting', $stored );

		self::assertSame( $expected, Options::get_string( 'tiparna_qrwc_greeting' ) );
	}

	public function test_a_string_without_a_stored_value_reads_as_empty_and_untranslated(): void {
		delete_option( 'tiparna_qrwc_greeting' );
		$translate = static fn (): string => self::TRANSLATION;
		add_filter( 'gettext_' . Plugin::SLUG, $translate );

		try {
			self::assertSame( '', Options::get_string( 'tiparna_qrwc_greeting' ) );
		} finally {
			remove_filter( 'gettext_' . Plugin::SLUG, $translate );
		}
	}
}
