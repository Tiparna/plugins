<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders\Tests\Integration;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Tiparna\LinkedOrders\Capabilities;
use Tiparna\LinkedOrders\Linking;
use Tiparna\LinkedOrders\Migrations;
use Tiparna\LinkedOrders\Migrations\LinkRepair;
use Tiparna\LinkedOrders\Options;
use Tiparna\LinkedOrders\Plugin;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\Lock;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Infrastructure\Locking\LockClaim;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Migration\MigrationRunner;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\PluginIdentity;
use Tiparna\LinkedOrders\Tests\Support\CreatesUsersTrait;
use Tiparna\LinkedOrders\Tests\Support\OrderStorageTrait;
use Tiparna\LinkedOrders\Tests\Support\RecordsDeprecationsTrait;
use Tiparna\LinkedOrders\Tests\Support\RegistersOrderTypeTrait;
use Tiparna\LinkedOrders\Tests\Support\RestoresOptionsTrait;
use Tiparna\LinkedOrders\Tests\Support\StoresLinksTrait;

#[CoversNothing]
final class MigrationsTest extends TestCase {
	use CreatesUsersTrait;
	use OrderStorageTrait;
	use RecordsDeprecationsTrait;
	use RegistersOrderTypeTrait;
	use RestoresOptionsTrait;
	use StoresLinksTrait;

	protected const array OPTIONS = array( 'tiparna_lowc_max_depth', 'tiparna_lowc_autocomplete_descendants', 'tiparna_lowc_autocomplete_unpaid', Options::DELETE_DATA, 'tiparna_lowc_general_extra', ...self::V1_OPTIONS, 'linked_orders_for_woocommerce_version', 'tiparna_lowc_capabilities' );

	protected const array V1_OPTIONS = array( 'dws-lowc_general_max-depth', 'dws-lowc_general_autocomplete-descendants', 'dws-lowc_plugin_remove-data-uninstall', 'dws-lowc_general_extra' );

	#[After]
	protected function restore_the_migrations(): void {
		update_option( Plugin::PREFIX . '_revision', \count( Migrations::get_steps() ) );
	}

	// The runner's time budget lasts for its request, and this process's bootstrap spends it when it migrates a new site, so the row runs as a request of its own.
	#[RunInSeparateProcess]
	public function test_the_runner_brings_a_new_site_to_the_link_repair_with_every_default_autoloaded(): void {
		global $wpdb;
		self::assertSame( array(), \array_diff( \array_keys( Options::get_defaults() ), self::OPTIONS ), 'OPTIONS lists every setting in Options::SETTINGS.' );
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		update_option( Plugin::PREFIX . '_revision', 0 );

		tiparna_lowc_plugin()->migrations?->run();

		self::assertSame( 4, MigrationRunner::get_revision( Plugin::PREFIX . '_revision' ) );
		foreach ( Options::get_defaults() as $key => $default ) {
			self::assertSame( $default, get_option( $key ) );
			self::assertSame( 'on', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $key ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads the stored autoload flag.
		}
	}

	public function test_the_settings_step_copies_each_of_v1s_settings_and_keeps_v1s_rows(): void {
		$v1 = \array_combine( self::V1_OPTIONS, array( '3', 'yes', 'yes', 'kept' ) );
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		foreach ( $v1 as $key => $value ) {
			update_option( $key, $value );
		}

		Migrations::get_steps()[1]();

		self::assertSame( array( '3', 'yes', 'yes', 'kept' ), \array_map( 'get_option', array( 'tiparna_lowc_max_depth', 'tiparna_lowc_autocomplete_descendants', Options::DELETE_DATA, 'tiparna_lowc_general_extra' ) ) );
		self::assertSame( $v1, \array_combine( self::V1_OPTIONS, \array_map( 'get_option', self::V1_OPTIONS ) ) );
	}

	// When WooCommerce is updated, it stores the default of each setting whose field does not opt out, which comes before the migrations where one run updates both plugins.
	public function test_v1s_settings_are_copied_where_woocommerce_was_updated_first(): void {
		foreach ( self::OPTIONS as $key ) {
			delete_option( $key );
		}

		update_option( 'dws-lowc_general_max-depth', '3' );
		update_option( 'dws-lowc_general_extra', 'kept' );
		$extra = static fn ( array $fields ): array => $fields + array(
			'extra' => array(
				'type'    => 'text',
				'default' => 'new',
			),
		);
		add_filter( 'linked_orders_for_woocommerce/general_settings/get_group_fields', $extra );

		try {
			new \ReflectionMethod( \WC_Install::class, 'create_options' )->invoke( null );
		} finally {
			remove_filter( 'linked_orders_for_woocommerce/general_settings/get_group_fields', $extra );
		}

		Migrations::get_steps()[1]();

		self::assertSame( array( '3', 'kept' ), \array_map( 'get_option', array( 'tiparna_lowc_max_depth', 'tiparna_lowc_general_extra' ) ) );
	}

	public function test_the_settings_steps_keep_the_values_a_site_stored(): void {
		update_option( 'tiparna_lowc_max_depth', '3' );
		update_option( 'tiparna_lowc_autocomplete_descendants', 'yes' );
		update_option( Options::DELETE_DATA, 'yes' );
		update_option( 'dws-lowc_general_max-depth', '7' );

		Migrations::get_steps()[1]();
		Migrations::get_steps()[2]();

		self::assertSame( '3', get_option( 'tiparna_lowc_max_depth' ) );
		self::assertSame( 'yes', get_option( 'tiparna_lowc_autocomplete_descendants' ) );
		self::assertSame( 'yes', get_option( Options::DELETE_DATA ) );
	}

	public function test_the_settings_step_throws_when_a_field_cannot_be_stored(): void {
		global $wpdb;
		update_option( 'dws-lowc_plugin_remove-data-uninstall', 'yes' );
		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_lowc_missing" : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option ' . Options::DELETE_DATA . ' could not be stored.' ) );
			Migrations::get_steps()[1]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public function test_the_seeding_step_throws_when_a_default_cannot_be_stored(): void {
		global $wpdb;
		delete_option( Options::DELETE_DATA );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'" . Options::DELETE_DATA . "'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_lowc_missing" : $query;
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

	// A site can hand v1's capabilities to roles of its own and deny them to a role, and v1's names stay in no role.
	public function test_the_capabilities_step_carries_each_v1_capability_every_role_holds_or_denies_to_its_new_name(): void {
		wp_cache_flush(); // The uninstall tests change the roles in processes of their own, and this test stores back the copy it reads.
		wp_roles()->for_site();
		$stored = get_option( wp_roles()->role_key );
		add_role(
			'tiparna_lowc_auditor',
			'Auditor',
			array(
				'read'                       => true,
				'create_dws_linked_children' => true,
				'see_dws_order_links'        => false,
			)
		);
		get_role( 'shop_manager' )?->add_cap( 'create_dws_linked_children', false );

		try {
			Migrations::get_steps()[0]();
			$auditor = get_role( 'tiparna_lowc_auditor' )?->capabilities;
			$manager = get_role( 'shop_manager' )?->capabilities;
			$row     = get_option( wp_roles()->role_key );
		} finally {
			update_option( wp_roles()->role_key, $stored );
			wp_roles()->for_site();
		}

		self::assertSame(
			array(
				'read'                               => true,
				Capabilities::CREATE_LINKED_CHILDREN => true,
				Capabilities::SEE_ORDER_LINKS        => false,
			),
			$auditor
		);
		self::assertSame( $auditor, $row['tiparna_lowc_auditor']['capabilities'] );
		self::assertFalse( $manager[ Capabilities::CREATE_LINKED_CHILDREN ] ?? null );
		self::assertArrayNotHasKey( 'create_dws_linked_children', $manager );
	}

	public function test_the_capabilities_step_renames_what_a_user_was_given_or_denied_directly(): void {
		$user = get_userdata( $this->create_user( 'tiparna-lowc-migrations', 'shop_manager' ) );
		$user->add_cap( 'create_dws_linked_children' );
		$user->add_cap( 'see_dws_order_links', false );

		Migrations::get_steps()[0]();

		self::assertSame(
			array(
				'shop_manager'                       => true,
				Capabilities::CREATE_LINKED_CHILDREN => true,
				Capabilities::SEE_ORDER_LINKS        => false,
			),
			get_userdata( $user->ID )->caps
		);
	}

	public static function failing_capability_queries(): array {
		return array(
			'roles'      => array( 'SET option_value = REPLACE(', 'The capability create_dws_linked_children could not be renamed.' ),
			'users-read' => array( 'SELECT user_id FROM', "The users' own capability create_dws_linked_children could not be renamed." ),
			'users'      => array( 'SET meta_value = REPLACE(', "The users' own capability create_dws_linked_children could not be renamed." ),
		);
	}

	#[DataProvider( 'failing_capability_queries' )]
	public function test_the_capabilities_step_throws_when_a_query_fails( string $part, string $message ): void {
		global $wpdb;
		$fail     = static fn ( string $query ): string => \str_contains( $query, $part ) ? 'broken' : $query;
		add_filter( 'query', $fail );
		$suppress = $wpdb->suppress_errors();

		try {
			$this->expectExceptionObject( new \RuntimeException( $message ) );
			Migrations::get_steps()[0]();
		} finally {
			$wpdb->suppress_errors( $suppress );
			remove_filter( 'query', $fail );
		}
	}

	public function test_the_capabilities_step_throws_when_v1s_grants_cannot_be_recorded(): void {
		global $wpdb;
		update_option( 'linked_orders_for_woocommerce_version', array( 'v1' => '["create_dws_linked_children"]' ) );
		delete_option( 'tiparna_lowc_capabilities' );
		$fail       = static fn ( string $query ): string => \str_contains( $query, "'tiparna_lowc_capabilities'" ) && \str_starts_with( \ltrim( $query ), 'INSERT' ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The option tiparna_lowc_capabilities could not be stored.' ) );
			Migrations::get_steps()[0]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	// A store can keep its orders in either storage or in both, and WooCommerce serves their meta from its cache.
	#[DataProvider( 'storages' )]
	public function test_the_fourth_step_renames_v1s_links_and_source_wherever_the_store_keeps_its_orders( bool $hpos, bool $sync ): void {
		global $wpdb;
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order( array( 'created_via' => 'checkout' ) );
		$child  = $this->create_order( array( 'created_via' => 'dws-linking' ) );
		$links  = array(
			$parent->get_id() => array(
				'depth'      => '0',
				'parent'     => '',
				'children'   => array( $child->get_id() ),
				'created_by' => '',
			),
			$child->get_id()  => array(
				'depth'      => '1',
				'parent'     => (string) $parent->get_id(),
				'children'   => array(),
				'created_by' => '1',
			),
		);
		foreach ( array( $parent, $child ) as $order ) {
			foreach ( $links[ $order->get_id() ] as $key => $value ) {
				$order->update_meta_data( "_dws_lo_$key", $value );
			}

			$order->save();
			wc_get_order( $order->get_id() )->get_meta( '_dws_lo_depth' );
		}

		Migrations::get_steps()[3]();

		foreach ( $links as $id => $meta ) {
			$order = wc_get_order( $id );
			self::assertSame( \array_values( $meta ), \array_map( static fn ( string $key ): mixed => $order->get_meta( $key ), array( Linking::META_DEPTH, Linking::META_PARENT, Linking::META_CHILDREN, Linking::META_CREATED_BY ) ) );
		}

		self::assertSame( array( 'checkout', 'tiparna-linking' ), array( wc_get_order( $parent->get_id() )->get_created_via(), wc_get_order( $child->get_id() )->get_created_via() ) );
		self::assertSame( '0', $wpdb->get_var( "SELECT ( SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key LIKE '%dws_lo%' OR meta_value = 'dws-linking' ) + ( SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key LIKE '%dws_lo%' ) + ( SELECT COUNT(*) FROM {$wpdb->prefix}wc_order_operational_data WHERE created_via = 'dws-linking' )" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reads both storages, whichever WooCommerce reads.
	}

	// A server that stores table names in lower case lists them in other letters than a table prefix with capitals has.
	public function test_the_fourth_step_renames_v1s_links_in_tables_the_server_lists_in_other_letters(): void {
		$this->use_storage( true, false );
		$order = $this->create_order( array( 'created_via' => 'dws-linking' ) );
		$order->update_meta_data( '_dws_lo_depth', '1' );
		$order->save();
		$other_letters = static fn ( string $query ): string => \str_starts_with( $query, 'SHOW TABLES LIKE' ) ? \str_replace( array( 'SHOW TABLES LIKE', '\\' ), array( 'SELECT UPPER(', '' ), $query ) . ' )' : $query;
		add_filter( 'query', $other_letters );

		try {
			Migrations::get_steps()[3]();
		} finally {
			remove_filter( 'query', $other_letters );
		}

		$stored = wc_get_order( $order->get_id() );
		self::assertSame( array( '1', 'tiparna-linking' ), array( $stored->get_meta( '_tiparna_lowc_depth' ), $stored->get_created_via() ) );
	}

	public function test_the_fourth_step_throws_when_the_links_cannot_be_renamed(): void {
		global $wpdb;
		$fail       = static fn ( string $query ): string => \str_starts_with( $query, 'UPDATE' ) && \str_contains( $query, '_dws_lo_' ) ? "SELECT * FROM {$wpdb->prefix}tiparna_lowc_missing" : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( "v1's links in the table $wpdb->postmeta could not be renamed." ) );
			Migrations::get_steps()[3]();
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	// v1 deleted an order without touching its children or its parent's list, and could save a parent's children without the child it had just linked.
	#[DataProvider( 'storages' )]
	public function test_the_link_repair_roots_orphans_and_lists_each_child_among_its_parents_children( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$deleted    = $this->create_order();
		$orphan     = $this->create_order();
		$descendant = $this->create_order();
		$parent     = $this->create_order();
		$listed     = $this->create_order();
		$unlisted   = $this->create_order();
		$gone       = $this->create_order();
		self::store_links( $orphan, 1, $deleted->get_id(), array( $descendant->get_id() ) );
		self::store_links( $descendant, 2, $orphan->get_id(), array() );
		self::store_links( $parent, 0, 0, array( $gone->get_id(), $listed->get_id() ) );
		self::store_links( $listed, 1, $parent->get_id(), array() );
		self::store_links( $unlisted, 1, $parent->get_id(), array() );
		$deleted->delete( true );
		$gone->delete( true );

		self::assertInstanceOf( LinkRepair::class, Migrations::get_steps()[4] ?? null );
		self::repair_links_after( 0 );

		self::assertSame( '0', wc_get_order( $orphan->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( '', wc_get_order( $orphan->get_id() )->get_meta( '_tiparna_lowc_parent' ) );
		self::assertSame( '1', wc_get_order( $descendant->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( array( $listed->get_id(), $unlisted->get_id() ), wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );
		self::assertSame( '1', wc_get_order( $unlisted->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( (string) $parent->get_id(), wc_get_order( $unlisted->get_id() )->get_meta( '_tiparna_lowc_parent' ) );
	}

	// The plugin that registers another order type can be inactive while a shop updates, and its orders are there again, with their links, once it is back.
	#[DataProvider( 'storages' )]
	public function test_the_link_repair_keeps_the_links_to_orders_of_a_type_that_is_switched_off( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$this->register_order_type();
		$typed_root  = $this->create_typed_order();
		$middle      = $this->create_order();
		$typed_child = $this->create_typed_order();
		$unlisted    = $this->create_order();
		$deleted     = $this->create_order();
		$orphan      = $this->create_order();
		$typed_leaf  = $this->create_typed_order();
		self::store_links( $typed_root, 0, 0, array( $middle->get_id() ) );
		self::store_links( $middle, 1, $typed_root->get_id(), array( $typed_child->get_id() ) );
		self::store_links( $typed_child, 2, $middle->get_id(), array() );
		self::store_links( $unlisted, 2, $middle->get_id(), array() );
		self::store_links( $orphan, 1, $deleted->get_id(), array( $typed_leaf->get_id() ) );
		self::store_links( $typed_leaf, 2, $orphan->get_id(), array() );
		$deleted->delete( true );

		$this->unregister_order_type();
		self::repair_links_after( 0 );
		$this->register_order_type();

		self::assertSame( array( $typed_root->get_id(), $middle->get_id(), $typed_child->get_id(), $unlisted->get_id() ), tiparna_lowc_get_orders_tree( $typed_root->get_id() ) );
		self::assertSame( '1', wc_get_order( $middle->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( (string) $typed_root->get_id(), wc_get_order( $middle->get_id() )->get_meta( '_tiparna_lowc_parent' ) );
		self::assertSame( '0', wc_get_order( $orphan->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
		self::assertSame( array( $typed_leaf->get_id() ), wc_get_order( $orphan->get_id() )->get_meta( '_tiparna_lowc_children' ) );
	}

	// A batch holds 50 orders, so the orphan after 50 roots waits for the second one, which starts after the last root even once an order before it is gone.
	#[DataProvider( 'storages' )]
	public function test_the_link_repair_skips_no_order_when_one_is_deleted_between_two_batches( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$deleted = $this->create_order();
		$roots   = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$root = $this->create_order();
			self::store_links( $root, 0, 0, array() );
			$roots[] = $root;
		}

		$orphan = $this->create_order();
		self::store_links( $orphan, 1, $deleted->get_id(), array() );
		$deleted->delete( true );

		$last_id = new LinkRepair()->process_batch( $deleted->get_id() );
		self::assertSame( $roots[49]->get_id(), $last_id );
		$roots[0]->delete( true );
		self::repair_links_after( $last_id );

		self::assertSame( '0', wc_get_order( $orphan->get_id() )->get_meta( '_tiparna_lowc_depth' ) );
	}

	// The walk has passed the descendants with lower ids by the time it reaches the top of their tree, so a run that stops inside the tree must leave the top for the next run to find.
	#[DataProvider( 'storages' )]
	public function test_the_link_repair_finishes_a_tree_a_stopped_run_left_half_stored( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$grandchild = $this->create_order();
		$child      = $this->create_order();
		$orphan     = $this->create_order();
		$deleted    = $this->create_order();
		self::store_links( $grandchild, 3, $child->get_id(), array() );
		self::store_links( $child, 2, $orphan->get_id(), array( $grandchild->get_id() ) );
		self::store_links( $orphan, 1, $deleted->get_id(), array( $child->get_id() ) );
		$deleted->delete( true );
		$fail = self::fail_saving( $child->get_id() );

		try {
			$message = null;
			new LinkRepair()->process_batch( $child->get_id() );
		} catch ( \RuntimeException $exception ) {
			$message = $exception->getMessage();
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}

		self::assertSame( "The order {$child->get_id()} could not be stored at depth 1.", $message );

		self::repair_links_after( $child->get_id() );

		self::assertSame( array( '0', '1', '2' ), \array_map( static fn ( \WC_Order $order ): string => (string) wc_get_order( $order->get_id() )->get_meta( '_tiparna_lowc_depth' ), array( $orphan, $child, $grandchild ) ) );
	}

	public function test_the_link_repair_runs_again_from_the_same_order_while_another_request_links_orders(): void {
		$lock = new Lock( new PluginIdentity( TIPARNA_LOWC_FILE, Plugin::SLUG, Plugin::PREFIX ), 'linking', 30 );
		self::assertSame( LockClaim::Acquired, $lock->acquire( 'another-request' ) );

		try {
			self::assertSame( 7, new LinkRepair()->process_batch( 7 ) );
		} finally {
			$lock->release( 'another-request' );
		}
	}

	// A failed read finds no order, as the end of the walk does.
	#[DataProvider( 'storages' )]
	public function test_the_link_repair_throws_when_the_linked_orders_cannot_be_read( bool $hpos, bool $sync ): void {
		global $wpdb;
		$this->use_storage( $hpos, $sync );
		$fail       = static fn ( string $query ): string => \str_starts_with( $query, 'SELECT' ) && \str_contains( $query, "'_tiparna_lowc_parent'" ) ? 'broken' : $query;
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $fail );

		try {
			$this->expectExceptionObject( new \RuntimeException( 'The linked orders could not be read.' ) );
			new LinkRepair()->process_batch( 0 );
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppressed );
		}
	}

	public static function unread_orders(): array {
		$rows    = array();
		$queries = array(
			'parent' => array( 0, 'SELECT (id, type|\*) FROM \S+ WHERE id (=|IN \()' ),
			'child'  => array( 1, 'SELECT (id, type|\*) FROM \S+ WHERE id (=|IN \()' ),
			'row'    => array( 1, 'SELECT o\.id as o_id.+ IN \(' ),
			'links'  => array( 0, 'SELECT [^*]+\sFROM \S+meta\s+WHERE (post|order)_id (=|in \()' ),
		);
		foreach ( $queries as $query => $arguments ) {
			foreach ( self::storages() as $storage => $setup ) {
				if ( 'row' !== $query || $setup[0] ) { // The posts have no row beside the one that tells the type.
					$rows[ "$query-$storage" ] = array( ...$setup, ...$arguments );
				}
			}
		}

		return $rows;
	}

	// A failed read finds no order either, as if it had been deleted or its type switched off.
	#[DataProvider( 'unread_orders' )]
	public function test_the_link_repair_throws_and_keeps_the_link_when_an_order_cannot_be_read( bool $hpos, bool $sync, int $unread, string $query ): void {
		global $wpdb;
		$this->use_storage( $hpos, $sync );
		$parent   = $this->create_order();
		$child    = $this->create_order();
		$children = array( $this->create_order()->get_id(), $child->get_id() );
		self::store_links( $parent, 0, 0, $children );
		self::store_links( $child, 1, $parent->get_id(), array() );
		wp_cache_flush();
		$unread_id  = array( $parent, $child )[ $unread ]->get_id();
		$fail       = static fn ( string $sql ): string => 1 === \preg_match( "~^\s*$query ?$unread_id\b~is", $sql ) ? 'broken' : $sql;
		$log        = static function ( mixed $message ) use ( $wpdb ): mixed {
			$wpdb->query( 'SELECT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- As WooCommerce's log in the database does.
			return $message;
		};
		$suppressed = $wpdb->suppress_errors();
		$message    = '';
		add_filter( 'query', $fail );
		add_filter( 'woocommerce_logger_log_message', $log );

		try {
			new LinkRepair()->process_batch( $parent->get_id() );
		} catch ( \RuntimeException $error ) {
			$message = $error->getMessage();
		} finally {
			remove_filter( 'query', $fail );
			remove_filter( 'woocommerce_logger_log_message', $log );
			$wpdb->suppress_errors( $suppressed );
		}

		wp_cache_flush();
		self::assertSame( "The order $unread_id could not be read.", $message );
		self::assertSame( $children, wc_get_order( $parent->get_id() )->get_meta( '_tiparna_lowc_children' ) );
		self::assertSame( (string) $parent->get_id(), wc_get_order( $child->get_id() )->get_meta( '_tiparna_lowc_parent' ) );
	}

	// v1 could lose a child from the children of an order it later orphaned, and a request killed while it rewrites a tree's depths leaves some unwritten.
	#[DataProvider( 'storages' )]
	public function test_the_link_repair_stores_each_child_one_level_below_its_parent( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$deleted    = $this->create_order();
		$orphan     = $this->create_order();
		$lost       = $this->create_order();
		$root       = $this->create_order();
		$stale      = $this->create_order();
		$grandchild = $this->create_order();
		self::store_links( $orphan, 1, $deleted->get_id(), array() );
		self::store_links( $lost, 2, $orphan->get_id(), array() );
		self::store_links( $root, 0, 0, array( $stale->get_id() ) );
		self::store_links( $stale, 3, $root->get_id(), array( $grandchild->get_id() ) );
		self::store_links( $grandchild, 4, $stale->get_id(), array() );
		$deleted->delete( true );

		self::repair_links_after( 0 );

		self::assertSame( array( $lost->get_id() ), wc_get_order( $orphan->get_id() )->get_meta( '_tiparna_lowc_children' ) );
		self::assertSame( array( '0', '1', '1', '2' ), \array_map( static fn ( \WC_Order $order ): string => (string) wc_get_order( $order->get_id() )->get_meta( '_tiparna_lowc_depth' ), array( $orphan, $lost, $stale, $grandchild ) ) );
	}

	#[DataProvider( 'storages' )]
	public function test_the_link_repair_throws_when_a_parent_or_an_orphan_is_not_saved( bool $hpos, bool $sync ): void {
		$this->use_storage( $hpos, $sync );
		$parent = $this->create_order();
		$child  = $this->create_order();
		self::store_links( $child, 1, $parent->get_id(), array() );
		$fail = self::fail_saving( $parent->get_id() );

		try {
			$message = null;
			new LinkRepair()->process_batch( 0 );
		} catch ( \RuntimeException $exception ) {
			$message = $exception->getMessage();
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}

		self::assertSame( "The order {$child->get_id()} could not be listed among its parent's children.", $message );

		$parent->delete( true );
		$fail = self::fail_saving( $child->get_id() );
		try {
			$this->expectExceptionObject( new \RuntimeException( "The order {$child->get_id()} could not be stored at depth 0." ) );
			new LinkRepair()->process_batch( 0 );
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $fail );
		}
	}

	protected static function repair_links_after( int $last_id ): void {
		$next_id = new LinkRepair()->process_batch( $last_id );
		while ( ! \is_null( $next_id ) ) {
			self::assertGreaterThan( $last_id, $next_id );
			$last_id = $next_id;
			$next_id = new LinkRepair()->process_batch( $last_id );
		}
	}
}
