<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Tells a customer that their quote has reached its end date.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CustomerQuoteExpired extends AbstractQuoteEmail {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->id             = QuoteEmails::QUOTE_EXPIRED;
		$this->customer_email = true;
		$this->title          = __( 'Quote expired', 'quote-requests-for-woocommerce' );
		$this->description    = __( 'Tells a customer that their quote has reached its end date.', 'quote-requests-for-woocommerce' );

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
		return __( 'Your {site_title} quote has expired', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'Your quote has expired', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string {
		return esc_html__( 'This quote can no longer be accepted. If you are still interested, please get in touch with us.', 'quote-requests-for-woocommerce' );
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
			'url'   => '',
			'label' => '',
		);
	}

	// endregion
}
