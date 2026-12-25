<?php declare( strict_types=1 );

namespace Tiparna\LockedPaymentMethods;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the plugin's migration steps, which bring its stored data to the revision its code expects.
 *
 * @since   2.0.0
 * @version 2.0.0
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
	 * Copies each of v1's settings the site has not stored under its own name yet, where v1's row holds a value of the setting's kind, and leaves v1's rows in place until the plugin is uninstalled.
	 *
	 * A field an extension added to one of v1's groups is copied as it is. The seeding step that follows stores the default of each setting this step leaves unstored.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when v1's settings could not be read or a setting could not be stored.
	 *
	 * @return  void
	 */
	protected static function copy_v1_settings(): void {
		global $wpdb;

		$settings = array(
			'dws-wc-lpm_general_locked-payment-methods' => array( 'tiparna_lpmwc_locked_payment_methods', 'list' ),
			'dws-wc-lpm_general_unlock-via-user-role'   => array( 'tiparna_lpmwc_unlock_via_user_roles', 'bool' ),
			'dws-wc-lpm_general_full-access-user-roles' => array( 'tiparna_lpmwc_full_access_user_roles', 'list' ),
			'dws-wc-lpm_general_unlock-via-user-meta'   => array( 'tiparna_lpmwc_unlock_via_user_profiles', 'bool' ),
			'dws-wc-lpm_plugin_remove-data-uninstall'   => array( 'tiparna_lpmwc_delete_data', 'bool' ),
		);
		foreach ( $settings as $v1_key => list( $key, $kind ) ) {
			$v1 = get_option( $v1_key, null );
			if ( false !== get_option( $key ) || \is_null( $v1 ) ) {
				continue;
			}

			if ( 'list' === $kind ) {
				$v1    = \is_string( $v1 ) && '' !== $v1 ? array( $v1 ) : $v1; // v1 read a list stored as one string as that one id.
				$value = \is_array( $v1 ) ? \array_values( \array_filter( $v1, 'is_string' ) ) : null;
			} else {
				$enabled = \filter_var( $v1, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE );
				$value   = \is_null( $enabled ) ? null : ( $enabled ? 'yes' : 'no' );
			}

			if ( ! \is_null( $value ) && ! add_option( $key, $value, '', true ) ) {
				throw new \RuntimeException( "The option $key could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		$wpdb->flush();
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'dws-wc-lpm_' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An extension names its fields, so no options API lists them.
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( "v1's settings could not be read." );
		}

		foreach ( $names as $name ) {
			if ( ! \is_string( $name ) || isset( $settings[ $name ] ) || 1 !== \preg_match( '/^dws-wc-lpm_((?:general|plugin)_.+)$/', $name, $parts ) ) {
				continue;
			}

			$key = "tiparna_lpmwc_$parts[1]";
			if ( false === get_option( $key ) && ! add_option( $key, get_option( $name ), '', true ) ) {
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
	 * Moves v1's user grants, one global 'yes' row per payment method, into every site's list beside the grants it holds, then deletes every v1 grant row.
	 *
	 * Every site receives them, so they keep v1's reach across a network. A run that stops part way converges on the next, since each list keeps what an earlier run merged.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when v1's grants could not be read, a user's grants could not be stored or a v1 grant could not be deleted.
	 *
	 * @return  void
	 */
	protected static function move_user_grants(): void {
		global $wpdb;

		$prefix = 'dws_wc_lpm_grant_access_';
		$wpdb->flush();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT user_id, meta_key, meta_value FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( $prefix ) . '%' ) ?? '', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- v1's keys carry the payment method's id, so no metadata API lists them.
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'The v1 grants could not be read.' );
		}

		$grants = array();
		$keys   = array();
		foreach ( (array) $rows as $row ) {
			// The column's collation also matches keys that differ from v1's in letter case.
			if ( ! \is_array( $row ) || ! \is_numeric( $row['user_id'] ?? null ) || ! \is_string( $row['meta_key'] ?? null ) || ! \str_starts_with( $row['meta_key'], $prefix ) ) {
				continue;
			}

			$user_id = (int) $row['user_id'];
			if ( 1 > $user_id ) { // A row without a user has no grant to move, and deleting its key would fail the step on every run.
				continue;
			}

			$keys[ $user_id ][ $row['meta_key'] ] = true;
			if ( 'yes' === ( $row['meta_value'] ?? null ) ) {
				$grants[ $user_id ][] = \substr( $row['meta_key'], \strlen( $prefix ) );
			}
		}

		$sites = is_multisite() ? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) : array( get_current_blog_id() );
		foreach ( $grants as $user_id => $ids ) {
			foreach ( $sites as $site_id ) {
				$key     = $wpdb->get_blog_prefix( $site_id ) . 'tiparna_lpmwc_unlocked_payment_methods';
				$current = get_user_meta( $user_id, $key, true );
				$merged  = \array_values( \array_unique( \array_merge( \is_array( $current ) ? \array_filter( $current, 'is_string' ) : array(), $ids ) ) );
				if ( $merged !== $current && false === update_user_meta( $user_id, $key, wp_slash( $merged ) ) ) {
					throw new \RuntimeException( "The payment methods unlocked for user $user_id could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
				}
			}
		}

		foreach ( $keys as $user_id => $user_keys ) {
			foreach ( \array_keys( $user_keys ) as $meta_key ) {
				if ( ! delete_user_meta( $user_id, $meta_key ) ) {
					throw new \RuntimeException( "The v1 grant $meta_key of user $user_id could not be deleted." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
				}
			}
		}
	}

	/**
	 * Gives each role, a site's own roles included, and each user the present name of every v1 capability it was given or denied directly, and records the grants v1 made as the plugin's own, so that none comes back to a role that was denied it or has lost it since.
	 *
	 * It renames each capability inside the stored rows in one statement, since another plugin's migration can write the same row at the same moment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a query fails or the grants could not be stored.
	 *
	 * @return  void
	 */
	protected static function carry_over_v1_capabilities(): void {
		global $wpdb;

		$option = wp_roles()->role_key;
		$token  = static fn ( string $name ): string => \sprintf( 's:%d:"%s";', \strlen( $name ), $name ); // A name as PHP serializes it.
		foreach ( Capabilities::V1_NAMES as $v1_name ) {
			$renamed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = REPLACE( option_value, %s, %s ) WHERE option_name = %s', $wpdb->options, $token( $v1_name ), $token( \str_replace( 'dws', 'tiparna', $v1_name ) ), $option ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API writes the whole row from a copy that can be stale, and the cache is cleared below.
			if ( false === $renamed ) {
				throw new \RuntimeException( "The capability $v1_name could not be renamed." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		wp_cache_delete_multiple( array( $option, 'alloptions' ), 'options' );
		wp_roles()->for_site();

		$meta_key = $wpdb->get_blog_prefix() . 'capabilities';
		$wpdb->flush();
		// The pattern matches the present names too, so a run after an interrupted one still cleans the caches of the users it had renamed.
		$user_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->usermeta, $meta_key, '%' . $wpdb->esc_like( '_lpm_via_' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A user query reports no failed read.
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( "The users with a capability of v1's of their own could not be read." );
		}

		foreach ( array() === $user_ids ? array() : Capabilities::V1_NAMES as $v1_name ) {
			$renamed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = REPLACE( meta_value, %s, %s ) WHERE meta_key = %s', $wpdb->usermeta, $token( $v1_name ), $token( \str_replace( 'dws', 'tiparna', $v1_name ) ), $meta_key ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The metadata API writes the whole row from a copy that can be stale, and the cache is cleared below.
			if ( false === $renamed ) {
				throw new \RuntimeException( "The capability $v1_name of single users could not be renamed." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		wp_cache_delete_multiple( wp_parse_id_list( $user_ids ), 'user_meta' );

		$granted  = array(
			'administrator' => Capabilities::V1_NAMES,
			'shop_manager'  => Capabilities::V1_NAMES,
		);
		$recorded = \implode( '', \array_filter( (array) get_option( 'locked_payment_methods_for_woocommerce_version' ), 'is_string' ) ); // v1 listed what it had granted as JSON.
		$grants   = array();
		foreach ( $granted as $role => $v1_names ) {
			foreach ( $v1_names as $v1_name ) {
				if ( \str_contains( $recorded, "\"$v1_name\"" ) ) {
					$grants[ $role ][] = \str_replace( 'dws', 'tiparna', $v1_name );
				}
			}
		}

		$ledger = array(
			'v'           => 1,
			'fingerprint' => '',
			'grants'      => $grants,
			'pending'     => array(),
		);
		if ( array() !== $grants && false === get_option( 'tiparna_lpmwc_capabilities' ) && ! add_option( 'tiparna_lpmwc_capabilities', $ledger, '', true ) ) {
			throw new \RuntimeException( 'The option tiparna_lpmwc_capabilities could not be stored.' );
		}
	}

	// endregion
}
