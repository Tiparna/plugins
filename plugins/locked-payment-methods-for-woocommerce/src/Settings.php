<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods;

use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\Forms;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsSection;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsSectionDefinitionInterface;
use Tiparna\LockedPaymentMethods\UnlockStrategies\UnlockStrategySettings;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's section to WooCommerce's Advanced tab, and links to it and to the support forum from the plugin's row.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 */
final class Settings implements ComponentInterface, SettingsSectionDefinitionInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The section's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string SECTION = 'tiparna-locked-payment-methods';

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		new SettingsSection( self::SECTION, 'advanced', $this )->register_hooks();
		add_filter( 'plugin_action_links_' . plugin_basename( TIPARNA_LPMWC_FILE ), array( $this, 'add_settings_link' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_support_link' ), 10, 2 );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_settings_section( string $tab_id, string $section_id ): array {
		return array( 'label' => _x( 'Locked Payment Methods', 'settings', 'locked-payment-methods-for-woocommerce' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_section_fields( string $tab_id, string $section_id ): array {
		$choices = \array_map(
			static fn ( \WC_Payment_Gateway $gateway ): string => 'yes' === $gateway->enabled // @phpstan-ignore argument.type (WooCommerce's registry holds only WC_Payment_Gateway instances, which its stubs leave untyped.)
				? $gateway->get_title()
				/* translators: %s: The payment method's title. */
				: \sprintf( __( '%s (disabled)', 'locked-payment-methods-for-woocommerce' ), $gateway->get_title() ),
			WC()->payment_gateways()->payment_gateways()
		);
		// The form posts only choices it renders, so a locked method whose plugin is inactive stays a choice, or a save would unlock it.
		foreach ( Options::get_list( 'tiparna_lpmwc_locked_payment_methods' ) as $id ) {
			/* translators: %s: The payment method's id. */
			$choices[ $id ] ??= \sprintf( __( '%s (not available)', 'locked-payment-methods-for-woocommerce' ), $id );
		}

		$integrations = self::filter_v1_fields( 'integrations', UnlockStrategySettings::get_integration_fields() );
		return array(
			array(
				'type'  => 'title',
				'id'    => 'tiparna_lpmwc_general',
				'title' => __( 'General settings', 'locked-payment-methods-for-woocommerce' ),
			),
			...self::filter_v1_fields(
				'general',
				array(
					Options::prepare_field(
						array(
							'type'    => 'multiselect',
							'id'      => 'tiparna_lpmwc_locked_payment_methods',
							'title'   => __( 'Payment methods which are locked by default', 'locked-payment-methods-for-woocommerce' ),
							'class'   => 'wc-enhanced-select',
							'options' => $choices,
							'desc'    => __( 'A disabled payment method stays locked, so it is still locked once it is enabled again.', 'locked-payment-methods-for-woocommerce' ),
						)
					),
					...UnlockStrategySettings::get_settings_fields(),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_lpmwc_general',
			),
			...( array() === $integrations ? array() : array(
				array(
					'type'  => 'title',
					'id'    => 'tiparna_lpmwc_integrations',
					'title' => __( 'Integrations settings', 'locked-payment-methods-for-woocommerce' ),
				),
				...$integrations,
				array(
					'type' => 'sectionend',
					'id'   => 'tiparna_lpmwc_integrations',
				),
			) ),
			array(
				'type'  => 'title',
				'id'    => 'tiparna_lpmwc_plugin',
				'title' => __( 'Plugin settings', 'locked-payment-methods-for-woocommerce' ),
			),
			...self::filter_v1_fields(
				'plugin',
				array(
					Options::prepare_field(
						array(
							'type'  => 'checkbox',
							'id'    => Options::DELETE_DATA,
							'title' => __( 'Remove all data on uninstallation', 'locked-payment-methods-for-woocommerce' ),
							'desc'  => __( 'Delete the plugin\'s settings and every unlocked payment method when it is uninstalled, which cannot be undone', 'locked-payment-methods-for-woocommerce' ),
						)
					),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_lpmwc_plugin',
			),
		);
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the link to the plugin's section first in its row on the Plugins screen, under v1's settings key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string[] $links The row's action links.
	 *
	 * @return  string[]
	 */
	public function add_settings_link( array $links ): array {
		return array( 'settings' => \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=' . self::SECTION ) ), esc_attr__( 'View settings', 'locked-payment-methods-for-woocommerce' ), esc_html__( 'Settings', 'locked-payment-methods-for-woocommerce' ) ) ) + $links;
	}

	/**
	 * Adds the link to the plugin's support forum to its row on the Plugins screen, under v1's support key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string[] $meta     The row's meta links.
	 * @param   string   $basename The basename of the row's plugin.
	 *
	 * @return  string[]
	 */
	public function add_support_link( array $meta, string $basename ): array {
		if ( plugin_basename( TIPARNA_LPMWC_FILE ) === $basename ) {
			$meta['support'] = \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( 'https://wordpress.org/support/plugin/locked-payment-methods-for-woocommerce/' ), esc_attr__( 'Visit community forums', 'locked-payment-methods-for-woocommerce' ), esc_html__( 'Community support', 'locked-payment-methods-for-woocommerce' ) );
		}

		return $meta;
	}

	// endregion

	// region HELPERS

	/**
	 * Returns a group's fields through v1's filter on them, which receives them by their v1 ids, and a setting v1 did not have by its option.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $group  The group.
	 * @param   list<Field> $fields The group's fields.
	 *
	 * @return  list<Field>
	 */
	protected static function filter_v1_fields( string $group, array $fields ): array {
		$names = Migrations::V1_SETTINGS[ $group ] ?? array();
		$keyed = array();
		foreach ( $fields as $field ) {
			$id           = \array_search( $field['id'], $names, true );
			$id           = \is_string( $id ) ? $id : $field['id'];
			$names[ $id ] = $field['id'];
			$keyed[ $id ] = $field;
		}

		/**
		 * Filters a group's fields, keyed by their v1 ids.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use woocommerce_get_settings_advanced.
		 *
		 * @param       array<string, Field> $keyed The group's fields.
		 */
		$filtered = apply_filters_deprecated( "locked_payment_methods_for_woocommerce/{$group}_settings/get_group_fields", array( $keyed ), '2.0.0', 'woocommerce_get_settings_advanced' );

		$fields = array();
		foreach ( $filtered as $id => $field ) {
			$fields[] = array(
				'id'                => $names[ $id ] ?? "tiparna_lpmwc_{$group}_$id", // A field a v1 callback adds lives in the option its v1 id names, whatever id it sets, as v1's settings adapter did.
				'skip_initial_save' => true, // An update of WooCommerce can come before the migrations, and its defaults would then keep them from copying v1's settings.
			) + $field;
		}

		return $fields;
	}

	// endregion
}
