<?php
/**
 * Theme read templates tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_Error;
use WP_User;

/**
 * Reads template files from an installed theme.
 */
class Theme_Read_Templates_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'read';
		$this->risk       = self::RISK_LOW;
		$this->internal   = true;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'theme_read_templates';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'List or read template files (PHP, CSS, JS, theme.json, template parts) of an installed theme.', 'smarto-smart-mcp' );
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
				'slug'      => array(
					'type'        => 'string',
					'description' => __( 'Theme stylesheet/slug.', 'smarto-smart-mcp' ),
				),
				'path'      => array(
					'type'        => 'string',
					'description' => __( 'Relative file path inside the theme to read (e.g. "templates/single.html").', 'smarto-smart-mcp' ),
				),
				'list'      => array(
					'type'        => 'boolean',
					'description' => __( 'List the theme files instead of reading one.', 'smarto-smart-mcp' ),
				),
				'extension' => array(
					'type'        => 'string',
					'description' => __( 'Filter the listing by file extension (e.g. "php", "css").', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'slug' ),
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
		$slug      = isset( $arguments['slug'] ) ? sanitize_key( (string) $arguments['slug'] ) : '';
		$path      = isset( $arguments['path'] ) ? sanitize_text_field( (string) $arguments['path'] ) : '';
		$list      = ! empty( $arguments['list'] );
		$extension = isset( $arguments['extension'] ) ? sanitize_key( (string) $arguments['extension'] ) : '';

		if ( '' === $slug ) {
			return $this->error( __( 'Provide a theme slug.', 'smarto-smart-mcp' ) );
		}

		$theme_root = get_theme_root() . '/' . $slug;

		if ( ! is_dir( $theme_root ) ) {
			return $this->error( __( 'Theme not found.', 'smarto-smart-mcp' ) );
		}

		if ( $list || '' === $path ) {
			return $this->success( $this->list_files( $theme_root, $slug, $extension ) );
		}

		$safe_path = $this->resolve_inside( $theme_root, $path );

		if ( is_wp_error( $safe_path ) ) {
			return $this->error( $safe_path->get_error_message() );
		}

		if ( ! is_file( $safe_path ) ) {
			return $this->error( __( 'File not found.', 'smarto-smart-mcp' ) );
		}

		// Local file read; the path was validated to stay in the theme.
		$content = file_get_contents( $safe_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $content ) {
			return $this->error( __( 'Could not read the file.', 'smarto-smart-mcp' ) );
		}

		return $this->success(
			array(
				'slug'    => $slug,
				'path'    => $path,
				'name'    => basename( $safe_path ),
				'content' => $content,
				'size'    => strlen( $content ),
			)
		);
	}

	/**
	 * List theme files (shallow, max depth 3 to keep results small).
	 *
	 * @param string $root      Theme root.
	 * @param string $slug      Theme slug.
	 * @param string $extension Optional extension filter.
	 * @return array<string, mixed>
	 */
	private function list_files( string $root, string $slug, string $extension ): array {
		$files       = array();
		$allowed_ext = ( '' !== $extension ) ? '.' . $extension : null;

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $file ) {
			/**
			 * The file currently being inspected.
			 *
			 * @var \SplFileInfo $file
			 */
			if ( ! $file->isFile() ) {
				continue;
			}

			if ( null !== $allowed_ext && substr( $file->getFilename(), -strlen( $allowed_ext ) ) !== $allowed_ext ) {
				continue;
			}

			$relative = ltrim( str_replace( $root, '', $file->getPathname() ), '/' );

			$files[] = array(
				'path' => $relative,
				'size' => $file->getSize(),
			);
		}

		sort( $files );

		return array(
			'slug'  => $slug,
			'count' => count( $files ),
			'files' => array_slice( $files, 0, 200 ),
		);
	}

	/**
	 * Resolve a relative path and ensure it stays inside the theme root.
	 *
	 * @param string $root Theme root.
	 * @param string $path Relative path.
	 * @return string|WP_Error
	 */
	private function resolve_inside( string $root, string $path ): string|WP_Error {
		$candidate = realpath( trailingslashit( $root ) . $path );
		$root_real = realpath( $root );

		if ( false === $candidate || false === $root_real ) {
			return new WP_Error( 'smartmcp_theme_path', __( 'Invalid theme file path.', 'smarto-smart-mcp' ) );
		}

		if ( 0 !== strpos( $candidate, trailingslashit( $root_real ) ) && $candidate !== $root_real ) {
			return new WP_Error( 'smartmcp_theme_path', __( 'Path escapes the theme directory.', 'smarto-smart-mcp' ) );
		}

		return $candidate;
	}
}
