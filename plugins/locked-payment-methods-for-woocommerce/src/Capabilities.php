<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods;

\defined( 'ABSPATH' ) || exit;

/**
 * Names the plugin's capabilities, the names v1 granted them under, and the roles that receive them.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Capabilities {
	// region FIELDS AND CONSTANTS

	/**
	 * The capability a user needs to unlock payment methods on users' profiles.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string UNLOCK_VIA_USER_PROFILES = 'unlock_tiparna_lpm_via_user_profiles';

	/**
	 * The capability a user needs to unlock payment methods on orders.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string UNLOCK_VIA_ORDERS = 'unlock_tiparna_lpm_via_orders';

	/**
	 * The capability a user needs to unlock payment methods on Groups groups.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string UNLOCK_VIA_GROUPS = 'unlock_tiparna_lpm_via_groups';

	/**
	 * The capability a user needs to unlock payment methods on WooCommerce Memberships plans.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string UNLOCK_VIA_WC_MEMBERSHIPS = 'unlock_tiparna_lpm_via_wc_memberships';

	/**
	 * The capabilities each role receives, as v1 granted them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, list<string>>
	 */
	public const array GRANTS = array(
		'administrator' => array( self::UNLOCK_VIA_USER_PROFILES, self::UNLOCK_VIA_ORDERS, self::UNLOCK_VIA_GROUPS, self::UNLOCK_VIA_WC_MEMBERSHIPS ),
		'shop_manager'  => array( self::UNLOCK_VIA_USER_PROFILES, self::UNLOCK_VIA_ORDERS ),
	);

	/**
	 * The names v1 granted the capabilities under, each its present name with 'dws' in place of 'tiparna'.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<non-empty-string>
	 */
	public const array V1_NAMES = array( 'unlock_dws_lpm_via_user_profiles', 'unlock_dws_lpm_via_orders', 'unlock_dws_lpm_via_groups', 'unlock_dws_lpm_via_wc_memberships' );

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion
}
