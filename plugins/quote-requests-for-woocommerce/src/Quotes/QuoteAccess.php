<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Quotes;

\defined( 'ABSPATH' ) || exit;

/**
 * Names how far a visitor may go with a quote.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
enum QuoteAccess {
	/**
	 * The visitor learns nothing, not even whether there is such a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	case None;

	/**
	 * The visitor knows the number and the email address of an account's quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	case LoginToSee;

	/**
	 * The visitor has the key of an account's quote, and sees the offer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	case LoginToAnswer;

	/**
	 * The visitor knows the number and the email address of a guest's quote, and sees the offer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	case LinkToAnswer;

	/**
	 * The visitor is the customer, who sees everything and answers.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	case Full;

	// region METHODS

	/**
	 * Returns whether the visitor sees the offer.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  bool
	 */
	public function can_see(): bool {
		return ! \in_array( $this, array( self::None, self::LoginToSee ), true );
	}

	/**
	 * Returns what the visitor reads in place of what they may not do, or an empty string where they may do everything.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public function get_message(): string {
		return match ( $this ) {
			self::None          => __( 'We could not find this quote. Please check the link, or the quote number and the email address.', 'quote-requests-for-woocommerce' ),
			self::LoginToSee    => __( 'Please log in to your account to see this quote.', 'quote-requests-for-woocommerce' ),
			self::LoginToAnswer => __( 'To answer this quote or see its order, please log in to your account.', 'quote-requests-for-woocommerce' ),
			self::LinkToAnswer  => __( 'To answer this quote or see its order, open the link we sent to the email address on it.', 'quote-requests-for-woocommerce' ),
			self::Full          => '',
		};
	}

	// endregion
}
