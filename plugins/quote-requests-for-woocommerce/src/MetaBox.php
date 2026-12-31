<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Automattic\WooCommerce\Enums\OrderStatus;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectForm;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Settings\EditScreen\ObjectFormDefinitionInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Settings\Forms;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\EditScreen\Hosts\OrderMetaBox;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the box to a quote's editor in which staff set how long the quote is valid and under which conditions, on either order storage.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 */
final class MetaBox implements ComponentInterface, ObjectFormDefinitionInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The box's form id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string FORM = 'tiparna_qrwc_terms';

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
	public function register_hooks(): void {
		new ObjectForm( $this->identity, self::FORM, $this, new OrderMetaBox( array( OrderType::NAME ), 'side', 'core' ), $this->notices )->register_hooks();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_object_form( string $form_id, int $object_id ): array {
		$form  = array(
			'title'      => _x( 'Terms', 'metabox heading', 'quote-requests-for-woocommerce' ),
			'capability' => 'edit_shop_orders',
			'fields'     => array(),
		);
		$quote = OrderType::get_quote( $object_id );
		if ( \is_null( $quote ) ) {
			return $form;
		}

		$has_default = self::has_default_end_date( $quote );
		$days        = Options::get_int( 'tiparna_qrwc_validity_days' );
		$choices     = array(
			/* translators: %d: The number of days. */
			'default' => \sprintf( _n( '%d day from the day it goes to the customer', '%d days from the day it goes to the customer', $days, 'quote-requests-for-woocommerce' ), $days ),
			'none'    => __( 'No end date', 'quote-requests-for-woocommerce' ),
			'date'    => __( 'Until the end of this day', 'quote-requests-for-woocommerce' ),
		);
		if ( ! $has_default ) {
			unset( $choices['default'] );
		}

		$is_accepted = $quote->has_status( OrderType::STATUS_ACCEPTED );
		$attributes  = $is_accepted ? array( 'disabled' => 'disabled' ) : array();

		$form['fields'] = array(
			array(
				'type'              => 'radio',
				'id'                => OrderType::META_DATES['expiring'],
				'title'             => __( 'Valid until', 'quote-requests-for-woocommerce' ),
				'options'           => $choices,
				'custom_attributes' => $attributes,
				'default'           => $has_default ? 'default' : '',
				'render'            => $this->render_end_date( ... ),
				'validate'          => fn ( mixed $raw ): string|\WP_Error|null => $this->validate_end_date( $raw, $quote ),
			),
			array(
				'type'              => 'textarea',
				'id'                => OrderType::META_CONDITIONS,
				'title'             => __( 'Conditions', 'quote-requests-for-woocommerce' ),
				'custom_attributes' => $attributes,
				'desc'              => $is_accepted ? __( 'This quote is accepted, so its terms no longer change.', 'quote-requests-for-woocommerce' ) : __( 'The customer sees them with the quote.', 'quote-requests-for-woocommerce' ),
			),
		);

		return $form;
	}

	// endregion

	// region METHODS

	/**
	 * Returns whether a quote without an end date of its own takes the one the shop's settings give once it goes to the customer, where a waiting or accepted one already is.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  bool
	 */
	public static function has_default_end_date( \Tiparna_QRWC_Quote $quote ): bool {
		return 0 !== Options::get_int( 'tiparna_qrwc_validity_days' ) && ! $quote->has_status( array( OrderType::STATUS_WAITING, OrderType::STATUS_ACCEPTED ) );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the markup of the choice between the end dates, with the day under the choice that needs one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, mixed> $field The field.
	 * @param   mixed                $value The stored end date in UTC, an empty string for none, or 'default' where the quote has yet to get one.
	 * @param   string               $name  The name the field posts under.
	 * @param   string               $id    The field's HTML id.
	 *
	 * @return  string
	 */
	protected function render_end_date( array $field, mixed $value, string $name, string $id ): string {
		$has_date = ! \in_array( $value, array( 'default', '' ), true );
		$choice   = $has_date ? 'date' : ( '' === $value ? 'none' : 'default' );
		$day      = $has_date && \is_string( $value ) ? get_date_from_gmt( $value, 'Y-m-d' ) : current_datetime()->modify( '+' . Options::get_int( 'tiparna_qrwc_validity_days' ) . ' days' )->format( 'Y-m-d' );
		$saved    = '';
		if ( $has_date && \is_string( $value ) && '23:59:59' !== get_date_from_gmt( $value, 'H:i:s' ) ) {
			$time = (int) get_date_from_gmt( $value, 'U' );
			/* translators: 1: A date. 2: A time of day. */
			$saved = '<p class="description">' . esc_html( \sprintf( __( 'As saved, the quote ends on %1$s at %2$s.', 'quote-requests-for-woocommerce' ), wp_date( wc_date_format(), $time ), wp_date( wc_time_format(), $time ) ) ) . '</p>';
		}

		/**
		 * The framework passes a renderer the field it belongs to.
		 *
		 * @var Field $field
		 */
		unset( $field['render'] ); // Forms::render_control() would call this method again.
		return Forms::render_control( $field, $choice, "{$name}[choice]", $id ) . \sprintf(
			'<input type="date" class="tiparna-quote-requests__end-date" name="%1$s" value="%2$s" max="9999-12-30" aria-label="%3$s"%4$s />', // The next day can end in the year 10000 in UTC, which no stored date holds.
			esc_attr( "{$name}[day]" ),
			esc_attr( $day ),
			esc_attr__( 'Last day the quote is valid', 'quote-requests-for-woocommerce' ),
			disabled( Forms::is_disabled( $field ), true, false )
		) . $saved;
	}

	/**
	 * Returns what a submitted choice stores as the end date, or an error, which keeps the quote from going to the customer, where it names no day from today on.
	 *
	 * A day nobody changed stays as it is stored, with its time of day. Once it has passed, it stays only while the quote does not go to the customer, so staff can save the quote's other fields.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   mixed               $raw   The submitted choice and day.
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string|\WP_Error|null
	 */
	protected function validate_end_date( mixed $raw, \Tiparna_QRWC_Quote $quote ): string|\WP_Error|null {
		$choice = \is_array( $raw ) ? $raw['choice'] ?? null : null;
		if ( 'none' === $choice ) {
			return '';
		}

		if ( 'default' === $choice && self::has_default_end_date( $quote ) ) {
			return null;
		}

		$status  = OrderUtil::remove_status_prefix( \is_string( $_POST['order_status'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['order_status'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The form checked its nonce.
		$is_sent = OrderType::STATUS_WAITING === $status && ! $quote->has_status( OrderType::STATUS_WAITING );
		$day     = \is_array( $raw ) && 'date' === $choice && \is_string( $raw['day'] ?? null ) ? $raw['day'] : '';
		$stored  = $quote->get_date( 'expiring' );
		if ( ! \is_null( $stored ) && $stored->date( 'Y-m-d' ) === $day && ! ( $is_sent && $quote->has_ended() ) ) {
			return \gmdate( 'Y-m-d H:i:s', $stored->getTimestamp() );
		}

		$end = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', "$day 23:59:59", wp_timezone() );
		if ( false !== $end && $end->format( 'Y-m-d' ) === $day && \time() < $end->getTimestamp() ) {
			return \gmdate( 'Y-m-d H:i:s', $end->getTimestamp() );
		}

		if ( ! $is_sent ) {
			return new \WP_Error( 'tiparna_qrwc_invalid_end_date', __( 'Choose today or a later day.', 'quote-requests-for-woocommerce' ) );
		}

		// WooCommerce reads the status after this form, so the quote keeps the one it has, or becomes a request where it is a draft, which WooCommerce would delete.
		$_POST['order_status'] = 'wc-' . ( $quote->has_status( array( OrderStatus::AUTO_DRAFT, OrderStatus::DRAFT ) ) ? OrderType::STATUS_REQUEST : $quote->get_status() );
		return new \WP_Error( 'tiparna_qrwc_invalid_end_date', __( 'Choose today or a later day. The quote did not go to the customer.', 'quote-requests-for-woocommerce' ) );
	}

	// endregion
}
