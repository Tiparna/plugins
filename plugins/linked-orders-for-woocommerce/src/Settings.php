<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Settings\Forms;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsSection;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsSectionDefinitionInterface;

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
	protected const string SECTION = 'tiparna-linked-orders';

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
		add_filter( 'plugin_action_links_' . plugin_basename( TIPARNA_LOWC_FILE ), array( $this, 'add_settings_link' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_support_link' ), 10, 2 );
		foreach ( \array_keys( Options::V1_SETTINGS ) as $group ) {
			foreach ( array( 'start', 'end_end', 'end_after' ) as $place ) {
				add_action( "woocommerce_settings_tiparna_lowc_{$group}_$place", array( $this, 'fire_v1_group_action' ), \PHP_INT_MIN );
			}
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_settings_section( string $tab_id, string $section_id ): array {
		return array( 'label' => _x( 'Linked Orders', 'settings', 'linked-orders-for-woocommerce' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_section_fields( string $tab_id, string $section_id ): array {
		// v1's group titles, and fields with checkboxes in place of its yes-or-no selects.
		$titles      = array(
			'general' => __( 'General settings', 'linked-orders-for-woocommerce' ),
			'plugin'  => __( 'Plugin settings', 'linked-orders-for-woocommerce' ),
		);
		$definitions = array(
			Options::MAX_DEPTH    => array(
				'title'             => __( 'Maximum linked orders depth', 'linked-orders-for-woocommerce' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'min'  => '1',
					'max'  => '99',
					'step' => '1',
				),
				'default'           => Options::DEFAULTS[ Options::MAX_DEPTH ],
				'placeholder'       => Options::DEFAULTS[ Options::MAX_DEPTH ],
				'desc'              => __( 'How many levels of children an order can have below it, such as 2 for children and grandchildren.', 'linked-orders-for-woocommerce' ),
			),
			Options::AUTOCOMPLETE => array(
				'title'   => __( 'Autocomplete descendant orders', 'linked-orders-for-woocommerce' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Set every descendant order to completed when its parent order is completed', 'linked-orders-for-woocommerce' ),
				'default' => Options::DEFAULTS[ Options::AUTOCOMPLETE ],
			),
			Options::DELETE_DATA  => array(
				'title'   => __( 'Remove all data on uninstallation', 'linked-orders-for-woocommerce' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Delete the plugin\'s settings and the links between orders when the plugin is deleted. This cannot be undone.', 'linked-orders-for-woocommerce' ),
				'default' => Options::DEFAULTS[ Options::DELETE_DATA ],
			),
		);

		$fields = array();
		foreach ( Options::V1_SETTINGS as $group => $keys ) {
			/**
			 * Filters a group's fields, keyed by their v1 ids.
			 *
			 * @since       1.0.0
			 * @version     2.0.0
			 * @deprecated  2.0.0 Use woocommerce_get_settings_advanced.
			 *
			 * @param       array<string, Field> $fields The group's fields.
			 */
			$group_fields = apply_filters_deprecated( "linked_orders_for_woocommerce/{$group}_settings/get_group_fields", array( \array_map( static fn ( string $key ): array => $definitions[ $key ], $keys ) ), '2.0.0', 'woocommerce_get_settings_advanced' );

			$fields[] = array(
				'type'  => 'title',
				'id'    => "tiparna_lowc_{$group}_start",
				'title' => $titles[ $group ],
			);
			foreach ( $group_fields as $id => $field ) {
				$fields[] = array( 'id' => $keys[ $id ] ?? "tiparna_lowc_{$group}_$id" ) + $field; // A field a v1 callback adds lives in the option its v1 id names, whatever id it sets, as v1's settings adapter did.
			}
			$fields[] = array(
				'type' => 'sectionend',
				'id'   => "tiparna_lowc_{$group}_end",
			);
		}

		return $fields;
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
		return array( 'settings' => \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=' . self::SECTION ) ), esc_attr__( 'View settings', 'linked-orders-for-woocommerce' ), esc_html__( 'Settings', 'linked-orders-for-woocommerce' ) ) ) + $links;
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
		if ( plugin_basename( TIPARNA_LOWC_FILE ) === $basename ) {
			$meta['support'] = \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( 'https://wordpress.org/support/plugin/linked-orders-for-woocommerce/' ), esc_attr__( 'Visit community forums', 'linked-orders-for-woocommerce' ), esc_html__( 'Community support', 'linked-orders-for-woocommerce' ) );
		}

		return $meta;
	}

	/**
	 * Fires the action v1's settings page had where WooCommerce fires one around a group's fields, since WooCommerce names it after the group's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function fire_v1_group_action(): void {
		$place = \str_replace( 'woocommerce_settings_tiparna_lowc_', '', (string) current_action() );

		/**
		 * Fires before a group's fields, at their end or after them.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use the action of the group's present id, such as woocommerce_settings_tiparna_lowc_general_start.
		 */
		do_action_deprecated( "woocommerce_settings_dws-lowc_$place", array(), '2.0.0', "woocommerce_settings_tiparna_lowc_$place" );
	}

	// endregion
}
