<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Psr\Log\LoggerInterface as PsrLoggerInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Renders the customers' pages of quotes from the plugin's templates, which a theme can copy to woocommerce/quote-requests.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Templates {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PsrLoggerInterface $logger The plugin's logger, which records a theme's copy that failed.
	 */
	public function __construct( protected PsrLoggerInterface $logger ) {}

	// endregion

	// region METHODS

	/**
	 * Returns a template's output, and the plugin's own where a theme's copy fails, since a copy made for another version can call what is not there any more.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string               $name The template's name, without its folder and extension.
	 * @param   array<string, mixed> $args The template's variables by name.
	 *
	 * @return  string
	 */
	public function render( string $name, array $args ): string {
		$directory = \dirname( TIPARNA_QRWC_FILE ) . '/templates/';
		$template  = "quote-requests/$name.php";
		$level     = \ob_get_level();
		try {
			return wc_get_template_html( $template, $args, '', $directory );
		} catch ( \Throwable $error ) {
			while ( \ob_get_level() > $level ) {
				\ob_end_clean();
			}

			$this->logger->error(
				'The template {template} failed, so the plugin\'s own takes the place of a copy: {reason}',
				array(
					'template'  => $template,
					'reason'    => $error->getMessage(),
					'exception' => $error,
				)
			);
		}

		$use_own = static fn ( string $located, string $name ): string => $template === $name ? $directory . $template : $located;
		add_filter( 'wc_get_template', $use_own, \PHP_INT_MAX, 2 );
		try {
			return wc_get_template_html( $template, $args, '', $directory );
		} finally {
			remove_filter( 'wc_get_template', $use_own, \PHP_INT_MAX );
		}
	}

	/**
	 * Returns a quote as far as the visitor may see it, or the message that says why they may not.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote|null $quote  The quote, or null where there is none.
	 * @param   QuoteAccess              $access How far the visitor may go with it.
	 *
	 * @return  string
	 */
	public function render_quote( ?\Tiparna_QRWC_Quote $quote, QuoteAccess $access ): string {
		$message = $access->get_message();
		$message = '' === $message ? '' : '<p class="tiparna-quote-requests__message">' . esc_html( $message ) . '</p>';
		if ( ! \is_null( $quote ) && \in_array( $access, array( QuoteAccess::LoginToSee, QuoteAccess::LoginToAnswer ), true ) ) {
			\ob_start();
			woocommerce_login_form( array( 'redirect' => remove_query_arg( 'quote_key', $quote->get_view_order_url() ) ) ); // It prints nothing for a visitor who is logged in.
			$message .= \ob_get_clean();
		}

		if ( \is_null( $quote ) || ! $access->can_see() ) {
			return $message;
		}

		$is_customer = QuoteAccess::Full === $access;
		return $this->render(
			'quote',
			array(
				'quote'       => $quote,
				'is_customer' => $is_customer,
				'validity'    => $this->get_validity( $quote ),
				'answer'      => $is_customer ? $this->render_answer( $quote ) : $message,
			)
		);
	}

	/**
	 * Returns the class a block theme gives its buttons, with a space before it, or an empty string.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_button_class(): string {
		$class = wc_wp_theme_get_element_class_name( 'button' );
		return '' === $class ? '' : " $class";
	}

	// endregion

	// region HELPERS

	/**
	 * Returns the form with the answers a quote can take from its customer now, or the way to its order.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	protected function render_answer( \Tiparna_QRWC_Quote $quote ): string {
		return $this->render(
			'quote-answer',
			array(
				'quote'        => $quote,
				'order'        => $quote->get_accepted_order(),
				'status'       => $quote->get_customer_status(),
				'fields'       => CustomerAnswers::get_fields( $quote ),
				'needs_reason' => Options::get_bool( 'tiparna_qrwc_require_decline_reason' ),
				'button_class' => self::get_button_class(),
			)
		);
	}

	/**
	 * Returns the shop's text on a quote's end date while the customer can still answer it, or an empty string.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   \Tiparna_QRWC_Quote $quote The quote.
	 *
	 * @return  string
	 */
	protected function get_validity( \Tiparna_QRWC_Quote $quote ): string {
		$date = $quote->get_date( 'expiring' );
		if ( \is_null( $date ) || OrderType::STATUS_WAITING !== $quote->get_customer_status() ) {
			return '';
		}

		return \strtr(
			Options::get_end_date_message(),
			array(
				'{expiration_date}' => wc_format_datetime( $date ),
				'{expiration_time}' => wc_format_datetime( $date, wc_time_format() ),
			)
		);
	}

	// endregion
}
