<?php
/**
 * Elementor page settings storage.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes `_elementor_page_settings`, which Elementor stores as an
 * array. Versions 1.0.0 and 1.0.1 of this plugin saved it as a JSON string,
 * and Elementor then fails with "Controls_Stack::sanitize_settings():
 * Argument #1 ($settings) must be of type array, string given". The read
 * guard turns such a string back into an array the first time the page is
 * loaded, so affected pages repair themselves.
 */
final class Elementor_Page_Settings {

	/**
	 * Meta key.
	 */
	public const META = '_elementor_page_settings';

	/**
	 * Whether the guard is reading the raw value (prevents recursion).
	 *
	 * @var bool
	 */
	private static bool $reading = false;

	/**
	 * Hook the read guard.
	 */
	public static function register(): void {
		add_filter( 'get_post_metadata', array( self::class, 'guard' ), 10, 4 );
	}

	/**
	 * Return page settings stored as a string as an array, and repair the
	 * stored value when it is the JSON this plugin used to write.
	 *
	 * @param mixed  $value     Short-circuit value.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether a single value was requested.
	 * @return mixed
	 */
	public static function guard( $value, $object_id, $meta_key, $single ) {
		if ( self::META !== $meta_key || null !== $value || self::$reading ) {
			return $value;
		}

		self::$reading = true;
		$raw           = get_post_meta( (int) $object_id, self::META, true );
		self::$reading = false;

		if ( ! is_string( $raw ) || '' === $raw ) {
			return $value;
		}

		$decoded = json_decode( $raw, true );
		$fixed   = is_array( $decoded ) ? $decoded : array();
		if ( is_array( $decoded ) ) {
			self::update( (int) $object_id, $decoded );
		}

		return $single ? array( $fixed ) : array( $fixed );
	}

	/**
	 * The stored value and whether it is valid, without the guard.
	 *
	 * @param int $post_id Post ID.
	 * @return array{status: string, raw_type: string, settings: array<string, mixed>}
	 */
	public static function inspect( int $post_id ): array {
		self::$reading = true;
		$raw           = get_post_meta( $post_id, self::META, true );
		self::$reading = false;

		if ( '' === $raw || array() === $raw ) {
			return array(
				'status'   => 'empty',
				'raw_type' => gettype( $raw ),
				'settings' => array(),
			);
		}
		if ( is_array( $raw ) ) {
			return array(
				'status'   => 'ok',
				'raw_type' => 'array',
				'settings' => $raw,
			);
		}
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return array(
			'status'   => is_array( $decoded ) ? 'json_string' : 'malformed',
			'raw_type' => gettype( $raw ),
			'settings' => is_array( $decoded ) ? $decoded : array(),
		);
	}

	/**
	 * Page settings as an array.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public static function get( int $post_id ): array {
		$settings = get_post_meta( $post_id, self::META, true );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Save page settings as an array, the format Elementor expects.
	 *
	 * @param int                  $post_id  Post ID.
	 * @param array<string, mixed> $settings Settings.
	 */
	public static function update( int $post_id, array $settings ): bool {
		// The guard stays out of the way: update_post_meta() reads the old value itself.
		self::$reading = true;
		// update_post_meta() unslashes; wp_slash() keeps backslashes (CSS like content:'\2197') intact.
		update_post_meta( $post_id, self::META, wp_slash( $settings ) );
		wp_cache_delete( $post_id, 'post_meta' );
		$saved         = get_post_meta( $post_id, self::META, true );
		self::$reading = false;

		return is_array( $saved );
	}
}
