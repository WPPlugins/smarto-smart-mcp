<?php
/**
 * Model list cache.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use SmartMCP\Ai\Provider_Factory;

/**
 * Caches per-provider model lists in a transient so admin pages can render
 * model dropdowns without hitting the provider API on every page load.
 */
class Model_Cache {

	/**
	 * Transient TTL.
	 */
	private const TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Transient key for a provider.
	 *
	 * @param string $provider_id Provider id.
	 * @return string
	 */
	private static function key( string $provider_id ): string {
		return 'smartmcp_models_' . $provider_id;
	}

	/**
	 * Get cached models for a provider, fetching + caching on miss.
	 *
	 * @param string $provider_id Provider id.
	 * @param bool   $refresh     Force a refetch.
	 * @return array<int, string>
	 */
	public static function get_models( string $provider_id, bool $refresh = false ): array {
		$provider_id = sanitize_key( $provider_id );
		$key         = self::key( $provider_id );

		if ( ! $refresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$provider = Provider_Factory::create( $provider_id );

		if ( is_wp_error( $provider ) ) {
			return array();
		}

		$models = $provider->list_models();

		if ( ! empty( $models ) ) {
			set_transient( $key, $models, self::TTL );
		}

		return $models;
	}

	/**
	 * Model ids already cached for a provider, without calling the provider.
	 *
	 * @param string $provider_id Provider id.
	 * @return string[]
	 */
	public static function cached_ids( string $provider_id ): array {
		$cached = get_transient( self::key( sanitize_key( $provider_id ) ) );
		if ( ! is_array( $cached ) ) {
			return array();
		}
		$ids = array();
		foreach ( $cached as $model ) {
			$id = is_array( $model ) ? (string) ( $model['id'] ?? '' ) : (string) $model;
			if ( '' !== $id ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Delete the cached model list for a provider.
	 *
	 * @param string $provider_id Provider id.
	 */
	public static function clear( string $provider_id ): void {
		delete_transient( self::key( sanitize_key( $provider_id ) ) );
	}
}
