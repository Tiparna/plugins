<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Reminds a customer of a quote that is about to reach its end date.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CustomerQuoteReminder extends AbstractQuoteEmail {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->id             = QuoteEmails::QUOTE_REMINDER;
		$this->customer_email = true;
		$this->title          = __( 'Quote about to expire', 'quote-requests-for-woocommerce' );
		$this->description    = __( 'Reminds a customer of a quote that is about to reach its end date.', 'quote-requests-for-woocommerce' );

		parent::__construct();
	}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_subject(): string {
		return __( 'Your {site_title} quote is about to expire', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'Your quote is about to expire', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function init_form_fields(): void {
		parent::init_form_fields();
		$this->form_fields = \array_slice( $this->form_fields, 0, 1 ) + array(
			'days_before' => array(
				'title'             => __( 'Days before the end', 'quote-requests-for-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'A quote that goes to the customer with fewer days left gets no reminder.', 'quote-requests-for-woocommerce' ),
				'default'           => '3',
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 365,
					'step' => 1,
				),
				'desc_tip'          => true,
			),
		) + $this->form_fields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string {
		/* translators: %s: A date. */
		return \sprintf( esc_html__( 'You can accept this quote until %s.', 'quote-requests-for-woocommerce' ), esc_html( wc_format_datetime( $quote->get_date( 'expiring' ) ) ) ); // @phpstan-ignore argument.type (Only a quote with an end date gets a reminder.)
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_button( \Tiparna_QRWC_Quote $quote ): array {
		return array(
			'url'   => $quote->get_view_order_url(),
			'label' => __( 'View and answer the quote', 'quote-requests-for-woocommerce' ),
		);
	}

	// endregion
}
