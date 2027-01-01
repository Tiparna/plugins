<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Pdf;

use Tiparna\QuoteRequests\Quotes\OrderType;
use Tiparna\QuoteRequests\Quotes\Permissions;
use Tiparna\QuoteRequests\Quotes\QuoteAccess;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Hands the PDF of a quote to its customer, and to the staff who work on it.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class PdfDownload implements ComponentInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The name of the PDFs' address among those WooCommerce keeps for plugins.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string ENDPOINT = 'tiparna_qrwc_pdf';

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
	public function __construct( protected QuotePdf $pdf ) {}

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
		add_action( 'woocommerce_api_' . self::ENDPOINT, array( $this, 'send_pdf' ) );
		add_action( 'woocommerce_order_actions_end', array( $this, 'render_link' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns the address of a quote's PDF, with the quote's key where its customer has no account to log in to.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	public static function get_url( \Tiparna_QRWC_Quote $quote ): string {
		$query = array( 'quote_id' => $quote->get_id() );
		if ( 0 === $quote->get_customer_id() ) {
			$query['quote_key'] = $quote->get_order_key();
		}

		return add_query_arg( $query, WC()->api_request_url( self::ENDPOINT ) );
	}

	// endregion

	// region HOOKS

	/**
	 * Sends the PDF of the quote the address names, or says why the visitor does not get it.
	 *
	 * WooCommerce has sent the headers that keep the answer out of caches, and collects what is printed.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  never
	 */
	public function send_pdf(): never {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The address changes nothing, and a link carries the quote's key.
		$quote = OrderType::get_quote( \is_string( $_GET['quote_id'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['quote_id'] ) ) : 0 );
		$key   = \is_string( $_GET['quote_key'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['quote_key'] ) ) : '';
		// phpcs:enable
		$access = Permissions::get_access( $quote, $key );

		$is_customer = QuoteAccess::Full === $access && true === $quote?->has_offer();
		if ( \is_null( $quote ) || ( ! $is_customer && ! current_user_can( 'edit_shop_order', $quote->get_id() ) ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- The meta capability of WooCommerce's order type.
			$message = $access->get_message();
			wp_die( esc_html( '' === $message ? QuoteAccess::None->get_message() : $message ), '', array( 'response' => 403 ) );
		}

		$pdf = $this->pdf->make( $quote );
		if ( \is_null( $pdf ) ) {
			wp_die( esc_html__( 'The PDF could not be made. Please try again later.', 'quote-requests-for-woocommerce' ), '', array( 'response' => 500 ) );
		}

		\ob_clean();
		\header( 'Content-Type: application/pdf' );
		\header( 'Content-Disposition: inline; filename="' . QuotePdf::get_file_name( $quote ) . '"' );
		\header( 'X-Content-Type-Options: nosniff' );
		\header( 'X-Robots-Tag: noindex' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A PDF.
		exit;
	}

	/**
	 * Prints the link in the actions box of a quote.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $quote_id The edited quote's id.
	 *
	 * @return  void
	 */
	public function render_link( int $quote_id ): void {
		$quote = OrderType::get_quote( $quote_id );
		if ( \is_null( $quote ) || ! \array_key_exists( "wc-{$quote->get_status()}", OrderType::get_statuses() ) ) { // A quote that was never saved has nothing to show.
			return;
		}
		?>
		<li class="wide">
			<a class="button" href="<?php echo esc_url( remove_query_arg( 'quote_key', self::get_url( $quote ) ) ); ?>" target="_blank"><?php esc_html_e( 'View PDF', 'quote-requests-for-woocommerce' ); ?></a>
		</li>
		<?php
	}

	// endregion
}
