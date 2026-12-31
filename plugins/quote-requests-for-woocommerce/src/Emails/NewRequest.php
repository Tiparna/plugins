<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Tells the shop that a customer asked for a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class NewRequest extends AbstractQuoteEmail {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->id          = QuoteEmails::NEW_REQUEST;
		$this->title       = __( 'New quote request', 'quote-requests-for-woocommerce' );
		$this->description = __( 'Tells the shop that a customer asked for a quote.', 'quote-requests-for-woocommerce' );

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
		return __( '[{site_title}]: New quote request #{quote_number}', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'New quote request: #{quote_number}', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string {
		/* translators: %s: The customer's name. */
		return \sprintf( esc_html__( '%s asked for a quote.', 'quote-requests-for-woocommerce' ), $this->get_customer_name( $quote ) );
	}

	// endregion
}
