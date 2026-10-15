<?php
/**
 * Create posts/pages.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Create a new post or page.
 */
class Post_Create_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'publish_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'post_create';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Create a new WordPress post or page.', 'smarto-smart-mcp' );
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
				'title'     => array(
					'type'        => 'string',
					'description' => __( 'Post title.', 'smarto-smart-mcp' ),
				),
				'content'   => array(
					'type'        => 'string',
					'description' => __( 'Post content (HTML or block markup).', 'smarto-smart-mcp' ),
				),
				'post_type' => array(
					'type'        => 'string',
					'enum'        => array( 'post', 'page' ),
					'description' => __( 'Post type.', 'smarto-smart-mcp' ),
				),
				'status'    => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish', 'pending' ),
					'description' => __( 'Post status.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'title' ),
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
		$post_id = wp_insert_post(
			array(
				'post_title'   => sanitize_text_field( (string) ( $arguments['title'] ?? '' ) ),
				'post_content' => wp_kses_post( (string) ( $arguments['content'] ?? '' ) ),
				'post_type'    => isset( $arguments['post_type'] ) && 'page' === $arguments['post_type'] ? 'page' : 'post',
				'post_status'  => isset( $arguments['status'] ) && in_array( $arguments['status'], array( 'draft', 'publish', 'pending' ), true ) ? $arguments['status'] : 'draft',
				'post_author'  => $user->ID,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $this->error( $post_id->get_error_message() );
		}

		return $this->success(
			array(
				'id'        => (int) $post_id,
				'edit_link' => get_edit_post_link( $post_id, 'raw' ),
			)
		);
	}
}
