<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Linking;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Settings;
use Tiparna\LinkedOrders\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Settings::class )]
final class SettingsTest extends TestCase {
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const string SECTION = 'tiparna-linked-orders';

	protected const array OPTIONS = array( 'tiparna_lowc_max_depth', 'tiparna_lowc_autocomplete_descendants', 'tiparna_lowc_autocomplete_unpaid', Options::DELETE_DATA );

	protected static \WC_Settings_Page $advanced;

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		// WooCommerce builds its settings pages once per request, so the class shares one build of the Advanced tab.
		foreach ( \WC_Admin_Settings::get_settings_pages() as $page ) {
			if ( 'advanced' === $page->get_id() ) {
				self::$advanced = $page;
			}
		}
	}

	public static function invalid_depths(): array {
		return array(
			'zero'     => array( '0', 'Enter a number of at least 1.' ),
			'decimal'  => array( '2.5', 'Enter a number in steps of 1 from 1.' ),
			'too-deep' => array( '100', 'Enter a number of at most 99.' ),
		);
	}

	public static function setting_groups(): array {
		return array(
			'general' => array( 'general', array( 'max-depth', 'autocomplete-descendants', 'tiparna_lowc_autocomplete_unpaid' ) ),
			'plugin'  => array( 'plugin', array( 'remove-data-uninstall' ) ),
		);
	}

	#[After]
	protected function forget_the_rejections(): void {
		new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' )->setValue( null, array() );
	}

	public function test_the_section_sits_on_the_advanced_tab_under_its_id(): void {
		self::assertSame( 'Linked Orders', self::$advanced->get_sections()[ self::SECTION ] ?? null );
	}

	public function test_the_section_has_a_field_for_each_setting_with_the_default_the_migrations_seed(): void {
		$fields   = \array_filter( self::$advanced->get_settings_for_section( self::SECTION ), static fn ( array $field ): bool => ! \in_array( $field['type'], array( 'title', 'sectionend' ), true ) );
		$defaults = \array_column( $fields, 'default', 'id' );
		$seeded   = Options::get_defaults();
		\ksort( $defaults );
		\ksort( $seeded );

		self::assertSame( $seeded, $defaults );
	}

	public function test_the_section_shows_v1s_two_groups_with_their_defaults(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		$form = $this->render();

		self::assertSame( array( 'General settings', 'Plugin settings' ), \array_map( static fn ( \Dom\Element $heading ): string => \trim( $heading->textContent ), \iterator_to_array( $form->querySelectorAll( 'h2' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( '1', $form->getElementById( 'tiparna_lowc_max_depth' )?->getAttribute( 'value' ) );
		self::assertSame( '1', $form->getElementById( 'tiparna_lowc_max_depth' )?->getAttribute( 'min' ) );
		self::assertSame( '99', $form->getElementById( 'tiparna_lowc_max_depth' )?->getAttribute( 'max' ) );
		self::assertSame( '1', $form->getElementById( 'tiparna_lowc_max_depth' )?->getAttribute( 'placeholder' ) );
		self::assertSame( 'checkbox', $form->getElementById( 'tiparna_lowc_autocomplete_descendants' )?->getAttribute( 'type' ) );
		self::assertFalse( $form->getElementById( 'tiparna_lowc_autocomplete_descendants' )?->hasAttribute( 'checked' ) );
		self::assertSame( 'checkbox', $form->getElementById( 'tiparna_lowc_autocomplete_unpaid' )?->getAttribute( 'type' ) );
		self::assertFalse( $form->getElementById( 'tiparna_lowc_autocomplete_unpaid' )?->hasAttribute( 'checked' ) );
		self::assertSame( 'checkbox', $form->getElementById( Options::DELETE_DATA )?->getAttribute( 'type' ) );
		self::assertFalse( $form->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );
	}

	public function test_the_checkboxes_store_yes_and_no_as_v1s_selects_did(): void {
		$this->save(
			array(
				'tiparna_lowc_autocomplete_descendants' => '1',
				'tiparna_lowc_autocomplete_unpaid'      => '1',
				Options::DELETE_DATA                    => '1',
			)
		);

		self::assertSame( 'yes', get_option( 'tiparna_lowc_autocomplete_descendants' ) );
		self::assertSame( 'yes', get_option( 'tiparna_lowc_autocomplete_unpaid' ) );
		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertTrue( $this->render()->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );

		$this->save( array() );

		self::assertSame( 'no', get_option( 'tiparna_lowc_autocomplete_descendants' ) );
		self::assertSame( 'no', get_option( 'tiparna_lowc_autocomplete_unpaid' ) );
		self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
	}

	#[DataProvider( 'invalid_depths' )]
	public function test_a_depth_that_is_not_a_whole_number_from_one_to_ninety_nine_keeps_the_stored_depth( string $posted, string $reason ): void {
		update_option( 'tiparna_lowc_max_depth', '4' );

		$this->save( array( 'tiparna_lowc_max_depth' => $posted ) );

		self::assertSame( '4', get_option( 'tiparna_lowc_max_depth' ) );
		self::assertSame( array( "Maximum linked orders depth was not saved and keeps its previous value. The other changes were saved. $reason" ), $this->errors() );
	}

	public function test_an_emptied_depth_reads_as_the_default_its_placeholder_shows(): void {
		update_option( 'tiparna_lowc_max_depth', '4' );

		$this->save( array( 'tiparna_lowc_max_depth' => '' ) );
		$control = $this->render()->getElementById( 'tiparna_lowc_max_depth' );

		self::assertSame( '', get_option( 'tiparna_lowc_max_depth' ) );
		self::assertSame( 1, Linking::get_max_depth() );
		self::assertSame( array(), $this->errors() );
		self::assertSame( '', $control?->getAttribute( 'value' ) );
		self::assertSame( '1', $control?->getAttribute( 'placeholder' ) );
	}

	public function test_a_whole_depth_of_at_least_one_is_stored(): void {
		$this->save( array( 'tiparna_lowc_max_depth' => ' 3 ' ) );

		self::assertSame( '3', get_option( 'tiparna_lowc_max_depth' ) );
		self::assertSame( 3, Linking::get_max_depth() );
	}

	#[DataProvider( 'setting_groups' )]
	public function test_a_groups_fields_pass_its_v1_filter_keyed_by_v1s_ids( string $group, array $v1_ids ): void {
		$seen     = array();
		$v1_hook  = "linked_orders_for_woocommerce/{$group}_settings/get_group_fields";
		$v1_extra = static function ( array $fields ) use ( &$seen ): array {
			$seen[] = \array_keys( $fields );
			return $fields + array(
				'extra' => array(
					'type'  => 'text',
					'title' => 'Extra',
				),
			);
		};
		add_filter( $v1_hook, $v1_extra );

		try {
			$fields = new Settings()->get_section_fields( 'advanced', self::SECTION );
		} finally {
			remove_filter( $v1_hook, $v1_extra );
		}

		self::assertSame( array( $v1_ids ), $seen );
		self::assertContains( "tiparna_lowc_{$group}_extra", \array_column( $fields, 'id' ) );
		self::assertSame( array( array( $v1_hook, 'woocommerce_get_settings_advanced' ) ), $this->deprecated );
	}

	// v1's WooCommerce settings adapter stored every group field under {group}_{key}, whatever id the field named, where v1's getters read it.
	public function test_a_field_a_v1_callback_appends_is_stored_by_group_whatever_id_it_names(): void {
		$extra = static fn ( array $fields ): array => $fields + array(
			'extra' => array(
				'id'    => 'tiparna_lowc_test_extension_option',
				'type'  => 'text',
				'title' => 'Extra',
			),
		);
		add_filter( 'linked_orders_for_woocommerce/general_settings/get_group_fields', $extra );

		try {
			$fields = new Settings()->get_section_fields( 'advanced', self::SECTION );
			\WC_Admin_Settings::save_fields( $fields, array( 'tiparna_lowc_general_extra' => 'Ship separately.' ) );
			wp_cache_flush();

			self::assertContains( 'tiparna_lowc_general_extra', \array_column( $fields, 'id' ) );
			self::assertNotContains( 'tiparna_lowc_test_extension_option', \array_column( $fields, 'id' ) );
			self::assertSame( 'Ship separately.', dws_lowc_get_raw_setting( 'extra', 'general' ) );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/general_settings/get_group_fields', $extra );
			delete_option( 'tiparna_lowc_general_extra' );
		}
	}

	// v1 keyed its row links and named them for screen readers, and other plugins find them by key.
	public function test_the_plugin_row_links_to_the_section_and_to_the_support_forum_under_v1s_keys(): void {
		$basename = plugin_basename( TIPARNA_LOWC_FILE );

		$links = apply_filters( "plugin_action_links_$basename", array( 'deactivate' => '<a href="#">Deactivate</a>' ), $basename, array(), 'all' );
		$meta  = apply_filters( 'plugin_row_meta', array(), $basename, array(), 'all' );

		self::assertSame( array( 'settings', 'deactivate' ), \array_keys( $links ) );
		self::assertStringContainsString( esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=' . self::SECTION ) ), $links['settings'] );
		self::assertStringContainsString( 'aria-label="View settings"', $links['settings'] );
		self::assertSame( array( 'support' ), \array_keys( $meta ) );
		self::assertStringContainsString( 'https://wordpress.org/support/plugin/linked-orders-for-woocommerce/', $meta['support'] );
		self::assertStringContainsString( 'aria-label="Visit community forums"', $meta['support'] );
		self::assertSame( array(), apply_filters( 'plugin_row_meta', array(), 'another-plugin/another-plugin.php', array(), 'all' ) );
	}

	protected function render(): \Dom\HTMLDocument {
		\ob_start();
		\WC_Admin_Settings::output_fields( self::$advanced->get_settings_for_section( self::SECTION ) );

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
		\WC_Admin_Settings::save_fields( self::$advanced->get_settings_for_section( self::SECTION ), $posted + array( 'save' => 'Save changes' ) );
		wp_cache_flush();
	}
}
