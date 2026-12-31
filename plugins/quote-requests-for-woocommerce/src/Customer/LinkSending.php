<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Emails\QuoteEmails;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Quotes\QuoteAccess;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Sends the link to a quote again when a visitor who knows its number and email address asks for it.
 *
 * It goes to the address on the quote, once in ten minutes, so the button shows a stranger nothing and cannot fill the customer's mailbox.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class LinkSending implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The name of the button.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string BUTTON = 'tiparna_qrwc_send_link';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   QuoteEmails $emails Sends the link.
	 */
	public function __construct( protected QuoteEmails $emails ) {}

	// endregion

	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'send_link' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns the form with the button, or an empty string for a quote whose link no email brings.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote  The quote.
	 * @param   string              $number The number the visitor entered.
	 * @param   string              $email  The email address the visitor entered.
	 *
	 * @return  string
	 */
	public function render_form( \Tiparna_QRWC_Quote $quote, string $number, string $email ): string {
		if ( '' === $this->get_email_id( $quote ) ) {
			return '';
		}

		$fields = array(
			'quote_id'    => $number,
			'quote_email' => $email,
		);
		return \sprintf(
			'<form method="post">%1$s<p><button type="submit" class="button %2$s" name="%3$s" value="1">%4$s</button></p></form>',
			wc_query_string_form_fields( $fields, array(), '', true ),
			esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ),
			self::BUTTON,
			esc_html__( 'Send me the link', 'quote-requests-for-woocommerce' )
		);
	}

	// endregion

	// region HOOKS

	/**
	 * Sends the link where the visitor may ask for it, and says the same whether it did or not.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function send_link(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The number and the email address are the proof, and the limit holds for everybody.
		if ( ! isset( $_POST[ self::BUTTON ] ) ) {
			return;
		}

		$email = \is_string( $_POST['quote_email'] ?? null ) ? sanitize_email( wp_unslash( $_POST['quote_email'] ) ) : '';
		$quote = \is_string( $_POST['quote_id'] ?? null ) ? OrderType::get_quote( QuotePage::find_quote_id( sanitize_text_field( wp_unslash( $_POST['quote_id'] ) ) ) ) : null;
		// phpcs:enable

		if ( ! \is_null( $quote ) && QuoteAccess::LinkToAnswer === Permissions::get_access( $quote, '', $email ) ) {
			$email_id = $this->get_email_id( $quote );
			$limit    = "tiparna_qrwc_send_link_{$quote->get_id()}";
			if ( '' !== $email_id && ! \WC_Rate_Limiter::retried_too_soon( $limit ) ) {
				\WC_Rate_Limiter::set_rate_limit( $limit, 10 * \MINUTE_IN_SECONDS );
				$this->emails->send( $email_id, $quote );
			}
		}

		wc_add_notice( esc_html__( 'If the number and the email address belong to a quote, its link is on the way to that address. If it does not arrive, you can ask for it again in ten minutes.', 'quote-requests-for-woocommerce' ) );
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the id of the email that brings the link to a quote as it stands, or an empty string where there is none or the shop does not send it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	protected function get_email_id( \Tiparna_QRWC_Quote $quote ): string {
		$id = match ( $quote->get_customer_status() ) {
			OrderType::STATUS_WAITING => QuoteEmails::QUOTE_READY,
			OrderType::STATUS_REQUEST => QuoteEmails::REQUEST_RECEIVED,
			default => '',
		};
		return '' !== $id && $this->emails->is_enabled( $id, $quote ) ? $id : '';
	}

	// endregion
}
