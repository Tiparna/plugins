<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Tells the shop that a customer declined a quote, with the reason they gave.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class DeclinedQuote extends AbstractQuoteEmail {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->id          = QuoteEmails::DECLINED_QUOTE;
		$this->title       = __( 'Declined quote', 'quote-requests-for-woocommerce' );
		$this->description = __( 'Tells the shop that a customer declined a quote, with the reason they gave.', 'quote-requests-for-woocommerce' );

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
		return __( '[{site_title}]: Quote #{quote_number} has been declined', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'Quote declined: #{quote_number}', 'quote-requests-for-woocommerce' );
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
		$text = \sprintf( esc_html__( '%s declined this quote.', 'quote-requests-for-woocommerce' ), $this->get_customer_name( $quote ) );
		/* translators: %s: The reason a customer gave. */
		return '' === $this->message ? $text : "$text\n\n" . \sprintf( esc_html__( 'Reason given: %s', 'quote-requests-for-woocommerce' ), esc_html( $this->message ) );
	}

	// endregion
}
