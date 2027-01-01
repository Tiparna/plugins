<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Confirms to a customer that the shop has their request for a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CustomerRequestReceived extends AbstractQuoteEmail {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->id             = QuoteEmails::REQUEST_RECEIVED;
		$this->customer_email = true;
		$this->title          = __( 'Quote request received', 'quote-requests-for-woocommerce' );
		$this->description    = __( 'Confirms to a customer that their request for a quote has arrived.', 'quote-requests-for-woocommerce' );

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
		return __( 'Your {site_title} quote request has been received', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'Thank you for your quote request', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string {
		return esc_html__( 'We have received your request and will get back to you with a quote.', 'quote-requests-for-woocommerce' );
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
			'label' => __( 'View your request', 'quote-requests-for-woocommerce' ),
		);
	}

	// endregion
}
