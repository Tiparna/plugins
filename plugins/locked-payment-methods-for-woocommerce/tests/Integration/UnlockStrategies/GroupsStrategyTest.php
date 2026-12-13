<?php declare( strict_types=1 );

namespace DeepWebSolutions\LockedPaymentMethods\Tests\Integration\UnlockStrategies;

use DeepWebSolutions\LockedPaymentMethods\Capabilities;
use DeepWebSolutions\LockedPaymentMethods\Migrations;
use DeepWebSolutions\LockedPaymentMethods\Options;
use DeepWebSolutions\LockedPaymentMethods\Plugin;
use DeepWebSolutions\LockedPaymentMethods\Scoped\DeepWebSolutions\Framework\Core\AdminNotice\AdminNotices;
use DeepWebSolutions\LockedPaymentMethods\Scoped\DeepWebSolutions\Framework\Core\AdminNotice\Notice;
use DeepWebSolutions\LockedPaymentMethods\Scoped\DeepWebSolutions\Framework\Core\AdminNotice\NoticeScope;
use DeepWebSolutions\LockedPaymentMethods\Scoped\DeepWebSolutions\Framework\Core\PluginIdentity;
use DeepWebSolutions\LockedPaymentMethods\Scoped\Psr\Log\NullLogger as PsrNullLogger;
use DeepWebSolutions\LockedPaymentMethods\Settings;
use DeepWebSolutions\LockedPaymentMethods\Tests\Support\ChecksStrategiesTrait;
use DeepWebSolutions\LockedPaymentMethods\Tests\Support\InsertsUsersTrait;
use DeepWebSolutions\LockedPaymentMethods\Tests\Support\RecordsDeprecationsTrait;
use DeepWebSolutions\LockedPaymentMethods\Tests\Support\RecordsGrantUpdatesTrait;
use DeepWebSolutions\LockedPaymentMethods\Tests\Support\RestoresOptionsTrait;
use DeepWebSolutions\LockedPaymentMethods\Tests\Support\RunsRequestsTrait;
use DeepWebSolutions\LockedPaymentMethods\UnlockStrategies\GroupsStrategy;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[CoversClass( GroupsStrategy::class )]
#[Group( 'groups' )]
#[RunTestsInSeparateProcesses] // A registered strategy stays registered until the process ends.
final class GroupsStrategyTest extends TestCase {
	use ChecksStrategiesTrait;
	use InsertsUsersTrait;
	use RecordsDeprecationsTrait;
	use RecordsGrantUpdatesTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( Options::LOCKED_METHODS, Options::UNLOCK_VIA_GROUPS );

	protected static GroupsStrategy $strategy;

	protected static AdminNotices $notices;

	protected static array $users = array();

	protected array $groups = array();

	// Groups is off by default, so the booted plugin runs no Groups strategy; the class hooks one of its own, as the plugin does with the switch on.
	#[\Override]
	public static function setUpBeforeClass(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		self::$notices  = new AdminNotices( new PluginIdentity( DWS_LPMWC_FILE, Plugin::SLUG, Plugin::PREFIX ), new PsrNullLogger() );
		self::$strategy = new GroupsStrategy( self::$notices );
		self::$strategy->register_hooks();
		foreach ( array( 'administrator', 'shop_manager', 'customer', 'subscriber' ) as $role ) {
			self::$users[ $role ] = self::insert_user(
				array(
					'user_login' => "lpm-groups-$role",
					'user_pass'  => 'password',
					'user_email' => "lpm-groups-$role@example.org",
					'role'       => $role,
				)
			);
		}
	}

	#[\Override]
	public static function tearDownAfterClass(): void {
		foreach ( self::$users as $user ) {
			wp_delete_user( $user );
		}
	}

	#[Before]
	protected function lock_the_methods(): void {
		update_option( Options::LOCKED_METHODS, array( 'cod', 'bacs' ) );
	}

	#[After]
	protected function clean_up(): void {
		foreach ( $this->groups as $group ) {
			\Groups_Group::delete( $group );
			delete_option( self::key( $group ) );
		}
		unset( $_POST['dws_lpmwc_group'] );
		wp_set_current_user( 0 );
	}

	public function test_the_strategy_loads_only_while_groups_is_active_and_its_switch_is_on(): void {
		self::assertTrue( GroupsStrategy::is_available() );

		delete_option( Options::UNLOCK_VIA_GROUPS );
		self::assertFalse( GroupsStrategy::should_load() );

		update_option( Options::UNLOCK_VIA_GROUPS, 'yes' );
		self::assertTrue( GroupsStrategy::should_load() );
	}

	public function test_the_settings_show_the_groups_switch_while_groups_is_active(): void {
		$fields = new Settings()->get_section_fields( 'advanced', 'dws-locked-payment-methods' );
		$switch = \array_values( \array_filter( $fields, static fn ( array $field ): bool => Options::UNLOCK_VIA_GROUPS === ( $field['id'] ?? null ) ) );

		self::assertSame( 'checkbox', $switch[0]['type'] ?? null );
		self::assertSame( 'no', $switch[0]['default'] ?? null );
		self::assertContains( 'dws-wc-lpm_integrations', \array_column( $fields, 'id' ) );
	}

	public function test_a_member_of_a_group_or_of_its_subgroup_is_unlocked_for_the_groups_methods(): void {
		$parent = $this->create_group( 'LPM parent' );
		$child  = $this->create_group( 'LPM child', $parent );
		\Groups_User_Group::create(
			array(
				'user_id'  => self::$users['customer'],
				'group_id' => $child,
			)
		);
		update_option( self::key( $parent ), array( 'cod' ) );

		self::assertFalse( self::should_lock( 'cod', self::$users['customer'] ) );
		self::assertTrue( self::should_lock( 'bacs', self::$users['customer'] ) );
		self::assertTrue( self::should_lock( 'cod', self::$users['subscriber'] ) );
		self::assertTrue( self::should_lock( 'cod', 0 ) );

		self::assertFalse( dws_lpmwc_check_payment_method_access_via_groups( 'cod', self::$users['customer'] ) );
		self::assertTrue( dws_lpmwc_check_payment_method_access_via_groups( 'cod', self::$users['subscriber'] ) );
		// A request of its own boots the plugin with the switch off, so no Groups strategy answers there.
		$off = self::request( 'add_filter( "deprecated_function_trigger_error", "__return_false" ); echo wp_json_encode( dws_lpmwc_check_payment_method_access_via_groups( "cod", ' . self::$users['customer'] . ' ) );' );
		self::assertSame( 'true', $off['last'], $off['output'] );
		self::assertContains( array( 'dws_lpmwc_check_payment_method_access_via_groups', 'dws_lpmwc_is_payment_method_locked()' ), $this->deprecated );
	}

	public function test_the_group_forms_offer_the_locked_methods_to_a_user_with_both_capabilities(): void {
		$group = $this->create_group( 'LPM shown' );
		update_option( self::key( $group ), array( 'cod' ) );
		wp_set_current_user( self::$users['administrator'] );

		$edit = self::parse( apply_filters( 'groups_admin_groups_edit_form_after_fields', '', $group ) );
		self::assertSame(
			array(
				'cod'  => true,
				'bacs' => false,
			),
			self::choices( $edit )
		);
		self::assertSame(
			array(
				'cod'  => false,
				'bacs' => false,
			),
			self::choices( self::parse( apply_filters( 'groups_admin_groups_add_form_after_fields', '' ) ) )
		);

		self::assertSame( 'Unlocked payment methods', \trim( (string) $edit->querySelector( 'div.field > span.field-label' )?->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A DOM property.

		wp_set_current_user( self::$users['shop_manager'] );
		self::assertSame( '', apply_filters( 'groups_admin_groups_edit_form_after_fields', '', $group ) );
	}

	public function test_the_group_form_renders_the_field_after_a_callback_that_returns_nothing(): void {
		$group = $this->create_group( 'LPM after null' );
		wp_set_current_user( self::$users['administrator'] );
		$returns_nothing = static function (): void {};
		add_filter( 'groups_admin_groups_edit_form_after_fields', $returns_nothing, 9 );

		try {
			$markup = apply_filters( 'groups_admin_groups_edit_form_after_fields', '', $group );
		} finally {
			remove_filter( 'groups_admin_groups_edit_form_after_fields', $returns_nothing, 9 );
		}

		self::assertSame(
			array(
				'cod'  => false,
				'bacs' => false,
			),
			self::choices( self::parse( $markup ) )
		);
	}

	public function test_a_group_form_save_stores_the_checked_methods_under_the_group(): void {
		$group = $this->create_group( 'LPM saved' );
		wp_set_current_user( self::$users['administrator'] );

		$_POST['dws_lpmwc_group'] = array( 'dws_lpmwc_unlocked_payment_methods' => array( 'bacs' ) );
		do_action( 'groups_admin_groups_add_submit_success', $group );
		self::assertSame( array( 'bacs' ), get_option( self::key( $group ) ) );
		self::assertSame( 'on', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT autoload FROM %i WHERE option_name = %s', $GLOBALS['wpdb']->options, self::key( $group ) ) ) );

		$_POST['dws_lpmwc_group'] = array( 'dws_lpmwc_unlocked_payment_methods' => array( 'paypal' ) );
		do_action( 'groups_admin_groups_edit_submit_success', $group );
		self::assertSame( array( 'bacs' ), get_option( self::key( $group ) ) );
		$rejections = \array_values( \array_filter( self::$notices->get_notices( NoticeScope::User ), static fn ( Notice $notice ): bool => 'rejection-dws_lpmwc_unlocked_payment_methods' === $notice->id ) );
		self::assertCount( 1, $rejections );
		self::assertStringContainsString( (string) \Groups_Group::read( $group )->name, $rejections[0]->message );
		self::$notices->remove( 'rejection-dws_lpmwc_unlocked_payment_methods', NoticeScope::User );

		$_POST['dws_lpmwc_group'] = array( 'dws_lpmwc_unlocked_payment_methods' => '' );
		do_action( 'groups_admin_groups_edit_submit_success', $group );
		self::assertFalse( get_option( self::key( $group ) ) );
		self::assertSame(
			array(
				array( 'groups', $group, array( 'bacs' ), array() ),
				array( 'groups', $group, array(), array( 'bacs' ) ),
			),
			$this->updates
		);
	}

	public function test_groups_own_submissions_store_the_checked_methods_and_one_with_a_bad_nonce_stores_nothing(): void {
		require_once GROUPS_ADMIN_LIB . '/groups-admin-groups-add.php';
		require_once GROUPS_ADMIN_LIB . '/groups-admin-groups-edit.php';
		wp_set_current_user( self::$users['administrator'] );
		$throw = static function ( mixed $message ): never {
			throw new \RuntimeException( (string) $message );
		};
		$die   = static fn (): \Closure => $throw;

		try {
			$_POST[ GROUPS_ADMIN_GROUPS_NONCE ] = wp_create_nonce( 'groups-add' );
			$_POST['name-field']                = 'LPM submitted';
			$_POST['dws_lpmwc_group']           = array( 'dws_lpmwc_unlocked_payment_methods' => array( 'cod' ) );
			$group                              = (int) groups_admin_groups_add_submit();
			$this->groups[]                     = $group;
			self::assertGreaterThan( 0, $group );
			self::assertSame( array( 'cod' ), get_option( self::key( $group ) ) );

			$_POST[ GROUPS_ADMIN_GROUPS_NONCE ] = wp_create_nonce( 'groups-add' );
			$_POST['group-id-field']            = $group;
			$_POST['dws_lpmwc_group']           = array( 'dws_lpmwc_unlocked_payment_methods' => array( 'bacs' ) );
			add_filter( 'wp_die_handler', $die );
			try {
				groups_admin_groups_edit_submit();
				self::fail( 'Groups saved an edit whose nonce is for another action.' );
			} catch ( \RuntimeException ) {
				self::assertSame( array( 'cod' ), get_option( self::key( $group ) ) );
			} finally {
				remove_filter( 'wp_die_handler', $die );
			}

			$_POST[ GROUPS_ADMIN_GROUPS_NONCE ] = wp_create_nonce( 'groups-edit' );
			groups_admin_groups_edit_submit();
			self::assertSame( array( 'bacs' ), get_option( self::key( $group ) ) );
		} finally {
			unset( $_POST[ GROUPS_ADMIN_GROUPS_NONCE ], $_POST['name-field'], $_POST['group-id-field'] );
		}
	}

	public function test_a_save_by_a_user_missing_either_capability_or_without_the_field_stores_nothing(): void {
		$group  = $this->create_group( 'LPM refused' );
		$grants = array(
			self::$users['customer']   => Capabilities::UNLOCK_VIA_GROUPS,
			self::$users['subscriber'] => 'groups_admin_groups',
		);

		try {
			foreach ( $grants as $user => $capability ) {
				get_userdata( $user )->add_cap( $capability );
				wp_set_current_user( $user );
				self::assertSame( '', apply_filters( 'groups_admin_groups_edit_form_after_fields', '', $group ), $capability );
				$_POST['dws_lpmwc_group'] = array( 'dws_lpmwc_unlocked_payment_methods' => array( 'bacs' ) );
				do_action( 'groups_admin_groups_edit_submit_success', $group );
				self::assertFalse( get_option( self::key( $group ) ), $capability );
			}
		} finally {
			foreach ( $grants as $user => $capability ) {
				get_userdata( $user )->remove_cap( $capability );
			}
		}

		wp_set_current_user( self::$users['administrator'] );
		unset( $_POST['dws_lpmwc_group'] );
		do_action( 'groups_admin_groups_edit_submit_success', $group );
		self::assertFalse( get_option( self::key( $group ) ) );
	}

	public function test_deleting_a_group_forgets_its_methods(): void {
		$kept    = $this->create_group( 'LPM kept' );
		$deleted = $this->create_group( 'LPM deleted' );
		update_option( self::key( $kept ), array( 'cod' ) );
		update_option( self::key( $deleted ), array( 'bacs' ) );

		\Groups_Group::delete( $deleted );

		self::assertSame( array( 'cod' ), get_option( self::key( $kept ) ) );
		self::assertFalse( get_option( self::key( $deleted ) ) );
		self::assertSame( array( array( 'groups', $deleted, array(), array( 'bacs' ) ) ), $this->updates );
	}

	public function test_the_grants_step_moves_each_v1_group_option_to_the_groups_own_option(): void {
		$moved  = $this->create_group( 'LPM moved' );
		$merged = $this->create_group( 'LPM merged' );
		update_option( "dws-wc-lpm_groups-settings_$moved", array( 'cod' ) );
		update_option( "dws-wc-lpm_groups-settings_$merged", array( 'cod', 7 ) );
		update_option( self::key( $merged ), array( 'cheque' ) );

		Migrations::get_steps()[4]();
		Migrations::get_steps()[4]();

		self::assertSame( array( 'cod' ), get_option( self::key( $moved ) ) );
		self::assertSame( array( 'cheque', 'cod' ), get_option( self::key( $merged ) ) );
		self::assertFalse( get_option( "dws-wc-lpm_groups-settings_$moved" ) );
		self::assertFalse( get_option( "dws-wc-lpm_groups-settings_$merged" ) );
	}

	public function test_the_grants_step_keeps_v1s_group_option_when_the_groups_own_option_cannot_be_stored(): void {
		$group = $this->create_group( 'LPM refused' );
		update_option( "dws-wc-lpm_groups-settings_$group", array( 'cod' ) );
		$refuse = static fn ( mixed $value, mixed $old ): mixed => $old;
		add_filter( 'pre_update_option_' . self::key( $group ), $refuse, 10, 2 );

		try {
			Migrations::get_steps()[4]();
			self::fail( 'The step stored nothing and still went on.' );
		} catch ( \RuntimeException ) {
			self::assertFalse( get_option( self::key( $group ) ) );
		} finally {
			remove_filter( 'pre_update_option_' . self::key( $group ), $refuse );
		}

		self::assertSame( array( 'cod' ), get_option( "dws-wc-lpm_groups-settings_$group" ) );
		delete_option( "dws-wc-lpm_groups-settings_$group" );
	}

	protected function create_group( string $name, int $parent_id = 0 ): int {
		$group          = (int) \Groups_Group::create(
			array(
				'name'      => \uniqid( "$name " ),
				'parent_id' => 0 === $parent_id ? null : $parent_id,
			)
		);
		$this->groups[] = $group;
		return $group;
	}

	protected static function key( int $group_id ): string {
		return "dws_lpmwc_group_{$group_id}_unlocked_payment_methods";
	}



	protected static function choices( \Dom\HTMLDocument $form ): array {
		$choices = array();
		foreach ( $form->querySelectorAll( 'input[type="checkbox"][name="dws_lpmwc_group[dws_lpmwc_unlocked_payment_methods][]"]' ) as $input ) {
			$choices[ (string) $input->getAttribute( 'value' ) ] = $input->hasAttribute( 'checked' );
		}

		return $choices;
	}
}
