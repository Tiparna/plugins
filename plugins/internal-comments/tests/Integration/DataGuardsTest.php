<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Integration;

use Automattic\WooCommerce\Internal\Admin\ProductReviews\ReviewsListTable;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tiparna\InternalComments\Capabilities;
use Tiparna\InternalComments\Comments;
use Tiparna\InternalComments\Plugin;
use Tiparna\InternalComments\Tests\Support\CreatesUsersTrait;
use Tiparna\InternalComments\Tests\Support\RestoresOptionsTrait;
use Tiparna\InternalComments\Tests\Support\RunsRequestsTrait;

// Internal comments stay hidden by their status, which WordPress's queries, counts, feeds and REST API leave out without the plugin's help.
#[CoversNothing]
final class DataGuardsTest extends TestCase {
	use CreatesUsersTrait;
	use RestoresOptionsTrait;
	use RunsRequestsTrait;

	protected const array OPTIONS = array( 'tiparna_ic_private_comments_enabled' );

	protected int $admin;

	protected int $other;

	protected int $post;

	#[Before]
	protected function create_post(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( array( 'admin', 'other' ) as $user ) {
			$this->$user = self::create_user( "ic-guards-$user", 'administrator', array( 'display_name' => "$user O'Guard" ) );
		}

		wp_set_current_user( $this->admin );
		// WordPress mails no post author about their own comment, so the post is another user's.
		$this->post = (int) wp_insert_post(
			array(
				'post_title'  => 'Guards',
				'post_status' => 'publish',
				'post_author' => $this->other,
			)
		);
	}

	#[After]
	protected function delete_post(): void {
		wp_delete_post( $this->post, true );
		wp_set_current_user( 0 );
		wp_delete_user( $this->admin );
		wp_delete_user( $this->other );
	}

	public static function status_changes(): array {
		return array(
			'approve' => array( 'approve' ),
			'hold'    => array( 'hold' ),
			'spam'    => array( 'spam' ),
		);
	}

	// A plugin can have WordPress notify a post's author of every comment, approved or not, or ask for the mail itself.
	#[DataProvider( 'status_changes' )]
	public function test_a_status_change_leaves_an_internal_comment_internal_and_notifies_no_one( string $status ): void {
		$comment = $this->comment();
		$mailed  = array();
		$record  = static function ( mixed $result, array $mail ) use ( &$mailed ): bool {
			$mailed[] = $mail['subject'];
			return true;
		};
		add_filter( 'notify_post_author', '__return_true' );
		add_filter( 'pre_wp_mail', $record, 10, 2 );

		try {
			wp_set_comment_status( $comment, $status );
			wp_notify_postauthor( $comment );
			$internal = $mailed;
			$held     = (int) wp_insert_comment(
				array(
					'comment_post_ID'  => $this->post,
					'comment_approved' => '0',
				)
			);
			wp_set_comment_status( $held, 'approve' );
		} finally {
			remove_filter( 'pre_wp_mail', $record );
			remove_filter( 'notify_post_author', '__return_true' );
		}

		self::assertSame( Comments::STATUS, get_comment( $comment )?->comment_approved );
		self::assertSame( array(), $internal );
		self::assertCount( 1, $mailed, 'An ordinary comment approved the same way mails the post author.' );
		self::assertSame( '1', get_post( $this->post )?->comment_count );
	}

	// WordPress has already approved the comment when the plugin's write puts it back, so a failed write leaves it approved.
	public function test_a_failed_move_back_leaves_an_approved_internal_comment_unannounced_and_out_of_every_list(): void {
		$comment = $this->comment();
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$mailed  = array();
		$record  = static function ( mixed $result, array $mail ) use ( &$mailed ): bool {
			$mailed[] = $mail['subject'];
			return true;
		};
		$refuse  = static fn ( string $query ): string => \str_contains( $query, "SET `comment_approved` = 'tiparna_internal'" ) ? '' : $query;
		$notify  = get_option( 'comments_notify' );
		update_option( 'comments_notify', '1' );
		add_filter( 'pre_wp_mail', $record, 10, 2 );
		add_filter( 'query', $refuse );

		try {
			wp_set_comment_status( $comment, 'approve' );
		} finally {
			remove_filter( 'query', $refuse );
			remove_filter( 'pre_wp_mail', $record );
			update_option( 'comments_notify', $notify );
		}

		clean_comment_cache( $comment );
		self::assertSame( '1', get_comment( $comment )?->comment_approved );
		self::assertSame( array(), $mailed );
		self::assertSame(
			array( $public ),
			get_comments(
				array(
					'post_id' => $this->post,
					'status'  => 'approve',
					'fields'  => 'ids',
				)
			)
		);
	}

	// A comment whose move back under the internal status failed is approved, so only its type keeps it out of the queries that name neither it nor the internal status.
	public function test_comment_queries_and_feeds_that_name_neither_type_nor_status_leave_internal_comments_out(): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Stands in for a move back that failed.
			$wpdb->comments,
			array(
				'comment_post_ID'  => $this->post,
				'comment_type'     => Comments::TYPE,
				'comment_approved' => '1',
				'comment_content'  => 'approved',
				'comment_date'     => current_time( 'mysql' ),
				'comment_date_gmt' => current_time( 'mysql', true ),
			)
		);
		$approved = (int) $wpdb->insert_id;
		$internal = $this->comment();
		$public   = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$ids      = fn ( array $args ): mixed => get_comments(
			$args + array(
				'post_id' => $this->post,
				'fields'  => 'ids',
				'orderby' => 'comment_ID',
				'order'   => 'ASC',
			)
		);

		$listed = $ids( array() );
		$any    = $ids( array( 'status' => 'any' ) );
		$typed  = $ids(
			array(
				'type'   => Comments::TYPE,
				'status' => 'any',
			)
		);
		$status = $ids( array( 'status' => Comments::STATUS ) );
		$comma  = $ids( array( 'status' => 'approve,' . Comments::STATUS ) );
		$feed   = (string) apply_filters( 'comment_feed_where', '', new \WP_Query() );

		self::assertSame( array( $public ), $listed );
		self::assertSame( array( $public ), $any );
		self::assertSame( array( $approved, $internal ), $typed );
		self::assertSame( array( $internal ), $status );
		self::assertSame( array( $approved, $internal, $public ), $comma );
		self::assertStringContainsString( Comments::TYPE, $feed );
	}

	public function test_core_rest_lists_keep_out_the_types_another_plugin_leaves_out(): void {
		wp_insert_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_type'    => 'acme_note',
			)
		);
		$exclude = static fn ( array $args ): array => array( 'type__not_in' => array( 'acme_note' ) ) + $args;
		$list    = new \WP_REST_Request( 'GET', '/wp/v2/comments' );
		$list->set_param( 'post', $this->post );
		$list->set_param( 'type', 'acme_note' );

		$listed = \count( (array) rest_do_request( $list )->get_data() );
		add_filter( 'rest_comment_query', $exclude, 1 );
		try {
			$left_out = rest_do_request( $list )->get_data();
		} finally {
			remove_filter( 'rest_comment_query', $exclude, 1 );
		}

		self::assertSame( 1, $listed );
		self::assertSame( array(), $left_out );
	}

	// WooCommerce leaves product reviews out of every general comment query, but not of one that names types to leave out.
	public function test_the_queries_that_leave_internal_comments_out_still_leave_product_reviews_out(): void {
		$product = (int) wp_insert_post(
			array(
				'post_type'   => 'product',
				'post_title'  => 'Reviewed',
				'post_status' => 'publish',
			)
		);
		$review  = (int) wp_insert_comment(
			array(
				'comment_post_ID' => $product,
				'comment_type'    => 'review',
			)
		);
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		try {
			$listed = get_comments(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
		} finally {
			wp_delete_post( $product, true );
		}

		self::assertIsArray( $listed );
		self::assertContains( $public, $listed );
		self::assertNotContains( $review, $listed );
	}

	public function test_an_update_changes_only_the_content_of_an_internal_comment_and_records_the_previous_one(): void {
		$comment = $this->comment( 'First' );
		$other   = (int) wp_insert_post( array( 'post_title' => 'Other' ) );
		$before  = get_comment( $comment );

		wp_update_comment(
			array(
				'comment_ID'           => $comment,
				'comment_content'      => 'Second',
				'comment_approved'     => '1',
				'comment_date'         => '2001-01-01 00:00:00',
				'comment_author'       => 'Someone else',
				'comment_author_email' => 'else@example.org',
				'user_id'              => $this->other,
				'comment_post_ID'      => $other,
				'comment_type'         => 'comment',
			)
		);
		wp_delete_post( $other, true );
		wp_update_comment( // Changes nothing, so it records no revision.
			array(
				'comment_ID'      => $comment,
				'comment_content' => 'Second',
			)
		);

		$after = get_comment( $comment );
		self::assertSame( 'Second', $after?->comment_content );
		foreach ( array( 'comment_approved', 'comment_date', 'comment_date_gmt', 'comment_author', 'comment_author_email', 'user_id', 'comment_post_ID', 'comment_type', 'comment_parent' ) as $field ) {
			self::assertSame( $before?->$field, $after?->$field, "The update changed $field." );
		}

		$changes = get_comment_meta( $comment, '_tiparna_ic_change_id', false );
		self::assertCount( 1, $changes );
		self::assertSame( 'First', get_comment_meta( $comment, "_tiparna_ic_previous_content_{$changes[0]}", true ) );
		self::assertSame( (string) $this->admin, (string) get_comment_meta( $comment, "_tiparna_ic_changed_by_{$changes[0]}", true ) );
		self::assertEqualsWithDelta( \time(), (int) get_comment_meta( $comment, "_tiparna_ic_changed_time_{$changes[0]}", true ), 60 );
	}

	public function test_an_update_of_another_comment_records_no_revision(): void {
		$public = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		wp_update_comment(
			array(
				'comment_ID'      => $public,
				'comment_content' => 'Changed',
			)
		);

		self::assertSame( array(), get_comment_meta( $public, '_tiparna_ic_change_id', false ) );
	}

	public static function reply_routes(): array {
		return array(
			'wp-new-comment' => array( 'reply_through_wp_new_comment' ),
			'rest'           => array( 'reply_through_rest' ),
		);
	}

	// WordPress knows neither the type nor the status of the parent, so on its own it stores the reply as a comment anyone can read, and wp_new_comment(), which XML-RPC calls, drops the parent.
	#[DataProvider( 'reply_routes' )]
	public function test_a_reply_wordpress_stores_under_an_internal_comment_stays_internal_in_its_thread( string $route ): void {
		$private = $this->comment( 'Private', array( Comments::META_PRIVATE => 'yes' ) );
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		$reply    = $this->{$route}( $private, $this->post );
		$ordinary = $this->{$route}( $public, $this->post );

		self::assertSame( Comments::TYPE, get_comment( $reply )?->comment_type );
		self::assertSame( Comments::STATUS, get_comment( $reply )?->comment_approved );
		self::assertSame( (string) $private, get_comment( $reply )?->comment_parent );
		self::assertTrue( tiparna_ic_is_private_comment( $reply ) );
		self::assertSame( 'comment', get_comment( $ordinary )?->comment_type );
		self::assertSame( (string) $public, get_comment( $ordinary )?->comment_parent );
	}

	#[DataProvider( 'reply_routes' )]
	public function test_a_reply_from_another_post_to_an_internal_comment_stays_internal_without_a_parent( string $route ): void {
		$comment = $this->comment();
		$other   = (int) wp_insert_post(
			array(
				'post_title'  => 'Other',
				'post_status' => 'publish',
			)
		);

		try {
			$reply = get_comment( $this->{$route}( $comment, $other ) );
		} finally {
			wp_delete_post( $other, true );
		}

		self::assertSame( Comments::TYPE, $reply?->comment_type );
		self::assertSame( Comments::STATUS, $reply?->comment_approved );
		self::assertSame( '0', $reply?->comment_parent );
	}

	// A plugin that follows WordPress's announcements, such as one that counts approved comments, would otherwise keep the status WordPress announced.
	public function test_the_last_announced_status_of_an_internal_comment_is_the_internal_one(): void {
		$comment   = $this->comment();
		$announced = array();
		$record    = static function ( string $new_status, string $old_status, \WP_Comment $comment ) use ( &$announced ): void {
			$announced[ $comment->comment_ID ][] = $new_status;
		};
		add_action( 'transition_comment_status', $record, 10, 3 );

		try {
			wp_set_comment_status( $comment, 'approve' );
			$imported = (int) wp_insert_comment(
				array(
					'comment_post_ID'  => $this->post,
					'comment_type'     => Comments::TYPE,
					'comment_approved' => '1',
				)
			);
		} finally {
			remove_action( 'transition_comment_status', $record );
		}

		self::assertSame( array( 'approved', Comments::STATUS ), $announced[ $comment ] ?? null );
		self::assertSame( array( Comments::STATUS ), $announced[ $imported ] ?? null );
		self::assertSame( '0', get_post( $this->post )?->comment_count );
	}

	public function test_a_trashed_internal_comment_restores_internal(): void {
		$comment = $this->comment();
		$v1      = $this->comment();

		self::assertTrue( wp_trash_comment( $comment ) );
		self::assertTrue( wp_trash_comment( $v1 ) );
		update_comment_meta( $v1, '_wp_trash_meta_status', '1' ); // v1 stored internal comments approved.

		self::assertTrue( wp_untrash_comment( $comment ) );
		self::assertTrue( wp_untrash_comment( $v1 ) );
		self::assertSame( Comments::STATUS, get_comment( $comment )?->comment_approved );
		self::assertSame( Comments::STATUS, get_comment( $v1 )?->comment_approved );
		self::assertSame( '', get_comment_meta( $comment, '_wp_trash_meta_status', true ) );
	}

	// WooCommerce counts afresh without internal comments, so an internal comment's change leaves its cached counts as they were, for a public comment's insert to adjust.
	public function test_no_change_to_an_internal_comment_moves_woocommerces_cached_counts(): void {
		$comment = $this->comment();
		\WC_Comments::delete_comments_count_cache();
		$before = (array) wp_count_comments();

		wp_trash_comment( $comment );
		$trashed = (array) wp_count_comments();
		wp_untrash_comment( $comment );
		$restored = (array) wp_count_comments();
		wp_set_comment_status( $comment, 'approve' );
		$approved = (array) wp_count_comments();
		wp_insert_comment(
			array(
				'comment_post_ID'  => $this->post,
				'comment_type'     => Comments::TYPE,
				'comment_approved' => '1',
			)
		);
		$imported = (array) wp_count_comments();

		self::assertSame( \array_fill( 0, 4, $before ), array( $trashed, $restored, $approved, $imported ) );

		wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$cached = (array) wp_count_comments();
		\WC_Comments::delete_comments_count_cache();
		self::assertSame( (array) wp_count_comments(), $cached );
	}

	public function test_a_restored_posts_internal_comments_restore_internal(): void {
		$comment = $this->comment();
		$v1      = array(
			$this->comment() => '1', // v1 stored internal comments approved, and let WordPress hold one or mark it as spam.
			$this->comment() => '0',
			$this->comment() => 'spam',
		);
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );

		wp_trash_post( $this->post );
		update_post_meta( $this->post, '_wp_trash_meta_comments_status', $v1 + get_post_meta( $this->post, '_wp_trash_meta_comments_status', true ) );
		wp_untrash_post( $this->post );

		self::assertSame( Comments::STATUS, get_comment( $comment )?->comment_approved );
		foreach ( $v1 as $id => $status ) {
			self::assertSame( Comments::STATUS, get_comment( $id )?->comment_approved, "Trashed under $status." );
		}

		self::assertSame( '1', get_comment( $public )?->comment_approved );
		self::assertSame( '1', get_post( $this->post )?->comment_count );
	}

	// A reply written while its thread was open would otherwise make its author an owner of the private thread once the comment above it is deleted.
	public function test_a_comment_becomes_private_only_before_anyone_replies(): void {
		wp_set_current_user( $this->admin );
		$reply   = fn ( int $replied_to ): int => (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_parent'  => $replied_to,
			)
		);
		$replied = $this->comment( 'Replied' );
		$private = $this->comment( 'Private', array( Comments::META_PRIVATE => 'yes' ) );
		$alone   = $this->comment( 'Alone' );
		$reply( $replied );
		$reply( $private );

		foreach ( array( $this->admin, 0 ) as $user ) {
			wp_set_current_user( $user );
			self::assertFalse( update_comment_meta( $replied, Comments::META_PRIVATE, 'yes' ) );
			self::assertFalse( tiparna_ic_is_private_comment( $replied ) );
		}

		wp_set_current_user( $this->admin );
		update_option( 'tiparna_ic_private_comments_enabled', 'yes' );
		self::assertTrue( update_comment_meta( $private, Comments::META_PRIVATE, 'no' ) );
		self::assertNotFalse( update_comment_meta( $alone, Comments::META_PRIVATE, 'yes' ) );
		self::assertTrue( tiparna_ic_is_private_comment( $alone ) );
	}

	// The meta box and the edit screen offer privacy only where the site allows it and to users who may post private comments.
	public function test_a_signed_in_author_makes_a_comment_private_only_while_they_may_post_private_comments(): void {
		$comment = $this->comment( 'Open' );

		try {
			update_option( 'tiparna_ic_private_comments_enabled', 'no' );
			$disabled = update_comment_meta( $comment, Comments::META_PRIVATE, 'yes' );
			update_option( 'tiparna_ic_private_comments_enabled', 'yes' );
			get_role( 'administrator' )?->remove_cap( Capabilities::INSERT_PRIVATE );
			wp_get_current_user()->get_role_caps();
			$without = update_comment_meta( $comment, Comments::META_PRIVATE, 'yes' );
			get_role( 'administrator' )?->add_cap( Capabilities::INSERT_PRIVATE );
			wp_get_current_user()->get_role_caps();
			$allowed = update_comment_meta( $comment, Comments::META_PRIVATE, 'yes' );
		} finally {
			get_role( 'administrator' )?->add_cap( Capabilities::INSERT_PRIVATE );
			wp_get_current_user()->get_role_caps();
		}

		self::assertFalse( $disabled );
		self::assertFalse( $without );
		self::assertNotFalse( $allowed );
		self::assertTrue( tiparna_ic_is_private_comment( $comment ) );
	}

	public function test_only_a_comments_author_changes_whether_it_is_private(): void {
		$comment = $this->comment( 'Private', array( Comments::META_PRIVATE => 'yes' ) );

		wp_set_current_user( $this->other );
		self::assertFalse( update_comment_meta( $comment, Comments::META_PRIVATE, 'no' ) );
		self::assertFalse( delete_comment_meta( $comment, Comments::META_PRIVATE ) );
		self::assertTrue( tiparna_ic_is_private_comment( $comment ) );

		wp_set_current_user( $this->admin );
		self::assertTrue( update_comment_meta( $comment, Comments::META_PRIVATE, 'no' ) );
		self::assertFalse( tiparna_ic_is_private_comment( $comment ) );

		wp_set_current_user( 0 ); // Code that runs as no one, such as WP-CLI or a scheduled job, keeps its say.
		self::assertTrue( update_comment_meta( $comment, Comments::META_PRIVATE, 'yes' ) );
	}

	// The migration's batches run on a schedule, so until they reach a comment v1 stored it keeps v1's type and status, which the plugin's own capabilities do not cover.
	public function test_a_comment_still_under_v1s_type_stays_out_of_every_query_and_unchangeable_through_core(): void {
		$comment = (int) wp_insert_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_type'    => 'dws_internal',
				'user_id'         => 1,
			)
		);
		wp_set_current_user( 1 );

		foreach ( array( array(), array( 'type' => 'dws_internal' ), array( 'status' => array( Comments::STATUS, 'approve' ) ) ) as $args ) {
			self::assertSame(
				array(),
				get_comments(
					$args + array(
						'post_id' => $this->post,
						'fields'  => 'ids',
					)
				)
			);
		}

		self::assertFalse( current_user_can( 'edit_comment', $comment ) );
		foreach ( array( 'GET', 'PUT', 'DELETE' ) as $method ) {
			self::assertSame( 403, rest_do_request( new \WP_REST_Request( $method, "/wp/v2/comments/$comment" ) )->get_status(), $method );
		}
	}

	public function test_wordpress_reads_leave_internal_comments_out_without_the_plugin(): void {
		$comment = $this->comment();
		$public  = (int) wp_insert_comment( array( 'comment_post_ID' => $this->post ) );
		$php     = \sprintf(
			'echo wp_json_encode( array( get_comments( array( "post_id" => %1$d, "fields" => "ids" ) ), get_comments( array( "post_id" => %1$d, "status" => "all", "fields" => "ids" ) ), (int) wp_count_comments( %1$d )->total_comments, (int) get_comments_number( %1$d ), rest_do_request( new WP_REST_Request( "GET", "/wp/v2/comments/%2$d" ) )->get_status(), wp_list_pluck( rest_do_request( WP_REST_Request::from_url( rest_url( "wp/v2/comments?post=%1$d" ) ) )->get_data(), "id" ) ) );',
			$this->post,
			$comment
		);

		$request = self::request( $php, '--skip-plugins=' . Plugin::SLUG );

		self::assertSame( 0, $request['status'], $request['output'] );
		self::assertSame( wp_json_encode( array( array( $public ), array( $public ), 1, 1, 401, array( $public ) ) ), $request['last'], $request['output'] );
	}

	protected function reply_through_wp_new_comment( int $parent_id, int $post_id ): int {
		$reply = wp_new_comment(
			array(
				'comment_post_ID'      => $post_id,
				'comment_parent'       => $parent_id,
				'comment_content'      => "Reply to $parent_id",
				'comment_author'       => 'Guard',
				'comment_author_email' => 'guard@example.org',
				'comment_author_url'   => '',
				'comment_author_IP'    => '127.0.0.1',
				'comment_agent'        => '',
				'user_id'              => $this->admin,
			),
			true
		);
		self::assertIsInt( $reply );

		return $reply;
	}

	protected function reply_through_rest( int $parent_id, int $post_id ): int {
		$request = new \WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_body_params(
			array(
				'post'    => $post_id,
				'parent'  => $parent_id,
				'content' => "Reply to $parent_id",
			)
		);
		$response = rest_do_request( $request );
		self::assertSame( 201, $response->get_status() );

		return (int) $response->get_data()['id'];
	}

	// WooCommerce's Reviews screen lists the comments of whatever type and status its URL names, and prints their text to every user who moderates comments.
	public function test_woocommerces_reviews_screen_lists_no_internal_comment(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';

		wp_update_post(
			array(
				'ID'        => $this->post,
				'post_type' => 'product',
			)
		);
		$internal = $this->comment();
		$review   = (int) wp_insert_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_type'    => 'review',
			)
		);
		wp_trash_comment( $internal );
		wp_trash_comment( $review );

		$list = static function ( string $type ): array {
			$_REQUEST['review_type']    = $type;
			$_REQUEST['comment_status'] = 'trash';
			try {
				$table = new ReviewsListTable( array( 'screen' => 'product_page_product-reviews' ) );
				$table->prepare_items();
				return \array_map( 'intval', wp_list_pluck( $table->items, 'comment_ID' ) );
			} finally {
				unset( $_REQUEST['review_type'], $_REQUEST['comment_status'], $GLOBALS['comment_type'], $GLOBALS['comment_status'] );
			}
		};

		self::assertSame( array(), $list( Comments::TYPE ) );
		self::assertSame( array( $review ), $list( 'review' ) );
	}

	protected function comment( string $content = 'Internal', array $meta = array() ): int {
		return (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_content' => $content,
				'comment_meta'    => $meta,
			)
		);
	}
}
