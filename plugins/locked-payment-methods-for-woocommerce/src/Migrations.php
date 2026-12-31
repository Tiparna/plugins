<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the plugin's migration steps, which bring its stored data to the revision its code expects.
 *
 * @since   2.0.0
 * @version 2.0.3
 *
 * @phpstan-import-type Name from Options
 */
final class Migrations {
	// region FIELDS AND CONSTANTS

	/**
	 * The option that holds each of v1's settings, by v1's group and field id. A setting v1 did not have has no entry.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @var     array<string, array<string, Name>>
	 */
	public const array V1_SETTINGS = array(
		'general'      => array(
			'locked-payment-methods' => 'tiparna_lpmwc_locked_payment_methods',
			'unlock-via-user-role'   => 'tiparna_lpmwc_unlock_via_user_roles',
			'full-access-user-roles' => 'tiparna_lpmwc_full_access_user_roles',
			'unlock-via-user-meta'   => 'tiparna_lpmwc_unlock_via_user_profiles',
			'unlock-via-order-meta'  => 'tiparna_lpmwc_unlock_via_orders',
		),
		'integrations' => array(
			'unlock-via-groups'         => 'tiparna_lpmwc_unlock_via_groups',
			'unlock-via-wc-memberships' => 'tiparna_lpmwc_unlock_via_wc_memberships',
		),
		'plugin'       => array(
			'remove-data-uninstall' => Options::DELETE_DATA,
		),
	);

	// endregion

	// region MAGIC METHODS

	/**
	 * Constructor.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 */
	protected function __construct() {}

	// endregion

	// region METHODS

	/**
	 * Returns the migration steps, append-only, where index 0 brings the data to revision 1.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @return  list<callable(): void>
	 */
	public static function get_steps(): array {
		return array(
			self::carry_over_v1_capabilities( ... ),
			self::copy_v1_settings( ... ),
			self::add_settings( ... ),
			self::move_user_grants( ... ),
		);
	}

	/**
	 * Returns a setting's group without its '-settings' suffix, its field id and its option, or null for a group v1 did not have.
	 *
	 * As in v1, a read without a group names the group in the field id, such as 'general/locked-payment-methods', and a field an extension adds to a group lives in the option tiparna_lpmwc_{group}_{field}.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @param   string      $field_id The field's v1 id, prefixed with its group and a slash when no group is given.
	 * @param   string|null $group    The field's v1 group, with or without its '-settings' suffix.
	 *
	 * @return  array{group: string, field: string, name: string}|null
	 */
	public static function find_v1_setting( string $field_id, ?string $group ): ?array {
		if ( \is_null( $group ) ) {
			$parts = \explode( '/', $field_id, 2 );
			if ( 2 !== \count( $parts ) ) {
				return null;
			}

			list( $group, $field_id ) = $parts;
		}

		$group = \str_ends_with( $group, '-settings' ) ? \substr( $group, 0, -9 ) : $group;
		return isset( self::V1_SETTINGS[ $group ] ) ? array(
			'group' => $group,
			'field' => $field_id,
			'name'  => self::V1_SETTINGS[ $group ][ $field_id ] ?? "tiparna_lpmwc_{$group}_$field_id",
		) : null;
	}

	// endregion

	// region HELPERS

	/**
	 * Copies each of v1's settings, and each field an extension added to v1's groups, to its own option, where the site has not stored that option yet, and leaves v1's rows in place until the plugin is uninstalled.
	 *
	 * The seeding step that follows stores the default of each setting this step leaves absent.
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when v1's settings could not be read or a setting could not be stored.
	 *
	 * @return  void
	 */
	protected static function copy_v1_settings(): void {
		global $wpdb;

		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'dws-wc-lpm_' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An extension names its fields, so no options API lists them.
		if ( '' !== $wpdb->last_error ) { // The next step would store an empty list of locked payment methods, which unlocks them all.
			throw new \RuntimeException( "v1's settings could not be read." );
		}

		foreach ( $names as $name ) {
			// v1's paid build alone stored this switch, and none of its switches is carried over.
			if ( 'dws-wc-lpm_general_unlock-via-order-meta' === $name || 1 !== \preg_match( '/^dws-wc-lpm_(general|plugin)_(.+)$/', (string) $name, $parts ) ) {
				continue;
			}

			$key   = self::V1_SETTINGS[ $parts[1] ][ $parts[2] ] ?? "tiparna_lpmwc_$parts[1]_$parts[2]";
			$value = get_option( $parts[0] );
			$value = match ( $parts[2] ) {
				'locked-payment-methods'                                                => (array) $value, // v1 read a list stored as one string as that one id.
				'unlock-via-user-role', 'unlock-via-user-meta', 'remove-data-uninstall' => \filter_var( $value, \FILTER_VALIDATE_BOOL ) ? 'yes' : 'no', // v1 also read 1, on and true as yes.
				default                                                                 => $value,
			};
			if ( false === get_option( $key ) && ! add_option( $key, $value, '', true ) ) {
				throw new \RuntimeException( "The option $key could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}
	}

	/**
	 * Stores each setting's default in an autoloaded row of its own and leaves a stored setting as it is.
	 *
	 * Each release that adds settings lists this step again, so that existing sites store the new defaults.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @throws  \RuntimeException Thrown when a default could not be stored.
	 *
	 * @return  void
	 */
	protected static function add_settings(): void {
		$defaults = Options::get_defaults();
		wp_prime_option_caches( \array_keys( $defaults ) );
		foreach ( $defaults as $key => $value ) {
			if ( false === get_option( $key ) && ! add_option( $key, $value, '', true ) ) {
				throw new \RuntimeException( "The option $key could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}
	}

	/**
	 * Moves v1's user grants, one global 'yes' row per payment method, into every site's list beside the grants it holds.
	 *
	 * Every site receives them, so they keep v1's reach across a network. A run that stops part way converges on the next, since v1's rows for a payment method go only once every user's lists hold it.
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a user's grants could not be stored.
	 *
	 * @return  void
	 */
	protected static function move_user_grants(): void {
		global $wpdb;

		$prefix  = 'dws_wc_lpm_grant_access_';
		$v1_keys = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( $prefix ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- v1's keys carry the payment method's id, so no metadata API lists them.
		$sites   = is_multisite() ? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) : array( get_current_blog_id() );
		foreach ( $v1_keys as $v1_key ) {
			$v1_key     = (string) $v1_key;
			$gateway_id = \substr( $v1_key, \strlen( $prefix ) );
			$user_ids   = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM %i WHERE meta_key = %s AND meta_value = 'yes'", $wpdb->usermeta, $v1_key ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Another plugin's callback can hide users from a user query.
			foreach ( wp_parse_id_list( $user_ids ) as $user_id ) {
				foreach ( $sites as $site_id ) {
					$key     = $wpdb->get_blog_prefix( $site_id ) . 'tiparna_lpmwc_unlocked_payment_methods';
					$stored  = get_user_meta( $user_id, $key, true );
					$granted = \is_array( $stored ) ? $stored : array();
					if ( ! \in_array( $gateway_id, $granted, true ) && false === update_user_meta( $user_id, $key, wp_slash( array( ...$granted, $gateway_id ) ) ) ) {
						throw new \RuntimeException( "The payment methods unlocked for user $user_id could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
					}
				}
			}

			delete_metadata( 'user', 0, $v1_key, '', true );
		}
	}

	/**
	 * Gives each role, a site's own roles included, and each user the present name of every v1 capability it was given or denied directly, and records the grants v1 made as the plugin's own, so that none comes back to a role that was denied it or has lost it since.
	 *
	 * It renames each capability inside the stored rows in one statement, since another plugin's migration can write the same row at the same moment.
	 *
	 * @since   2.0.0
	 * @version 2.0.3
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a capability could not be renamed or the grants could not be stored.
	 *
	 * @return  void
	 */
	protected static function carry_over_v1_capabilities(): void {
		global $wpdb;

		$option   = wp_roles()->role_key;
		$meta_key = $wpdb->get_blog_prefix() . 'capabilities';
		$token    = static fn ( string $name ): string => \sprintf( 's:%d:"%s";', \strlen( $name ), $name ); // A name as PHP serializes it.
		foreach ( Capabilities::V1_NAMES as $v1_name ) {
			$v1_token  = $token( $v1_name );
			$new_token = $token( \str_replace( 'dws', 'tiparna', $v1_name ) );
			$roles     = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = REPLACE( option_value, %s, %s ) WHERE option_name = %s', $wpdb->options, $v1_token, $new_token, $option ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API writes the whole row from a copy that can be stale, and the cache is cleared below.
			$users     = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = REPLACE( meta_value, %s, %s ) WHERE meta_key = %s', $wpdb->usermeta, $v1_token, $new_token, $meta_key ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The metadata API writes the whole row from a copy that can be stale, and the cache is cleared below.
			if ( false === $roles || false === $users ) {
				throw new \RuntimeException( "The capability $v1_name could not be renamed." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		wp_cache_delete_multiple( array( $option, 'alloptions' ), 'options' );
		wp_roles()->for_site();

		// The present names also find the users an interrupted run had renamed, whose caches it may have left.
		$user_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->usermeta, $meta_key, '%' . $wpdb->esc_like( '_tiparna_lpm_via_' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A user query by capability also finds the users whose role holds it.
		wp_cache_delete_multiple( $user_ids, 'user_meta' );

		$recorded = \implode( '', \array_filter( (array) get_option( 'locked_payment_methods_for_woocommerce_version' ), 'is_string' ) ); // v1 listed what it had granted as JSON.
		$granted  = \array_values( \array_filter( Capabilities::V1_NAMES, static fn ( string $v1_name ): bool => \str_contains( $recorded, "\"$v1_name\"" ) ) );
		$ledger   = array(
			'v'           => 1,
			'fingerprint' => '',
			'grants'      => \array_fill_keys( array( 'administrator', 'shop_manager' ), \str_replace( 'dws', 'tiparna', $granted ) ), // v1 granted both roles the same capabilities.
			'pending'     => array(),
		);
		if ( array() !== $granted && false === get_option( 'tiparna_lpmwc_capabilities' ) && ! add_option( 'tiparna_lpmwc_capabilities', $ledger, '', true ) ) {
			throw new \RuntimeException( 'The option tiparna_lpmwc_capabilities could not be stored.' );
		}
	}

	// endregion
}
