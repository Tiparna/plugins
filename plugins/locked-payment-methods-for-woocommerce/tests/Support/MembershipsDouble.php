<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods\Tests\Support;

// Stands in for WooCommerce Memberships' WC_Memberships_User_Membership and holds, by user id, the ones the stand-in for wc_memberships_get_user_active_memberships() returns.
final class MembershipsDouble {
	public static array $memberships = array();

	public function __construct( protected int $plan_id, protected bool $active ) {}

	public static function add( int $user_id, int $plan_id, bool $active = true ): void {
		self::$memberships[ $user_id ][] = new self( $plan_id, $active );
	}

	public function get_plan_id(): int {
		return $this->plan_id;
	}

	public function is_active(): bool {
		return $this->active;
	}
}
