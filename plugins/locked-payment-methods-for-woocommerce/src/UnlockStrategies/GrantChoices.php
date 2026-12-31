<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\UnlockStrategies;

use Tiparna\LockedPaymentMethods\Grants;
use Tiparna\LockedPaymentMethods\Safeguards;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Builds the strategies' grants field, whose choices are the locked payment methods and a subject's other grants.
 *
 * @since   2.0.0
 * @version 2.0.3
 *
 * @phpstan-import-type Field from Forms
 */
final class GrantChoices {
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
	 * Returns a grants form's one field, or none while there is no payment method to offer, with each choice marked that is not locked or that another rule already unlocks for the user.
	 *
	 * A save keeps only the choices a field offers, so the subject's other grants stay choices.
	 *
	 * @since   2.0.3
	 * @version 2.0.3
	 *
	 * @param   string[] $granted  The ids of the payment methods the subject unlocks.
	 * @param   int      $user_id  The user other rules are judged for, or 0 for none.
	 * @param   string   $desc     The field's description.
	 * @param   bool     $disabled Optional. Whether the grants no longer change. Default is false.
	 *
	 * @return  list<Field>
	 */
	public static function get_fields( array $granted, int $user_id, string $desc, bool $disabled = false ): array {
		$locked  = Safeguards::get_locked_payment_method_ids();
		$choices = array();
		foreach ( \array_unique( \array_merge( $locked, $granted ) ) as $id ) {
			$title = WC()->payment_gateways()->get_payment_gateway_name_by_id( $id );
			if ( ! \in_array( $id, $locked, true ) ) {
				/* translators: %s: The payment method's title. */
				$title = \sprintf( __( '%s (not locked)', 'locked-payment-methods-for-woocommerce' ), $title );
			} elseif ( 0 !== $user_id && ! \in_array( $id, $granted, true ) && ! Safeguards::should_lock( true, $id, $user_id, 0 ) ) {
				/* translators: %s: The payment method's title. */
				$title = \sprintf( __( '%s (unlocked by another rule)', 'locked-payment-methods-for-woocommerce' ), $title );
			}

			$choices[ $id ] = $title;
		}

		return array() === $choices ? array() : array(
			array(
				'type'              => 'checkboxes',
				'id'                => Grants::FIELD,
				'title'             => __( 'Unlocked payment methods', 'locked-payment-methods-for-woocommerce' ),
				'desc'              => $desc,
				'options'           => $choices,
				'custom_attributes' => $disabled ? array( 'disabled' => 'disabled' ) : array(),
			),
		);
	}

	// endregion
}
