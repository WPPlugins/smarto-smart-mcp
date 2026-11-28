<?php
/**
 * Plugin integrations that bring their own tools, one folder per plugin.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads includes/integrations/plugins/<plugin>/integration.php manifests that
 * list tools (cache plugins use adapters instead, see Cache_Integrations).
 *
 * Manifest keys: label, constant (detection), tested_up_to, tools (file => class),
 * hooks (optional file loaded with the tools).
 */
final class Tool_Integrations {

	/**
	 * Manifests by folder name.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $all = null;

	/**
	 * Every integration folder's manifest that has tools.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$all ) {
			return self::$all;
		}
		self::$all = array();
		foreach ( (array) glob( __DIR__ . '/plugins/*/integration.php' ) as $file ) {
			$manifest = include $file;
			if ( is_array( $manifest ) && ! empty( $manifest['label'] ) && ! empty( $manifest['tools'] ) ) {
				$manifest['dir']                                    = dirname( (string) $file ) . '/';
				self::$all[ basename( dirname( (string) $file ) ) ] = $manifest;
			}
		}
		return self::$all;
	}

	/**
	 * Whether the plugin of a manifest is active.
	 *
	 * @param array<string, mixed> $manifest Manifest.
	 */
	private static function is_active( array $manifest ): bool {
		return ! empty( $manifest['constant'] ) && defined( $manifest['constant'] );
	}

	/**
	 * Tools of the integrated plugins that are active.
	 *
	 * @return \SmartMCP\Tools\Tool_Interface[]
	 */
	public static function tools(): array {
		$tools = array();
		foreach ( self::all() as $manifest ) {
			if ( ! self::is_active( $manifest ) ) {
				continue;
			}
			if ( ! empty( $manifest['hooks'] ) && is_readable( $manifest['dir'] . sanitize_file_name( (string) $manifest['hooks'] ) ) ) {
				require_once $manifest['dir'] . sanitize_file_name( (string) $manifest['hooks'] );
			}
			foreach ( (array) $manifest['tools'] as $file => $class ) {
				$path = $manifest['dir'] . sanitize_file_name( (string) $file );
				if ( ! class_exists( $class, false ) && is_readable( $path ) ) {
					require_once $path;
				}
				if ( class_exists( $class, false ) ) {
					$tool = new $class();
					if ( $tool instanceof \SmartMCP\Tools\Tool_Interface ) {
						$tools[] = $tool;
					}
				}
			}
		}
		return $tools;
	}

	/**
	 * Names of supported plugins that are not active (for the Tools page search).
	 *
	 * @return string[]
	 */
	public static function inactive_labels(): array {
		$labels = array();
		foreach ( self::all() as $manifest ) {
			if ( ! self::is_active( $manifest ) ) {
				$labels[] = (string) $manifest['label'];
			}
		}
		return $labels;
	}
}
