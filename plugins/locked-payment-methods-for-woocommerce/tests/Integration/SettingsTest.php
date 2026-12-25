<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Settings;
use Tiparna\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use Tiparna\LockedPaymentMethods\UnlockStrategies\GroupsStrategy;
use Tiparna\LockedPaymentMethods\UnlockStrategies\WooCommerceMembershipsStrategy;

#[CoversClass( Settings::class )]
final class SettingsTest extends TestCase {
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const string SECTION = 'tiparna-locked-payment-methods';

	protected const array CHECKBOXES = array( 'tiparna_lpmwc_unlock_via_user_roles', 'tiparna_lpmwc_unlock_via_user_profiles', 'tiparna_lpmwc_unlock_via_orders', Options::DELETE_DATA );

	protected const array OPTIONS = array( 'tiparna_lpmwc_locked_payment_methods', 'tiparna_lpmwc_full_access_user_roles', 'tiparna_lpmwc_unlock_via_groups', 'tiparna_lpmwc_unlock_via_wc_memberships', ...self::CHECKBOXES );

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

	public static function setting_groups(): array {
		return array(
			'general'      => array(
				'general',
				array(
					'locked-payment-methods' => 'tiparna_lpmwc_locked_payment_methods',
					'unlock-via-user-role'   => 'tiparna_lpmwc_unlock_via_user_roles',
					'full-access-user-roles' => 'tiparna_lpmwc_full_access_user_roles',
					'unlock-via-user-meta'   => 'tiparna_lpmwc_unlock_via_user_profiles',
					'unlock-via-order-meta'  => 'tiparna_lpmwc_unlock_via_orders',
				),
			),
			'integrations' => array( 'integrations', GroupsStrategy::is_available() ? array( 'unlock-via-groups' => 'tiparna_lpmwc_unlock_via_groups' ) : array() ),
			'plugin'       => array( 'plugin', array( 'remove-data-uninstall' => Options::DELETE_DATA ) ),
		);
	}

	#[After]
	protected function forget_the_rejections(): void {
		new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' )->setValue( null, array() );
	}

	public function test_the_section_sits_on_the_advanced_tab_under_its_id(): void {
		self::assertSame( 'Locked Payment Methods', self::$advanced->get_sections()[ self::SECTION ] ?? null );
	}

	// WooCommerce stores each field's default whenever its own version changes, so a default other than the seeded one would win or lose by which write runs first. An integration's field lists only while its plugin is active.
	public function test_the_section_has_a_field_for_each_setting_with_the_default_the_migrations_seed(): void {
		$fields   = \array_filter( self::$advanced->get_settings_for_section( self::SECTION ), static fn ( array $field ): bool => ! \in_array( $field['type'], array( 'title', 'sectionend' ), true ) );
		$defaults = \array_column( $fields, 'default', 'id' );
		$absent   = \array_filter(
			array(
				'tiparna_lpmwc_unlock_via_groups'         => ! GroupsStrategy::is_available(),
				'tiparna_lpmwc_unlock_via_wc_memberships' => ! WooCommerceMembershipsStrategy::is_available(),
			)
		);
		$seeded   = \array_diff_key( Options::get_defaults(), $absent );
		\ksort( $defaults );
		\ksort( $seeded );

		self::assertSame( $seeded, $defaults );
	}

	public function test_the_section_shows_v1s_groups_with_their_defaults(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		$form = $this->render();

		self::assertSame( GroupsStrategy::is_available() ? array( 'General settings', 'Integrations settings', 'Plugin settings' ) : array( 'General settings', 'Plugin settings' ), \array_map( static fn ( \Dom\Element $heading ): string => \trim( $heading->textContent ), \iterator_to_array( $form->querySelectorAll( 'h2' ) ) ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( array(), self::selected( $form, 'tiparna_lpmwc_locked_payment_methods' ) );
		self::assertSame( array( 'administrator', 'shop_manager' ), self::selected( $form, 'tiparna_lpmwc_full_access_user_roles' ) );
		foreach ( self::CHECKBOXES as $key ) {
			self::assertSame( 'checkbox', $form->getElementById( $key )?->getAttribute( 'type' ), $key );
		}

		self::assertTrue( $form->getElementById( 'tiparna_lpmwc_unlock_via_user_roles' )?->hasAttribute( 'checked' ) );
		self::assertTrue( $form->getElementById( 'tiparna_lpmwc_unlock_via_user_profiles' )?->hasAttribute( 'checked' ) );
		self::assertFalse( $form->getElementById( 'tiparna_lpmwc_unlock_via_orders' )?->hasAttribute( 'checked' ) );
		self::assertFalse( $form->getElementById( Options::DELETE_DATA )?->hasAttribute( 'checked' ) );
	}

	public function test_the_locked_list_offers_every_registered_gateway_and_marks_the_disabled_ones(): void {
		$expected = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			$expected[ $id ] = 'yes' === $gateway->enabled ? $gateway->get_title() : $gateway->get_title() . ' (disabled)';
		}

		$options = array();
		foreach ( $this->render()->querySelectorAll( '[id="tiparna_lpmwc_locked_payment_methods"] option' ) as $option ) {
			$options[ (string) $option->getAttribute( 'value' ) ] = \trim( $option->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		}

		self::assertNotSame( array(), $expected );
		self::assertContains( 'no', \array_column( WC()->payment_gateways()->payment_gateways(), 'enabled' ), 'The tests site has no disabled gateway to mark.' );
		self::assertSame( $expected, $options );
	}

	public function test_a_disabled_gateway_stays_locked_through_a_save(): void {
		$disabled = \array_key_first( \array_filter( WC()->payment_gateways()->payment_gateways(), static fn ( \WC_Payment_Gateway $gateway ): bool => 'yes' !== $gateway->enabled ) );
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( $disabled ) );

		self::assertSame( array( $disabled ), self::selected( $this->render(), 'tiparna_lpmwc_locked_payment_methods' ) );

		$this->save( array( 'tiparna_lpmwc_locked_payment_methods' => array( $disabled ) ) );

		self::assertSame( array( $disabled ), get_option( 'tiparna_lpmwc_locked_payment_methods' ) );
	}

	public function test_a_locked_method_no_gateway_registers_is_offered_as_not_available_and_stays_locked_through_a_save(): void {
		update_option( 'tiparna_lpmwc_locked_payment_methods', array( 'cod', 'acme_invoice' ) );

		$form = $this->render();
		self::assertSame( 'acme_invoice (not available)', \trim( $form->querySelector( '[id="tiparna_lpmwc_locked_payment_methods"] option[value="acme_invoice"]' )?->textContent ?? '' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertStringNotContainsString( '(not available)', $form->querySelector( '[id="tiparna_lpmwc_locked_payment_methods"] option[value="cod"]' )?->textContent ?? '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		self::assertSame( array( 'cod', 'acme_invoice' ), self::selected( $form, 'tiparna_lpmwc_locked_payment_methods' ) );

		$this->save( array( 'tiparna_lpmwc_locked_payment_methods' => array( 'cod', 'acme_invoice' ) ) );

		self::assertSame( array( 'cod', 'acme_invoice' ), get_option( 'tiparna_lpmwc_locked_payment_methods' ) );
	}

	public function test_the_roles_field_offers_every_role_and_shows_while_the_role_strategy_is_off(): void {
		update_option( 'tiparna_lpmwc_unlock_via_user_roles', 'no' );

		$options = array();
		foreach ( $this->render()->querySelectorAll( '[id="tiparna_lpmwc_full_access_user_roles"] option' ) as $option ) {
			$options[ (string) $option->getAttribute( 'value' ) ] = \trim( $option->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
		}

		self::assertSame( \array_map( 'translate_user_role', \array_column( wp_roles()->roles, 'name' ) ), \array_values( $options ) );
		self::assertSame( \array_keys( wp_roles()->roles ), \array_map( 'strval', \array_keys( $options ) ) );
	}

	public function test_the_checkboxes_store_yes_and_no_as_v1s_selects_did(): void {
		$this->save( \array_fill_keys( self::CHECKBOXES, '1' ) );

		foreach ( self::CHECKBOXES as $key ) {
			self::assertSame( 'yes', get_option( $key ), $key );
		}

		$this->save( array() );

		foreach ( self::CHECKBOXES as $key ) {
			self::assertSame( 'no', get_option( $key ), $key );
		}
	}

	#[DataProvider( 'setting_groups' )]
	public function test_a_groups_fields_pass_its_v1_filter_under_v1s_ids_and_key_the_fields_it_adds_by_group( string $group, array $v1_ids ): void {
		$seen     = array();
		$v1_hook  = "locked_payment_methods_for_woocommerce/{$group}_settings/get_group_fields";
		$v1_extra = static function ( array $fields ) use ( &$seen ): array {
			$seen[] = \array_map( static fn ( array $field ): string => $field['id'], $fields );
			return $fields + array(
				'extra' => array(
					'type'  => 'text',
					'title' => 'Extra',
				),
			);
		};
		add_filter( $v1_hook, $v1_extra );

		try {
			$ids = \array_column( new Settings()->get_section_fields( 'advanced', self::SECTION ), 'id' );
		} finally {
			remove_filter( $v1_hook, $v1_extra );
		}

		self::assertSame( array( $v1_ids ), $seen );
		self::assertContains( "tiparna_lpmwc_{$group}_extra", $ids );
		self::assertSame( array( array( $v1_hook, 'woocommerce_get_settings_advanced' ) ), $this->deprecated );
	}

	public function test_the_plugin_row_links_to_the_section_and_to_the_support_forum_under_v1s_keys(): void {
		$basename = plugin_basename( TIPARNA_LPMWC_FILE );

		$links = apply_filters( "plugin_action_links_$basename", array( 'deactivate' => '<a href="#">Deactivate</a>' ), $basename, array(), 'all' );
		$meta  = apply_filters( 'plugin_row_meta', array( 'docs' => '<a href="#">Docs</a>' ), $basename, array(), 'all' );

		self::assertSame( array( 'settings', 'deactivate' ), \array_keys( $links ) );
		self::assertStringContainsString( esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=' . self::SECTION ) ), $links['settings'] );
		self::assertStringContainsString( 'aria-label="View settings"', $links['settings'] );
		self::assertSame( array( 'docs', 'support' ), \array_keys( $meta ) );
		self::assertStringContainsString( 'https://wordpress.org/support/plugin/locked-payment-methods-for-woocommerce/', $meta['support'] );
		self::assertStringContainsString( 'aria-label="Visit community forums"', $meta['support'] );
		self::assertSame( array(), apply_filters( 'plugin_row_meta', array(), 'another-plugin/another-plugin.php', array(), 'all' ) );
	}

	protected static function selected( \Dom\HTMLDocument $form, string $key ): array {
		$values = array();
		foreach ( $form->querySelectorAll( '[id="' . $key . '"] option[selected]' ) as $option ) {
			$values[] = (string) $option->getAttribute( 'value' );
		}

		return $values;
	}

	protected function render(): \Dom\HTMLDocument {
		\ob_start();
		\WC_Admin_Settings::output_fields( self::$advanced->get_settings_for_section( self::SECTION ) );

		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );
	}

	// WooCommerce's form always posts its save button, so a save that changes nothing still runs.
	protected function save( array $posted ): void {
		\WC_Admin_Settings::save_fields( self::$advanced->get_settings_for_section( self::SECTION ), $posted + array( 'save' => 'Save changes' ) );
		wp_cache_flush();
	}
}
