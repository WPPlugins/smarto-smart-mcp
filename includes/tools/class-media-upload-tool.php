<?php
/**
 * Upload media from a URL.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Upload an image from an external URL into the media library.
 */
class Media_Upload_Tool extends Abstract_Tool {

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
		return 'media_upload';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Upload an image from a URL into the media library.', 'smarto-smart-mcp' );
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
				'url'  => array(
					'type'        => 'string',
					'format'      => 'uri',
					'description' => __( 'URL of the image to upload.', 'smarto-smart-mcp' ),
				),
				'name' => array(
					'type'        => 'string',
					'description' => __( 'Optional filename override.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'url' ),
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
		$url = esc_url_raw( (string) ( $arguments['url'] ?? '' ) );

		if ( '' === $url ) {
			return $this->error( __( 'A valid URL is required.', 'smarto-smart-mcp' ) );
		}

		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$attachment_id = media_sideload_image( $url, 0, null, 'id' );

		if ( is_wp_error( $attachment_id ) ) {
			return $this->error( $attachment_id->get_error_message() );
		}

		if ( isset( $arguments['name'] ) && '' !== $arguments['name'] ) {
			wp_update_post(
				array(
					'ID'         => (int) $attachment_id,
					'post_title' => sanitize_text_field( (string) $arguments['name'] ),
				)
			);
		}

		return $this->success(
			array(
				'id'  => (int) $attachment_id,
				'url' => wp_get_attachment_url( $attachment_id ),
			)
		);
	}
}
