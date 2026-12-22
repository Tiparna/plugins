<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\BeforeClass;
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

	protected const array OPTIONS = array( Options::MAX_DEPTH, Options::AUTOCOMPLETE, Options::DELETE_DATA );

	protected static \WC_Settings_Page $advanced;

	#[BeforeClass]
	public static function build_the_advanced_tab(): void {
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
			'negative' => array( '-2', 'Enter a number of at least 1.' ),
			'decimal'  => array( '2.5', 'Enter a number in steps of 1 from 1.' ),
			'too-deep' => array( '100', 'Enter a number of at most 99.' ),
			'word'     => array( 'three', 'Enter a number, such as 12 or 3.5.' ),
			'exponent' => array( '1e20', 'Enter a number of at most 99.' ),
		);
	}

	public static function setting_groups(): array {
		return array(
			'general' => array( 'general', array( 'max-depth', 'autocomplete-descendants' ) ),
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

	// WooCommerce stores each field's default whenever its own version changes, so a default other than the seeded one would win or lose by which write runs first.
	public function test_each_field_defaults_to_the_value_the_migrations_seed(): void {
		$fields = \array_filter( self::$advanced->get_settings_for_section( self::SECTION ), static fn ( array $field ): bool => \array_key_exists( $field['id'] ?? '', Options::DEFAULTS ) );

		self::assertEqualsCanonicalizing( \array_keys( Options::DEFAULTS ), \array_column( $fields, 'id' ) );
		foreach ( $fields as $field ) {
			self::assertSame( Options::DEFAULTS[ $field['id'] ], $field['default'] ?? null, "The field {$field['id']} defaults to another value than Options::DEFAULTS holds." );
		}
	}

	public function test_the_section_shows_v1s_two_groups_with_their_defaults(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		$form = $this->render();

		self::assertSame( array( 'General settings', 'Plugin settings' ), \array_map( static fn ( \Dom\Element $heading ): string => \trim( $heading->textContent ), \iterator_to_array( $form->querySelectorAll( 'h2' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( '1', $form->getElementById( Options::MAX_DEPTH )?->getAttribute( 'value' ) );
		self::assertSame( '1', $form->getElementById( Options::MAX_DEPTH )?->getAttribute( 'min' ) );
		self::assertSame( '99', $form->getElementById( Options::MAX_DEPTH )?->getAttribute( 'max' ) );
		self::assertSame( '1', $form->getElementById( Options::MAX_DEPTH )?->getAttribute( 'placeholder' ) );
		self::assertSame( 'checkbox', $form->getElementById( Options::AUTOCOMPLETE )?->getAttribute( 'type' ) );
		self::assertFalse( $form->getElementById( Options::AUTOCOMPLETE )?->hasAttribute( 'checked' ) );
		self::assertSame( 'checkbox', $form->getElementById( Options::DELETE_DATA )?->getAttribute( 'type' ) );
		self::assertFalse( $form->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );
	}

	// The help says what each setting does where the merchant reads it, counting levels as the orders list does, and the consent names what deleting the plugin erases.
	public function test_the_maximum_depth_and_the_consent_explain_themselves_beside_their_fields(): void {
		$form = $this->render();

		self::assertSame( 'How many levels of children an order can have below it, such as 2 for children and grandchildren.', \trim( (string) $form->getElementById( Options::MAX_DEPTH )?->parentElement?->querySelector( '.description' )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertStringContainsString( 'Delete the plugin\'s settings and the links between orders when the plugin is deleted. This cannot be undone.', (string) $form->getElementById( Options::DELETE_DATA )?->parentElement?->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	// WooCommerce fires an action named after each group's title id, and two after its end id.
	public function test_each_action_woocommerce_fires_around_a_group_fires_under_v1s_name_first(): void {
		$pairs = array();
		foreach ( array( 'general', 'plugin' ) as $group ) {
			foreach ( array( 'start', 'end_end', 'end_after' ) as $place ) {
				$pairs[] = array( "woocommerce_settings_dws-lowc_{$group}_$place", "woocommerce_settings_tiparna_lowc_{$group}_$place" );
			}
		}
		$hooks = \array_merge( ...$pairs );
		$fired = array();
		$spy   = static function () use ( &$fired ): void {
			$fired[] = current_action();
		};
		foreach ( $hooks as $hook ) {
			add_action( $hook, $spy );
		}

		try {
			$this->render();
		} finally {
			foreach ( $hooks as $hook ) {
				remove_action( $hook, $spy );
			}
		}

		self::assertSame( $hooks, $fired );
		self::assertSame( $pairs, $this->deprecated );
	}

	public function test_the_checkboxes_store_yes_and_no_as_v1s_selects_did(): void {
		$this->save(
			array(
				Options::AUTOCOMPLETE => '1',
				Options::DELETE_DATA  => '1',
			)
		);

		self::assertSame( 'yes', get_option( Options::AUTOCOMPLETE ) );
		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertTrue( $this->render()->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );

		$this->save( array() );

		self::assertSame( 'no', get_option( Options::AUTOCOMPLETE ) );
		self::assertSame( 'no', get_option( Options::DELETE_DATA ) );
	}

	#[DataProvider( 'invalid_depths' )]
	public function test_a_depth_that_is_not_a_whole_number_from_one_to_ninety_nine_keeps_the_stored_depth( string $posted, string $reason ): void {
		update_option( Options::MAX_DEPTH, '4' );

		$this->save( array( Options::MAX_DEPTH => $posted ) );

		self::assertSame( '4', get_option( Options::MAX_DEPTH ) );
		self::assertSame( array( "Maximum linked orders depth was not saved and keeps its previous value. The other changes were saved. $reason" ), $this->errors() );
	}

	public function test_an_emptied_depth_reads_as_the_default_its_placeholder_shows(): void {
		update_option( Options::MAX_DEPTH, '4' );

		$this->save( array( Options::MAX_DEPTH => '' ) );
		$control = $this->render()->getElementById( Options::MAX_DEPTH );

		self::assertSame( '', get_option( Options::MAX_DEPTH ) );
		self::assertSame( 1, Linking::get_max_depth() );
		self::assertSame( array(), $this->errors() );
		self::assertSame( '', $control?->getAttribute( 'value' ) );
		self::assertSame( '1', $control?->getAttribute( 'placeholder' ) );
	}

	public function test_a_whole_depth_of_at_least_one_is_stored(): void {
		$this->save( array( Options::MAX_DEPTH => ' 3 ' ) );

		self::assertSame( '3', get_option( Options::MAX_DEPTH ) );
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
		$v2_hook  = "linked_orders_for_woocommerce/settings/{$group}_fields";
		$v2_spy   = static function ( array $fields ) use ( &$seen ): array {
			$seen[] = 'v2';
			return $fields;
		};
		add_filter( $v1_hook, $v1_extra );
		add_filter( $v2_hook, $v2_spy );

		try {
			$fields = new Settings()->get_section_fields( 'advanced', self::SECTION );
		} finally {
			remove_filter( $v1_hook, $v1_extra );
			remove_filter( $v2_hook, $v2_spy );
		}

		self::assertSame( array( $v1_ids ), $seen );
		self::assertContains( "tiparna_lowc_{$group}_extra", \array_column( $fields, 'id' ) );
		self::assertSame( array( array( $v1_hook, 'woocommerce_get_settings_advanced' ) ), $this->deprecated );
	}

	// A v1 field keyed by its v1 id may name its own option, which the field's id gives.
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

		$links = apply_filters( "plugin_action_links_{$basename}", array( 'deactivate' => '<a href="#">Deactivate</a>' ), $basename, array(), 'all' );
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
