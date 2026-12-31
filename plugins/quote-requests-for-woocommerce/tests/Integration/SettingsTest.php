<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Settings;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;
use Tiparna\QuoteRequests\Tests\Support\RunsRequestsTrait;

#[CoversClass( Settings::class )]
final class SettingsTest extends TestCase {
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( Options::DELETE_DATA, 'tiparna_qrwc_validity_days', 'tiparna_qrwc_linked_orders_link_quotes', 'tiparna_qrwc_linked_orders_quotes_as_children' );

	protected const string TAB = 'tiparna-quote-requests';

	protected static \WC_Settings_Page $tab;

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once WC_ABSPATH . 'includes/admin/settings/class-wc-settings-page.php';
		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';

		// WooCommerce builds its settings pages once per request, so the class shares one build of the tab.
		foreach ( apply_filters( 'woocommerce_get_settings_pages', array() ) as $page ) {
			if ( $page instanceof \WC_Settings_Page && self::TAB === $page->get_id() ) {
				self::$tab = $page;
			}
		}
	}

	public function test_the_tab_is_named_quotes_and_leaves_the_data_in_place_by_default(): void {
		delete_option( Options::DELETE_DATA );

		self::assertSame( 'Quotes', self::$tab->get_label() );
		self::assertFalse( $this->render()->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );
	}

	// WooCommerce stores each field's default whenever its own version changes, so a default other than the seeded one would win or lose by which write runs first.
	public function test_the_tab_has_a_field_for_each_setting_with_the_default_the_migrations_seed(): void {
		$fields   = \array_filter( self::$tab->get_settings_for_section( '' ), static fn ( array $field ): bool => ! \in_array( $field['type'], array( 'title', 'sectionend' ), true ) );
		$defaults = \array_column( $fields, 'default', 'id' );
		$seeded   = Options::get_defaults();
		\ksort( $defaults );
		\ksort( $seeded );

		self::assertSame( $seeded, $defaults );
	}

	public function test_the_quotes_days_and_the_links_of_quotes_round_trip_through_woocommerces_save(): void {
		$this->save(
			array(
				'tiparna_qrwc_validity_days'             => '0',
				'tiparna_qrwc_linked_orders_link_quotes' => '1',
			)
		);

		$names = array( 'tiparna_qrwc_validity_days', 'tiparna_qrwc_linked_orders_link_quotes', 'tiparna_qrwc_linked_orders_quotes_as_children' );
		self::assertSame( array( '0', 'yes', 'no' ), \array_map( 'get_option', $names ) );
		$days = $this->render()->getElementById( 'tiparna_qrwc_validity_days' );
		self::assertSame( array( 'number', '0', '0', '365', '1', '14' ), \array_map( static fn ( string $name ): ?string => $days?->getAttribute( $name ), array( 'type', 'value', 'min', 'max', 'step', 'placeholder' ) ) );

		$this->save(
			array(
				'tiparna_qrwc_validity_days' => '30',
				'tiparna_qrwc_linked_orders_quotes_as_children' => '1',
			)
		);
		self::assertSame( array( '30', 'no', 'yes' ), \array_map( 'get_option', $names ) );
	}

	public function test_without_linked_orders_the_tab_has_no_switches_for_it(): void {
		$request = self::request( 'echo wp_json_encode( array_column( new ' . Settings::class . '()->get_section_fields( "' . self::TAB . '", "" ), "id" ) );', '--skip-plugins=linked-orders-for-woocommerce' );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertStringNotContainsString( 'linked_orders', $request['last'] );
		self::assertStringContainsString( 'tiparna_qrwc_validity_days', $request['last'] );
	}

	public function test_the_uninstall_consent_round_trips_through_woocommerces_save(): void {
		$this->save( array( Options::DELETE_DATA => '1' ) );

		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertTrue( $this->render()->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );

		$this->save( array() );

		self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
	}

	// v1 keyed its row links and named them for screen readers, and other plugins find them by key.
	public function test_the_plugin_row_links_to_the_tab_and_to_the_support_forum_under_v1s_keys(): void {
		$basename = plugin_basename( TIPARNA_QRWC_FILE );

		$links = apply_filters( "plugin_action_links_$basename", array( 'deactivate' => '<a href="#">Deactivate</a>' ), $basename, array(), 'all' );
		$meta  = apply_filters( 'plugin_row_meta', array(), $basename, array(), 'all' );

		self::assertSame( array( 'settings', 'deactivate' ), \array_keys( $links ) );
		self::assertStringContainsString( esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB ) ), $links['settings'] );
		self::assertStringContainsString( 'aria-label="View settings"', $links['settings'] );
		self::assertSame( array( 'support' ), \array_keys( $meta ) );
		self::assertStringContainsString( 'https://wordpress.org/support/plugin/quote-requests-for-woocommerce/', $meta['support'] );
		self::assertStringContainsString( 'aria-label="Visit community forums"', $meta['support'] );
		self::assertSame( array(), apply_filters( 'plugin_row_meta', array(), 'another-plugin/another-plugin.php', array(), 'all' ) );
	}

	protected function render(): \Dom\HTMLDocument {
		\ob_start();
		\WC_Admin_Settings::output_fields( self::$tab->get_settings_for_section( '' ) );

		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );
	}

	// WooCommerce's form always posts its save button, so a save that changes nothing still runs.
	protected function save( array $posted ): void {
		\WC_Admin_Settings::save_fields( self::$tab->get_settings_for_section( '' ), $posted + array( 'save' => 'Save changes' ) );
		wp_cache_flush();
	}
}
