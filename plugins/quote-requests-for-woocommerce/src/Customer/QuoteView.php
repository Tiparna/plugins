<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Customer;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds which quote a visitor opened and how far they may go with it, for the blocks that print it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final readonly class QuoteView {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote|null                  $quote       The quote, or null where the visitor may not see its offer.
	 * @param   string                                    $number      The number the customer knows the quote by.
	 * @param   bool                                      $is_customer Whether the visitor is known to be the quote's customer, who alone sees personal data and answers.
	 * @param   string                                    $message     The escaped text on what the visitor may not do, with the login form where an account helps, or an empty string.
	 * @param   array<\WP_Comment>                        $notes       The messages the shop sent the customer, which only the customer gets.
	 * @param   array{number: string, email: string}|null $lookup      What the look-up form starts with, or null where it does not show.
	 */
	public function __construct(
		public ?\Tiparna_QRWC_Quote $quote,
		public string $number,
		public bool $is_customer,
		public string $message = '',
		public array $notes = array(),
		public ?array $lookup = null
	) {}

	// endregion
}
