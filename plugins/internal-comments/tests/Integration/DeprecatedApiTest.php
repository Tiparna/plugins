<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Tests\Support\RecordsDeprecationsTrait;

#[CoversNothing]
final class DeprecatedApiTest extends TestCase {
	use RecordsDeprecationsTrait;

	public static function hook_tags(): array {
		return array(
			'plugin'                => array( 'dws_ic_get_hook_tag', array( 'create_comment_data' ), 'internal_comments/create_comment_data' ),
			'plugin-extra'          => array( 'dws_ic_get_hook_tag', array( 'comments', array( 'before_get_query' ) ), 'internal_comments/comments/before_get_query' ),
			'plugin-unsafe'         => array( 'dws_ic_get_hook_tag', array( 'Some Name', array( 'A\\B', '' ) ), 'internal_comments/some_name/a_b' ),
			'plugin-non-ascii'      => array( 'dws_ic_get_hook_tag', array( "Caf\u{e9}" ), 'internal_comments/caf' ),
			'plugin-bytes'          => array( 'dws_ic_get_hook_tag', array( 'name', array( "ex\x01tra\u{e9}" ) ), 'internal_comments/name/extra' ),
			'component'             => array( 'dws_ic_get_component_hook_tag', array( 'metabox-output', 'inline_actions', 'insert' ), 'internal_comments/metabox_output/inline_actions/insert' ),
			'component-nested'      => array( 'dws_ic_get_component_hook_tag', array( 'metabox-output', 'single_comment', array( 'actions', 'start' ) ), 'internal_comments/metabox_output/single_comment/actions/start' ),
			'component-group'       => array( 'dws_ic_get_component_hook_tag', array( 'general-settings', 'get_group_fields' ), 'internal_comments/general_settings/get_group_fields' ),
			'component-bytes'       => array( 'dws_ic_get_component_hook_tag', array( 'general-settings', "get_group\x01_fields\u{e9}" ), 'internal_comments/general_settings/get_group_fields' ),
			'component-table'       => array( 'dws_ic_get_component_hook_tag', array( 'wp-table-output', 'insert_after' ), 'internal_comments/wp_table_output/insert_after' ),
			'component-list-table'  => array( 'dws_ic_get_component_hook_tag', array( 'comments-list-table', 'name' ), 'internal_comments/internal_comments_list_table/name' ),
			'component-permissions' => array( 'dws_ic_get_component_hook_tag', array( 'comment-permissions', 'name' ), 'internal_comments/comments_permissions/name' ),
			'component-ajax'        => array( 'dws_ic_get_component_hook_tag', array( 'ajax', 'before_insert_comment' ), 'internal_comments/ajax/before_insert_comment' ),
			'component-unmapped'    => array( 'dws_ic_get_component_hook_tag', array( 'some-component', 'name' ), 'internal_comments/some_component/name' ),
		);
	}

	public function test_the_v1_getters_answer_from_the_plugin_header(): void {
		$header = self::read_header();

		self::assertSame( tiparna_ic_get_plugin_name(), dws_ic_name() );
		self::assertSame( $header['Version'], dws_ic_version() );
		self::assertSame( TIPARNA_IC_FILE, dws_ic_path() );
		self::assertSame( $header['RequiresPHP'], dws_ic_min_php() );
		self::assertSame( $header['RequiresWP'], dws_ic_min_wp() );
		self::assertSame(
			array(
				array( 'dws_ic_name', 'tiparna_ic_get_plugin_name()' ),
				array( 'dws_ic_version', 'tiparna_ic_get_plugin_version()' ),
				array( 'dws_ic_path', '' ),
				array( 'dws_ic_min_php', '' ),
				array( 'dws_ic_min_wp', '' ),
			),
			$this->deprecated
		);
	}

	public function test_the_v1_constants_hold_the_plugin_header(): void {
		$header = self::read_header();

		self::assertSame( 'Internal Comments', DWS_IC_NAME );
		self::assertSame( $header['Version'], DWS_IC_VERSION );
		self::assertSame( TIPARNA_IC_FILE, DWS_IC_PATH );
		self::assertSame( $header['RequiresPHP'], DWS_IC_MIN_PHP );
		self::assertSame( $header['RequiresWP'], DWS_IC_MIN_WP );
	}

	#[DataProvider( 'hook_tags' )]
	public function test_a_v1_hook_tag_builds_as_v1_built_it( string $shim, array $arguments, string $expected ): void {
		self::assertSame( $expected, $shim( ...$arguments ) );
		self::assertSame( array( array( $shim, '' ) ), $this->deprecated );
	}

	// The v1 hooks fire at the earliest priority, so every v1 listener runs before a v2 listener of any later one.
	public function test_the_v1_boot_hooks_fire_at_the_earliest_priority_with_the_failure(): void {
		$fired = array();
		$spy   = static function ( mixed $error = null ) use ( &$fired ): void {
			$fired[] = array( current_action(), $error );
		};
		add_action( 'dws_ic_initialized', $spy );
		add_action( 'dws_ic_initialization_failure', $spy );
		add_action( 'internal_comments/boot/succeeded', $spy, PHP_INT_MIN + 1 );
		add_action( 'internal_comments/boot/failed', $spy, PHP_INT_MIN + 1 );
		$error = new \RuntimeException( 'Failed.' );

		try {
			do_action( 'internal_comments/boot/succeeded' );
			do_action( 'internal_comments/boot/failed', $error );
		} finally {
			remove_action( 'dws_ic_initialized', $spy );
			remove_action( 'dws_ic_initialization_failure', $spy );
			remove_action( 'internal_comments/boot/succeeded', $spy, PHP_INT_MIN + 1 );
			remove_action( 'internal_comments/boot/failed', $spy, PHP_INT_MIN + 1 );
		}

		self::assertSame(
			array(
				array( 'dws_ic_initialized', null ),
				array( 'internal_comments/boot/succeeded', '' ),
				array( 'dws_ic_initialization_failure', $error ),
				array( 'internal_comments/boot/failed', $error ),
			),
			$fired
		);
		self::assertSame(
			array(
				array( 'dws_ic_initialized', 'internal_comments/boot/succeeded' ),
				array( 'dws_ic_initialization_failure', 'internal_comments/boot/failed' ),
			),
			$this->deprecated
		);
		foreach ( array( 'internal_comments/boot/succeeded', 'internal_comments/boot/failed' ) as $hook ) {
			$relays = \array_filter( $GLOBALS['wp_filter'][ $hook ]->callbacks[ PHP_INT_MIN ] ?? array(), static fn ( array $callback ): bool => $callback['function'] instanceof \Closure && \dirname( TIPARNA_IC_FILE ) . '/functions.php' === new \ReflectionFunction( $callback['function'] )->getFileName() );
			self::assertCount( 1, $relays, $hook );
		}
	}

	protected static function read_header(): array {
		return get_file_data(
			TIPARNA_IC_FILE,
			array(
				'Version'     => 'Version',
				'RequiresWP'  => 'Requires at least',
				'RequiresPHP' => 'Requires PHP',
			)
		);
	}

	public function test_each_v1_function_answers_as_its_replacement(): void {
		$post    = (int) wp_insert_post( array( 'post_title' => 'Deprecated' ) );
		$comment = dws_ic_create_internal_comment( array( 'comment_post_ID' => $post ), get_user_by( 'id', 1 ) ?: null );
		self::assertIsInt( $comment );
		$calls = array(
			'create_internal_comment'               => null,
			'get_comment'                           => array( $comment ),
			'is_internal_comment'                   => array( $comment ),
			'is_private_comment'                    => array( $comment ),
			'is_selected_post_type'                 => array( $post ),
			'get_internal_comments'                 => array( $post, array(), true ),
			'get_internal_comments_from_trash_meta' => array( $post, 'any', true ),
			'get_selected_post_types'               => array(),
			'are_enabled_private_comments'          => array(),
		);

		foreach ( \array_filter( $calls, 'is_array' ) as $name => $arguments ) {
			self::assertEquals( "tiparna_ic_$name"( ...$arguments ), "dws_ic_$name"( ...$arguments ), $name );
		}
		self::assertSame( \array_map( static fn ( string $name ): array => array( "dws_ic_$name", "tiparna_ic_$name()" ), \array_keys( $calls ) ), $this->deprecated );
		wp_delete_post( $post, true );
	}

	// Code written against v1 type-hints the model and tests for it under v1's name.
	public function test_the_model_answers_to_v1s_name(): void {
		self::assertSame( \Tiparna_Internal_Comment::class, new \ReflectionClass( 'DWS_Internal_Comment' )->getName() );
	}
}
