<?php
/**
 * Cache plugin integrations, one folder per plugin.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads includes/integrations/plugins/<plugin>/integration.php. Each folder holds
 * one cache plugin's manifest and adapter, so a big update of that plugin is
 * handled in one place.
 *
 * Manifest keys: label, constant (detection), tested_up_to, adapter (file => class).
 */
final class Cache_Integrations {

	/**
	 * Manifests by folder name.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $all = null;

	/**
	 * Adapters of active plugins.
	 *
	 * @var array<string, Cache_Adapter_Interface>|null
	 */
	private static ?array $active = null;

	/**
	 * Every integration folder's manifest.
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
			if ( is_array( $manifest ) && ! empty( $manifest['label'] ) && ! empty( $manifest['adapter'] ) ) {
				$manifest['dir']                                    = dirname( (string) $file ) . '/';
				self::$all[ basename( dirname( (string) $file ) ) ] = $manifest;
			}
		}
		return self::$all;
	}

	/**
	 * Adapters for the cache plugins active on this site.
	 *
	 * @return array<string, Cache_Adapter_Interface>
	 */
	public static function active(): array {
		if ( null !== self::$active ) {
			return self::$active;
		}
		self::$active = array();
		foreach ( self::all() as $id => $manifest ) {
			if ( empty( $manifest['constant'] ) || ! defined( $manifest['constant'] ) ) {
				continue;
			}
			foreach ( (array) $manifest['adapter'] as $file => $class ) {
				$path = $manifest['dir'] . sanitize_file_name( (string) $file );
				if ( ! class_exists( $class, false ) && is_readable( $path ) ) {
					require_once $path;
				}
				if ( class_exists( $class, false ) ) {
					$adapter = new $class();
					if ( $adapter instanceof Cache_Adapter_Interface ) {
						self::$active[ $id ] = $adapter;
					}
				}
			}
		}
		return self::$active;
	}

	/**
	 * Names of supported cache plugins that are not active (for the Tools page search).
	 *
	 * @return string[]
	 */
	public static function inactive_labels(): array {
		return array_values( array_map( static fn( $m ) => (string) $m['label'], array_diff_key( self::all(), self::active() ) ) );
	}

	/**
	 * Tools to register: the cache tool when a supported cache plugin is active.
	 *
	 * @return \SmartMCP\Tools\Tool_Interface[]
	 */
	public static function tools(): array {
		return self::active() ? array( new Site_Cache_Tool() ) : array();
	}

	/**
	 * Clear the cache of posts a tool just changed, so visitors see the change at once.
	 *
	 * @param int[] $post_ids Post ids.
	 * @return string[] Plugin names that cleared.
	 */
	public static function clear_posts( array $post_ids ): array {
		$adapters = self::active();
		/**
		 * Whether Smart MCP clears the page cache of posts its tools changed.
		 *
		 * @param bool  $clear    Default true.
		 * @param int[] $post_ids Changed posts.
		 */
		if ( ! $adapters || ! apply_filters( 'smartmcp_auto_clear_cache', true, $post_ids ) ) {
			return array();
		}
		$ids = array_values(
			array_filter(
				array_map( 'absint', $post_ids ),
				static function ( $id ) {
					$type = get_post_type( $id );
					return $type && is_post_type_viewable( $type ) && 'publish' === get_post_status( $id );
				}
			)
		);
		if ( ! $ids ) {
			return array();
		}
		$done = array();
		foreach ( $adapters as $adapter ) {
			foreach ( array_slice( $ids, 0, 20 ) as $id ) {
				try {
					$adapter->clear_post( $id );
				} catch ( \Throwable $e ) {
					continue 2;
				}
			}
			$done[] = $adapter->label();
		}
		return $done;
	}
}
