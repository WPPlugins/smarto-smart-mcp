<?php
/**
 * REST controller for file upload endpoint.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Tools\Upload_Link_Tool;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Handles the signed upload URL endpoint — receives PUT requests with
 * raw file data and saves them to the uploads directory.
 */
class Rest_Upload_Controller extends Rest_Base {

	/**
	 * Register the upload route.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/upload',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'upload' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * PUT /upload — receive a file via signed upload URL.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function upload( WP_REST_Request $request ): WP_REST_Response {
		$nonce = $request->get_param( 'smartmcp_upload' );

		if ( ! $nonce ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'Missing upload token.', 'smarto-smart-mcp' ) ),
				400
			);
		}

		// Verify nonce.
		if ( ! wp_verify_nonce( $request->get_param( '_wpnonce' ), 'smartmcp_upload_' . $nonce ) ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'Invalid nonce.', 'smarto-smart-mcp' ) ),
				403
			);
		}

		// Consume the token.
		$payload = Upload_Link_Tool::consume_token( $nonce );

		if ( ! $payload ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'Invalid or expired upload token.', 'smarto-smart-mcp' ) ),
				403
			);
		}

		// Defense in depth: only accept non-executable file types.
		if ( empty( $payload['filename'] ) || ! Upload_Link_Tool::is_allowed_filename( (string) $payload['filename'] ) ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'File type not allowed.', 'smarto-smart-mcp' ) ),
				415
			);
		}

		// Get the file data from the request body.
		$body = $request->get_body();

		if ( empty( $body ) ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'No file data received.', 'smarto-smart-mcp' ) ),
				400
			);
		}

		// The path is HMAC-signed at link-creation time, but validate again here so
		// a tampered or unexpected payload can never escape the Smart MCP folder.
		$path = (string) ( $payload['path'] ?? '' );

		if (
			'' === $path
			|| 0 !== strpos( $path, 'smartmcp/' )
			|| false !== strpos( $path, '..' )
			|| false !== strpos( $path, '\\' )
		) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'Invalid upload path.', 'smarto-smart-mcp' ) ),
				400
			);
		}

		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . dirname( $path );

		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		$dest = trailingslashit( $uploads['basedir'] ) . $path;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $dest, $body );

		if ( false === $written ) {
			return new WP_REST_Response(
				array( 'success' => false, 'message' => __( 'Could not write file.', 'smarto-smart-mcp' ) ),
				500
			);
		}

		// If it's an image, generate attachment metadata.
		$filetype = wp_check_filetype( $payload['filename'] );
		$attachment_id = 0;

		if ( ! empty( $filetype['type'] ) && 0 === strpos( $filetype['type'], 'image/' ) ) {
			$attachment = array(
				'post_title'     => sanitize_file_name( $payload['filename'] ),
				'post_mime_type' => $filetype['type'],
				'post_content'   => '',
				'post_status'    => 'inherit',
			);

			$attachment_id = wp_insert_attachment( $attachment, $dest );
			if ( $attachment_id && ! is_wp_error( $attachment_id ) ) {
				if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
					require_once ABSPATH . 'wp-admin/includes/image.php';
				}
				wp_generate_attachment_metadata( $attachment_id, $dest );
				wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $dest ) );
			}
		}

		return new WP_REST_Response(
			array(
				'success'       => true,
				'path'          => $payload['path'],
				'bytes'         => $written,
				'attachment_id' => $attachment_id,
				'url'           => trailingslashit( $uploads['baseurl'] ) . $payload['path'],
			),
			200
		);
	}
}