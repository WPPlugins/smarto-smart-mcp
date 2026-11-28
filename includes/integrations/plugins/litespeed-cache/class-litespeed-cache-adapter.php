<?php
/**
 * LiteSpeed Cache: status and cache clearing.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uses LiteSpeed Cache's public purge calls. Purges go to the LiteSpeed
 * server or QUIC.cloud as a response header.
 */
class Litespeed_Cache_Adapter implements Cache_Adapter_Interface {

	/**
	 * Plugin name.
	 */
	public function label(): string {
		return 'LiteSpeed Cache';
	}

	/**
	 * What is cached and how.
	 *
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$conf   = static fn( $id ) => \LiteSpeed\Conf::cls()->conf( $id );
		$server = ( defined( 'LITESPEED_ALLOWED' ) && LITESPEED_ALLOWED ) || $conf( 'cdn-quic' );
		return array(
			'version'          => defined( 'LSCWP_V' ) ? LSCWP_V : '',
			'page_cache_works' => (bool) $server,
			'cache_enabled'    => (bool) $conf( 'cache' ),
			'guest_mode'       => (bool) $conf( 'guest' ),
			'object_cache'     => (bool) $conf( 'object' ),
			'note'             => $server ? '' : __( 'This server is not LiteSpeed and QUIC.cloud CDN is off, so pages are not cached here.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Cache types.
	 *
	 * @return array<string, string>
	 */
	public function types(): array {
		return array(
			'page'   => __( 'All cached pages', 'smarto-smart-mcp' ),
			'object' => __( 'Object cache', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Clear everything.
	 */
	public function clear_all(): string {
		\LiteSpeed\Purge::purge_all( 'Smart MCP' );
		$this->deliver();
		return __( 'all caches', 'smarto-smart-mcp' );
	}

	/**
	 * Clear one post.
	 *
	 * @param int $post_id Post id.
	 */
	public function clear_post( int $post_id ): bool {
		\LiteSpeed\Purge::cls()->purge_post( $post_id );
		$this->deliver();
		return true;
	}

	/**
	 * Clear URLs.
	 *
	 * @param string[] $urls URLs.
	 */
	public function clear_urls( array $urls ): bool {
		foreach ( $urls as $url ) {
			\LiteSpeed\Purge::cls()->purge_url( (string) wp_parse_url( $url, PHP_URL_PATH ), false, true );
		}
		$this->deliver();
		return true;
	}

	/**
	 * Clear one type.
	 *
	 * @param string $type Type.
	 * @return string|\WP_Error
	 */
	public function clear_type( string $type ) {
		if ( 'page' === $type ) {
			\LiteSpeed\Purge::purge_all_lscache();
			$this->deliver();
			return __( 'all cached pages', 'smarto-smart-mcp' );
		}
		if ( 'object' === $type ) {
			\LiteSpeed\Purge::purge_all_object( true );
			return __( 'object cache', 'smarto-smart-mcp' );
		}
		return new \WP_Error( 'type', __( 'Unknown type.', 'smarto-smart-mcp' ) );
	}

	/**
	 * Under WP-CLI LiteSpeed queues purges; send them now.
	 */
	private function deliver(): void {
		if ( defined( 'LITESPEED_CLI' ) && method_exists( '\LiteSpeed\Core', 'kick_purge_queue' ) ) {
			\LiteSpeed\Core::kick_purge_queue();
		}
	}
}
