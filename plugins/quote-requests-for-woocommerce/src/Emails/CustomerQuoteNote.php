<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Brings a customer the note that staff added to their quote, in place of WooCommerce's email on the note of an order.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CustomerQuoteNote extends AbstractQuoteEmail {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->id             = QuoteEmails::QUOTE_NOTE;
		$this->customer_email = true;
		$this->shows_items    = false;
		$this->title          = __( 'Note added to a quote', 'quote-requests-for-woocommerce' );
		$this->description    = __( 'Brings a customer the note that you added to their quote.', 'quote-requests-for-woocommerce' );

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
		return __( 'A note has been added to your {site_title} quote', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'A note has been added to your quote', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string {
		$note = 0 === $quote->get_id() ? __( 'We can deliver in two weeks.', 'quote-requests-for-woocommerce' ) : $this->message; // The sample of WooCommerce's preview has no note.
		return esc_html__( 'The following note has been added to your quote:', 'quote-requests-for-woocommerce' ) . "\n\n<blockquote>" . wpautop( make_clickable( wc_wptexturize_order_note( $note ) ) ) . '</blockquote>';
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
			'label' => __( 'View the quote', 'quote-requests-for-woocommerce' ),
		);
	}

	// endregion
}
