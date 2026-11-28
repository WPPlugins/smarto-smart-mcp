<?php
/**
 * Cache plugin adapter.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One cache plugin's status and cache clearing, through that plugin's own
 * public functions. Adapters never change the plugin's settings.
 */
interface Cache_Adapter_Interface {

	/**
	 * Plugin name.
	 */
	public function label(): string;

	/**
	 * What is cached and how, read only.
	 *
	 * @return array<string, mixed>
	 */
	public function status(): array;

	/**
	 * Cache types this plugin can clear one by one: key => description.
	 *
	 * @return array<string, string>
	 */
	public function types(): array;

	/**
	 * Clear everything.
	 *
	 * @return string What was cleared.
	 */
	public function clear_all(): string;

	/**
	 * Clear one post or page (and what the plugin clears with it).
	 *
	 * @param int $post_id Post id.
	 */
	public function clear_post( int $post_id ): bool;

	/**
	 * Clear URLs of this site.
	 *
	 * @param string[] $urls Full URLs.
	 */
	public function clear_urls( array $urls ): bool;

	/**
	 * Clear one cache type from types().
	 *
	 * @param string $type Type.
	 * @return string|\WP_Error What was cleared.
	 */
	public function clear_type( string $type );
}
