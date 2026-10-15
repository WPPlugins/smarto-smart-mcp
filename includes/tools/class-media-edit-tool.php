<?php
/**
 * Edit media details.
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
 * Updates the title, alt text, caption and description of a Media Library
 * item, for example to fill in missing alt text for accessibility and SEO.
 */
class Media_Edit_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'upload_files';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'media_edit';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Update the title, alt text, caption or description of a Media Library item. Only the fields you pass are changed.', 'smarto-smart-mcp' );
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
					'description' => __( 'Media item ID.', 'smarto-smart-mcp' ),
				),
				'title'         => array(
					'type'        => 'string',
					'description' => __( 'New title.', 'smarto-smart-mcp' ),
				),
				'alt'           => array(
					'type'        => 'string',
					'description' => __( 'New alternative text (images).', 'smarto-smart-mcp' ),
				),
				'caption'       => array(
					'type'        => 'string',
					'description' => __( 'New caption.', 'smarto-smart-mcp' ),
				),
				'description'   => array(
					'type'        => 'string',
					'description' => __( 'New description.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'attachment_id' ),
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
		$attachment = Content_Access::editable_post( (int) ( $arguments['attachment_id'] ?? 0 ), $user );
		if ( is_string( $attachment ) ) {
			return $this->error( $attachment );
		}
		if ( 'attachment' !== $attachment->post_type ) {
			return $this->error( __( 'That ID is not a media item.', 'smarto-smart-mcp' ) );
		}

		$update = array( 'ID' => $attachment->ID );
		if ( isset( $arguments['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $arguments['title'] );
		}
		if ( isset( $arguments['caption'] ) ) {
			$update['post_excerpt'] = Content_Access::clean_html( (string) $arguments['caption'] );
		}
		if ( isset( $arguments['description'] ) ) {
			$update['post_content'] = Content_Access::clean_html( (string) $arguments['description'] );
		}

		$changed = array();
		if ( count( $update ) > 1 ) {
			$result = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $result ) ) {
				return $this->error( $result->get_error_message() );
			}
			$changed = array_keys( array_diff_key( $update, array( 'ID' => true ) ) );
		}
		if ( isset( $arguments['alt'] ) ) {
			update_post_meta( $attachment->ID, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( (string) $arguments['alt'] ) ) );
			$changed[] = 'alt';
		}
		if ( ! $changed ) {
			return $this->error( __( 'Pass at least one field to change.', 'smarto-smart-mcp' ) );
		}

		return $this->success(
			array(
				'attachment_id' => $attachment->ID,
				'changed'       => $changed,
				'title'         => get_the_title( $attachment->ID ),
				'alt'           => get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
			)
		);
	}
}
