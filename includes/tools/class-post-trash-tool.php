<?php
/**
 * Trash posts/pages.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Move a post or page to the trash.
 */
class Post_Trash_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'delete_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'post_trash';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Move a WordPress post or page to the trash.', 'smarto-smart-mcp' );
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
				'id' => array(
					'type'        => 'integer',
					'description' => __( 'Post ID.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'id' ),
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
		$post_id = (int) ( $arguments['id'] ?? 0 );
		$post    = get_post( $post_id );

		if ( ! $post ) {
			return $this->error( __( 'Post not found.', 'smarto-smart-mcp' ) );
		}

		$trashed = wp_trash_post( $post_id );

		if ( ! $trashed ) {
			return $this->error( __( 'Could not trash the post.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array( 'id' => $post_id ) );
	}
}
