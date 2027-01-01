<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Admin;

use Tiparna\QuoteRequests\Emails\QuoteEmails;
use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\AdminNotices;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\Notice;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\AdminNotice\NoticeType;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Sends a quote to its customer again, from a button in the quote's editor. WooCommerce notes on the quote that the email went out.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class QuoteSending implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The admin-post action that sends a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string ACTION = 'tiparna_qrwc_send_quote';

	/**
	 * The start of the nonce action that guards a sending, which ends in the quote's id, so that one quote's link sends no other.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string NONCE = 'tiparna_send_quote_';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   QuoteEmails  $emails  Sends the quote.
	 * @param   AdminNotices $notices The notices that tell whether it went out.
	 */
	public function __construct(
		protected QuoteEmails $emails,
		protected AdminNotices $notices
	) {}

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
		add_action( 'woocommerce_order_actions_end', array( $this, 'render_button' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'send_quote' ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Prints the button in the actions box of a quote that waits for its customer, where the shop sends its email.
	 *
	 * It is a link of its own and no entry in WooCommerce's list of actions, which saves the whole form first, with the status the quote had when the editor was opened.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $quote_id The edited quote's id.
	 *
	 * @return  void
	 */
	public function render_button( int $quote_id ): void {
		$quote = OrderType::get_quote( $quote_id );
		if ( \is_null( $quote ) || OrderType::STATUS_WAITING !== $quote->get_customer_status() || ! $this->emails->is_enabled( QuoteEmails::QUOTE_READY, $quote ) ) {
			return;
		}

		$url = add_query_arg(
			array(
				'action'   => self::ACTION,
				'quote_id' => $quote_id,
				'_wpnonce' => wp_create_nonce( self::NONCE . $quote_id ),
			),
			admin_url( 'admin-post.php' )
		);
		?>
		<li class="wide">
			<a class="button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Send the quote again', 'quote-requests-for-woocommerce' ); ?></a>
		</li>
		<?php
	}

	/**
	 * Sends the quote as it is stored and returns to it with a notice that says whether it went out.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  never
	 */
	public function send_quote(): never {
		$quote_id = \filter_var( wp_unslash( $_GET['quote_id'] ?? '' ), \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE ) ?? 0;
		check_admin_referer( self::NONCE . $quote_id );

		$quote = OrderType::get_quote( $quote_id );
		if ( \is_null( $quote ) || ! current_user_can( 'edit_shop_order', $quote_id ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- The meta capability of WooCommerce's order type.
			wp_die( esc_html__( 'You may not send this quote.', 'quote-requests-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		if ( OrderType::STATUS_WAITING !== $quote->get_customer_status() ) {
			$this->notices->add( new Notice( 'quote-not-sent', esc_html__( 'The quote was not sent, because it no longer waits for the customer.', 'quote-requests-for-woocommerce' ) ) );
		} elseif ( $this->emails->send( QuoteEmails::QUOTE_READY, $quote ) ) {
			$this->notices->add( new Notice( 'quote-sent', esc_html__( 'The quote was sent to the customer again.', 'quote-requests-for-woocommerce' ), NoticeType::Success ) );
		} else {
			$this->notices->add( new Notice( 'quote-not-sent', esc_html__( 'The quote was not sent. Please check the email address on it and the site\'s email settings.', 'quote-requests-for-woocommerce' ) ) );
		}

		wp_safe_redirect( $quote->get_edit_order_url() );
		exit;
	}

	// endregion
}
