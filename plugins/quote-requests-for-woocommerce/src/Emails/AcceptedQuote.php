<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Tells the shop that a quote was accepted and which order it became.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class AcceptedQuote extends AbstractQuoteEmail {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->id          = QuoteEmails::ACCEPTED_QUOTE;
		$this->title       = __( 'Accepted quote', 'quote-requests-for-woocommerce' );
		$this->description = __( 'Tells the shop that a quote was accepted and which order it became.', 'quote-requests-for-woocommerce' );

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
		return __( '[{site_title}]: Quote #{quote_number} has been accepted', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'Quote accepted: #{quote_number}', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string {
		/* translators: %s: The order's number. */
		return \sprintf( esc_html__( 'This quote was accepted and became order #%s.', 'quote-requests-for-woocommerce' ), esc_html( $quote->get_accepted_order()?->get_order_number() ?? '1235' ) ); // The sample of WooCommerce's preview has no order.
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
			'url'   => $quote->get_accepted_order()?->get_edit_order_url() ?? $quote->get_edit_order_url(),
			'label' => __( 'Open the order', 'quote-requests-for-woocommerce' ),
		);
	}

	// endregion
}
