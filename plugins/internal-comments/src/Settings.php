<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Forms;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Option\OptionsPage;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Option\OptionsPageDefinitionInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's settings page under Settings, with one tab for each of v1's settings groups, whose fields each store in an option of their own.
 *
 * @since   2.0.0
 * @version 2.0.0
 *
 * @phpstan-import-type Field from Forms
 */
final class Settings implements ComponentInterface, OptionsPageDefinitionInterface {
	// region FIELDS AND CONSTANTS

	/**
	 * The settings page's menu slug.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     string
	 */
	protected const string PAGE = 'tiparna-internal-comments';

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   PluginIdentity $identity The plugin's identity, which the page takes.
	 */
	public function __construct(
		protected PluginIdentity $identity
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
		new OptionsPage( $this->identity, self::PAGE, $this )->register_hooks();
		add_filter( 'plugin_action_links_' . plugin_basename( TIPARNA_IC_FILE ), array( $this, 'add_settings_link' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_support_link' ), 10, 2 );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	#[\Override]
	public function get_options_page( string $page_id ): array {
		return array(
			'parent_slug' => 'options-general.php',
			'capability'  => Capabilities::MANAGE_OPTIONS,
			'page_title'  => __( 'Internal Comments Settings', 'internal-comments' ),
			'menu_title'  => __( 'Internal Comments', 'internal-comments' ),
			'tabs'        => array(
				array(
					'slug'  => 'general',
					'title' => _x( 'General', 'settings tab', 'internal-comments' ),
				),
				array(
					'slug'  => 'plugin',
					'title' => _x( 'Plugin', 'settings tab', 'internal-comments' ),
				),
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
	public function get_tab_fields( string $page_id, string $tab_slug ): array {
		$post_types = \array_map( static fn ( \WP_Post_Type $type ): string => (string) $type->label, get_post_types( array( 'show_ui' => true ), 'objects' ) );
		// The form posts only choices it renders, so a selected type whose plugin is inactive stays a choice, or a save would deselect it.
		foreach ( Options::get_list( Options::POST_TYPES ) as $post_type ) {
			/* translators: %s: The post type's name. */
			$post_types[ $post_type ] ??= \sprintf( __( '%s (not available)', 'internal-comments' ), $post_type );
		}

		// Keyed by v1's field ids and naming them too, since v1's group filter passed fields that name their id.
		$group_fields = 'general' === $tab_slug ? array(
			'post-types'              => array(
				'id'      => 'post-types',
				'type'    => 'checkboxes',
				'title'   => __( 'Post types that support internal comments', 'internal-comments' ),
				'options' => $post_types,
				'default' => Options::DEFAULTS[ Options::POST_TYPES ],
			),
			'enable-private-comments' => array(
				'id'      => 'enable-private-comments',
				'type'    => 'checkbox',
				'title'   => __( 'Private comments', 'internal-comments' ),
				'desc'    => __( 'Allow internal comments that only their author and the users allowed to read private comments can see', 'internal-comments' ),
				'default' => Options::DEFAULTS[ Options::PRIVATE_COMMENTS ],
			),
		) : array(
			'remove-data-uninstall' => array(
				'id'      => 'remove-data-uninstall',
				'type'    => 'checkbox',
				'title'   => __( 'Remove all data on uninstallation', 'internal-comments' ),
				'desc'    => __( 'Delete the plugin\'s settings and every internal comment when it is uninstalled, which cannot be undone', 'internal-comments' ),
				'default' => Options::DEFAULTS[ Options::DELETE_DATA ],
			),
		);

		/**
		 * Filters the fields of one of the settings page's groups, keyed by field id.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use internal_comments/options_page/fields.
		 *
		 * @param       array<string, Field> $fields The group's fields, keyed by id.
		 */
		$group_fields = apply_filters_deprecated( "internal_comments/{$tab_slug}_settings/get_group_fields", array( $group_fields ), '2.0.0', 'internal_comments/options_page/fields' );

		$fields = array();
		foreach ( $group_fields as $id => $field ) {
			// A field a v1 callback appends has its id in the field alone.
			$setting = Options::find_v1_setting( \is_string( $field['id'] ?? null ) ? $field['id'] : (string) $id, $tab_slug );
			if ( ! \is_null( $setting ) ) {
				$fields[] = array( 'id' => $setting['key'] ) + $field; // A field a v1 callback adds stores in a row of its own, which v1's getters read.
			}
		}

		return $fields;
	}

	// endregion

	// region HOOKS

	/**
	 * Adds the link to the plugin's page first in its row on the Plugins screen, under v1's settings key.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string[] $links The row's action links.
	 *
	 * @return  string[]
	 */
	public function add_settings_link( array $links ): array {
		return array( 'settings' => \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ), esc_attr__( 'View settings', 'internal-comments' ), esc_html__( 'Settings', 'internal-comments' ) ) ) + $links;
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
		if ( plugin_basename( TIPARNA_IC_FILE ) === $basename ) {
			$meta['support'] = \sprintf( '<a href="%s" aria-label="%s">%s</a>', esc_url( 'https://wordpress.org/support/plugin/internal-comments/' ), esc_attr__( 'Visit community forums', 'internal-comments' ), esc_html__( 'Community support', 'internal-comments' ) );
		}

		return $meta;
	}

	// endregion
}
