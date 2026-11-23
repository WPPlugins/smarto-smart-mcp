<?php
/**
 * Sanitizes Elementor data written by AI tools.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use SmartMCP\Tools\Tool_Runner;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Smart MCP never stores arbitrary code. Whenever a tool writes Elementor
 * page data or page settings, this removes HTML and code widgets, custom
 * CSS, custom JS and custom attributes, filters markup with the post
 * content rules and drops unsafe link protocols.
 *
 * It hooks WordPress's meta sanitizing, so it covers every write path, and
 * only acts while one of this plugin's own tools is running: changes a
 * person makes in the Elementor editor, and tools from extensions such as
 * Smart MCP Pro, are left alone.
 */
final class Elementor_Sanitizer {

	/**
	 * Widgets that output raw markup or code.
	 */
	private const BLOCKED_WIDGETS = array( 'html', 'e-html' );

	/**
	 * Settings that hold code or raw attributes.
	 */
	private const BLOCKED_KEYS = array( 'custom_css', 'custom_js', 'custom_attributes', '_attributes', 'scroll_snap_custom_css' );

	/**
	 * Set while existing content is copied or restored, not written by the AI.
	 *
	 * @var bool
	 */
	private static bool $paused = false;

	/**
	 * HTML and code widgets already saved on the page being written: id => hash.
	 *
	 * @var array<string, string>
	 */
	private static array $kept = array();

	/**
	 * Ids of those widgets that are still unchanged in the data being filtered.
	 *
	 * @var array<string, true>
	 */
	private static array $unchanged = array();

	/**
	 * Run a write that may carry HTML or code widgets the page already had. Those
	 * stay when unchanged; anything else is removed as before.
	 *
	 * @param array<string, string> $kept     Saved widgets: id => hash.
	 * @param callable              $callback Callback.
	 * @return mixed
	 */
	public static function keeping( array $kept, callable $callback ) {
		$was        = self::$kept;
		self::$kept = $kept;
		try {
			return $callback();
		} finally {
			self::$kept = $was;
		}
	}

	/**
	 * Run a copy or restore of existing content without filtering it.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function without( callable $callback ) {
		$was          = self::$paused;
		self::$paused = true;
		try {
			return $callback();
		} finally {
			self::$paused = $was;
		}
	}

	/**
	 * Whether AI writes are being filtered right now.
	 */
	private static function active(): bool {
		return ! self::$paused && ! Change_Tracker::is_restoring() && Tool_Runner::is_running_core();
	}

	/**
	 * Hook the meta filters.
	 */
	public static function register(): void {
		add_filter( 'sanitize_post_meta__elementor_data', array( self::class, 'filter_data' ) );
		add_filter( 'sanitize_post_meta__elementor_page_settings', array( self::class, 'filter_settings' ) );
		add_action( 'wp_loaded', array( self::class, 'register_for_post_types' ) );
		add_action( 'updated_post_meta', array( self::class, 'refresh_styles' ), 10, 3 );
		add_action( 'added_post_meta', array( self::class, 'refresh_styles' ), 10, 3 );
	}

	/**
	 * Elementor 4 caches each page's element styles separately from its
	 * classic CSS. Ask Elementor to rebuild them after the page data changes.
	 *
	 * @param int    $meta_id  Meta id.
	 * @param int    $post_id  Post id.
	 * @param string $meta_key Meta key.
	 */
	public static function refresh_styles( $meta_id, $post_id, $meta_key ): void {
		if ( '_elementor_data' === $meta_key && did_action( 'elementor/loaded' ) ) {
			do_action( 'elementor/atomic-widgets/styles/clear', array( 'local', (int) $post_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Elementor's own action that rebuilds its style cache.
		}
	}

	/**
	 * Elementor registers its meta per post type, and WordPress then runs only
	 * the "_for_{post_type}" sanitize filter, so hook those too.
	 */
	public static function register_for_post_types(): void {
		foreach ( get_post_types() as $post_type ) {
			add_filter( 'sanitize_post_meta__elementor_data_for_' . $post_type, array( self::class, 'filter_data' ) );
			add_filter( 'sanitize_post_meta__elementor_page_settings_for_' . $post_type, array( self::class, 'filter_settings' ) );
		}
	}

	/**
	 * Whether a widget type outputs raw markup or code.
	 *
	 * @param string $widget_type Widget type.
	 */
	public static function is_blocked_widget( string $widget_type ): bool {
		return in_array( strtolower( $widget_type ), self::BLOCKED_WIDGETS, true );
	}

	/**
	 * Sanitize `_elementor_data` (a JSON list of elements).
	 *
	 * @param mixed $value Meta value.
	 * @return mixed
	 */
	public static function filter_data( $value ) {
		if ( ! self::active() ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			return self::clean_tree( $value );
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		$decoded = json_decode( $value, true );
		if ( ! is_array( $decoded ) ) {
			return $value;
		}
		return (string) wp_json_encode( self::clean_tree( $decoded ) );
	}

	/**
	 * Sanitize a decoded tree, leaving the page's own unchanged HTML widgets in place.
	 *
	 * @param array<int|string, mixed> $tree Element tree.
	 * @return array<int, mixed>
	 */
	private static function clean_tree( array $tree ): array {
		self::$unchanged = $tree && self::$kept ? Elementor_Data::unchanged_blocked( $tree, self::$kept ) : array();
		try {
			return self::elements( Elementor_Props::prepare_tree( $tree ) );
		} finally {
			self::$unchanged = array();
		}
	}

	/**
	 * Sanitize `_elementor_page_settings` (page or kit settings).
	 *
	 * @param mixed $value Meta value.
	 * @return mixed
	 */
	public static function filter_settings( $value ) {
		if ( ! self::active() || ! is_array( $value ) ) {
			return $value;
		}
		return self::settings( $value );
	}

	/**
	 * Sanitize a list of elements recursively.
	 *
	 * @param array<int|string, mixed> $elements Elements.
	 * @return array<int, mixed>
	 */
	public static function elements( array $elements ): array {
		$clean = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( isset( $element['widgetType'] ) && self::is_blocked_widget( (string) $element['widgetType'] ) ) {
				// Already on the page and unchanged: not written by the AI, so it stays.
				if ( isset( $element['id'] ) && is_string( $element['id'] ) && isset( self::$unchanged[ $element['id'] ] ) ) {
					$clean[] = $element;
				}
				continue;
			}
			if ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				$element['settings'] = self::settings( $element['settings'] );
			}
			if ( isset( $element['styles'] ) && is_array( $element['styles'] ) ) {
				$element['styles'] = self::styles( $element['styles'] );
			}
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::elements( $element['elements'] );
			}
			$clean[] = $element;
		}
		return $clean;
	}

	/**
	 * Remove custom CSS from Elementor 4 style variants.
	 *
	 * @param array<string, mixed> $styles Styles keyed by style id.
	 * @return array<string, mixed>
	 */
	public static function styles( array $styles ): array {
		foreach ( $styles as $id => $style ) {
			if ( ! is_array( $style ) || empty( $style['variants'] ) || ! is_array( $style['variants'] ) ) {
				continue;
			}
			foreach ( $style['variants'] as $i => $variant ) {
				if ( is_array( $variant ) ) {
					$styles[ $id ]['variants'][ $i ]['custom_css'] = null;
					if ( isset( $variant['props'] ) && is_array( $variant['props'] ) ) {
						$styles[ $id ]['variants'][ $i ]['props'] = self::settings( $variant['props'] );
					}
				}
			}
		}
		return $styles;
	}

	/**
	 * Sanitize a settings array recursively.
	 *
	 * @param array<int|string, mixed> $settings Settings.
	 * @return array<int|string, mixed>
	 */
	public static function settings( array $settings ): array {
		foreach ( $settings as $key => $value ) {
			if ( is_string( $key ) && in_array( strtolower( $key ), self::BLOCKED_KEYS, true ) ) {
				unset( $settings[ $key ] );
				continue;
			}
			if ( is_array( $value ) ) {
				$settings[ $key ] = self::settings( $value );
			} elseif ( is_string( $value ) ) {
				if ( 'url' === $key ) {
					// Drops javascript: and other unsafe protocols, keeps query strings intact.
					$settings[ $key ] = '' === $value ? '' : esc_url_raw( $value );
				} elseif ( false !== strpos( $value, '<' ) ) {
					$settings[ $key ] = \SmartMCP\Tools\Content_Access::clean_html( $value );
				}
			}
		}
		return $settings;
	}
}
