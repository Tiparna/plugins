<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Greeting;

use Tiparna\QuoteRequests\Options;
use Tiparna\QuoteRequests\Plugin;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Settings\Forms;

\defined( 'ABSPATH' ) || exit;

/**
 * Declares the greeting's settings fields, which the plugin's settings tab shows.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 */
final class GreetingSettings {
	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Returns the greeting's settings fields, under a title of their own.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<Field>
	 */
	public static function get_settings_fields(): array {
		return array(
			array(
				'type'  => 'title',
				'id'    => Plugin::PREFIX . '_greeting_options',
				'title' => __( 'Greeting', 'quote-requests-for-woocommerce' ),
				'desc'  => __( 'Greets returning customers on their account dashboard.', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_greeting_enabled',
					'title' => __( 'Show the greeting', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Greet returning customers', 'quote-requests-for-woocommerce' ),
				)
			),
			Options::prepare_field(
				array(
					'type'        => 'text',
					'id'          => 'tiparna_qrwc_greeting',
					'title'       => __( 'Message', 'quote-requests-for-woocommerce' ),
					'desc'        => __( 'Leave empty to show the default greeting in each customer\'s language.', 'quote-requests-for-woocommerce' ),
					'placeholder' => AccountDashboardGreeting::get_default_message(), // A default would be saved in the admin's language with the first save of the tab.
				)
			),
			Options::prepare_field(
				array(
					'type'  => 'number',
					'id'    => 'tiparna_qrwc_greeting_orders',
					'title' => __( 'Orders before the greeting', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Customers see the greeting once this many of their orders are paid.', 'quote-requests-for-woocommerce' ),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => Plugin::PREFIX . '_greeting_options',
			),
		);
	}

	// endregion
}
