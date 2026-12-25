<?php declare( strict_types=1 );

namespace Tiparna\InternalComments;

use Tiparna\InternalComments\Migrations\CommentMove;
use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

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
			self::rename_v1_comment_meta( ... ),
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
	 * A field an extension added to a group moves to the row tiparna_ic_{group}_{id}, where v1's getters read it, unless its id cannot name an option. The seeding step that follows stores the default of each setting this step leaves absent.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @throws  \RuntimeException Thrown when a field could not be stored.
	 *
	 * @return  void
	 */
	protected static function copy_v1_settings(): void {
		foreach ( \array_keys( self::V1_SETTINGS ) as $group ) {
			$row = get_option( "dws-internal-comments_$group" );
			foreach ( \is_array( $row ) ? $row : array() as $id => $value ) {
				$key = 1 === \preg_match( '/^[a-z0-9_-]+$/', (string) $id ) ? self::find_v1_setting( (string) $id, $group )['name'] ?? null : null;
				if ( \is_null( $key ) || false !== get_option( $key ) ) {
					continue;
				}

				if ( ! add_option( $key, $value, '', true ) ) {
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

		$key = $wpdb->get_blog_prefix() . 'capabilities';
		$wpdb->flush();
		// The pattern matches the present names too, so a run after an interrupted one still cleans the caches of the users it had renamed.
		$users = $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->usermeta, $key, '%' . $wpdb->esc_like( '_internal_comments' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A user query by capability also finds the users whose role holds it.
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( "The users with a capability of v1's of their own could not be read." );
		}

		foreach ( array() === $users ? array() : Capabilities::V1_NAMES as $v1_name ) {
			$renamed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = REPLACE( meta_value, %s, %s ) WHERE meta_key = %s', $wpdb->usermeta, $token( $v1_name ), $token( \str_replace( 'dws', 'tiparna', $v1_name ) ), $key ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-time rename, whose cache is cleaned below.
			if ( false === $renamed ) {
				throw new \RuntimeException( "The capability $v1_name of single users could not be renamed." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
			}
		}

		\array_map( 'clean_user_cache', wp_parse_id_list( $users ) );

		$contributing = array( 'insert_dws_internal_comments', 'see_dws_internal_comments', 'see_dws_internal_comments_metabox', 'see_dws_internal_comments_column', 'insert_private_dws_internal_comments' );
		$granted      = array(
			'administrator' => Capabilities::V1_NAMES,
			'editor'        => $contributing,
			'author'        => $contributing,
			'contributor'   => $contributing,
			'shop_manager'  => $contributing,
		);
		$recorded     = \implode( '', \array_filter( (array) get_option( 'internal_comments_version' ), 'is_string' ) ); // v1 listed what it had granted as JSON, where a premium capability is absent on a free site.
		$grants       = array();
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
		if ( array() !== $grants && false === get_option( 'tiparna_ic_capabilities' ) && ! add_option( 'tiparna_ic_capabilities', $ledger, '', true ) ) {
			throw new \RuntimeException( 'The option tiparna_ic_capabilities could not be stored.' );
		}
	}

	/**
	 * Renames the comment meta v1's premium edition stored: the mark of a private comment, and the revisions it recorded on any comment.
	 *
	 * @since   2.0.0
	 * @version 2.0.0
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when a query fails.
	 *
	 * @return  void
	 */
	protected static function rename_v1_comment_meta(): void {
		global $wpdb;

		$wpdb->flush();
		$revisions = $wpdb->esc_like( '_dws_ic_' ) . '%';
		// The present names count too, so a run after an interrupted one still cleans the caches of the comments it had renamed, which would show a private comment to everyone.
		$ids     = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT comment_id FROM %i WHERE meta_key = %s OR meta_key LIKE %s OR meta_key LIKE %s', $wpdb->commentmeta, 'dws_ic_is_private', $revisions, $wpdb->esc_like( '_tiparna_ic_' ) . '%' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- v1's keys carry a revision's id, so no metadata API lists them.
		$renamed = '' === $wpdb->last_error
			&& false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = %s WHERE meta_key = %s', $wpdb->commentmeta, '_tiparna_ic_is_private', 'dws_ic_is_private' ) ?? '' ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-time rename, whose cache is cleaned below.
			&& false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = REPLACE( meta_key, %s, %s ) WHERE meta_key LIKE %s', $wpdb->commentmeta, '_dws_ic_', '_tiparna_ic_', $revisions ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-time rename, whose cache is cleaned below.
		wp_cache_delete_multiple( wp_parse_id_list( $ids ), 'comment_meta' );
		if ( ! $renamed ) {
			throw new \RuntimeException( "v1's comment meta could not be renamed." );
		}
	}

	// endregion
}
