<?php
/**
 * What the AI should know about this site before it builds anything.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a compact profile from the live site: identity, the builder pages
 * are made with, brand colors and fonts, design tokens, main navigation and
 * the owner's instructions. Read only.
 */
final class Site_Profile {

	/**
	 * Full profile.
	 *
	 * @return array<string, mixed>
	 */
	public static function build(): array {
		$profile = array(
			'site'         => array(
				'name'     => get_bloginfo( 'name' ),
				'tagline'  => get_bloginfo( 'description' ),
				'url'      => home_url( '/' ),
				'language' => get_bloginfo( 'language' ),
				'timezone' => wp_timezone_string(),
			),
			'builder'      => self::builder(),
			'design'       => self::design(),
			'navigation'   => self::navigation(),
			'content'      => array(
				'pages' => (int) wp_count_posts( 'page' )->publish,
				'posts' => (int) wp_count_posts( 'post' )->publish,
			),
			'instructions' => \SmartMCP\Admin\Context_Page::is_user_context_enabled() ? mb_substr( \SmartMCP\Admin\Context_Page::get_user_context(), 0, 2000 ) : '',
		);

		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$profile['store'] = array(
				'currency' => get_woocommerce_currency(),
				'products' => (int) wp_count_posts( 'product' )->publish,
			);
		}

		return $profile;
	}

	/**
	 * Design system: Elementor kit, tokens and classes, or the block theme palette.
	 *
	 * @return array<string, mixed>
	 */
	public static function design(): array {
		$design = array();

		if ( did_action( 'elementor/loaded' ) ) {
			$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
			if ( $kit ) {
				$settings = (array) $kit->get_settings();
				$colors   = array();
				foreach ( array_merge( (array) ( $settings['system_colors'] ?? array() ), (array) ( $settings['custom_colors'] ?? array() ) ) as $color ) {
					if ( ! empty( $color['_id'] ) && ! empty( $color['color'] ) ) {
						$colors[ (string) ( $color['title'] ?? $color['_id'] ) ] = $color['color'];
					}
				}
				$fonts = array();
				foreach ( (array) ( $settings['system_typography'] ?? array() ) as $font ) {
					if ( ! empty( $font['typography_font_family'] ) ) {
						$fonts[ (string) ( $font['title'] ?? $font['_id'] ?? '' ) ] = $font['typography_font_family'];
					}
				}
				$design['elementor_colors'] = $colors;
				$design['elementor_fonts']  = $fonts;
			}
			$design['tokens']  = array_map(
				static fn( $t ) => array(
					'label' => $t['label'],
					'kind'  => $t['kind'],
					'value' => $t['value'],
				),
				Elementor_Variables::all()
			);
			$design['classes'] = array_map( static fn( $c ) => $c['label'], Elementor_Classes::all() );
		}

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$palette = array();
			foreach ( (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) ) as $entry ) {
				if ( isset( $entry['slug'], $entry['color'] ) ) {
					$palette[ $entry['slug'] ] = $entry['color'];
				}
			}
			$design['theme_palette'] = $palette;
		}

		return $design;
	}

	/**
	 * Which builder new pages should use.
	 *
	 * @return array<string, mixed>
	 */
	private static function builder(): array {
		$elementor = did_action( 'elementor/loaded' );
		$out       = array(
			'elementor'   => (bool) $elementor,
			'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			'theme'       => wp_get_theme()->get( 'Name' ),
		);

		if ( $elementor ) {
			$out['elementor_version'] = ELEMENTOR_VERSION;
			$out['elementor_v4']      = Elementor_Discovery::is_atomic_active();
			$built                    = new \WP_Query(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'meta_key'       => '_elementor_edit_mode', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- One count query.
					'meta_value'     => 'builder', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value -- One count query.
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			$total                    = (int) wp_count_posts( 'page' )->publish;
			$out['elementor_pages']   = (int) $built->found_posts;
			$out['default_for_pages'] = $total > 0 && $built->found_posts * 2 >= $total ? 'elementor' : ( 0 === $total ? 'elementor' : 'blocks' );
		} else {
			$out['default_for_pages'] = 'blocks';
		}

		return $out;
	}

	/**
	 * Main menu items.
	 *
	 * @return array<int, array{title: string, url: string}>
	 */
	private static function navigation(): array {
		$locations = get_nav_menu_locations();
		$menu_id   = $locations ? (int) reset( $locations ) : 0;
		if ( ! $menu_id ) {
			return array();
		}
		$items = wp_get_nav_menu_items( $menu_id );
		$out   = array();
		foreach ( array_slice( is_array( $items ) ? $items : array(), 0, 15 ) as $item ) {
			$out[] = array(
				'title' => (string) $item->title,
				'url'   => (string) $item->url,
			);
		}
		return $out;
	}
}
