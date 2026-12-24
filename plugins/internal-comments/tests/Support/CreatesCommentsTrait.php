<?php declare( strict_types=1 );

namespace Tiparna\InternalComments\Tests\Support;

// The using test creates the administrator, who writes the comments, and sets $this->post to the post they are on.
trait CreatesCommentsTrait {
	protected function comment( string $content, array $meta = array(), int $parent_id = 0 ): int {
		return (int) tiparna_ic_create_internal_comment(
			array(
				'comment_post_ID' => $this->post,
				'comment_content' => $content,
				'comment_parent'  => $parent_id,
				'comment_meta'    => $meta,
			),
			get_user_by( 'id', self::$users['administrator'] ) ?: null
		);
	}
}
