<?php
/**
 * W3 Total Cache: status and cache clearing.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uses W3 Total Cache's public w3tc_* flush functions.
 */
class W3_Total_Cache_Adapter implements Cache_Adapter_Interface {

	/**
	 * W3 Total Cache modules: config prefix => name.
	 *
	 * @return array<string, string>
	 */
	private function modules(): array {
		return array(
			'pgcache'      => __( 'Page cache', 'smarto-smart-mcp' ),
			'minify'       => __( 'Minify', 'smarto-smart-mcp' ),
			'dbcache'      => __( 'Database cache', 'smarto-smart-mcp' ),
			'objectcache'  => __( 'Object cache', 'smarto-smart-mcp' ),
			'browsercache' => __( 'Browser cache', 'smarto-smart-mcp' ),
			'cdn'          => __( 'CDN', 'smarto-smart-mcp' ),
			'cdnfsd'       => __( 'Full site CDN', 'smarto-smart-mcp' ),
			'varnish'      => __( 'Varnish', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Plugin name.
	 */
	public function label(): string {
		return 'W3 Total Cache';
	}

	/**
	 * What is cached and how.
	 *
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$config  = function_exists( 'w3tc_config' ) ? w3tc_config() : null;
		$modules = array();
		foreach ( $this->modules() as $key => $label ) {
			$on              = $config ? $config->get_boolean( $key . '.enabled' ) : false;
			$engine          = $config ? $config->get_string( $key . '.engine' ) : '';
			$modules[ $key ] = array(
				'label' => $label,
				'on'    => $on,
			) + ( $on && '' !== $engine ? array( 'method' => $engine ) : array() );
		}
		return array(
			'version' => defined( 'W3TC_VERSION' ) ? W3TC_VERSION : '',
			'modules' => $modules,
		);
	}

	/**
	 * Cache types.
	 *
	 * @return array<string, string>
	 */
	public function types(): array {
		return array(
			'page'     => __( 'All cached pages', 'smarto-smart-mcp' ),
			'minify'   => __( 'Minified CSS and JavaScript', 'smarto-smart-mcp' ),
			'database' => __( 'Database cache', 'smarto-smart-mcp' ),
			'object'   => __( 'Object cache', 'smarto-smart-mcp' ),
			'browser'  => __( 'Browser cache (new file versions for visitors)', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Clear everything.
	 */
	public function clear_all(): string {
		w3tc_flush_all();
		return __( 'all caches', 'smarto-smart-mcp' );
	}

	/**
	 * Clear one post.
	 *
	 * @param int $post_id Post id.
	 */
	public function clear_post( int $post_id ): bool {
		w3tc_flush_post( $post_id, true );
		return true;
	}

	/**
	 * Clear URLs.
	 *
	 * @param string[] $urls URLs.
	 */
	public function clear_urls( array $urls ): bool {
		foreach ( $urls as $url ) {
			w3tc_flush_url( $url );
		}
		return true;
	}

	/**
	 * Clear one type.
	 *
	 * @param string $type Type.
	 * @return string|\WP_Error
	 */
	public function clear_type( string $type ) {
		switch ( $type ) {
			case 'page':
				w3tc_flush_posts();
				return __( 'all cached pages', 'smarto-smart-mcp' );
			case 'minify':
				w3tc_minify_flush();
				return __( 'minified files', 'smarto-smart-mcp' );
			case 'database':
				w3tc_dbcache_flush();
				return __( 'database cache', 'smarto-smart-mcp' );
			case 'object':
				w3tc_objectcache_flush();
				return __( 'object cache', 'smarto-smart-mcp' );
			case 'browser':
				w3tc_browsercache_flush();
				return __( 'browser cache', 'smarto-smart-mcp' );
		}
		return new \WP_Error( 'type', __( 'Unknown type.', 'smarto-smart-mcp' ) );
	}
}
