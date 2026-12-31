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
 * @version 2.1.0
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
	 * @version 2.1.0
	 */
	#[\Override]
	public function get_section_fields( string $tab_id, string $section_id ): array {
		return array(
			array(
				'type'  => 'title',
				'id'    => 'tiparna_lowc_general',
				'title' => __( 'General settings', 'linked-orders-for-woocommerce' ),
			),
			...self::filter_v1_fields(
				'general',
				array(
					Options::prepare_field(
						array(
							'type'  => 'number',
							'id'    => 'tiparna_lowc_max_depth',
							'title' => __( 'Maximum linked orders depth', 'linked-orders-for-woocommerce' ),
							'desc'  => __( 'How many levels of children an order can have below it, such as 2 for children and grandchildren.', 'linked-orders-for-woocommerce' ),
						)
					),
					Options::prepare_field(
						array(
							'type'  => 'checkbox',
							'id'    => 'tiparna_lowc_autocomplete_descendants',
							'title' => __( 'Autocomplete descendant orders', 'linked-orders-for-woocommerce' ),
							'desc'  => __( 'Set every descendant of an order to completed when the order is completed, except drafts and orders that are trashed, cancelled, refunded or not paid', 'linked-orders-for-woocommerce' ),
						)
					),
					Options::prepare_field(
						array(
							'type'  => 'checkbox',
							'id'    => 'tiparna_lowc_autocomplete_unpaid',
							'title' => __( 'Autocomplete unpaid orders', 'linked-orders-for-woocommerce' ),
							'desc'  => __( 'Also complete the descendants that are pending payment, failed or on hold with an amount due, such as where customers pay at the counter', 'linked-orders-for-woocommerce' ),
						)
					),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_lowc_general',
			),
			array(
				'type'  => 'title',
				'id'    => 'tiparna_lowc_plugin',
				'title' => __( 'Plugin settings', 'linked-orders-for-woocommerce' ),
			),
			...self::filter_v1_fields(
				'plugin',
				array(
					Options::prepare_field(
						array(
							'type'  => 'checkbox',
							'id'    => Options::DELETE_DATA,
							'title' => __( 'Remove all data on uninstallation', 'linked-orders-for-woocommerce' ),
							'desc'  => __( 'Delete the plugin\'s settings and the links between orders when it is uninstalled, which cannot be undone', 'linked-orders-for-woocommerce' ),
						)
					),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_lowc_plugin',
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
		$filtered = apply_filters_deprecated( "linked_orders_for_woocommerce/{$group}_settings/get_group_fields", array( $keyed ), '2.0.0', 'woocommerce_get_settings_advanced' );

		$fields = array();
		foreach ( $filtered as $id => $field ) {
			$fields[] = array(
				'id'                => $names[ $id ] ?? "tiparna_lowc_{$group}_$id", // A field a v1 callback adds lives in the option its v1 id names, whatever id it sets, as v1's settings adapter did.
				'skip_initial_save' => true, // An update of WooCommerce can come before the migrations, and its defaults would then keep them from copying v1's settings.
			) + $field;
		}

		return $fields;
	}

	// endregion
}
