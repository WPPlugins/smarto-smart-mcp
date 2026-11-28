<?php
/**
 * Asset versions for CSS and JavaScript links.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the ?ver= value of the plugin's own files.
 */
final class Assets {

	/**
	 * Plugin version plus the file's last change time, so browsers and caches
	 * load a changed file even when the plugin version stays the same.
	 *
	 * @param string $path File path inside the plugin folder, such as assets/admin/admin.css.
	 */
	public static function version( string $path ): string {
		$changed = @filemtime( SMART_MCP_PLUGIN_PATH . ltrim( $path, '/' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing file falls back to the plugin version.
		return SMART_MCP_VERSION . ( $changed ? '.' . $changed : '' );
	}
}
