<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Emails;

\defined( 'ABSPATH' ) || exit;

/**
 * Builds an email about a quote from the templates all of them share, with what the class of each one adds.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
abstract class AbstractQuoteEmail extends \WC_Email {
	// region FIELDS AND CONSTANTS

	/**
	 * What the email passes on: the reason a customer gave with their answer, as plain text, or the note staff wrote, as HTML.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected string $message = '';

	/**
	 * Whether the email shows the quote's items and addresses.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     bool
	 */
	protected bool $shows_items = true;

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * A class sets its id, title and description first, and whether the email goes to the customer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	public function __construct() {
		$this->template_base  = plugin_dir_path( TIPARNA_QRWC_FILE ) . 'templates/';
		$this->template_html  = 'quote-requests-for-woocommerce/email.php';
		$this->template_plain = 'quote-requests-for-woocommerce/email-plain.php';
		$this->placeholders   = array(
			'{quote_number}' => '',
			'{quote_date}'   => '',
		);

		parent::__construct();

		if ( ! $this->customer_email ) {
			$this->recipient = $this->get_option( 'recipient', get_bloginfo( 'admin_email' ) );
		}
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
		if ( $this->customer_email ) {
			return;
		}

		$admin             = get_bloginfo( 'admin_email' );
		$this->form_fields = \array_slice( $this->form_fields, 0, 1 ) + array(
			'recipient' => array(
				'title'       => __( 'Recipients', 'quote-requests-for-woocommerce' ),
				'type'        => 'text',
				/* translators: %s: The email address of the site's administrator. */
				'description' => \sprintf( __( 'Email addresses, separated by commas. Defaults to %s.', 'quote-requests-for-woocommerce' ), '<code>' . esc_html( $admin ) . '</code>' ),
				'placeholder' => $admin,
				'default'     => '',
				'desc_tip'    => true,
			),
		) + $this->form_fields;
	}

	/**
	 * {@inheritDoc}
	 *
	 * An email to the customer has no recipient where they may not see the quote, such as once their personal data was erased.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function set_object( $object ): void { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.objectFound -- WooCommerce's name.
		parent::set_object( $object );
		if ( ! $object instanceof \Tiparna_QRWC_Quote ) {
			return;
		}

		$this->placeholders['{quote_number}'] = 0 === $object->get_id() ? '1234' : $object->get_order_number(); // The sample of WooCommerce's preview has no number.
		$this->placeholders['{quote_date}']   = wc_format_datetime( $object->get_date_created() ); // @phpstan-ignore argument.type (WooCommerce prints nothing for a quote without a date.)
		if ( $this->customer_email ) {
			$this->recipient = $object->is_visible_to_customer() ? $object->get_billing_email() : '';
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_reply_to_enabled(): bool {
		return ! \is_null( $this->get_quote_to_reply_to() ) || parent::get_reply_to_enabled();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_reply_to_name( $reply_to_name = '' ): string {
		$quote = $this->get_quote_to_reply_to();
		$name  = \trim( $quote?->get_formatted_billing_full_name() ?? '' );
		return match ( true ) {
			\is_null( $quote ) => parent::get_reply_to_name( $reply_to_name ),
			'' === $name => $quote->get_billing_email(), // WooCommerce would print the shop's name beside the customer's address.
			default => $name,
		};
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_reply_to_address( $reply_to_email = '' ): string {
		return $this->get_quote_to_reply_to()?->get_billing_email() ?? parent::get_reply_to_address( $reply_to_email );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_content_html(): string {
		return $this->render( $this->template_html, false );
	}

	/**
	 * {@inheritDoc}
	 *
	 * WooCommerce takes every entity it does not know out of the text, such as most currencies' symbols, so all become their characters first, and only what would read as HTML is escaped again.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_content_plain(): string {
		return \htmlspecialchars( \html_entity_decode( wp_strip_all_tags( $this->render( $this->template_plain, true ) ) ), \ENT_NOQUOTES );
	}

	// endregion

	// region METHODS

	/**
	 * Sends the email about a quote and returns whether it went out.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote   The quote.
	 * @param   string              $message The reason a customer gave, as plain text, or the note staff wrote, as HTML.
	 *
	 * @return  bool
	 */
	public function trigger( \Tiparna_QRWC_Quote $quote, string $message = '' ): bool {
		$this->message = $message;
		$this->setup_locale();
		try {
			$this->set_object( $quote );
			return $this->send_notification();
		} finally {
			$this->sending = false; // An email that failed would still add its plain part to the next one of the request.
			$this->restore_locale();
		}
	}

	// endregion

	// region HELPERS

	/**
	 * Returns what the email says before the items, as HTML.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	abstract protected function get_introduction( \Tiparna_QRWC_Quote $quote ): string;

	/**
	 * Returns the address the email's button leads to with its label, where an empty address leaves the button out.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  array{url: string, label: string}
	 */
	protected function get_button( \Tiparna_QRWC_Quote $quote ): array {
		return array(
			'url'   => $this->customer_email ? $quote->get_view_order_url() : $quote->get_edit_order_url(),
			'label' => $this->customer_email ? __( 'View and answer the quote', 'quote-requests-for-woocommerce' ) : __( 'Open the quote', 'quote-requests-for-woocommerce' ),
		);
	}

	/**
	 * Returns the quote whose customer gets the shop's reply to the email, or null where a reply goes to the address of WooCommerce's settings.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  \Tiparna_QRWC_Quote|null
	 */
	protected function get_quote_to_reply_to(): ?\Tiparna_QRWC_Quote {
		return ! $this->customer_email && $this->object instanceof \Tiparna_QRWC_Quote && false !== is_email( $this->object->get_billing_email() ) ? $this->object : null;
	}

	/**
	 * Returns the customer's name as HTML, or what stands for one who gave none.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	protected function get_customer_name( \Tiparna_QRWC_Quote $quote ): string {
		$name = \trim( $quote->get_formatted_billing_full_name() );
		return esc_html( '' === $name ? __( 'The customer', 'quote-requests-for-woocommerce' ) : $name );
	}

	/**
	 * Returns the text of one of the templates.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string $template   The template's path below the plugin's folder of templates.
	 * @param   bool   $plain_text Whether the template prints plain text.
	 *
	 * @return  string
	 */
	protected function render( string $template, bool $plain_text ): string {
		$quote = $this->object;
		return ! $quote instanceof \Tiparna_QRWC_Quote ? '' : wc_get_template_html(
			$template,
			array(
				'quote'              => $quote,
				'introduction'       => $this->get_introduction( $quote ),
				'button'             => $this->get_button( $quote ),
				'show_items'         => $this->shows_items,
				'show_entries'       => QuoteEmails::REQUEST_RECEIVED !== $this->id, // Anybody can have it sent to any address.
				'show_amounts'       => $this->shows_items && ( ! $this->customer_email || $quote->has_offer() ), // Until staff send an offer, its amounts are theirs.
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => ! $this->customer_email,
				'plain_text'         => $plain_text,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	// endregion
}
