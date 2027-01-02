<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Migrations;
use Tiparna\QuoteRequests\Options;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	// The settings each seeding step adds, in the order Migrations::get_steps() lists the steps, to which a release that adds settings appends its own list.
	protected const array SEEDED_SETTINGS = array(
		array( 'tiparna_qrwc_requests_enabled', 'tiparna_qrwc_requests_ask_address', 'tiparna_qrwc_requests_customers', 'tiparna_qrwc_requests_roles', 'tiparna_qrwc_requests_products', 'tiparna_qrwc_allow_out_of_stock', 'tiparna_qrwc_disable_purchase', 'tiparna_qrwc_hide_price', 'tiparna_qrwc_validity_days', 'tiparna_qrwc_linked_orders_link_quotes', 'tiparna_qrwc_linked_orders_quotes_as_children', 'tiparna_qrwc_require_decline_reason', 'tiparna_qrwc_pdf_logo', 'tiparna_qrwc_pdf_footer', 'tiparna_qrwc_pdf_paper', 'tiparna_qrwc_delete_data' ),
	);

	public function test_every_setting_belongs_to_a_seeding_step(): void {
		$seeding = \array_filter( Migrations::get_steps(), static fn ( mixed $step ): bool => $step instanceof \Closure && 'add_settings' === new \ReflectionFunction( $step )->getName() );

		self::assertCount( \count( self::SEEDED_SETTINGS ), $seeding, 'Each seeding step needs its list in SEEDED_SETTINGS.' );
		self::assertEqualsCanonicalizing( \array_keys( Options::get_defaults() ), \array_merge( ...self::SEEDED_SETTINGS ), 'The settings in Options::SETTINGS changed: append self::add_settings( ... ) to Migrations::get_steps() and the new names to SEEDED_SETTINGS.' );
	}
}
