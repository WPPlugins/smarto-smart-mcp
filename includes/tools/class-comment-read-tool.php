<?php
/**
 * Read comments.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_Comment;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * List and read comments, with filters for status, post and search text.
 */
class Comment_Read_Tool extends Abstract_Tool {

	private const STATUSES = array( 'all', 'approve', 'hold', 'spam', 'trash' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'moderate_comments';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'comment_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'List comments (filter by status, post or search text) or read one comment with its replies count. Use comment_moderate and comment_write to act on them.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'     => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'get' ),
					'description' => __( 'list or get.', 'smarto-smart-mcp' ),
				),
				'comment_id' => array(
					'type'        => 'integer',
					'description' => __( 'Comment ID for get.', 'smarto-smart-mcp' ),
				),
				'status'     => array(
					'type'        => 'string',
					'enum'        => self::STATUSES,
					'description' => __( 'For list: approve (approved), hold (pending), spam, trash or all. Default all.', 'smarto-smart-mcp' ),
				),
				'post_id'    => array(
					'type'        => 'integer',
					'description' => __( 'For list: only comments on this post.', 'smarto-smart-mcp' ),
				),
				'search'     => array(
					'type'        => 'string',
					'description' => __( 'For list: search text.', 'smarto-smart-mcp' ),
				),
				'per_page'   => array(
					'type'        => 'integer',
					'description' => __( 'For list: 1 to 100. Default 20.', 'smarto-smart-mcp' ),
				),
				'page'       => array(
					'type'        => 'integer',
					'description' => __( 'For list: page number. Default 1.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Comment as an array.
	 *
	 * @param WP_Comment $comment Comment.
	 * @param bool       $full    Include full text.
	 * @return array<string, mixed>
	 */
	private function format( WP_Comment $comment, bool $full ): array {
		return array(
			'id'      => (int) $comment->comment_ID,
			'post_id' => (int) $comment->comment_post_ID,
			'post'    => get_the_title( (int) $comment->comment_post_ID ),
			'parent'  => (int) $comment->comment_parent,
			'author'  => $comment->comment_author,
			'date'    => $comment->comment_date,
			'status'  => wp_get_comment_status( $comment ),
			'type'    => $comment->comment_type,
			'content' => $full ? $comment->comment_content : wp_trim_words( $comment->comment_content, 40 ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );

		if ( 'get' === $action ) {
			$comment = get_comment( (int) ( $arguments['comment_id'] ?? 0 ) );
			if ( ! $comment instanceof WP_Comment ) {
				return $this->error( __( 'Comment not found.', 'smarto-smart-mcp' ) );
			}
			$data            = $this->format( $comment, true );
			$data['replies'] = (int) get_comments(
				array(
					'parent' => $comment->comment_ID,
					'count'  => true,
					'status' => 'all',
				)
			);
			return $this->success( array( 'comment' => $data ) );
		}

		if ( 'list' === $action ) {
			$status = sanitize_key( (string) ( $arguments['status'] ?? 'all' ) );
			if ( ! in_array( $status, self::STATUSES, true ) ) {
				$status = 'all';
			}
			$per_page = max( 1, min( 100, (int) ( $arguments['per_page'] ?? 20 ) ) );
			$page     = max( 1, (int) ( $arguments['page'] ?? 1 ) );
			$query    = array(
				'status' => $status,
				'number' => $per_page,
				'offset' => ( $page - 1 ) * $per_page,
				'search' => sanitize_text_field( (string) ( $arguments['search'] ?? '' ) ),
			);
			if ( ! empty( $arguments['post_id'] ) ) {
				$query['post_id'] = (int) $arguments['post_id'];
			}

			$comments = array_map(
				function ( $comment ) {
					return $this->format( $comment, false );
				},
				get_comments( $query )
			);
			$total    = (int) get_comments(
				array_merge(
					$query,
					array(
						'count'  => true,
						'number' => 0,
						'offset' => 0,
					)
				)
			);

			return $this->success(
				array(
					'total'    => $total,
					'page'     => $page,
					'comments' => $comments,
				)
			);
		}

		return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
	}
}
