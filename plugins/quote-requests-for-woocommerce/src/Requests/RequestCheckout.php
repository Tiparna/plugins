<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Requests;

use Tiparna\QuoteRequests\Options;

\defined( 'ABSPATH' ) || exit;

/**
 * Chooses, reads and checks the fields of a request the way WooCommerce's checkout does its own, so that the shop's settings and what other plugins change there count for a request too.
 *
 * It takes only these steps from the checkout. The others would store what was entered in the account and the session, and go on to the payment.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-type Field array{label?: string, required?: bool, hidden?: bool, type?: string, validate?: array<string>, maxlength?: int, class?: array<string>, custom_attributes?: array<string, scalar>, default?: mixed, ...}
 */
final class RequestCheckout extends \WC_Checkout {
	// region FIELDS AND CONSTANTS

	/**
	 * The classes that place the fields which the form always takes from WooCommerce's billing address, by field. Whether the shop asks for a company and a phone number is WooCommerce's setting.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, string>
	 */
	protected const array DETAILS = array(
		'billing_first_name' => 'form-row-first',
		'billing_last_name'  => 'form-row-last',
		'billing_email'      => 'form-row-first',
		'billing_phone'      => 'form-row-last',
		'billing_company'    => 'form-row-wide',
	);

	// endregion

	// region INHERITED METHODS

	/**
	 * Keeps the fields that a request needs, in two sets: the customer's details, and the address where the shop asks for one.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	#[\Override]
	protected function initialize_checkout_fields(): void {
		parent::initialize_checkout_fields();

		$all     = $this->get_fields();
		$details = array();
		foreach ( \array_intersect_key( self::DETAILS, $all['billing'] ?? array() ) as $key => $class ) {
			$details[ $key ] = array( 'class' => array( $class ) ) + $all['billing'][ $key ];
		}

		$details['order_comments'] = array(
			'type'        => 'textarea',
			'label'       => __( 'Your message', 'quote-requests-for-woocommerce' ),
			'description' => '',
			'class'       => array( 'form-row-wide' ),
			'maxlength'   => 5000,
			'input_class' => array( 'tiparna-quote-requests__message-field' ),
		);

		$address = self::get_requested_address();
		$fields  = \array_filter(
			array(
				'details' => $details,
				$address  => \array_diff_key( $all[ $address ] ?? array(), $details ), // Plugins take out fields, or all of them.
			)
		);

		/**
		 * Filters the fields of the form that sends a request. What a customer enters in them comes with quote_requests_for_woocommerce/quote/before_request.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   array<string, array<string, Field>> $fields The fields by set and name, as woocommerce_checkout_fields has them. The set details is always there. Where the shop asks for an address, it is in the set shipping, or in billing where the shop delivers to the billing address alone.
		 */
		$this->fields = apply_filters( 'quote_requests_for_woocommerce/request_form/fields', $fields );
		foreach ( $this->fields as $set => $set_fields ) {
			foreach ( $set_fields as $key => $field ) {
				$this->fields[ $set ][ $key ] = $field + array( 'maxlength' => 100 );
				if ( isset( $_POST[ RequestForm::BUTTON ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- It only decides what an empty field means.
					unset( $this->fields[ $set ][ $key ]['default'] ); // WooCommerce would fill in what the customer has emptied.
				}
			}
		}
	}

	/**
	 * Returns that every set counts, since the form shows them all.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string       $fieldset_key The set's name.
	 * @param   array<mixed> $data         What the customer entered, by field.
	 *
	 * @return  bool
	 */
	#[\Override]
	protected function maybe_skip_fieldset( $fieldset_key, $data ): bool {
		return false;
	}

	// endregion

	// region METHODS

	/**
	 * Returns the form's fields by set and name, as woocommerce_form_field() takes them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, array<string, array<string, mixed>>>
	 *
	 * @phpstan-return array<string, array<string, Field>>
	 */
	public function get_fields(): array {
		return $this->get_checkout_fields(); // @phpstan-ignore return.type (WooCommerce documents no type for its fields.)
	}

	/**
	 * Returns what the customer entered, by field.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, string>
	 */
	public function get_values(): array {
		$posted = $this->get_posted_data(); // With the checkout's own entries, such as a payment method.
		$values = array();
		foreach ( \array_merge( ...\array_values( $this->get_fields() ) ) as $key => $field ) {
			$values[ $key ] = \is_scalar( $posted[ $key ] ?? null ) ? (string) $posted[ $key ] : '';
		}

		return $values;
	}

	/**
	 * Checks what the customer entered and returns it as WooCommerce stores it, such as a postcode with its space.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   array<string, string> $values What the customer entered, by field.
	 * @param   \WP_Error             $errors Takes what is wrong, with the field's name as id in the data of each error.
	 *
	 * @return  array<string, string>
	 */
	public function validate( array $values, \WP_Error $errors ): array {
		foreach ( \array_merge( ...\array_values( $this->get_fields() ) ) as $key => $field ) {
			$limit = $field['maxlength'] ?? 0;
			if ( \mb_strlen( $values[ $key ] ) > $limit ) {
				/* translators: 1: The field's label, 2: A number. */
				$errors->add( "{$key}_length", \sprintf( __( '%1$s can have at most %2$d characters.', 'quote-requests-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ?? '' ) . '</strong>', $limit ), array( 'id' => $key ) );
			}

			// The checkout refuses such a country too, but only together with the shipping methods, which a request has none of.
			$country = WC()->countries->get_countries()[ $values[ $key ] ] ?? null;
			if ( 'country' === ( $field['type'] ?? '' ) && \is_string( $country ) && ! isset( WC()->countries->get_shipping_countries()[ $values[ $key ] ] ) ) {
				/* translators: %s: The name of a country. */
				$errors->add( "{$key}_validation", \sprintf( __( 'We do not ship to %s. Please enter another address.', 'quote-requests-for-woocommerce' ), '<strong>' . esc_html( $country ) . '</strong>' ), array( 'id' => $key ) );
			}
		}

		$this->validate_posted_data( $values, $errors );

		return $values; // @phpstan-ignore return.type (WooCommerce documents no type for them, and keeps them as text.)
	}

	/**
	 * Returns which of WooCommerce's two addresses the form asks for, billing or shipping, or an empty string where it asks for none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_requested_address(): string {
		if ( ! Options::get_bool( 'tiparna_qrwc_requests_ask_shipping_address' ) || array() === WC()->countries->get_shipping_countries() ) { // A shop that ships nowhere has no country to choose.
			return '';
		}

		return wc_ship_to_billing_address_only() ? 'billing' : 'shipping';
	}

	// endregion
}
