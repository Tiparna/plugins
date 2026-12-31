<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Integrations\LinkedOrders;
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
			'sections' => array( '' => __( 'General', 'quote-requests-for-woocommerce' ) ),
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
					'desc'  => __( 'Give a quote the box of Linked Orders, from which staff add child quotes', 'quote-requests-for-woocommerce' ),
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
				'type' => 'sectionend',
				'id'   => 'tiparna_qrwc_general',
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
