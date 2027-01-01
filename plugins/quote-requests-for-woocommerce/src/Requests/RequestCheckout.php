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
 * @phpstan-type Field array{label?: string, required?: bool, hidden?: bool, type?: string, validate?: array<string>, maxlength?: int, class?: string|array<string>, custom_attributes?: array<string, scalar>, default?: mixed, ...}
 */
final class RequestCheckout extends \WC_Checkout {
	// region FIELDS AND CONSTANTS

	/**
	 * The fields of a form that asks for no address, where the shop's checkout has them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     list<string>
	 */
	protected const array DETAILS = array( 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_phone', 'billing_email' );

	// endregion

	// region INHERITED METHODS

	/**
	 * Keeps the fields of the billing address, or the customer's name and how to reach them alone, and adds the message.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	#[\Override]
	protected function initialize_checkout_fields(): void {
		parent::initialize_checkout_fields();

		$asks_address = Options::get_bool( 'tiparna_qrwc_requests_ask_address' );
		$fields       = \array_intersect_key( $this->get_fields(), $asks_address ? $this->get_checkout_fields( 'billing' ) : \array_flip( self::DETAILS ) );

		$fields['order_comments'] = array(
			'type'        => 'textarea',
			'label'       => __( 'Your message', 'quote-requests-for-woocommerce' ),
			'class'       => array( 'form-row-wide' ),
			'input_class' => array( 'tiparna-quote-requests__message-field' ),
		);

		/**
		 * Filters the fields of the form that sends a request. What a customer enters in them comes with quote_requests_for_woocommerce/quote/before_request.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   array<string, Field> $fields The fields by name, as woocommerce_form_field() takes them.
		 */
		$fields = apply_filters( 'quote_requests_for_woocommerce/request_form/fields', $fields );
		if ( isset( $_POST[ RequestForm::BUTTON ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- It only decides what an empty field means.
			foreach ( $fields as $key => $field ) {
				unset( $fields[ $key ]['default'] ); // WooCommerce would fill in what the customer has emptied.
			}
		}

		// WooCommerce goes by the country in the set billing, and its messages there say so, which would puzzle where the form asks for no address.
		$this->fields = array( $asks_address ? 'billing' : 'details' => $fields );
	}

	// endregion

	// region METHODS

	/**
	 * Returns the form's fields by name, as woocommerce_form_field() takes them.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<string, array<string, mixed>>
	 *
	 * @phpstan-return array<string, Field>
	 */
	public function get_fields(): array {
		return \array_merge( ...\array_values( $this->get_checkout_fields() ) ); // @phpstan-ignore return.type, argument.type (WooCommerce documents no type for its fields.)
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
		return \array_intersect_key( $this->get_posted_data(), $this->get_fields() ); // @phpstan-ignore return.type (WooCommerce documents no type for them, and keeps them as text.)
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
		$this->validate_posted_data( $values, $errors );
		return $values; // @phpstan-ignore return.type (WooCommerce documents no type for them, and keeps them as text.)
	}

	// endregion
}
