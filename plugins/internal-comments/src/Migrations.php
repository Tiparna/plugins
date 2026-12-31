<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Migrations\CommentMove;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Holds the plugin's migration steps, which bring its stored data to the revision its code expects.
 *
 * @since   2.0.0
 * @version 2.0.2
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
			'post-types'              => 'tiparna_ic_post_types',
			'enable-private-comments' => 'tiparna_ic_private_comments_enabled',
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
	 * @version 2.0.0
	 *
	 * @return  list<(callable(): void)|BatchedMigrationStepInterface>
	 */
	public static function get_steps(): array {
		return array(
			self::carry_over_v1_capabilities( ... ),
			self::copy_v1_settings( ... ),
			self::add_settings( ... ),
			new CommentMove(),
		);
	}

	/**
	 * Returns a setting's group without its '-settings' suffix, its field id and its option, or null for a group v1 did not have.
	 *
	 * As in v1, a read without a group names the group in the field id, such as 'general/post-types', and a field an extension adds to a group lives in the option tiparna_ic_{group}_{field}.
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
			'name'  => self::V1_SETTINGS[ $group ][ $field_id ] ?? "tiparna_ic_{$group}_$field_id",
		) : null;
	}

	// endregion

	// region HELPERS

	/**
	 * Copies each field of v1's two settings rows into the field's own row, where the site has not stored that row yet, and leaves v1's rows in place until the plugin is uninstalled.
	 *
	 * A field an extension added to a group moves to the row tiparna_ic_{group}_{id}, where v1's getters read it. The seeding step that follows stores the default of each setting this step leaves absent.
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 *
	 * @throws  \RuntimeException Thrown when a field could not be stored.
	 *
	 * @return  void
	 */
	protected static function copy_v1_settings(): void {
		foreach ( self::V1_SETTINGS as $group => $fields ) {
			$row = get_option( "dws-internal-comments_$group" );
			foreach ( \is_array( $row ) ? $row : array() as $id => $value ) {
				$key = $fields[ $id ] ?? "tiparna_ic_{$group}_$id";
				if ( false === get_option( $key ) && ! add_option( $key, $value, '', true ) ) {
					throw new \RuntimeException( "The option $key could not be stored." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
				}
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
	 * Gives each role, a site's own roles included, and each user with capabilities of their own the present name of every v1 capability they hold or are denied, and records the grants v1 made as the plugin's own, so that none comes back to a role that was denied it or has lost it since.
	 *
	 * It renames each capability inside the stored rows in one statement, since another plugin's migration can write the same rows at the same moment.
	 *
	 * @since   2.0.0
	 * @version 2.0.2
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
		$user_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->usermeta, $meta_key, '%' . $wpdb->esc_like( '_tiparna_internal_comments' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A user query by capability also finds the users whose role holds it.
		wp_cache_delete_multiple( $user_ids, 'user_meta' );

		$recorded     = \implode( '', \array_filter( (array) get_option( 'internal_comments_version' ), 'is_string' ) ); // v1 listed what it had granted as JSON.
		$granted      = \array_values( \array_filter( Capabilities::V1_NAMES, static fn ( string $v1_name ): bool => \str_contains( $recorded, "\"$v1_name\"" ) ) );
		$contributing = \array_values( \array_intersect( $granted, array( 'insert_dws_internal_comments', 'see_dws_internal_comments', 'see_dws_internal_comments_metabox', 'see_dws_internal_comments_column' ) ) );
		$ledger       = array(
			'v'           => 1,
			'fingerprint' => '',
			'grants'      => array( 'administrator' => \str_replace( 'dws', 'tiparna', $granted ) ) + \array_fill_keys( array( 'editor', 'author', 'contributor', 'shop_manager' ), \str_replace( 'dws', 'tiparna', $contributing ) ),
			'pending'     => array(),
		);
		if ( array() !== $granted && false === get_option( 'tiparna_ic_capabilities' ) && ! add_option( 'tiparna_ic_capabilities', $ledger, '', true ) ) {
			throw new \RuntimeException( 'The option tiparna_ic_capabilities could not be stored.' );
		}
	}

	// endregion
}
