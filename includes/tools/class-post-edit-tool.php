<?php
/**
 * Edit posts/pages.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Update the title, content or status of an existing post.
 */
class Post_Edit_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'post_edit';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Edit an existing WordPress post or page.', 'smarto-smart-mcp' );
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
				'id'      => array(
					'type'        => 'integer',
					'description' => __( 'Post ID.', 'smarto-smart-mcp' ),
				),
				'title'   => array(
					'type'        => 'string',
					'description' => __( 'New title.', 'smarto-smart-mcp' ),
				),
				'content' => array(
					'type'        => 'string',
					'description' => __( 'New content.', 'smarto-smart-mcp' ),
				),
				'status'  => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish', 'pending' ),
					'description' => __( 'New status.', 'smarto-smart-mcp' ),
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

		$post_data = array( 'ID' => $post_id );

		if ( isset( $arguments['title'] ) ) {
			$post_data['post_title'] = sanitize_text_field( (string) $arguments['title'] );
		}

		if ( isset( $arguments['content'] ) ) {
			$post_data['post_content'] = wp_kses_post( (string) $arguments['content'] );
		}

		if ( isset( $arguments['status'] ) && in_array( $arguments['status'], array( 'draft', 'publish', 'pending' ), true ) ) {
			$post_data['post_status'] = $arguments['status'];
		}

		$updated = wp_update_post( $post_data, true );

		if ( is_wp_error( $updated ) ) {
			return $this->error( $updated->get_error_message() );
		}

		return $this->success(
			array(
				'id'        => $post_id,
				'edit_link' => get_edit_post_link( $post_id, 'raw' ),
			)
		);
	}
}
