<?php
/**
 * Autoloader for the SmartMCP\ namespace.
 *
 * Conventions:
 * - Class `SmartMCP\Sub\My_Class` lives at
 *   includes/sub/class-my-class.php
 * - Interface `SmartMCP\Sub\My_Interface` lives at
 *   includes/sub/interface-my.php
 * - Underscores in names become hyphens in the file name.
 *
 * @package SmartMCP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class ): void {
		// Only load classes in our namespace.
		if ( 0 !== strpos( $class, 'SmartMCP\\' ) ) {
			return;
		}

		$relative = substr( $class, strlen( 'SmartMCP\\' ) );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );

		$subdir = '';
		if ( ! empty( $parts ) ) {
			$subdir = strtolower( implode( '/', $parts ) ) . '/';
		}

		// Interface? Name ends with _Interface.
		if ( false !== strpos( $name, '_Interface' ) ) {
			$base_name = substr( $name, 0, -strlen( '_Interface' ) );
			$file_name = 'interface-' . strtolower( str_replace( '_', '-', $base_name ) ) . '.php';
		} else {
			$file_name = 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		}

		$path = SMART_MCP_PLUGIN_PATH . 'includes/' . $subdir . $file_name;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
