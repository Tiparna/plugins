<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests;

use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTab;
use Tiparna\QuoteRequests\Scoped\Tiparna\Framework\WooCommerce\Setting\SettingsTabDefinitionInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's WooCommerce settings tab.
 *
 * @since   2.0.0
 * @version 2.0.0
 */
final class Settings implements ComponentInterface, SettingsTabDefinitionInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function register_hooks(): void {
		new SettingsTab( Plugin::PREFIX, $this )->register_hooks();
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
		return array(
			array(
				'type'  => 'title',
				'id'    => Plugin::PREFIX . '_data_options',
				'title' => __( 'Data', 'quote-requests-for-woocommerce' ),
			),
			Options::prepare_field(
				array(
					'type'     => 'checkbox',
					'id'       => Options::DELETE_DATA,
					'title'    => __( 'Remove settings on uninstallation', 'quote-requests-for-woocommerce' ),
					'desc'     => __( 'Delete the plugin\'s settings when it is uninstalled, so it must be configured again if it is installed later', 'quote-requests-for-woocommerce' ),
					/* translators: %s: the line of PHP that lets the uninstall delete the quotes too */
					'desc_tip' => \sprintf( __( 'Quotes stay, as orders do when WooCommerce is uninstalled. To delete them too, add %s to wp-config.php first.', 'quote-requests-for-woocommerce' ), '<code>define( \'' . QuoteDeletion::CONSENT . '\', true );</code>' ),
				)
			),
			array(
				'type' => 'sectionend',
				'id'   => Plugin::PREFIX . '_data_options',
			),
		);
	}

	// endregion
}
