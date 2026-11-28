<?php
/**
 * WP Rocket: status and cache clearing.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uses WP Rocket's public rocket_clean_* functions.
 */
class Wp_Rocket_Adapter implements Cache_Adapter_Interface {

	/**
	 * Plugin name.
	 */
	public function label(): string {
		return 'WP Rocket';
	}

	/**
	 * What is cached and how.
	 *
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$options = (array) get_option( 'wp_rocket_settings', array() );
		$on      = array();
		foreach ( array( 'minify_css', 'minify_js', 'defer_all_js', 'delay_js', 'remove_unused_css', 'async_css', 'lazyload', 'lazyload_iframes', 'manual_preload', 'cache_mobile', 'cache_logged_user', 'cdn' ) as $key ) {
			if ( ! empty( $options[ $key ] ) ) {
				$on[] = $key;
			}
		}
		return array(
			'version'        => defined( 'WP_ROCKET_VERSION' ) ? WP_ROCKET_VERSION : '',
			'page_cache'     => defined( 'WP_CACHE' ) && WP_CACHE,
			'license_active' => function_exists( 'rocket_valid_key' ) && rocket_valid_key(),
			'turned_on'      => $on,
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
			'minify' => __( 'Minified CSS and JavaScript', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Clear everything.
	 */
	public function clear_all(): string {
		rocket_clean_domain();
		rocket_clean_minify();
		rocket_clean_cache_busting();
		do_action( 'rocket_purge_cache', 'all', 0, '', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Rocket's own hook, so its add-ons clear too.
		return __( 'all cached pages and minified files', 'smarto-smart-mcp' );
	}

	/**
	 * Clear one post.
	 *
	 * @param int $post_id Post id.
	 */
	public function clear_post( int $post_id ): bool {
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
		} else {
			rocket_clean_files( array( (string) get_permalink( $post_id ) ) );
		}
		return true;
	}

	/**
	 * Clear URLs.
	 *
	 * @param string[] $urls URLs.
	 */
	public function clear_urls( array $urls ): bool {
		$files = array();
		foreach ( $urls as $url ) {
			if ( trailingslashit( $url ) === trailingslashit( home_url() ) ) {
				rocket_clean_home();
			} else {
				$files[] = $url;
			}
		}
		if ( $files ) {
			rocket_clean_files( $files );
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
		if ( 'page' === $type ) {
			rocket_clean_domain();
			return __( 'all cached pages', 'smarto-smart-mcp' );
		}
		if ( 'minify' === $type ) {
			rocket_clean_minify();
			rocket_clean_cache_busting();
			return __( 'minified files', 'smarto-smart-mcp' );
		}
		return new \WP_Error( 'type', __( 'Unknown type.', 'smarto-smart-mcp' ) );
	}
}
