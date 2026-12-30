<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Greeting;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\Asset\Assets;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Greets customers on their account dashboard once the set number of their orders are paid.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class AccountDashboardGreeting implements ComponentInterface {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   Assets $assets The registrar of the plugin's built scripts and styles.
	 */
	public function __construct(
		protected Assets $assets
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
		add_action( 'woocommerce_account_dashboard', array( $this, 'print_greeting' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_style' ) );
	}

	// endregion

	// region METHODS

	/**
	 * Returns the greeting's default message in the visitor's language, which shows wherever the stored message is empty.
	 *
	 * Callers read it from init on, because WordPress flags translations loaded earlier.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  string
	 */
	public static function get_default_message(): string {
		return __( 'Welcome back, and thank you for shopping with us again.', 'quote-requests-for-woocommerce' );
	}

	/**
	 * Returns whether a customer sees the greeting on their account dashboard.
	 *
	 * It answers no until the plugin has booted, while the greeting's gate is closed, or where the id names no user, before any listener is asked, so a listener cannot turn on a greeting the site has switched off.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   int $user_id The customer's user id.
	 *
	 * @return  bool
	 */
	public static function should_show( int $user_id ): bool {
		if ( 0 === did_action( 'quote_requests_for_woocommerce/boot/succeeded' ) || ! GreetingFeature::should_load() ) {
			return false;
		}

		$customer = get_userdata( $user_id );
		if ( ! $customer instanceof \WP_User ) {
			return false;
		}

		$threshold = Options::get_int( 'tiparna_qrwc_greeting_orders' );
		$paid      = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => wc_get_is_paid_statuses(),
				'limit'       => $threshold,
				'return'      => 'ids',
			)
		);

		/**
		 * Filters whether a customer sees the account dashboard greeting.
		 *
		 * @since   2.0.0
		 * @version 2.0.0
		 *
		 * @param   bool     $shown    Whether the customer's paid orders reach the set number.
		 * @param   \WP_User $customer The customer.
		 */
		return true === apply_filters( 'quote_requests_for_woocommerce/greeting/should_show', \is_array( $paid ) && \count( $paid ) >= $threshold, $customer );
	}

	// endregion

	// region HOOKS

	/**
	 * Prints the greeting as a WooCommerce notice where the current customer should see it.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function print_greeting(): void {
		if ( ! self::should_show( get_current_user_id() ) ) {
			return;
		}

		$greeting = Options::get_string( 'tiparna_qrwc_greeting' );
		wc_print_notice( esc_html( '' === $greeting ? self::get_default_message() : $greeting ), 'notice', array( Plugin::SLUG => 'greeting' ) );
	}

	/**
	 * Enqueues the greeting's stylesheet on a logged-in customer's account dashboard.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  void
	 */
	public function enqueue_style(): void {
		if ( ! is_user_logged_in() || ! is_account_page() || is_wc_endpoint_url() ) {
			return;
		}

		if ( $this->assets->register_style( Plugin::SLUG . '-greeting', 'assets/build/greeting.css' ) ) {
			wp_enqueue_style( Plugin::SLUG . '-greeting' );
		}
	}

	// endregion
}
