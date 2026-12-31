<?php declare( strict_types=1 );

namespace Tiparna\LinkedOrders;

use Tiparna\LinkedOrders\Migrations\LinkRepair;
use Tiparna\LinkedOrders\Scoped\Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the plugin's migration steps, which bring its stored data to the revision its code expects.
 *
 * @since   2.0.0
 * @version 2.1.0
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
		'general' => array(
			'max-depth'                => 'tiparna_lowc_max_depth',
			'autocomplete-descendants' => 'tiparna_lowc_autocomplete_descendants',
		),
		'plugin'  => array(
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
	 * @version 2.1.0
	 *
	 * @return  list<(callable(): void)|BatchedMigrationStepInterface>
	 */
	public static function get_steps(): array {
		return array(
			self::carry_over_v1_capabilities( ... ),
			self::copy_v1_settings( ... ),
			self::add_settings( ... ),
			self::rename_v1_order_links( ... ),
			new LinkRepair(),
			self::add_settings( ... ),
		);
	}

	/**
	 * Returns a setting's group without its '-settings' suffix, its field id and its option, or null for a group v1 did not have.
	 *
	 * As in v1, a read without a group names the group in the field id, such as 'general/max-depth', and a field an extension adds to a group lives in the option tiparna_lowc_{group}_{field}.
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
			'name'  => self::V1_SETTINGS[ $group ][ $field_id ] ?? "tiparna_lowc_{$group}_$field_id",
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
	 * @version 2.1.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a setting could not be stored.
	 *
	 * @return  void
	 */
	protected static function copy_v1_settings(): void {
		global $wpdb;

		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'dws-lowc_' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An extension names its fields, so no options API lists them.
		foreach ( $names as $name ) {
			if ( 1 !== \preg_match( '/^dws-lowc_(general|plugin)_(.+)$/', (string) $name, $parts ) ) {
				continue;
			}

			$key = self::V1_SETTINGS[ $parts[1] ][ $parts[2] ] ?? "tiparna_lowc_$parts[1]_$parts[2]";
			if ( false === get_option( $key ) && ! add_option( $key, get_option( $parts[0] ), '', true ) ) {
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
	 * Gives each role, a site's own roles included, and each user the present name of every v1 capability it was given or denied directly, and records the grants v1 made as the plugin's own, so that none comes back to a role that was denied it or has lost it since.
	 *
	 * It renames each capability inside the stored rows in one statement, since another plugin's migration can write the same row at the same moment.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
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
			$user_ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->usermeta, $meta_key, '%' . $wpdb->esc_like( $v1_token ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A user query by capability also finds the users whose role holds it.
			$roles     = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = REPLACE( option_value, %s, %s ) WHERE option_name = %s', $wpdb->options, $v1_token, $new_token, $option ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The options API writes the whole row from a copy that can be stale, and the cache is cleared below.
			$users     = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = REPLACE( meta_value, %s, %s ) WHERE meta_key = %s', $wpdb->usermeta, $v1_token, $new_token, $meta_key ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The metadata API writes the whole row from a copy that can be stale, and the cache is cleared below.
			if ( false === $roles || false === $users ) {
				throw new \RuntimeException( "The capability $v1_name could not be renamed." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}

			wp_cache_delete_multiple( $user_ids, 'user_meta' );
		}

		wp_cache_delete_multiple( array( $option, 'alloptions' ), 'options' );
		wp_roles()->for_site();

		$recorded = \implode( '', \array_filter( (array) get_option( 'linked_orders_for_woocommerce_version' ), 'is_string' ) ); // v1 listed what it had granted as JSON.
		$granted  = \array_values( \array_filter( Capabilities::V1_NAMES, static fn ( string $v1_name ): bool => \str_contains( $recorded, "\"$v1_name\"" ) ) );
		$ledger   = array(
			'v'           => 1,
			'fingerprint' => '',
			'grants'      => \array_fill_keys( array( 'administrator', 'shop_manager' ), \str_replace( 'dws', 'tiparna', $granted ) ), // v1 granted both roles the same capabilities.
			'pending'     => array(),
		);
		if ( array() !== $granted && false === get_option( 'tiparna_lowc_capabilities' ) && ! add_option( 'tiparna_lowc_capabilities', $ledger, '', true ) ) {
			throw new \RuntimeException( 'The option tiparna_lowc_capabilities could not be stored.' );
		}
	}

	/**
	 * Renames the order meta that holds v1's links, and the source v1 recorded on the orders it created, in both order storages, which WooCommerce can keep in step with each other.
	 *
	 * It changes the rows themselves, so no order is saved, which would change its modification date and run its save hooks.
	 *
	 * @since   2.0.0
	 * @version 2.1.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a table's rows could not be renamed.
	 *
	 * @return  void
	 */
	protected static function rename_v1_order_links(): void {
		global $wpdb;

		$rename  = "UPDATE %i SET meta_key = REPLACE( meta_key, '_dws_lo_', '_tiparna_lowc_' ) WHERE meta_key IN ( '_dws_lo_depth', '_dws_lo_parent', '_dws_lo_children', '_dws_lo_created_by' )";
		$queries = array(
			array( $wpdb->postmeta, $rename ),
			array( $wpdb->postmeta, "UPDATE %i SET meta_value = 'tiparna-linking' WHERE meta_key = '_created_via' AND meta_value = 'dws-linking'" ),
			array( "{$wpdb->prefix}wc_orders_meta", $rename ),
			array( "{$wpdb->prefix}wc_order_operational_data", "UPDATE %i SET created_via = 'tiparna-linking' WHERE created_via = 'dws-linking'" ),
		);

		foreach ( $queries as list( $table, $query ) ) {
			// Any listed name counts, since some servers store table names in lower case, whatever letters the prefix has.
			$listed = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The order tables exist only once WooCommerce created them.
			if ( ! \is_null( $listed ) && false === $wpdb->query( $wpdb->prepare( $query, $table ) ?? '' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- A one-time rename, whose caches are flushed below, by the literal queries above.
				throw new \RuntimeException( "v1's links in the table $table could not be renamed." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		// WooCommerce caches orders and their meta in several groups of its own, some for as long as the cache lives, so the whole cache goes, as in WordPress's own database upgrades.
		wp_cache_flush();
	}

	// endregion
}
