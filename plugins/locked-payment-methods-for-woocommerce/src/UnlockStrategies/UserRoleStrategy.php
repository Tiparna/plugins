<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\UnlockStrategies;

use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Safeguards;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;
use Tiparna\LockedPaymentMethods\UnlockStrategies;

\defined( 'ABSPATH' ) || exit;

/**
 * Unlocks every locked payment method for users holding one of the full-access roles.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class UserRoleStrategy implements ComponentInterface, ConditionalComponentInterface, \Tiparna_LPMWC_Unlock_Strategy {
	// region FIELDS AND CONSTANTS

	/**
	 * The strategy's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string ID = 'user_role';

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public static function should_load(): bool {
		return Options::get_bool( 'tiparna_lpmwc_unlock_via_user_roles' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		UnlockStrategies::register( $this );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_label(): string {
		return _x( 'By user role', 'unlock-strategies', 'locked-payment-methods-for-woocommerce' );
	}

	/**
	 * Returns whether the user holds one of the full-access roles, which unlocks every locked payment method.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $gateway_id The payment method's id.
	 * @param   int    $user_id    The paying user, or 0 for a guest.
	 * @param   int    $order_id   The order being paid, or 0 off its payment page.
	 *
	 * @return  bool
	 */
	#[\Override]
	public function unlocks( string $gateway_id, int $user_id, int $order_id ): bool {
		$user = get_current_user_id() === $user_id ? wp_get_current_user() : get_userdata( $user_id ); // By id, WordPress reads the user afresh, without the roles a plugin adds to the current one at run time.
		if ( ! $user instanceof \WP_User || ! $user->exists() ) {
			return false;
		}

		$roles = Safeguards::apply_v1_setting_filter( Options::get_list( 'tiparna_lpmwc_full_access_user_roles' ), 'general', 'full-access-user-roles', 'option_tiparna_lpmwc_full_access_user_roles' );
		return \is_array( $roles ) && array() !== \array_intersect( $user->roles, \array_filter( $roles, 'is_string' ) );
	}

	// endregion
}
