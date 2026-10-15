<?php
/**
 * Media delete tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Deletes an attachment from the media library (and its files).
 */
class Media_Delete_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'delete_posts';
		$this->risk       = self::RISK_MEDIUM;
		$this->internal   = true;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'media_delete';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Delete an attachment from the media library, including its files.', 'smarto-smart-mcp' );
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
				'attachment_id' => array(
					'type'        => 'integer',
					'description' => __( 'Attachment id to delete.', 'smarto-smart-mcp' ),
				),
				'force'         => array(
					'type'        => 'boolean',
					'description' => __( 'Whether to delete permanently instead of trashing.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'attachment_id' ),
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
		$id    = isset( $arguments['attachment_id'] ) ? (int) $arguments['attachment_id'] : 0;
		$force = ! empty( $arguments['force'] );

		if ( $id <= 0 ) {
			return $this->error( __( 'Provide an attachment id.', 'smarto-smart-mcp' ) );
		}

		$attachment = get_post( $id );

		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return $this->error( __( 'Attachment not found.', 'smarto-smart-mcp' ) );
		}

		$deleted = wp_delete_attachment( $id, $force );

		if ( false === $deleted ) {
			return $this->error( __( 'Could not delete the attachment.', 'smarto-smart-mcp' ) );
		}

		return $this->success(
			array(
				'attachment_id' => $id,
				'message'       => $force ? __( 'Attachment permanently deleted.', 'smarto-smart-mcp' ) : __( 'Attachment trashed.', 'smarto-smart-mcp' ),
			)
		);
	}
}
