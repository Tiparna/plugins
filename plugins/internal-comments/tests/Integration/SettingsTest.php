<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Options;
use Tiparna\InternalComments\Plugin;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Settings\Option\OptionsPage;
use Tiparna\InternalComments\Settings;
use Tiparna\InternalComments\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;

#[CoversClass( Settings::class )]
final class SettingsTest extends TestCase {
	use RecordsDeprecationsTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled', Options::DELETE_DATA, 'tiparna_ic_general_extra', 'tiparna_ic_plugin_extra' );

	protected static PluginIdentity $identity;

	protected static OptionsPage $page;

	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once ABSPATH . 'wp-admin/includes/template.php';
		self::$identity = new PluginIdentity( TIPARNA_IC_FILE, Plugin::SLUG, Plugin::PREFIX );
		self::$page     = new OptionsPage( self::$identity, 'tiparna-internal-comments', new Settings( self::$identity ) );
	}

	public static function setting_groups(): array {
		return array(
			'general' => array(
				'general',
				array(
					'post-types'              => 'tiparna_ic_post_types',
					'enable-private-comments' => 'tiparna_ic_private_comments_enabled',
				),
			),
			'plugin'  => array( 'plugin', array( 'remove-data-uninstall' => Options::DELETE_DATA ) ),
		);
	}

	#[Before]
	protected function forget_the_settings_errors(): void {
		$GLOBALS['wp_settings_errors'] = array();
	}

	#[After]
	protected function forget_the_tab(): void {
		unset( $_GET['tab'] );
	}

	public function test_the_page_keeps_v1s_parent_and_tabs_and_takes_the_plugins_capability(): void {
		$page = new Settings( self::$identity )->get_options_page( 'tiparna-internal-comments' );

		self::assertSame( 'options-general.php', $page['parent_slug'] );
		self::assertSame( Capabilities::MANAGE_OPTIONS, $page['capability'] );
		self::assertSame( 'Internal Comments', $page['menu_title'] );
		self::assertSame( array( 'general', 'plugin' ), \array_column( $page['tabs'], 'slug' ) );
	}

	public function test_the_tabs_have_a_field_for_each_setting_with_the_default_the_migrations_seed(): void {
		$settings = new Settings( self::$identity );
		$fields   = \array_merge( ...\array_map( static fn ( string $tab ): array => $settings->get_tab_fields( 'tiparna-internal-comments', $tab ), array( 'general', 'plugin' ) ) );
		$defaults = \array_column( $fields, 'default', 'id' );
		$seeded   = Options::get_defaults();
		\ksort( $defaults );
		\ksort( $seeded );

		self::assertSame( $seeded, $defaults );
	}

	// The options_page/tabs filter lets another plugin add a tab, for which the page asks this definition too.
	public function test_a_tab_another_plugin_adds_has_none_of_the_plugins_fields(): void {
		self::assertSame( array(), new Settings( self::$identity )->get_tab_fields( 'tiparna-internal-comments', 'acme' ) );
	}

	public function test_the_general_tab_offers_every_post_type_with_an_admin_screen_and_the_private_comments_switch(): void {
		delete_option( 'tiparna_ic_post_types' );
		delete_option( 'tiparna_ic_private_comments_enabled' );

		$form   = $this->render( 'general' );
		$values = \array_map( static fn ( \Dom\Element $input ): string => $input->getAttribute( 'value' ), \iterator_to_array( $form->querySelectorAll( 'input[type="checkbox"][name="tiparna_ic_post_types[]"]' ) ) );

		self::assertEqualsCanonicalizing( \array_values( get_post_types( array( 'show_ui' => true ) ) ), $values );
		self::assertNull( $form->querySelector( 'input[name="tiparna_ic_post_types[]"][checked]' ) );
		self::assertNotNull( $form->querySelector( 'input[type="checkbox"][name="tiparna_ic_private_comments_enabled"]:not([checked])' ) );
		self::assertNull( $form->querySelector( 'input[name="tiparna_ic_delete_data"]' ) );
		// The meta box and the readme describe who reads a private comment in these words.
		self::assertStringContainsString( 'only their author and the users allowed to read private comments can see', (string) $form->body?->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.
	}

	public function test_the_plugin_tab_holds_the_uninstall_consent(): void {
		delete_option( Options::DELETE_DATA );

		$form = $this->render( 'plugin' );

		self::assertNotNull( $form->querySelector( 'input[type="checkbox"][name="tiparna_ic_delete_data"]:not([checked])' ) );
		self::assertNull( $form->querySelector( 'input[name="tiparna_ic_post_types[]"]' ) );
	}

	public function test_the_post_types_and_switches_store_each_in_a_row_of_its_own_as_v1_stored_them(): void {
		$this->save(
			self::$page,
			'general',
			array(
				'tiparna_ic_post_types'               => array( 'post', 'page' ),
				'tiparna_ic_private_comments_enabled' => 'yes',
			)
		);
		$this->save( self::$page, 'plugin', array( Options::DELETE_DATA => 'yes' ) );

		self::assertSame( array( 'post', 'page' ), get_option( 'tiparna_ic_post_types' ) );
		self::assertSame( 'yes', get_option( 'tiparna_ic_private_comments_enabled' ) );
		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertNotNull( $this->render( 'general' )->querySelector( 'input[name="tiparna_ic_post_types[]"][value="page"][checked]' ) );
	}

	// v1's form posted nothing for an empty selection, so the selection it had stayed stored.
	public function test_clearing_every_post_type_stores_an_empty_selection(): void {
		update_option( 'tiparna_ic_post_types', array( 'post' ) );

		$this->save(
			self::$page,
			'general',
			array(
				'tiparna_ic_post_types'               => '',
				'tiparna_ic_private_comments_enabled' => null,
			)
		);

		self::assertSame( array(), get_option( 'tiparna_ic_post_types' ) );
	}

	public function test_a_post_type_without_an_admin_screen_is_refused(): void {
		update_option( 'tiparna_ic_post_types', array( 'post' ) );

		$this->save( self::$page, 'general', array( 'tiparna_ic_post_types' => array( 'post', 'nav_menu_item' ) ) );

		self::assertSame( array( 'post' ), get_option( 'tiparna_ic_post_types' ) );
		self::assertCount( 1, get_settings_errors( 'tiparna_ic_post_types' ) );
	}

	// The form posts only the choices it shows, so a save would deselect one it left out.
	public function test_a_selected_post_type_whose_plugin_is_inactive_stays_a_choice(): void {
		update_option( 'tiparna_ic_post_types', array( 'post', 'absent_type' ) );
		$settings = new Settings( self::$identity );

		$choices = $settings->get_tab_fields( 'tiparna-internal-comments', 'general' )[0]['options'] ?? array();
		$this->save( new OptionsPage( self::$identity, 'tiparna-internal-comments', $settings ), 'general', array( 'tiparna_ic_post_types' => array( 'page', 'absent_type' ) ) );

		self::assertSame( 'absent_type (not available)', $choices['absent_type'] ?? null );
		self::assertSame( 'Posts', $choices['post'] ?? null );
		self::assertSame( array( 'page', 'absent_type' ), get_option( 'tiparna_ic_post_types' ) );
	}

	// v1's group filter still sees v1's field ids, each in its field too, as v1 passed them, and the page's own fields filter is its replacement.
	#[DataProvider( 'setting_groups' )]
	public function test_a_groups_fields_pass_its_v1_filter_keyed_by_v1s_ids_and_a_field_it_adds_takes_a_row_of_its_own( string $group, array $rows ): void {
		$seen     = array();
		$v1_hook  = "internal_comments/{$group}_settings/get_group_fields";
		$v1_extra = static function ( array $fields ) use ( &$seen ): array {
			$seen[] = \array_map( static fn ( array $field ): ?string => $field['id'] ?? null, $fields );
			return $fields + array(
				'extra' => array(
					'type'  => 'text',
					'title' => 'Extra',
				),
			);
		};
		add_filter( $v1_hook, $v1_extra );

		try {
			$fields = new Settings( self::$identity )->get_tab_fields( 'tiparna-internal-comments', $group );
		} finally {
			remove_filter( $v1_hook, $v1_extra );
		}

		self::assertSame( array( \array_combine( \array_keys( $rows ), \array_keys( $rows ) ) ), $seen );
		self::assertSame( array( ...\array_values( $rows ), "tiparna_ic_{$group}_extra" ), \array_column( $fields, 'id' ) );
		self::assertSame( array( array( $v1_hook, 'internal_comments/options_page/fields' ) ), $this->deprecated );
	}

	public function test_a_field_a_v1_callback_adds_saves_in_its_own_row(): void {
		$v1_extra = static fn ( array $fields ): array => $fields + array(
			'extra' => array(
				'type'  => 'text',
				'title' => 'Extra',
			),
		);
		add_filter( 'internal_comments/general_settings/get_group_fields', $v1_extra );

		try {
			$this->save( new OptionsPage( self::$identity, 'tiparna-internal-comments', new Settings( self::$identity ) ), 'general', array( 'tiparna_ic_general_extra' => 'saved' ) );
		} finally {
			remove_filter( 'internal_comments/general_settings/get_group_fields', $v1_extra );
		}

		self::assertSame( 'saved', get_option( 'tiparna_ic_general_extra' ) );
		self::assertSame( 'saved', dws_ic_get_raw_setting( 'extra', 'general' ) );
	}

	// v1 passed a list of fields, each naming its own id, so a v1 callback may append one under a numeric key, which v1's getters read by that id.
	public function test_a_field_a_v1_callback_appends_with_its_own_id_takes_that_ids_row(): void {
		$v1_extra = static function ( array $fields ): array {
			$fields[] = array(
				'id'    => 'listed',
				'type'  => 'text',
				'title' => 'Listed',
			);
			return $fields;
		};
		add_filter( 'internal_comments/general_settings/get_group_fields', $v1_extra );

		try {
			$fields = new Settings( self::$identity )->get_tab_fields( 'tiparna-internal-comments', 'general' );
		} finally {
			remove_filter( 'internal_comments/general_settings/get_group_fields', $v1_extra );
		}

		self::assertSame( 'tiparna_ic_general_listed', \array_last( \array_column( $fields, 'id' ) ) );
	}

	public function test_the_plugin_row_links_to_the_page_and_to_the_support_forum_under_v1s_keys(): void {
		$basename = plugin_basename( TIPARNA_IC_FILE );

		$links = apply_filters( "plugin_action_links_$basename", array( 'deactivate' => '<a href="#">Deactivate</a>' ), $basename, array(), 'all' );
		$meta  = apply_filters( 'plugin_row_meta', array(), $basename, array(), 'all' );

		self::assertSame( array( 'settings', 'deactivate' ), \array_keys( $links ) );
		self::assertStringContainsString( esc_url( admin_url( 'options-general.php?page=tiparna-internal-comments' ) ), $links['settings'] );
		self::assertStringContainsString( 'aria-label="View settings"', $links['settings'] );
		self::assertSame( array( 'support' ), \array_keys( $meta ) );
		self::assertStringContainsString( 'https://wordpress.org/support/plugin/internal-comments/', $meta['support'] );
		self::assertStringContainsString( 'aria-label="Visit community forums"', $meta['support'] );
		self::assertSame( array(), apply_filters( 'plugin_row_meta', array(), 'another-plugin/another-plugin.php', array(), 'all' ) );
	}

	protected function render( string $tab ): \Dom\HTMLDocument {
		global $wp_settings_fields;
		$wp_settings_fields = array();
		$_GET['tab']        = $tab;
		\ob_start();
		self::$page->render_page();

		return \Dom\HTMLDocument::createFromString( '<!DOCTYPE html><html><body>' . \ob_get_clean() . '</body></html>', \LIBXML_NOERROR );
	}

	// options.php registers the posted tab's settings, then saves each of its fields through update_option(), with null for one the form did not post. The page's filters go afterwards, so a later row saves without them.
	protected function save( OptionsPage $page, string $tab, array $posted ): void {
		$group                   = "tiparna-internal-comments_$tab";
		$pagenow                 = $GLOBALS['pagenow'] ?? null;
		$GLOBALS['pagenow']      = 'options.php';
		$_REQUEST['option_page'] = $group;

		try {
			$page->register_settings();
			foreach ( $posted as $option => $value ) {
				update_option( $option, $value );
			}
		} finally {
			foreach ( \array_unique( array( ...( 'general' === $tab ? array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled' ) : array( Options::DELETE_DATA ) ), ...\array_keys( $posted ) ) ) as $option ) {
				remove_filter( "pre_update_option_$option", array( $page, 'sanitize_submission' ) );
				unregister_setting( $group, $option );
			}

			remove_filter( "option_page_capability_$group", array( $page, 'get_capability' ) );
			$GLOBALS['pagenow'] = $pagenow;
			unset( $_REQUEST['option_page'] );
		}
	}
}
