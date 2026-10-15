<?php
/**
 * Upload link tool — generate signed temporary upload URLs.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Create a signed temporary upload URL that the AI can use to upload
 * files (images, documents, etc.) to the media library or a specific
 * directory. The URL is time-limited and HMAC-signed. Only safe,
 * non-executable file types are accepted.
 */
class Upload_Link_Tool extends Abstract_Tool {

	/**
	 * File extensions accepted for upload. Executable or scriptable types
	 * (php, js, html, svg, etc.) are intentionally excluded, and archives
	 * are excluded from the free plugin because they may contain executable
	 * code. Pro can re-enable archives through the
	 * `smartmcp_allowed_upload_extensions` filter.
	 */
	private const ALLOWED_EXTENSIONS = array(
		'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif',
		'pdf', 'txt', 'csv', 'rtf',
		'mp3', 'mp4', 'mov', 'webm',
		'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'upload_files';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Whether a filename has an allowed, non-executable extension.
	 *
	 * @param string $filename Filename.
	 * @return bool True when the extension is allowed.
	 */
	public static function is_allowed_filename( string $filename ): bool {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

		/**
		 * Filters the extensions accepted by the upload endpoint.
		 *
		 * @param string[] $extensions Allowed file extensions.
		 */
		$allowed = apply_filters( 'smartmcp_allowed_upload_extensions', self::ALLOWED_EXTENSIONS );

		return in_array( $ext, $allowed, true );
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'upload_link';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Create a signed temporary upload URL. The AI can use this URL to upload files (images, documents, etc.) to the WordPress media library or a specific directory.', 'smarto-smart-mcp' );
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
				'filename' => array(
					'type'        => 'string',
					'description' => __( 'Desired filename (e.g. "hero-image.jpg").', 'smarto-smart-mcp' ),
				),
				'duration' => array(
					'type'        => 'integer',
					'description' => __( 'URL validity in seconds (30-3600, default 300).', 'smarto-smart-mcp' ),
				),
				'subdir' => array(
					'type'        => 'string',
					'description' => __( 'Subdirectory within the Smart MCP uploads folder (e.g. "2025/01"). Empty for current year/month.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'filename' ),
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
		$filename = isset( $arguments['filename'] ) ? sanitize_file_name( (string) $arguments['filename'] ) : '';
		$duration = isset( $arguments['duration'] ) ? max( 30, min( 3600, (int) $arguments['duration'] ) ) : 300;
		$subdir   = isset( $arguments['subdir'] ) ? sanitize_text_field( (string) $arguments['subdir'] ) : '';

		if ( '' === $filename ) {
			return $this->error( __( 'Provide a filename.', 'smarto-smart-mcp' ) );
		}

		if ( ! self::is_allowed_filename( $filename ) ) {
			return $this->error( __( 'This file type is not allowed. Upload an image, document or media file only.', 'smarto-smart-mcp' ) );
		}

		// Constrain uploads to a plugin-specific subdirectory inside the uploads
		// folder. Strip anything except safe path segments, then reject traversal.
		$subdir = preg_replace( '/[^a-zA-Z0-9\-\/]/', '', $subdir );
		$subdir = trim( $subdir, '/' );

		if ( '' === $subdir ) {
			$subdir = gmdate( 'Y/m' );
		} elseif ( false !== strpos( $subdir, '..' ) ) {
			return $this->error( __( 'Invalid upload subdirectory.', 'smarto-smart-mcp' ) );
		}

		$upload_path = 'smartmcp/' . $subdir . '/' . $filename;

		// Build the payload.
		$payload = array(
			'filename'   => $filename,
			'path'       => $upload_path,
			'user_id'    => $user->ID,
			'expires'    => time() + $duration,
			'nonce'      => wp_generate_password( 16, false ),
		);

		// Sign the payload.
		$signature = hash_hmac( 'sha256', wp_json_encode( $payload ), wp_salt( 'auth' ) );
		$payload['signature'] = $signature;

		// Store the upload token.
		$tokens = get_user_meta( $user->ID, 'smartmcp_upload_tokens', true );
		if ( ! is_array( $tokens ) ) {
			$tokens = array();
		}
		$tokens[ $payload['nonce'] ] = $payload;
		update_user_meta( $user->ID, 'smartmcp_upload_tokens', $tokens );

		// Build the upload URL.
		$upload_url = add_query_arg(
			array(
				'smartmcp_upload' => $payload['nonce'],
				'_wpnonce'        => wp_create_nonce( 'smartmcp_upload_' . $payload['nonce'] ),
			),
			rest_url( 'smart-mcp/v1/upload' )
		);

		return $this->success(
			array(
				'url'          => $upload_url,
				'filename'     => $filename,
				'path'         => $upload_path,
				'duration'     => $duration,
				'expires_at'   => gmdate( 'Y-m-d H:i:s', time() + $duration ),
				'method'       => 'PUT',
				'headers'      => array(
					'Content-Type' => 'application/octet-stream',
				),
				'message'      => __( 'Upload URL generated. Use PUT request with raw file body.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Validate and consume an upload token.
	 *
	 * @param string $nonce Token nonce.
	 * @return array<string, mixed>|null Decoded payload or null.
	 */
	public static function consume_token( string $nonce ): ?array {
		$users = get_users(
			array(
				'meta_key'   => 'smartmcp_upload_tokens', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'number'     => 100,
				'fields'     => array( 'ID' ),
			)
		);

		foreach ( $users as $user ) {
			$tokens = get_user_meta( $user->ID, 'smartmcp_upload_tokens', true );
			if ( ! is_array( $tokens ) || ! isset( $tokens[ $nonce ] ) ) {
				continue;
			}

			$payload = $tokens[ $nonce ];

			// Remove the token (one-time use).
			unset( $tokens[ $nonce ] );
			update_user_meta( $user->ID, 'smartmcp_upload_tokens', $tokens );

			// Check expiry.
			if ( $payload['expires'] < time() ) {
				return null;
			}

			// Verify signature.
			$sig = $payload['signature'];
			unset( $payload['signature'] );
			$expected = hash_hmac( 'sha256', wp_json_encode( $payload ), wp_salt( 'auth' ) );

			if ( ! hash_equals( $expected, $sig ) ) {
				return null;
			}

			$payload['signature'] = $sig;

			return $payload;
		}

		return null;
	}
}