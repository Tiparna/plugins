<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Quotes\QuoteAccess;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Takes the answer that a customer sends from the page of a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class CustomerAnswers implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The start of the nonce action of a quote's forms, which its id completes.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string ACTION = 'tiparna-qrwc-answer-';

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
		add_action( 'template_redirect', array( $this, 'take_answer' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns the hidden fields that an answer to a quote needs, by name.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  array<string, string>
	 */
	public static function get_fields( \Tiparna_QRWC_Quote $quote ): array {
		return array(
			'quote_id'   => (string) $quote->get_id(),
			'quote_key'  => $quote->get_order_key(),
			'offer_hash' => $quote->get_offer_hash(),
			'_wpnonce'   => wp_create_nonce( self::ACTION . $quote->get_id() ),
		);
	}

	// endregion

	// region HOOKS

	/**
	 * Carries out the answer and leads the customer on, or leaves them on the page with the reason why it was not taken.
	 *
	 * The hash is of the offer as the customer's page was made, so an answer to an offer that has changed since is refused.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function take_answer(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce's action holds the quote's id, which is read first.
		$answer = $_POST['tiparna_qrwc_answer'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared with literals.
		if ( ! \in_array( $answer, array( 'accept', 'reject', 'cancel' ), true ) ) {
			return;
		}

		$quote_id = \filter_var( wp_unslash( $_POST['quote_id'] ?? '' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0;
		$key      = \is_string( $_POST['quote_key'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['quote_key'] ) ) : '';
		$args     = array(
			'offer_hash' => \is_string( $_POST['offer_hash'] ?? null ) ? sanitize_key( $_POST['offer_hash'] ) : '',
			'reason'     => \is_string( $_POST['reason'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '',
		);
		$nonce    = \is_string( $_POST['_wpnonce'] ?? null ) ? sanitize_key( $_POST['_wpnonce'] ) : '';
		// phpcs:enable

		$quote  = OrderType::get_quote( $quote_id );
		$access = Permissions::get_access( $quote, $key );
		$error  = match ( true ) {
			false === wp_verify_nonce( $nonce, self::ACTION . $quote_id ) => __( 'Your answer was not sent because the page was open for too long. Please try again.', 'quote-requests-for-woocommerce' ),
			QuoteAccess::Full !== $access => $access->get_message(),
			'cancel' === $answer && true === $quote?->has_offer() => __( 'This quote cannot be cancelled.', 'quote-requests-for-woocommerce' ),
			'reject' === $answer && '' === $args['reason'] && Options::get_bool( 'tiparna_qrwc_require_decline_reason' ) => __( 'Please tell us why you decline this quote.', 'quote-requests-for-woocommerce' ),
			default => '',
		};
		if ( \is_null( $quote ) || '' !== $error ) {
			wc_add_notice( esc_html( $error ), 'error' );
			return;
		}

		$result = match ( $answer ) {
			'accept' => tiparna_qrwc_accept_quote( $quote_id, $args ),
			'reject' => tiparna_qrwc_reject_quote( $quote_id, $args ),
			'cancel' => tiparna_qrwc_cancel_quote( $quote_id, $args ),
		};
		if ( is_wp_error( $result ) ) {
			wc_add_notice( esc_html( $result->get_error_message() ), 'error' );
			return;
		}

		$url = match ( true ) {
			true === $result => $quote->get_view_order_url(),
			$result->needs_payment() => $result->get_checkout_payment_url(),
			default => $result->get_checkout_order_received_url(),
		};
		if ( '' !== $url ) { // A shop can show the quotes on a page that its settings do not name, which then shows the answered quote itself.
			wp_safe_redirect( $url );
			exit;
		}
	}

	// endregion
}
