<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Pdf\QuotePdf;

\defined( 'ABSPATH' ) || exit;

/**
 * Brings a customer their quote, with a PDF of it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CustomerQuoteReady extends AbstractQuoteEmail {
	// region FIELDS AND CONSTANTS

	/**
	 * The path of the PDF while the email goes out.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string|null
	 */
	protected ?string $file = null;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   QuotePdf $pdf Makes the PDF.
	 */
	public function __construct( protected QuotePdf $pdf ) {
		$this->id             = QuoteEmails::QUOTE_READY;
		$this->customer_email = true;
		$this->title          = __( 'Quote ready', 'quote-requests-for-woocommerce' );
		$this->description    = __( 'Brings a customer their quote, each time it starts to wait for their answer.', 'quote-requests-for-woocommerce' );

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
	public function init_form_fields(): void {
		parent::init_form_fields();
		$this->form_fields = \array_slice( $this->form_fields, 0, 1 ) + array(
			'attach_pdf' => array(
				'title'   => __( 'PDF', 'quote-requests-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Attach the quote as a PDF', 'quote-requests-for-woocommerce' ),
				'default' => 'yes',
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
	public function get_default_subject(): string {
		return __( 'Your {site_title} quote is ready', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_default_heading(): string {
		return __( 'Your quote is ready', 'quote-requests-for-woocommerce' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * The file's name ends in .pdf, because the mailer reads the kind of a file from it. A test email of a sample quote carries none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  array<mixed>
	 */
	#[\Override]
	public function get_attachments(): array {
		$attachments = parent::get_attachments();
		$quote       = $this->quote;
		if ( \is_null( $quote ) || 0 === $quote->get_id() || 'yes' !== $this->get_option( 'attach_pdf' ) ) {
			return $attachments;
		}

		$pdf  = $this->pdf->make( $quote );
		$file = \is_null( $pdf ) ? false : \tempnam( get_temp_dir(), 'quote' ); // Only the server's user may read the file it creates.
		if ( false === $file ) {
			return $attachments;
		}

		$this->file = \rename( $file, "$file.pdf" ) ? "$file.pdf" : $file; // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- The server's own temporary file.
		if ( \strlen( $pdf ) === \file_put_contents( $this->file, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The server's own temporary file.
			$attachments[ QuotePdf::get_file_name( $quote ) ] = $this->file;
		}

		return $attachments;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function trigger( \Tiparna_QRWC_Quote $quote, string $reason = '' ): bool {
		try {
			return parent::trigger( $quote, $reason );
		} finally {
			if ( ! \is_null( $this->file ) ) {
				wp_delete_file( $this->file );
				$this->file = null;
			}
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string {
		return esc_html__( 'Here is the quote we prepared for you. You can accept or decline it online.', 'quote-requests-for-woocommerce' ) . "\n\n" . Options::get_end_date_message( $quote );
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
