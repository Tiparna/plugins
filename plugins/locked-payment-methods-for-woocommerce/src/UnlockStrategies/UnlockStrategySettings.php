<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\UnlockStrategies;

use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Declares the unlock strategies' settings fields, which the plugin's settings section shows in its groups.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 */
final class UnlockStrategySettings {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Returns the settings fields of the strategies that need no other plugin.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<Field>
	 */
	public static function get_settings_fields(): array {
		return array(
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_lpmwc_unlock_via_user_roles',
					'title' => __( 'Unlock via user roles', 'locked-payment-methods-for-woocommerce' ),
					'desc'  => __( 'Give users with the roles below every locked payment method', 'locked-payment-methods-for-woocommerce' ),
				)
			),
			Options::prepare_field(
				array(
					'type'    => 'multiselect',
					'id'      => 'tiparna_lpmwc_full_access_user_roles',
					'title'   => __( 'User roles with full access to every locked payment method', 'locked-payment-methods-for-woocommerce' ),
					'class'   => 'wc-enhanced-select',
					'options' => \array_map( 'translate_user_role', wp_roles()->get_names() ),
				)
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_lpmwc_unlock_via_user_profiles',
					'title' => __( 'Unlock via user profiles', 'locked-payment-methods-for-woocommerce' ),
					'desc'  => __( 'Unlock payment methods for a user from their profile, for all their future orders and their unpaid orders', 'locked-payment-methods-for-woocommerce' ),
				)
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_lpmwc_unlock_via_orders',
					'title' => __( 'Unlock via orders', 'locked-payment-methods-for-woocommerce' ),
					'desc'  => __( 'Unlock payment methods for an unpaid order from its edit screen, for that order only', 'locked-payment-methods-for-woocommerce' ),
				)
			),
		);
	}

	/**
	 * Returns the settings fields of the strategies that integrate another plugin, each only while that plugin is active.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<Field>
	 */
	public static function get_integration_fields(): array {
		$fields = array();
		if ( GroupsStrategy::is_available() ) {
			$fields[] = Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_lpmwc_unlock_via_groups',
					'title' => __( 'Unlock via Groups', 'locked-payment-methods-for-woocommerce' ),
					'desc'  => __( 'Unlock payment methods for the members of a Groups group from the group\'s settings', 'locked-payment-methods-for-woocommerce' ),
				)
			);
		}

		if ( WooCommerceMembershipsStrategy::is_available() ) {
			$fields[] = Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_lpmwc_unlock_via_wc_memberships',
					'title' => __( 'Unlock via WooCommerce Memberships', 'locked-payment-methods-for-woocommerce' ),
					'desc'  => __( 'Unlock payment methods for the active members of a membership plan from the plan\'s data', 'locked-payment-methods-for-woocommerce' ),
				)
			);
		}

		return $fields;
	}

	// endregion
}
