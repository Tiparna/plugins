<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Support;

use PHPUnit\Framework\Attributes\AfterClass;

trait CreatesUsersTrait {
	protected static array $users = array();

	#[AfterClass]
	public static function delete_users(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( self::$users as $user ) {
			wp_delete_user( $user );
		}

		self::$users = array();
	}

	protected static function create_users( string $login, string ...$roles ): void {
		foreach ( $roles as $role ) {
			self::$users[ $role ] = self::create_user( "$login-$role", $role );
		}
	}

	// An insert an aborted run left a login for answers a WP_Error, whose cast to an id is 1, so a cleanup would delete the site's administrator.
	protected static function create_user( string $login, string $role, array $args = array() ): int {
		$user = wp_insert_user(
			$args + array(
				'user_login' => $login,
				'user_pass'  => 'password',
				'user_email' => "$login@example.org",
				'role'       => $role,
			)
		);
		self::assertIsInt( $user, is_wp_error( $user ) ? $user->get_error_message() : '' );

		return $user;
	}

	// The editor keeps access to the post, so only the withheld capabilities can refuse the call.
	protected static function without( array $capabilities, callable $call ): mixed {
		$role = get_role( 'editor' );
		foreach ( $capabilities as $capability ) {
			$role?->remove_cap( $capability );
		}

		wp_set_current_user( self::$users['editor'] );
		wp_get_current_user()->get_role_caps();

		try {
			return $call();
		} finally {
			foreach ( $capabilities as $capability ) {
				$role?->add_cap( $capability );
			}

			wp_get_current_user()->get_role_caps();
		}
	}
}
