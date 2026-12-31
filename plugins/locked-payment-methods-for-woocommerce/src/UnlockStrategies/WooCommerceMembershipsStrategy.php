<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\UnlockStrategies;

use Tiparna\LockedPaymentMethods\Capabilities;
use Tiparna\LockedPaymentMethods\EditScreen\Hosts\MembershipPlanTab;
use Tiparna\LockedPaymentMethods\EditScreen\Stores\GrantsStore;
use Tiparna\LockedPaymentMethods\Grants;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectForm;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectFormDefinitionInterface;
use Tiparna\LockedPaymentMethods\UnlockStrategies;

\defined( 'ABSPATH' ) || exit;

/**
 * Unlocks payment methods for the active members of a WooCommerce Memberships plan, edited in a tab of the plan's data box.
 *
 * @since   2.0.0
 * @version 2.0.3
 */
final class WooCommerceMembershipsStrategy implements ComponentInterface, ConditionalComponentInterface, ObjectFormDefinitionInterface, \Tiparna_LPMWC_Unlock_Strategy {
	// region FIELDS AND CONSTANTS

	/**
	 * The strategy's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string ID = 'wc_memberships';

	/**
	 * The plan tab's form id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string FORM = 'tiparna_lpmwc_membership_plan';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PluginIdentity $identity The plugin's identity, which the form takes.
	 * @param   AdminNotices   $notices  The plugin's admin notices, which report the form's rejections.
	 */
	public function __construct(
		protected PluginIdentity $identity,
		protected AdminNotices $notices
	) {}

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
		return self::is_available() && Options::get_bool( 'tiparna_lpmwc_unlock_via_wc_memberships' );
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
		$host = new MembershipPlanTab();
		new ObjectForm( $this->identity, self::FORM, $this, $host, $this->notices, new GrantsStore( self::ID, $host->get_default_store() ) )->register_hooks();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 */
	#[\Override]
	public function get_object_form( string $form_id, int $object_id ): array {
		return array(
			'title'      => _x( 'Unlocked Payment Methods', 'wc-memberships-integration', 'locked-payment-methods-for-woocommerce' ),
			'capability' => Capabilities::UNLOCK_VIA_WC_MEMBERSHIPS,
			'fields'     => GrantChoices::get_fields( Grants::get( self::ID, $object_id ), 0, __( 'The plan\'s active members may pay with these methods.', 'locked-payment-methods-for-woocommerce' ) ),
		);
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
		return _x( 'Via WooCommerce Memberships', 'unlock-strategies', 'locked-payment-methods-for-woocommerce' );
	}

	/**
	 * Returns whether a plan the user is an active member of unlocks the payment method.
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 *
	 * @param   string $gateway_id The payment method's id.
	 * @param   int    $user_id    The paying user, or 0 for a guest.
	 * @param   int    $order_id   The order being paid, or 0 off its payment page.
	 *
	 * @return  bool
	 */
	#[\Override]
	public function unlocks( string $gateway_id, int $user_id, int $order_id ): bool {
		// Memberships' loader leaves its functions undefined where its own requirements fail.
		if ( 0 === $user_id || ! \function_exists( 'wc_memberships_get_user_active_memberships' ) ) {
			return false;
		}

		foreach ( (array) wc_memberships_get_user_active_memberships( $user_id ) as $membership ) {
			// Memberships sometimes returns cancelled memberships among the active ones.
			if ( $membership->is_active() && \in_array( $gateway_id, Grants::get( self::ID, (int) $membership->get_plan_id() ), true ) ) {
				return true;
			}
		}

		return false;
	}

	// endregion

	// region METHODS

	/**
	 * Returns whether WooCommerce Memberships is active.
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 *
	 * @return  bool
	 */
	public static function is_available(): bool {
		// Memberships defines its functions on plugins_loaded at priority 15, after the boot, so the loader its main file declares tells that it is active.
		return \class_exists( \WC_Memberships_Loader::class );
	}

	// endregion
}
