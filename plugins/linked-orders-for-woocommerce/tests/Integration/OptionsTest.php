<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Linking;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class OptionsTest extends TestCase {
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_lowc_max_depth', 'tiparna_lowc_autocomplete_descendants', Options::DELETE_DATA );

	public static function stored_depths(): array {
		return array(
			'two'      => array( '2', 2 ),
			'zero'     => array( '0', 1 ),
			'negative' => array( '-1', 1 ),
			'above'    => array( '123', 99 ),
			'word'     => array( 'deep', 1 ),
		);
	}

	public function test_a_missing_depth_reads_as_v1s_default(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		self::assertSame( 1, Linking::get_max_depth() );
	}

	// v1 compared the filtered value as it came, so a filter could stop new children with 0.
	public function test_v1s_filter_on_the_validated_depth_is_the_last_word(): void {
		$hook = 'linked_orders_for_woocommerce/general_settings/get_validated_option_value';
		$zero = static fn ( mixed $value, string $field_id ): mixed => 'max-depth' === $field_id ? 0 : $value;
		add_filter( $hook, $zero, 10, 2 );

		try {
			self::assertSame( 0, Linking::get_max_depth() );
		} finally {
			remove_filter( $hook, $zero );
		}

		self::assertSame( array( array( $hook, 'linked_orders_for_woocommerce/node/can_create_child' ) ), $this->deprecated );
	}

	public function test_v1s_filter_turns_autocompletion_on_and_off(): void {
		$hook   = 'linked_orders_for_woocommerce/general_settings/get_validated_option_value';
		$invert = static fn ( mixed $value, string $field_id ): mixed => 'autocomplete-descendants' === $field_id ? ! $value : $value;
		update_option( 'tiparna_lowc_autocomplete_descendants', 'no' );
		add_filter( $hook, $invert, 10, 2 );

		try {
			self::assertTrue( Options::get_bool( 'tiparna_lowc_autocomplete_descendants' ) );
			update_option( 'tiparna_lowc_autocomplete_descendants', 'yes' );
			self::assertFalse( Options::get_bool( 'tiparna_lowc_autocomplete_descendants' ) );
		} finally {
			remove_filter( $hook, $invert );
		}

		self::assertSame( \array_fill( 0, 2, array( $hook, 'option_tiparna_lowc_autocomplete_descendants' ) ), $this->deprecated );
	}

	#[DataProvider( 'stored_depths' )]
	public function test_the_maximum_depth_reads_within_the_fields_limits( string $stored, int $expected ): void {
		update_option( 'tiparna_lowc_max_depth', $stored );

		self::assertSame( $expected, Linking::get_max_depth() );
		self::assertSame( $expected, Options::get_int( 'tiparna_lowc_max_depth' ) );
		self::assertSame( array(), $this->deprecated );
	}
}
