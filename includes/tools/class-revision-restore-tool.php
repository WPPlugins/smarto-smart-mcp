<?php
/**
 * Restore a post revision.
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
 * Restores a post or page to an earlier revision. WordPress first saves the
 * current version as a new revision, so the restore itself can be undone.
 */
class Revision_Restore_Tool extends Abstract_Tool {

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
		return 'revision_restore';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Restore a post or page to an earlier revision. The current version is kept as a revision, so this can be undone.', 'smarto-smart-mcp' );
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
				'revision_id' => array(
					'type'        => 'integer',
					'description' => __( 'Revision ID to restore (from revision_read).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'revision_id' ),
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
		$revision = Revision_Read_Tool::editable_revision( (int) ( $arguments['revision_id'] ?? 0 ), $user );
		if ( is_string( $revision ) ) {
			return $this->error( $revision );
		}

		$restored = wp_restore_post_revision( $revision->ID );
		if ( ! $restored || is_wp_error( $restored ) ) {
			return $this->error( __( 'The revision could not be restored.', 'smarto-smart-mcp' ) );
		}

		return $this->success(
			array(
				'post_id'     => (int) $revision->post_parent,
				'revision_id' => $revision->ID,
				'message'     => __( 'Revision restored. The previous version was saved as a new revision.', 'smarto-smart-mcp' ),
			)
		);
	}
}
