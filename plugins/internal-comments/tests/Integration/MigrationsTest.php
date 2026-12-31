<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Migrations;
use Tiparna\InternalComments\Migrations\CommentMove;
use Tiparna\InternalComments\Options;
use Tiparna\InternalComments\Plugin;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\InternalComments\Tests\Support\CreatesUsersTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	use CreatesUsersTrait;
	use RestoresOptionsTrait;

	protected const array OPTIONS = array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled', Options::DELETE_DATA, 'dws-internal-comments_general', 'dws-internal-comments_plugin', 'tiparna_ic_general_extra', 'internal_comments_version', 'tiparna_ic_capabilities' );

	#[After]
	protected function restore_the_revision(): void {
		update_option( Plugin::PREFIX . '_revision', \count( Migrations::get_steps() ) );
	}

	// The runner's time budget lasts for its request, and this process's bootstrap spends it when it migrates a new site, so the row runs as a request of its own.
	#[RunInSeparateProcess]
	public function test_the_runner_brings_a_new_site_to_the_latest_revision_with_each_default_in_an_autoloaded_row(): void {
		global $wpdb;
		foreach ( self::OPTIONS as $row ) {
			delete_option( $row );
		}

		update_option( Plugin::PREFIX . '_revision', 0 );

		do_action( 'internal_comments/migration/run' ); // A batched step runs only from the runner's scheduled hook.

		self::assertSame( \count( Migrations::get_steps() ), MigrationRunner::get_revision( Plugin::PREFIX . '_revision' ) );
		foreach ( Options::get_defaults() as $row => $default ) {
			self::assertSame( $default, get_option( $row ) );
			self::assertSame( 'on', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $row ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored autoload flag.
		}

		self::assertFalse( get_option( 'dws-internal-comments_general' ) );
	}

	// v1 kept each tab's fields in one row, which stays until uninstall while each field is copied to a row of its own.
	public function test_the_settings_step_copies_each_field_of_v1s_rows_and_keeps_those_rows(): void {
		$general = array(
			'post-types'              => array( 'page' ),
			'enable-private-comments' => 'yes',
			'extra'                   => 'kept',
		);
		foreach ( array( 'tiparna_ic_post_types', 'tiparna_ic_private_comments_enabled', Options::DELETE_DATA, 'tiparna_ic_general_extra' ) as $row ) {
			delete_option( $row );
		}

		update_option( 'dws-internal-comments_general', $general );
		update_option( 'dws-internal-comments_plugin', array( 'remove-data-uninstall' => 'yes' ) );

		Migrations::get_steps()[1]();

		self::assertSame( array( 'page' ), get_option( 'tiparna_ic_post_types' ) );
		self::assertSame( 'yes', get_option( 'tiparna_ic_private_comments_enabled' ) );
		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
		self::assertSame( 'kept', get_option( 'tiparna_ic_general_extra' ) );
		self::assertSame( $general, get_option( 'dws-internal-comments_general' ) );
		self::assertSame( array( 'remove-data-uninstall' => 'yes' ), get_option( 'dws-internal-comments_plugin' ) );
	}

	// Neither settings step overwrites a row, so a value stored before a step runs again outlasts both v1's row and the default.
	public function test_the_settings_steps_keep_the_settings_a_site_stored(): void {
		update_option( 'tiparna_ic_post_types', array( 'page' ) );
		update_option( Options::DELETE_DATA, 'yes' );
		update_option( 'dws-internal-comments_general', array( 'post-types' => array( 'post' ) ) );
		update_option( 'dws-internal-comments_plugin', array( 'remove-data-uninstall' => 'no' ) );

		Migrations::get_steps()[1]();
		Migrations::get_steps()[2]();

		self::assertSame( array( 'page' ), get_option( 'tiparna_ic_post_types' ) );
		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
	}

	public function test_the_settings_step_throws_when_a_field_cannot_be_stored(): void {
		global $wpdb;
		update_option( 'dws-internal-comments_general', array( 'post-types' => array( 'page' ) ) );
		delete_option( 'tiparna_ic_post_types' );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'tiparna_ic_post_types'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_ic_missing" : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option tiparna_ic_post_types could not be stored.' ) );
			Migrations::get_steps()[1]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public function test_the_seeding_step_throws_when_a_default_cannot_be_stored(): void {
		global $wpdb;
		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_ic_missing" : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option ' . Options::DELETE_DATA . ' could not be stored.' ) );
			Migrations::get_steps()[2]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	// A request killed after a batch has moved its comments and before it has counted them leaves v1's counts, which the batch has to put right once it runs again.
	public function test_a_batch_that_was_stopped_before_its_counts_counts_afresh_when_it_runs_again(): void {
		global $wpdb;
		$post     = (int) wp_insert_post(
			array(
				'post_title'  => 'Counted',
				'post_status' => 'publish',
			)
		);
		$internal = (int) wp_insert_comment(
			array(
				'comment_post_ID' => $post,
				'comment_type'    => 'dws_internal',
			)
		);
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $post ) );
		\WC_Comments::delete_comments_count_cache();
		wp_cache_delete( 'comments-0', 'counts' );

		wp_count_comments();
		$wpdb->update( $wpdb->comments, array( 'comment_approved' => 'spam' ), array( 'comment_ID' => $public ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A write past WordPress leaves the cached counts stale.
		$wpdb->update( $wpdb->posts, array( 'comment_count' => 2 ), array( 'ID' => $post ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stands in for v1's count.
		clean_comment_cache( $public );
		clean_post_cache( $post );
		$stop = static fn () => throw new \RuntimeException( 'Stopped.' );
		add_filter( 'pre_wp_update_comment_count_now', $stop );
		try {
			new CommentMove()->process_batch( $internal - 1 );
			self::fail( 'The batch counted no post.' );
		} catch ( \RuntimeException $exception ) {
			self::assertSame( 'Stopped.', $exception->getMessage() );
		} finally {
			remove_filter( 'pre_wp_update_comment_count_now', $stop );
		}

		self::run_the_move( $internal - 1 );

		$counted = get_post( $post )?->comment_count;
		$cached  = (array) wp_count_comments();
		\WC_Comments::delete_comments_count_cache();
		wp_cache_delete( 'comments-0', 'counts' );
		$fresh = (array) wp_count_comments();
		wp_delete_post( $post, true );

		self::assertSame( '0', $counted );
		self::assertSame( $fresh, $cached );
	}

	// A site can hand v1's capabilities to roles of its own and deny them to a role, and v1's names stay in no role.
	public function test_the_capabilities_step_carries_each_v1_capability_every_role_holds_or_denies_to_its_new_name(): void {
		wp_cache_flush(); // The uninstall tests change the roles in processes of their own, and this test stores back the copy it reads.
		wp_roles()->for_site();
		$stored = get_option( wp_roles()->role_key );
		add_role(
			'tiparna_ic_auditor',
			'Auditor',
			array(
				'read'                            => true,
				'see_dws_internal_comments'       => true,
				'see_dws_internal_comments_table' => false,
			)
		);
		get_role( 'editor' )?->add_cap( 'insert_dws_internal_comments', false );

		try {
			Migrations::get_steps()[0]();
			$auditor = get_role( 'tiparna_ic_auditor' )?->capabilities;
			$editor  = get_role( 'editor' )?->capabilities;
			$row     = get_option( wp_roles()->role_key );
		} finally {
			update_option( wp_roles()->role_key, $stored );
			wp_roles()->for_site();
		}

		self::assertSame(
			array(
				'read'                  => true,
				Capabilities::SEE       => true,
				Capabilities::SEE_TABLE => false,
			),
			$auditor
		);
		self::assertSame( $auditor, $row['tiparna_ic_auditor']['capabilities'] );
		self::assertFalse( $editor[ Capabilities::INSERT ] ?? null );
		self::assertArrayNotHasKey( 'insert_dws_internal_comments', $editor );
	}

	// WordPress keeps the capabilities a single user was given or denied with the user, where a denial overrides the user's role.
	public function test_the_capabilities_step_renames_the_v1_capabilities_a_single_user_holds_or_is_denied(): void {
		self::create_users( 'ic-migrated', 'editor' );
		$user = get_user_by( 'id', self::$users['editor'] );
		$user->add_cap( 'see_dws_internal_comments_table' );
		$user->add_cap( 'insert_dws_internal_comments', false );
		$user->add_cap( 'edit_reports' );

		Migrations::get_steps()[0]();

		self::assertSame(
			array(
				'editor'                => true,
				Capabilities::SEE_TABLE => true,
				Capabilities::INSERT    => false,
				'edit_reports'          => true,
			),
			get_user_by( 'id', $user->ID )->caps
		);
	}

	// A request killed right after the rename leaves v1's names in a persistent cache.
	public function test_the_capabilities_step_cleans_the_cached_users_an_interrupted_run_had_renamed(): void {
		global $wpdb;
		self::create_users( 'ic-interrupted', 'subscriber' );
		$user = get_userdata( self::$users['subscriber'] );
		$user->add_cap( 'see_dws_internal_comments_table' );
		get_user_meta( $user->ID );
		$row = array(
			'user_id'  => $user->ID,
			'meta_key' => $user->cap_key,
		);
		$wpdb->update( $wpdb->usermeta, array( 'meta_value' => maybe_serialize( array( Capabilities::SEE_TABLE => true ) ) ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stands in for the rename whose request was killed.

		Migrations::get_steps()[0]();

		self::assertTrue( get_userdata( $user->ID )->has_cap( Capabilities::SEE_TABLE ) );
	}

	public static function failing_capability_queries(): array {
		return array(
			'roles' => array( 'SET option_value = REPLACE(' ),
			'users' => array( 'SET meta_value = REPLACE(' ),
		);
	}

	#[DataProvider( 'failing_capability_queries' )]
	public function test_the_capabilities_step_throws_when_a_query_fails( string $failing ): void {
		global $wpdb;
		$fail     = static fn ( string $query ): string => \str_contains( $query, $failing ) ? 'broken' : $query;
		$suppress = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The capability insert_dws_internal_comments could not be renamed.' ) );
			Migrations::get_steps()[0]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppress );
		}
	}

	public function test_the_capabilities_step_throws_when_v1s_grants_cannot_be_recorded(): void {
		global $wpdb;
		update_option( 'internal_comments_version', array( 'v1' => '["insert_dws_internal_comments"]' ) );
		delete_option( 'tiparna_ic_capabilities' );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'tiparna_ic_capabilities'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option tiparna_ic_capabilities could not be stored.' ) );
			Migrations::get_steps()[0]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public function test_the_fourth_step_converts_v1s_internal_comments_in_batches_and_recounts_their_posts(): void {
		global $wpdb;
		$post = (int) wp_insert_post(
			array(
				'post_title'  => 'Converted',
				'post_status' => 'publish',
			)
		);

		$insert = static fn ( string $type, string $status ): int => (int) wp_insert_comment(
			array(
				'comment_post_ID'  => $post,
				'comment_type'     => $type,
				'comment_approved' => $status,
				'comment_content'  => "$type $status",
			)
		);

		$approved = $insert( 'dws_internal', '1' );
		$pending  = $insert( 'dws_internal', '0' );
		$trashed  = $insert( 'dws_internal', 'trash' );
		$public   = $insert( 'comment', '1' );
		$note     = $insert( 'order_note', '1' );
		$wpdb->update( $wpdb->posts, array( 'comment_count' => 4 ), array( 'ID' => $post ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stands in for v1's count.
		clean_post_cache( $post );

		self::assertInstanceOf( CommentMove::class, Migrations::get_steps()[3] ?? null );
		\WC_Comments::delete_comments_count_cache();
		wp_count_comments(); // WooCommerce caches the counts before the move, as on a store whose admin screens were open.
		self::run_the_move();

		self::assertSame( Comments::STATUS, get_comment( $approved )?->comment_approved );
		self::assertSame( Comments::STATUS, get_comment( $pending )?->comment_approved );
		self::assertSame( 'trash', get_comment( $trashed )?->comment_approved );
		foreach ( array( $approved, $pending, $trashed ) as $moved ) {
			self::assertSame( Comments::TYPE, get_comment( $moved )?->comment_type );
		}

		self::assertSame( 'comment', get_comment( $public )?->comment_type );
		self::assertSame( '1', get_comment( $public )?->comment_approved );
		self::assertSame( '1', get_comment( $note )?->comment_approved );
		self::assertSame( '2', get_post( $post )?->comment_count );
		// Redis Object Cache creates a count WooCommerce adjusts while it lacks it from the adjustment alone.
		wp_insert_comment(
			array(
				'comment_post_ID'  => $post,
				'comment_approved' => '1',
			)
		);
		$cached = (array) wp_count_comments();
		\WC_Comments::delete_comments_count_cache();
		self::assertSame( (array) wp_count_comments(), $cached );

		wp_delete_post( $post, true );
	}

	// Each batch moves one window of ids after the id it is given, so ids far apart take a batch each. Counting every comment of a large site takes long, so only the last batch does.
	public function test_the_move_walks_one_window_of_ids_per_batch_and_counts_every_comment_once(): void {
		global $wpdb;
		$post   = (int) wp_insert_post(
			array(
				'post_title'  => 'Windowed',
				'post_status' => 'publish',
			)
		);
		$base   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(comment_ID) FROM %i', $wpdb->comments ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Finds where the seeded ids start.
		$insert = static function ( int $id ) use ( $wpdb, $post ): int {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Stands in for v1, which ran without the plugin's guards.
				$wpdb->comments,
				array(
					'comment_ID'       => $id,
					'comment_post_ID'  => $post,
					'comment_type'     => 'dws_internal',
					'comment_approved' => '1',
					'comment_date'     => current_time( 'mysql' ),
					'comment_date_gmt' => current_time( 'mysql', true ),
				)
			);
			return (int) $wpdb->insert_id;
		};
		$near   = $insert( $base + 1 );
		$far    = $insert( $base + 25000 );
		$counts = 0;
		$count  = static function ( mixed $stats ) use ( &$counts ): mixed {
			++$counts;
			return $stats;
		};
		add_filter( 'wp_count_comments', $count );

		try {
			$last_id = new CommentMove()->process_batch( $base );
			clean_comment_cache( array( $near, $far ) );
			$moved   = array( get_comment( $near )?->comment_approved, get_comment( $far )?->comment_approved );
			$batches = self::run_the_move( (int) $last_id );
			$done    = get_comment( $far )?->comment_approved;
		} finally {
			remove_filter( 'wp_count_comments', $count );
			wp_delete_post( $post, true );
		}

		self::assertSame( $base + 10000, $last_id );
		self::assertSame( array( Comments::STATUS, '1' ), $moved );
		self::assertSame( 2, $batches );
		self::assertSame( 1, $counts );
		self::assertSame( Comments::STATUS, $done );
	}

	// Runs the move as the runner does, each batch from the id the one before it returned, and returns the number of batches.
	protected static function run_the_move( int $last_id = 0 ): int {
		$batches = 0;
		do {
			$last_id = new CommentMove()->process_batch( $last_id );
			self::assertLessThan( 10000, ++$batches );
		} while ( ! \is_null( $last_id ) );

		return $batches;
	}
}
