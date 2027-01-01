<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Admin\RequestSettings;
use Tiparna\QuoteRequests\Integrations\LinkedOrders;
use Tiparna\QuoteRequests\Quotes\QuoteDeletion;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTab;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTabDefinitionInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's tab to WooCommerce's settings, and links to it and to the support forum from the plugin's row.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Settings implements ComponentInterface, SettingsTabDefinitionInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The tab's id.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string TAB = 'tiparna-quote-requests';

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
		new SettingsTab( self::TAB, $this )->register_hooks();
		add_filter( 'woocommerce_settings_pages', array( $this, 'add_endpoint_fields' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TIPARNA_QRWC_FILE ), array( $this, 'add_settings_link' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_support_link' ), 10, 2 );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_settings_tab( string $tab_id ): array {
		return array(
			'label'    => _x( 'Quotes', 'settings', 'quote-requests-for-woocommerce' ),
			'sections' => array(
				''                       => __( 'General', 'quote-requests-for-woocommerce' ),
				RequestSettings::SECTION => __( 'Requests', 'quote-requests-for-woocommerce' ),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_section_fields( string $tab_id, string $section_id ): array {
		if ( RequestSettings::SECTION === $section_id ) {
			return RequestSettings::get_settings_fields();
		}

		$linked_orders = LinkedOrders::should_load() ? array(
			array(
				'type'  => 'title',
				'id'    => 'tiparna_qrwc_integrations',
				'title' => __( 'Integrations settings', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_linked_orders_link_quotes',
					'title' => __( 'Link quotes to each other', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Let staff add child quotes from the Linked Orders box of a quote', 'quote-requests-for-woocommerce' ),
				)
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_linked_orders_quotes_as_children',
					'title' => __( 'Link quotes to orders', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Make a quote created from an order a child of that order in Linked Orders', 'quote-requests-for-woocommerce' ),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_integrations',
			),
		) : array();

		return array(
			array(
				'type'  => 'title',
				'id'    => 'tiparna_qrwc_general',
				'title' => __( 'General settings', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'  => 'number',
					'id'    => 'tiparna_qrwc_validity_days',
					'title' => __( 'Days a quote is valid', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Counted from the day the quote goes to the customer, who can accept it until the end of the last day. With 0, a quote has no end date. Staff can choose another end date on each quote.', 'quote-requests-for-woocommerce' ),
				)
			),
			array(
				'type'              => 'textarea',
				'id'                => 'tiparna_qrwc_end_date_message',
				'title'             => __( 'Text on the end date', 'quote-requests-for-woocommerce' ),
				'desc'              => __( 'Customers read it on a quote they can still accept. {expiration_date} and {expiration_time} stand for the end date. Leave it empty to show none.', 'quote-requests-for-woocommerce' ),
				'default'           => Options::get_default_end_date_message(),
				'css'               => 'min-width: 400px; height: 75px;',
				'skip_initial_save' => true, // An update of WooCommerce would keep the text in the language of the moment.
			),
			array(
				'type'              => 'single_select_page',
				'id'                => 'tiparna_qrwc_tracking_page',
				'title'             => __( 'Page for quotes', 'quote-requests-for-woocommerce' ),
				'desc'              => __( 'Customers without an account see their quotes here. The page needs the Quote block.', 'quote-requests-for-woocommerce' ),
				'default'           => '',
				'class'             => 'wc-enhanced-select-nostd',
				'css'               => 'min-width: 300px;',
				'skip_initial_save' => true,
			),
			Options::prepare_field(
				array(
					'type'  => 'checkbox',
					'id'    => 'tiparna_qrwc_require_decline_reason',
					'title' => __( 'Reason for declining', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Customers must give a reason when they decline a quote', 'quote-requests-for-woocommerce' ),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_general',
			),
			array(
				'type'  => 'title',
				'id'    => 'tiparna_qrwc_pdf',
				'title' => __( 'PDF settings', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'        => 'url',
					'id'          => 'tiparna_qrwc_pdf_logo',
					'title'       => __( 'Logo', 'quote-requests-for-woocommerce' ),
					'desc'        => __( 'The address of a PNG, JPEG, GIF or WebP image in the media library. Leave it empty to use the logo of WooCommerce\'s emails.', 'quote-requests-for-woocommerce' ),
					'css'         => 'min-width: 400px;',
					'placeholder' => 'https://',
				)
			),
			Options::prepare_field(
				array(
					'type'  => 'textarea',
					'id'    => 'tiparna_qrwc_pdf_footer',
					'title' => __( 'Footer', 'quote-requests-for-woocommerce' ),
					'desc'  => __( 'Printed at the bottom of each page, such as the company\'s details.', 'quote-requests-for-woocommerce' ),
					'css'   => 'min-width: 400px; height: 75px;',
				)
			),
			Options::prepare_field(
				array(
					'type'    => 'select',
					'id'      => 'tiparna_qrwc_pdf_paper',
					'title'   => __( 'Paper size', 'quote-requests-for-woocommerce' ),
					'options' => array(
						'a4'     => __( 'A4', 'quote-requests-for-woocommerce' ),
						'letter' => __( 'Letter', 'quote-requests-for-woocommerce' ),
					),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_pdf',
			),
			...$linked_orders,
			array(
				'type'  => 'title',
				'id'    => 'tiparna_qrwc_plugin',
				'title' => __( 'Plugin settings', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'     => 'checkbox',
					'id'       => Options::DELETE_DATA,
					'title'    => __( 'Remove settings on uninstallation', 'quote-requests-for-woocommerce' ),
					'desc'     => __( 'Delete the plugin\'s settings when it is uninstalled, so it must be configured again if it is installed later', 'quote-requests-for-woocommerce' ),
					/* translators: %s: A line of PHP. */
					'desc_tip' => \sprintf( __( 'Quotes stay, as orders do when WooCommerce is uninstalled. To delete them too, add %s to wp-config.php first.', 'quote-requests-for-woocommerce' ), '<code>define( \'' . QuoteDeletion::CONSENT . '\', true );</code>' ),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_plugin',
			),
		);
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the addresses of the account's two pages of quotes to WooCommerce's settings for its own, after the orders'.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   list<array<string, mixed>> $fields The fields.
	 *
	 * @return  list<array<string, mixed>>
	 */
	public function add_endpoint_fields( array $fields ): array {
		$position = \array_search( 'woocommerce_myaccount_view_order_endpoint', \array_column( $fields, 'id' ), true );
		\array_splice(
			$fields,
			false === $position ? \count( $fields ) : $position + 1,
			0,
			array(
				array(
					'type'     => 'text',
					'id'       => 'woocommerce_myaccount_quotes_endpoint',
					'title'    => __( 'Quotes', 'quote-requests-for-woocommerce' ),
					'desc'     => __( 'Endpoint for the "My account &rarr; Quotes" page.', 'quote-requests-for-woocommerce' ),
					'desc_tip' => true,
					'default'  => 'quotes',
				),
				array(
					'type'     => 'text',
					'id'       => 'woocommerce_myaccount_view-quote_endpoint',
					'title'    => __( 'View quote', 'quote-requests-for-woocommerce' ),
					'desc'     => __( 'Endpoint for the "My account &rarr; View quote" page.', 'quote-requests-for-woocommerce' ),
					'desc_tip' => true,
					'default'  => 'view-quote',
				),
			)
		);
		return $fields;
	}

	/**
	 * Adds the link to the plugin's tab first in its row on the Plugins screen, under v1's settings key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string[] $links The row's action links.
	 *
	 * @return  string[]
	 */
	public function add_settings_link( array $links ): array {
		return array( 'settings' => \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB ) ), esc_attr__( 'View settings', 'quote-requests-for-woocommerce' ), esc_html__( 'Settings', 'quote-requests-for-woocommerce' ) ) ) + $links;
	}

	/**
	 * Adds the link to the plugin's support forum to its row on the Plugins screen, under v1's support key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string[] $meta     The row's meta links.
	 * @param   string   $basename The basename of the row's plugin.
	 *
	 * @return  string[]
	 */
	public function add_support_link( array $meta, string $basename ): array {
		if ( plugin_basename( TIPARNA_QRWC_FILE ) === $basename ) {
			$meta['support'] = \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( 'https://wordpress.org/support/plugin/quote-requests-for-woocommerce/' ), esc_attr__( 'Visit community forums', 'quote-requests-for-woocommerce' ), esc_html__( 'Community support', 'quote-requests-for-woocommerce' ) );
		}

		return $meta;
	}

	// endregion
}
