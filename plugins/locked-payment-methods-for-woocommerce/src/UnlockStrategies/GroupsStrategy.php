<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\UnlockStrategies;

use Tiparna\LockedPaymentMethods\Capabilities;
use Tiparna\LockedPaymentMethods\Grants;
use Tiparna\LockedPaymentMethods\Options;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Core\ConditionalComponentInterface;
use Tiparna\LockedPaymentMethods\Scoped\Tiparna\Framework\Settings\Forms;
use Tiparna\LockedPaymentMethods\UnlockStrategies;

\defined( 'ABSPATH' ) || exit;

/**
 * Unlocks payment methods for the members of a Groups group and of its subgroups, edited on Groups' own group forms.
 *
 * Groups verifies its forms' nonce and its own capability before it fires the actions that save the field, and its add form has no group to bind a nonce to, so the field rides Groups' form rather than an object form.
 *
 * @since   2.0.0
 * @version 2.0.3
 *
 * @phpstan-import-type Field from Forms
 */
final class GroupsStrategy implements ComponentInterface, ConditionalComponentInterface, \Tiparna_LPMWC_Unlock_Strategy {
	// region FIELDS AND CONSTANTS

	/**
	 * The strategy's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	public const string ID = 'groups';

	/**
	 * The key the grants field posts under in Groups' group form.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string ENTRY = 'tiparna_lpmwc_group';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   AdminNotices $notices The plugin's admin notices, which report the field's rejections and failed writes.
	 */
	public function __construct(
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
		return self::is_available() && Options::get_bool( 'tiparna_lpmwc_unlock_via_groups' );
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
		add_filter( 'groups_admin_groups_add_form_after_fields', array( $this, 'render_group_field' ), 999 );
		add_filter( 'groups_admin_groups_edit_form_after_fields', array( $this, 'render_group_field' ), 999, 2 );
		add_action( 'groups_admin_groups_add_submit_success', array( $this, 'save_group_field' ) );
		add_action( 'groups_admin_groups_edit_submit_success', array( $this, 'save_group_field' ) );
		add_action( 'groups_deleted_group', array( $this, 'forget_group' ) );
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
		return _x( 'Via Groups', 'unlock-strategies', 'locked-payment-methods-for-woocommerce' );
	}

	/**
	 * Returns whether a group of the user, or a group above one, unlocks the payment method.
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
		if ( 0 === $user_id ) {
			return false;
		}

		foreach ( (array) new \Groups_User( $user_id )->group_ids_deep as $group_id ) { // @phpstan-ignore property.notFound (Groups_User resolves its group ids through __get.)
			if ( \is_numeric( $group_id ) && \in_array( $gateway_id, Grants::get( self::ID, (int) $group_id ), true ) ) {
				return true;
			}
		}

		return false;
	}

	// endregion

	// region METHODS

	/**
	 * Returns whether Groups is active at the oldest version v1 supported or later.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public static function is_available(): bool {
		$version = \defined( 'GROUPS_CORE_VERSION' ) ? \constant( 'GROUPS_CORE_VERSION' ) : null;
		return \is_string( $version ) && \class_exists( \Groups_User::class ) && \version_compare( $version, '2.11.0', '>=' );
	}

	// endregion

	// region HOOKS

	/**
	 * Returns Groups' form markup with the field appended, for a user holding both the plugin's and Groups' capability.
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 *
	 * @param   string|null $output   The markup Groups prints after its own fields, which an earlier callback that returns nothing leaves null.
	 * @param   int         $group_id Optional. The edited group's id. Default is 0, on the add form.
	 *
	 * @return  string|null
	 */
	public function render_group_field( ?string $output, int $group_id = 0 ): ?string {
		$granted = Grants::get( self::ID, $group_id );
		$fields  = $this->get_fields( $granted );
		if ( array() === $fields || ! $this->can_edit() ) {
			return $output;
		}

		return $output . '<div class="field"><span class="field-label">' . esc_html( Forms::get_title( $fields[0] ) ) . '</span>' . Forms::render_control( $fields[0], $granted, self::ENTRY . '[' . Grants::FIELD . ']', Grants::FIELD ) . '</div>';
	}

	/**
	 * Stores the checked payment methods under the group Groups just saved, when its form carried the field, and shows a notice when they were rejected or could not be stored.
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 *
	 * @param   int $group_id The saved group's id.
	 *
	 * @return  void
	 */
	public function save_group_field( int $group_id ): void {
		if ( ! $this->can_edit() ) {
			return;
		}

		$submitted = \is_array( $_POST[ self::ENTRY ] ?? null ) ? wp_unslash( $_POST[ self::ENTRY ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Groups verified its form's nonce, and Forms::sanitize_fields() sanitizes the field.
		$fields    = $this->get_fields( Grants::get( self::ID, $group_id ) );
		$result    = Forms::sanitize_fields( $fields, $submitted );
		$ids       = $result['values'][ Grants::FIELD ] ?? null;
		$stored    = \is_array( $ids ) ? Grants::update( self::ID, $group_id, $ids ) : $result['errors'][ Grants::FIELD ] ?? null;
		if ( is_wp_error( $stored ) ) {
			// The notice shows on the screen after Groups' own, so it names the group.
			$name = \Groups_Group::read( $group_id )->name ?? null;
			/* translators: 1: The field's title. 2: The Groups group's name. */
			$title = \sprintf( __( '%1$s of the group %2$s', 'locked-payment-methods-for-woocommerce' ), Forms::get_title( $fields[0] ), \is_string( $name ) ? $name : $group_id );
			$this->notices->add( new Notice( 'rejection-' . Grants::FIELD, esc_html( Forms::get_rejection_message( $title, $stored ) ) ) );
		}
	}

	/**
	 * Forgets the payment methods a deleted group unlocked.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $group_id The deleted group's id.
	 *
	 * @return  void
	 */
	public function forget_group( int $group_id ): void {
		Grants::update( self::ID, $group_id, array() );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns whether the current user holds the plugin's capability and Groups' own, which its group screens require.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	protected function can_edit(): bool {
		return current_user_can( Capabilities::UNLOCK_VIA_GROUPS ) && \Groups_User::current_user_can( 'groups_admin_groups' );
	}

	/**
	 * Returns the group's field, or none while there is no payment method to offer.
	 *
	 * @since   2.0.3
	 * @version 2.0.3
	 *
	 * @param   string[] $granted The ids of the payment methods granted to the group.
	 *
	 * @return  list<Field>
	 */
	protected function get_fields( array $granted ): array {
		return GrantChoices::get_fields( $granted, 0, __( 'The group\'s members, and the members of its subgroups, may pay with these methods.', 'locked-payment-methods-for-woocommerce' ) );
	}

	// endregion
}
