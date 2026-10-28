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
	 * Download an image whose URL has no file extension and add it to the
	 * media library, naming the file after its real image type.
	 *
	 * @param string $url  Image URL.
	 * @param string $name Optional name.
	 * @return int|\WP_Error Attachment id.
	 */
	private function sideload_without_extension( string $url, string $name ) {
		$tmp = download_url( $url );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$mime = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $tmp ) : '';
		$exts = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
		);
		if ( ! isset( $exts[ $mime ] ) ) {
			wp_delete_file( $tmp );
			return new \WP_Error( 'smartmcp_media', __( 'The URL is not a JPEG, PNG, GIF, WebP or AVIF image.', 'smarto-smart-mcp' ) );
		}
		$base = sanitize_file_name( preg_replace( '/\.[a-z0-9]+$/i', '', '' !== $name ? $name : (string) basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
		$id   = media_handle_sideload(
			array(
				'name'     => ( '' !== $base ? $base : 'image' ) . '.' . $exts[ $mime ],
				'tmp_name' => $tmp,
			),
			0
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
		}
		return $id;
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

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '/\.(jpe?g|jpe|gif|png|webp|avif)$/i', $path ) ) {
			$attachment_id = media_sideload_image( $url, 0, null, 'id' );
		} else {
			// Image CDNs often serve URLs without a file extension, which media_sideload_image() refuses.
			$attachment_id = $this->sideload_without_extension( $url, (string) ( $arguments['name'] ?? '' ) );
		}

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
