<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Migrations;

use Tiparna\InternalComments\Scoped\Tiparna\Framework\Core\Migration\BatchedMigrationStepInterface;

\defined( 'ABSPATH' ) || exit;

/**
 * Moves v1's internal comments to the plugin's comment type, and those v1 stored approved, pending or as spam under the internal status, a window of comment ids per batch.
 *
 * The window walks the comments table by id, so each batch reads a bounded range however few internal comments it holds, and the last one has WooCommerce count every comment afresh, once, since that reads the whole table.
 *
 * @since   2.0.0
 * @version 2.0.2
 */
final class CommentMove implements BatchedMigrationStepInterface {
	// region INHERITED METHODS

	/**
	 * {@inheritDoc}
	 *
	 * @since   2.0.0
	 * @version 2.0.2
	 *
	 * @global  \wpdb $wpdb The WordPress database connection.
	 *
	 * @throws  \RuntimeException Thrown when the comments could not be moved.
	 */
	#[\Override]
	public function process_batch( int $last_id ): ?int {
		global $wpdb;

		$end   = $last_id + 10000;
		$moved = $wpdb->query( $wpdb->prepare( "UPDATE %i SET comment_type = %s, comment_approved = CASE WHEN comment_approved IN ('0', '1', 'spam') THEN %s ELSE comment_approved END WHERE comment_ID > %d AND comment_ID <= %d AND comment_type = %s", $wpdb->comments, 'tiparna_internal', 'tiparna_internal', $last_id, $end, 'dws_internal' ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-time walk of the comments table, whose cache is cleaned below.
		if ( false === $moved ) {
			throw new \RuntimeException( "The internal comments after id $last_id could not be moved." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped where it is shown.
		}

		// The rows also hold the comments an interrupted run had moved, whose caches and counts it may have left.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT comment_ID, comment_post_ID FROM %i WHERE comment_ID > %d AND comment_ID <= %d AND comment_type = %s', $wpdb->comments, $last_id, $end, 'tiparna_internal' ) ?? '', \ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-time walk of the comments table.
		clean_comment_cache( wp_parse_id_list( \array_column( $rows, 'comment_ID' ) ) );
		foreach ( wp_parse_id_list( \array_column( $rows, 'comment_post_ID' ) ) as $post_id ) {
			wp_update_comment_count_now( $post_id );
		}

		$highest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(comment_ID) FROM %i', $wpdb->comments ) ?? '' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A one-time walk of the comments table.
		if ( $end < $highest ) {
			return $end;
		}

		// WooCommerce's cached counts can still hold the comments v1 stored, counted before the safeguards left them out, so the counts are rebuilt, at once, since Redis Object Cache creates a count WooCommerce adjusts while it lacks it from the adjustment alone, with no expiry.
		if ( \class_exists( 'WC_Comments' ) ) {
			\WC_Comments::delete_comments_count_cache();
			wp_count_comments();
		}

		return null;
	}

	// endregion
}
