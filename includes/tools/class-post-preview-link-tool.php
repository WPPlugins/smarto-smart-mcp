<?php
/**
 * Preview links for drafts and scheduled content.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the preview link of a post, so a draft can be checked before it
 * is published. The link only works for logged-in users who may edit it.
 */
class Post_Preview_Link_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'post_preview_link';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Get the preview link of a draft, pending or scheduled post or page, and its public link once published. Preview links open for logged-in users who can edit the item.', 'smarto-smart-mcp' );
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
				'post_id' => array(
					'type'        => 'integer',
					'description' => __( 'Post ID.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'post_id' ),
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
		$post = Content_Access::editable_post( (int) ( $arguments['post_id'] ?? 0 ), $user );
		if ( is_string( $post ) ) {
			return $this->error( $post );
		}

		return $this->success(
			array(
				'post_id'      => $post->ID,
				'status'       => $post->post_status,
				'preview_link' => Content_Access::site_scheme( (string) get_preview_post_link( $post ) ),
				'public_link'  => 'publish' === $post->post_status ? get_permalink( $post ) : null,
				'edit_link'    => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
			)
		);
	}
}
