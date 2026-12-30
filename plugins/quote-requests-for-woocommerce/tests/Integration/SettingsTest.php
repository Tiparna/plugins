<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\QuoteRequests\Greeting\AccountDashboardGreeting;
use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Settings;
use Tiparna\QuoteRequests\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Settings::class )]
final class SettingsTest extends TestCase {
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_qrwc_greeting_enabled', 'tiparna_qrwc_greeting', 'tiparna_qrwc_greeting_orders', Options::DELETE_DATA );

	protected static \WC_Settings_Page $tab;

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once WC_ABSPATH . 'includes/admin/settings/class-wc-settings-page.php';
		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';

		// WooCommerce builds its settings pages once per request, so the class shares one build of the tab.
		foreach ( apply_filters( 'woocommerce_get_settings_pages', array() ) as $page ) {
			if ( $page instanceof \WC_Settings_Page && Plugin::PREFIX === $page->get_id() ) {
				self::$tab = $page;
			}
		}
	}

	public static function invalid_order_counts(): array {
		return array(
			'zero'    => array( '0', 'Enter a number of at least 1.' ),
			'decimal' => array( '2.5', 'Enter a number in steps of 1 from 1.' ),
		);
	}

	#[After]
	protected function forget_the_rejections(): void {
		new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' )->setValue( null, array() );
	}

	public function test_the_tab_shows_the_greeting_and_data_fields_with_their_defaults(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		$form = $this->render();

		self::assertSame( 'Quote Requests for WooCommerce', self::$tab->get_label() );
		self::assertFalse( $form->getElementById( 'tiparna_qrwc_greeting_enabled' )?->hasAttribute( 'checked' ) );
		self::assertSame( '', $form->getElementById( 'tiparna_qrwc_greeting' )?->getAttribute( 'value' ) );
		self::assertSame( AccountDashboardGreeting::get_default_message(), $form->getElementById( 'tiparna_qrwc_greeting' )?->getAttribute( 'placeholder' ) );
		self::assertSame( '1', $form->getElementById( 'tiparna_qrwc_greeting_orders' )?->getAttribute( 'value' ) );
		self::assertSame( '1', $form->getElementById( 'tiparna_qrwc_greeting_orders' )?->getAttribute( 'min' ) );
		self::assertSame( '1', $form->getElementById( 'tiparna_qrwc_greeting_orders' )?->getAttribute( 'placeholder' ) );
		self::assertFalse( $form->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );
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

	public function test_a_save_that_leaves_the_message_untouched_stores_no_translated_text(): void {
		delete_option( 'tiparna_qrwc_greeting' );

		$this->save( array( 'tiparna_qrwc_greeting' => $this->render()->getElementById( 'tiparna_qrwc_greeting' )?->getAttribute( 'value' ) ) );

		self::assertSame( '', get_option( 'tiparna_qrwc_greeting' ) );
	}

	public function test_the_uninstall_consent_round_trips_through_woocommerces_save(): void {
		$this->save( array( Options::DELETE_DATA => '1' ) );

		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertTrue( Options::get_bool( Options::DELETE_DATA ) );
		self::assertTrue( $this->render()->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );

		$this->save( array() );

		self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
		self::assertFalse( Options::get_bool( Options::DELETE_DATA ) );
	}

	#[DataProvider( 'invalid_order_counts' )]
	public function test_an_order_count_that_is_not_a_whole_number_of_at_least_one_keeps_the_stored_count( string $posted, string $reason ): void {
		update_option( 'tiparna_qrwc_greeting_orders', '4' );

		$this->save( array( 'tiparna_qrwc_greeting_orders' => $posted ) );

		self::assertSame( '4', get_option( 'tiparna_qrwc_greeting_orders' ) );
		self::assertSame( array( "Orders before the greeting was not saved and keeps its previous value. The other changes were saved. $reason" ), $this->errors() );
	}

	public function test_an_emptied_order_count_reads_as_the_default_its_placeholder_shows(): void {
		update_option( 'tiparna_qrwc_greeting_orders', '4' );

		$this->save( array( 'tiparna_qrwc_greeting_orders' => '' ) );
		$control = $this->render()->getElementById( 'tiparna_qrwc_greeting_orders' );

		self::assertSame( '', get_option( 'tiparna_qrwc_greeting_orders' ) );
		self::assertSame( 1, Options::get_int( 'tiparna_qrwc_greeting_orders' ) );
		self::assertSame( array(), $this->errors() );
		self::assertSame( '', $control?->getAttribute( 'value' ) );
		self::assertSame( '1', $control?->getAttribute( 'placeholder' ) );
	}

	protected function render(): \Dom\HTMLDocument {
		\ob_start();
		\WC_Admin_Settings::output_fields( self::$tab->get_settings_for_section( '' ) );

		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );
	}

	protected function errors(): array {
		\ob_start();
		\WC_Admin_Settings::show_messages();
		$document = \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );

		return \array_map( static fn ( \Dom\Element $error ): string => $error->textContent, \iterator_to_array( $document->querySelectorAll( '.error' ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	// WooCommerce's form always posts its save button, so a save that changes nothing still runs.
	protected function save( array $posted ): void {
		\WC_Admin_Settings::save_fields( self::$tab->get_settings_for_section( '' ), $posted + array( 'save' => 'Save changes' ) );
		wp_cache_flush();
	}
}
