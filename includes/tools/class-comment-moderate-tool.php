<?php
/**
 * Moderate comments.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Approve, unapprove, spam or trash a comment.
 */
class Comment_Moderate_Tool extends Abstract_Tool {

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
		return 'comment_moderate';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Moderate a WordPress comment: approve, unapprove, spam or trash.', 'smarto-smart-mcp' );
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
				'comment_id' => array(
					'type'        => 'integer',
					'description' => __( 'Comment ID.', 'smarto-smart-mcp' ),
				),
				'action'     => array(
					'type'        => 'string',
					'enum'        => array( 'approve', 'unapprove', 'spam', 'trash' ),
					'description' => __( 'Moderation action.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'comment_id', 'action' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user     Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$comment_id = (int) ( $arguments['comment_id'] ?? 0 );
		$action     = (string) ( $arguments['action'] ?? '' );

		if ( ! get_comment( $comment_id ) ) {
			return $this->error( __( 'Comment not found.', 'smarto-smart-mcp' ) );
		}

		$result = match ( $action ) {
			'approve'   => wp_set_comment_status( $comment_id, 'approve' ),
			'unapprove' => wp_set_comment_status( $comment_id, 'hold' ),
			'spam'      => wp_spam_comment( $comment_id ),
			'trash'     => wp_trash_comment( $comment_id ),
			default     => false,
		};

		if ( ! $result ) {
			return $this->error( __( 'Comment moderation failed.', 'smarto-smart-mcp' ) );
		}

		return $this->success(
			array(
				'comment_id' => $comment_id,
				'action'     => $action,
			)
		);
	}
}
