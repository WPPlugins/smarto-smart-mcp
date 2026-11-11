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
		return __( 'Upload an image from a URL into the media library. Use a URL the user gave or one you know exists; do not guess file names. Pixabay page links work when a Pixabay key is saved. Returns the attachment id to use as featured_image_id or in post_sections insert_image.', 'smarto-smart-mcp' );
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
				'url'     => array(
					'type'        => 'string',
					'format'      => 'uri',
					'description' => __( 'URL of the image to upload.', 'smarto-smart-mcp' ),
				),
				'name'    => array(
					'type'        => 'string',
					'description' => __( 'Optional filename override.', 'smarto-smart-mcp' ),
				),
				'alt'     => array(
					'type'        => 'string',
					'description' => __( 'Alt text describing the image.', 'smarto-smart-mcp' ),
				),
				'caption' => array(
					'type'        => 'string',
					'description' => __( 'Caption, e.g. the photo credit from image_search.', 'smarto-smart-mcp' ),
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
	 * Download an image URL into the media library.
	 *
	 * @param string $url  Image URL.
	 * @param string $name Optional name.
	 * @return int|\WP_Error Attachment id.
	 */
	private function sideload( string $url, string $name ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '/\.(jpe?g|jpe|gif|png|webp|avif)$/i', $path ) ) {
			return media_sideload_image( $url, 0, null, 'id' );
		}
		// Image CDNs often serve URLs without a file extension, which media_sideload_image() refuses.
		return $this->sideload_without_extension( $url, $name );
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

		// A Pixabay page link: get the real image file through the Pixabay API.
		if ( preg_match( '#^https?://(?:www\.)?pixabay\.com/(?:[a-z]{2}/)?(?:photos|illustrations|vectors)/[^/]*?-?(\d+)/?#i', $url, $m ) ) {
			$image = Image_Search_Tool::pixabay_image( (int) $m[1] );
			if ( is_string( $image ) ) {
				return $this->error( $image );
			}
			$url = $image['url'];
			if ( empty( $arguments['caption'] ) ) {
				$arguments['caption'] = $image['caption'];
			}
		}

		$attachment_id = $this->sideload( $url, (string) ( $arguments['name'] ?? '' ) );

		// Wikimedia only serves its standard thumbnail sizes; fall back to the original file.
		if ( is_wp_error( $attachment_id ) && preg_match( '#^(https://upload\.wikimedia\.org/wikipedia/[^/]+)/thumb/(\w/\w\w/[^/]+)/[^/]+$#', $url, $m ) ) {
			$attachment_id = $this->sideload( $m[1] . '/' . $m[2], (string) ( $arguments['name'] ?? '' ) );
		}

		if ( is_wp_error( $attachment_id ) ) {
			return $this->error(
				sprintf(
					/* translators: %s: Error from the image server. */
					__( 'The image was not uploaded (%s). The URL may not exist or the server refused it. Try another real image URL, or ask the user for one or to pick an image from the media library. Do not say an image was added.', 'smarto-smart-mcp' ),
					$attachment_id->get_error_message()
				)
			);
		}

		if ( isset( $arguments['name'] ) && '' !== $arguments['name'] ) {
			wp_update_post(
				array(
					'ID'         => (int) $attachment_id,
					'post_title' => sanitize_text_field( (string) $arguments['name'] ),
				)
			);
		}

		if ( ! empty( $arguments['caption'] ) ) {
			wp_update_post(
				array(
					'ID'           => (int) $attachment_id,
					'post_excerpt' => sanitize_text_field( (string) $arguments['caption'] ),
				)
			);
		}
		if ( ! empty( $arguments['alt'] ) ) {
			update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $arguments['alt'] ) );
		}

		return $this->success(
			array(
				'id'  => (int) $attachment_id,
				'url' => wp_get_attachment_url( $attachment_id ),
			)
		);
	}
}
