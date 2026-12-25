<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\ComponentInterface;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Forms;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Option\OptionsPage;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Option\OptionsPageDefinitionInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's settings page under Settings, whose fields each store in an option of their own.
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
		foreach ( Options::get_list( 'tiparna_ic_post_types' ) as $post_type ) {
			/* translators: %s: The post type's name. */
			$post_types[ $post_type ] ??= \sprintf( __( '%s (not available)', 'internal-comments' ), $post_type );
		}

		return match ( $tab_slug ) {
			'general' => self::filter_v1_fields(
				'general',
				array(
					Options::prepare_field(
						array(
							'type'    => 'checkboxes',
							'id'      => 'tiparna_ic_post_types',
							'title'   => __( 'Post types that support internal comments', 'internal-comments' ),
							'options' => $post_types,
						)
					),
					Options::prepare_field(
						array(
							'type'  => 'checkbox',
							'id'    => 'tiparna_ic_private_comments_enabled',
							'title' => __( 'Private comments', 'internal-comments' ),
							'desc'  => __( 'Allow internal comments that only their author and the users allowed to read private comments can see', 'internal-comments' ),
						)
					),
				)
			),
			'plugin'  => self::filter_v1_fields(
				'plugin',
				array(
					Options::prepare_field(
						array(
							'type'  => 'checkbox',
							'id'    => Options::DELETE_DATA,
							'title' => __( 'Remove all data on uninstallation', 'internal-comments' ),
							'desc'  => __( 'Delete the plugin\'s settings and every internal comment when it is uninstalled, which cannot be undone', 'internal-comments' ),
						)
					),
				)
			),
			default   => array(),
		};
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

	// region HELPERS

	/**
	 * Returns a group's fields through v1's filter on them, which receives them by their v1 ids, each naming that id too, and a setting v1 did not have by its option.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $group  The group.
	 * @param   list<Field> $fields The group's fields.
	 *
	 * @return  list<Field>
	 */
	protected static function filter_v1_fields( string $group, array $fields ): array {
		$names = Migrations::V1_SETTINGS[ $group ] ?? array();
		$keyed = array();
		foreach ( $fields as $field ) {
			$id           = \array_search( $field['id'], $names, true );
			$id           = \is_string( $id ) ? $id : $field['id'];
			$names[ $id ] = $field['id'];
			$keyed[ $id ] = array( 'id' => $id ) + $field;
		}

		/**
		 * Filters the fields of one of the settings page's groups, keyed by their v1 ids.
		 *
		 * @since       1.0.0
		 * @version     2.0.0
		 * @deprecated  2.0.0 Use internal_comments/options_page/fields.
		 *
		 * @param       array<string, Field> $keyed The group's fields.
		 */
		$filtered = apply_filters_deprecated( "internal_comments/{$group}_settings/get_group_fields", array( $keyed ), '2.0.0', 'internal_comments/options_page/fields' );

		$fields = array();
		foreach ( $filtered as $id => $field ) {
			$id       = \is_string( $field['id'] ?? null ) ? $field['id'] : $id; // A field a v1 callback appends has its id in the field alone.
			$fields[] = array( 'id' => $names[ $id ] ?? "tiparna_ic_{$group}_$id" ) + $field; // A field a v1 callback adds lives in the option its id names, which v1's getters read.
		}

		return $fields;
	}

	// endregion
}
