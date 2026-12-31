<?php declare( strict_types=1 );

namespace Tiparna\QuoteRequests\Tests\Support;

use PHPUnit\Framework\Attributes\After;

trait CreatesUsersTrait {
	protected array $users = array();

	#[After]
	protected function delete_users(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user ) {
			wp_delete_user( $user );
		}

		$this->users = array();
	}

	// An insert an aborted run left a login for answers a WP_Error, whose cast to an id is 1, so a cleanup would delete the site's administrator.
	protected function create_user( string $login, string $role ): int {
		$user = wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'password',
				'user_email' => "$login@example.org",
				'role'       => $role,
			)
		);
		self::assertIsInt( $user, is_wp_error( $user ) ? $user->get_error_message() : '' );
		$this->users[] = $user;

		return $user;
	}

	protected function create_holder( string $login, string ...$capabilities ): int {
		$user = $this->create_user( \uniqid( "$login-" ), 'subscriber' );
		foreach ( $capabilities as $capability ) {
			get_userdata( $user )?->add_cap( $capability );
		}

		return $user;
	}
}
