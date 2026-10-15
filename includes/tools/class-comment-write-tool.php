<?php
/**
 * Create comments, reply and moderate in bulk.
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
 * Write side of comments: add a comment as the current user, reply to a
 * comment, or moderate up to 100 comments at once.
 */
class Comment_Write_Tool extends Abstract_Tool {

	private const BULK_STATUSES = array( 'approve', 'hold', 'spam', 'trash' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'moderate_comments';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'comment_write';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'create: add a comment to a post as you. reply: answer a comment as you (the reply is approved). bulk_moderate: approve, hold, spam or trash up to 100 comments at once.', 'smarto-smart-mcp' );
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
				'action'      => array(
					'type'        => 'string',
					'enum'        => array( 'create', 'reply', 'bulk_moderate' ),
					'description' => __( 'What to do.', 'smarto-smart-mcp' ),
				),
				'post_id'     => array(
					'type'        => 'integer',
					'description' => __( 'Post ID for create.', 'smarto-smart-mcp' ),
				),
				'comment_id'  => array(
					'type'        => 'integer',
					'description' => __( 'Comment ID to reply to.', 'smarto-smart-mcp' ),
				),
				'content'     => array(
					'type'        => 'string',
					'description' => __( 'Comment text for create and reply. Basic HTML such as links and emphasis is kept.', 'smarto-smart-mcp' ),
				),
				'comment_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Comment IDs for bulk_moderate (up to 100).', 'smarto-smart-mcp' ),
				),
				'status'      => array(
					'type'        => 'string',
					'enum'        => self::BULK_STATUSES,
					'description' => __( 'New status for bulk_moderate.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Insert a comment authored by the invoking user.
	 *
	 * @param int     $post_id Post ID.
	 * @param int     $parent_comment  Parent comment ID.
	 * @param string  $content Comment text.
	 * @param WP_User $user    Author.
	 * @return array<string, mixed>
	 */
	private function insert( int $post_id, int $parent_comment, string $content, WP_User $user ): array {
		// Same HTML rules WordPress applies to comments.
		$content = trim( wp_kses_data( $content ) );
		if ( '' === $content ) {
			return $this->error( __( 'Enter the comment text.', 'smarto-smart-mcp' ) );
		}

		$comment_id = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => $post_id,
					'comment_parent'       => $parent_comment,
					'comment_content'      => $content,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'comment_author_url'   => $user->user_url,
					'user_id'              => $user->ID,
					'comment_approved'     => 1,
				)
			)
		);
		if ( ! $comment_id ) {
			return $this->error( __( 'The comment could not be saved.', 'smarto-smart-mcp' ) );
		}

		return $this->success(
			array(
				'comment_id' => (int) $comment_id,
				'post_id'    => $post_id,
				'parent'     => $parent_comment,
				'link'       => get_comment_link( (int) $comment_id ),
			)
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
		$action  = sanitize_key( (string) ( $arguments['action'] ?? '' ) );
		$content = (string) ( $arguments['content'] ?? '' );

		if ( 'create' === $action ) {
			$post = get_post( (int) ( $arguments['post_id'] ?? 0 ) );
			if ( ! $post || 'publish' !== $post->post_status ) {
				return $this->error( __( 'Comments can only be added to published content.', 'smarto-smart-mcp' ) );
			}
			return $this->insert( $post->ID, 0, $content, $user );
		}

		if ( 'reply' === $action ) {
			$parent_comment = get_comment( (int) ( $arguments['comment_id'] ?? 0 ) );
			if ( ! $parent_comment instanceof WP_Comment ) {
				return $this->error( __( 'Comment not found.', 'smarto-smart-mcp' ) );
			}
			return $this->insert( (int) $parent_comment->comment_post_ID, (int) $parent_comment->comment_ID, $content, $user );
		}

		if ( 'bulk_moderate' === $action ) {
			$status = sanitize_key( (string) ( $arguments['status'] ?? '' ) );
			if ( ! in_array( $status, self::BULK_STATUSES, true ) ) {
				return $this->error( __( 'Choose a status: approve, hold, spam or trash.', 'smarto-smart-mcp' ) );
			}
			$ids = array_slice( array_unique( array_filter( array_map( 'intval', (array) ( $arguments['comment_ids'] ?? array() ) ) ) ), 0, 100 );
			if ( ! $ids ) {
				return $this->error( __( 'Provide the comment IDs.', 'smarto-smart-mcp' ) );
			}

			$done   = array();
			$failed = array();
			foreach ( $ids as $id ) {
				if ( ! get_comment( $id ) || ! user_can( $user, 'edit_comment', $id ) ) {
					$failed[] = $id;
					continue;
				}
				$ok = match ( $status ) {
					'spam'  => wp_spam_comment( $id ),
					'trash' => wp_trash_comment( $id ),
					default => wp_set_comment_status( $id, $status ),
				};
				if ( $ok ) {
					$done[] = $id;
				} else {
					$failed[] = $id;
				}
			}

			return $this->success(
				array(
					'status'  => $status,
					'updated' => $done,
					'failed'  => $failed,
				)
			);
		}

		return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
	}
}
