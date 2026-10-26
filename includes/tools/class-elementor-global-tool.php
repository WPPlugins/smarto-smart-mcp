<?php
/**
 * Elementor global settings: colors, typography, CSS cache, global classes.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Classes;
use SmartMCP\Services\Elementor_Props;
use WP_User;

/**
 * Manage Elementor global settings: site-wide colors, typography, flush CSS cache, global CSS classes.
 */
class Elementor_Global_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_global';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage Elementor global settings: kit colors and typography, CSS cache, Elementor 4 global classes and default tag styles. Styles are plain values per CSS property, never CSS code.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'    => array(
					'type'        => 'string',
					'enum'        => array( 'update_colors', 'update_typography', 'flush_css', 'list_global_classes', 'create_global_class', 'update_global_class', 'delete_global_class', 'reorder_classes', 'get_default_styles', 'update_default_styles' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'colors'    => array(
					'type'        => 'object',
					'description' => __( 'Color palette: {key: hex} pairs, e.g. {"primary": "#FF0000", "secondary": "#00FF00", "text": "#000000", "accent": "#0000FF"}', 'smarto-smart-mcp' ),
				),
				'typography' => array(
					'type'        => 'object',
					'description' => __( 'Typography settings: {key: {family, size, weight}} pairs.', 'smarto-smart-mcp' ),
				),
				'class_id'  => array(
					'type'        => 'string',
					'description' => __( 'Global class id or name (update/delete).', 'smarto-smart-mcp' ),
				),
				'class_name' => array(
					'type'        => 'string',
					'description' => __( 'Global class name, e.g. card-title (create, or rename on update).', 'smarto-smart-mcp' ),
				),
				'styles'    => array(
					'type'        => 'object',
					'description' => __( 'Plain style values by CSS property, e.g. {"color": "#1a73e8", "font-size": "18px", "padding": "16px 24px"}. Use {"variable": "token-label"} to reference a design token. No CSS code. Used by create/update_global_class and update_default_styles.', 'smarto-smart-mcp' ),
				),
				'breakpoint' => array(
					'type'        => 'string',
					'description' => __( 'Breakpoint for the styles: desktop (default), tablet, mobile.', 'smarto-smart-mcp' ),
				),
				'state'     => array(
					'type'        => 'string',
					'enum'        => array( 'hover', 'focus', 'active' ),
					'description' => __( 'Optional state for the styles.', 'smarto-smart-mcp' ),
				),
				'order'     => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Ordered global class ids or names (reorder_classes).', 'smarto-smart-mcp' ),
				),
				'tag'       => array(
					'type'        => 'string',
					'description' => __( 'HTML wrapper tag (get/update_default_styles).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user     Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->error( __( 'Elementor is not active on this site.', 'smarto-smart-mcp' ) );
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'update_colors'         => $this->update_colors( $arguments ),
			'update_typography'     => $this->update_typography( $arguments ),
			'flush_css'             => $this->flush_css(),
			'list_global_classes'   => $this->list_global_classes(),
			'create_global_class'   => $this->create_global_class( $arguments ),
			'update_global_class'   => $this->update_global_class( $arguments ),
			'delete_global_class'   => $this->delete_global_class( $arguments ),
			'reorder_classes'       => $this->reorder_classes( $arguments ),
			'get_default_styles'    => $this->get_default_styles( $arguments ),
			'update_default_styles' => $this->update_default_styles( $arguments ),
			default                 => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Get the active kit ID.
	 *
	 * @return int
	 */
	private function get_kit_id(): int {
		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		return $kit ? $kit->get_id() : 0;
	}

	/**
	 * Update global color palette.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_colors( array $args ): array {
		$colors = $args['colors'] ?? array();

		if ( ! is_array( $colors ) || empty( $colors ) ) {
			return $this->error( __( 'colors object is required with key:hex pairs.', 'smarto-smart-mcp' ) );
		}

		$kit_id = $this->get_kit_id();
		if ( ! $kit_id ) {
			return $this->error( __( 'No active Elementor kit found.', 'smarto-smart-mcp' ) );
		}

		$kit_settings = get_post_meta( $kit_id, '_elementor_page_settings', true );
		if ( ! is_array( $kit_settings ) ) {
			$kit_settings = array();
		}

		$custom_colors = $kit_settings['custom_colors'] ?? array();
		$existing_keys = array();

		foreach ( $custom_colors as $i => $c ) {
			$existing_keys[ strtolower( $c['_id'] ) ] = $i;
		}

		$index = count( $custom_colors );
		foreach ( $colors as $key => $hex ) {
			$sanitized_key = sanitize_key( (string) $key );
			$sanitized_hex = sanitize_hex_color( (string) $hex );

			if ( ! $sanitized_hex ) {
				continue;
			}

			if ( isset( $existing_keys[ $sanitized_key ] ) ) {
				$custom_colors[ $existing_keys[ $sanitized_key ] ]['color'] = $sanitized_hex;
			} else {
				$custom_colors[] = array(
					'_id'   => $sanitized_key,
					'title' => ucfirst( $sanitized_key ),
					'color' => $sanitized_hex,
				);
				$existing_keys[ $sanitized_key ] = $index;
				$index++;
			}
		}

		$kit_settings['custom_colors'] = $custom_colors;
		update_post_meta( $kit_id, '_elementor_page_settings', $kit_settings );

		$this->flush_css();

		return $this->success( array(
			'updated' => true,
			'colors'  => $colors,
		) );
	}

	/**
	 * Update global typography settings.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_typography( array $args ): array {
		$typography = $args['typography'] ?? array();

		if ( ! is_array( $typography ) || empty( $typography ) ) {
			return $this->error( __( 'typography object is required.', 'smarto-smart-mcp' ) );
		}

		$kit_id = $this->get_kit_id();
		if ( ! $kit_id ) {
			return $this->error( __( 'No active Elementor kit found.', 'smarto-smart-mcp' ) );
		}

		$kit_settings = get_post_meta( $kit_id, '_elementor_page_settings', true );
		if ( ! is_array( $kit_settings ) ) {
			$kit_settings = array();
		}

		$custom_typography = $kit_settings['custom_typography'] ?? array();
		$existing_keys     = array();

		foreach ( $custom_typography as $i => $t ) {
			$existing_keys[ strtolower( $t['_id'] ) ] = $i;
		}

		$index = count( $custom_typography );
		foreach ( $typography as $key => $value ) {
			$sanitized_key = sanitize_key( (string) $key );

			$entry = array(
				'_id'   => $sanitized_key,
				'title' => ucfirst( str_replace( '_', ' ', $sanitized_key ) ),
			);

			if ( is_array( $value ) ) {
				if ( isset( $value['family'] ) ) {
					$entry['typography_font_family'] = sanitize_text_field( (string) $value['family'] );
				}
				if ( isset( $value['size'] ) ) {
					$entry['typography_font_size'] = array(
						'size'  => $value['size'],
						'unit'  => $value['unit'] ?? 'px',
					);
				}
				if ( isset( $value['weight'] ) ) {
					$entry['typography_font_weight'] = $value['weight'];
				}
			} else {
				$entry['typography_font_family'] = sanitize_text_field( (string) $value );
			}

			if ( isset( $existing_keys[ $sanitized_key ] ) ) {
				$custom_typography[ $existing_keys[ $sanitized_key ] ] = $entry;
			} else {
				$custom_typography[] = $entry;
				$existing_keys[ $sanitized_key ] = $index;
				$index++;
			}
		}

		$kit_settings['custom_typography'] = $custom_typography;
		update_post_meta( $kit_id, '_elementor_page_settings', $kit_settings );

		$this->flush_css();

		return $this->success( array(
			'updated'    => true,
			'typography' => $typography,
		) );
	}

	/**
	 * Flush Elementor CSS cache.
	 *
	 * @return array<string, mixed>
	 */
	private function flush_css(): array {
		try {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			return $this->success( array( 'flushed' => true ) );
		} catch ( \Exception $e ) {
			return $this->error( __( 'Failed to flush CSS cache.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * List Elementor 4 global classes with readable styles.
	 *
	 * @return array<string, mixed>
	 */
	private function list_global_classes(): array {
		if ( ! Elementor_Classes::available() ) {
			return $this->success( array( 'classes' => array(), 'available' => false ) );
		}

		$classes = Elementor_Classes::all();

		return $this->success( array(
			'classes'   => $classes,
			'count'     => count( $classes ),
			'available' => true,
		) );
	}

	/**
	 * Create a global class from plain style values.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_global_class( array $args ): array {
		$name   = isset( $args['class_name'] ) ? (string) $args['class_name'] : '';
		$styles = isset( $args['styles'] ) && is_array( $args['styles'] ) ? $args['styles'] : array();

		if ( '' === $name || ! $styles ) {
			return $this->error( __( 'class_name and styles are required.', 'smarto-smart-mcp' ) );
		}

		$result = Elementor_Classes::create( $name, $styles, $this->breakpoint( $args ), $this->state( $args ) );

		return is_wp_error( $result ) ? $this->error( $result->get_error_message() ) : $this->success( array( 'created' => true ) + $result );
	}

	/**
	 * Update a global class name or styles.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_global_class( array $args ): array {
		$needle = (string) ( $args['class_id'] ?? '' );
		if ( '' === $needle ) {
			return $this->error( __( 'class_id is required (the class id or name).', 'smarto-smart-mcp' ) );
		}

		$label  = isset( $args['class_name'] ) ? (string) $args['class_name'] : null;
		$styles = isset( $args['styles'] ) && is_array( $args['styles'] ) ? $args['styles'] : null;
		$result = Elementor_Classes::update( $needle, $label, $styles, $this->breakpoint( $args ), $this->state( $args ) );

		return is_wp_error( $result ) ? $this->error( $result->get_error_message() ) : $this->success( array( 'updated' => true ) + $result );
	}

	/**
	 * Delete a global class.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_global_class( array $args ): array {
		$needle = (string) ( $args['class_id'] ?? '' );
		if ( '' === $needle ) {
			return $this->error( __( 'class_id is required (the class id or name).', 'smarto-smart-mcp' ) );
		}

		$result = Elementor_Classes::delete( $needle );

		return is_wp_error( $result ) ? $this->error( $result->get_error_message() ) : $this->success( array( 'deleted' => true ) + $result );
	}

	/**
	 * Reorder global classes.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function reorder_classes( array $args ): array {
		$order = $args['order'] ?? array();

		if ( ! is_array( $order ) || empty( $order ) ) {
			return $this->error( __( 'order array is required.', 'smarto-smart-mcp' ) );
		}

		$result = Elementor_Classes::reorder( array_map( 'strval', $order ) );

		return is_wp_error( $result ) ? $this->error( $result->get_error_message() ) : $this->success( array( 'reordered' => true ) + $result );
	}

	/**
	 * Get site-wide default styles for HTML tags.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_default_styles( array $args ): array {
		if ( ! class_exists( '\Elementor\Modules\DefaultStyles\Default_Styles_Repository' ) ) {
			return $this->success( array( 'styles' => array(), 'available' => false ) );
		}

		try {
			$repository = \Elementor\Modules\DefaultStyles\Default_Styles_Repository::make();
			$tag        = isset( $args['tag'] ) ? sanitize_key( (string) $args['tag'] ) : '';
			$items      = '' === $tag ? $repository->all() : array( $tag => $repository->get( $tag ) );
			$styles     = array();

			foreach ( (array) $items as $item_tag => $item ) {
				if ( is_array( $item ) ) {
					$styles[ $item_tag ] = Elementor_Classes::readable_variants( (array) ( $item['variants'] ?? array() ) );
				}
			}

			return $this->success( array(
				'styles'    => $styles,
				'tag'       => $tag,
				'available' => true,
			) );
		} catch ( \Throwable $e ) {
			return $this->success( array( 'styles' => array(), 'available' => false ) );
		}
	}

	/**
	 * Set site-wide default styles for an HTML tag from plain values.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_default_styles( array $args ): array {
		$tag    = isset( $args['tag'] ) ? sanitize_key( (string) $args['tag'] ) : '';
		$styles = isset( $args['styles'] ) && is_array( $args['styles'] ) ? $args['styles'] : array();

		if ( '' === $tag || ! $styles ) {
			return $this->error( __( 'tag and styles are required.', 'smarto-smart-mcp' ) );
		}

		if ( ! class_exists( '\Elementor\Modules\DefaultStyles\Default_Styles_Repository' ) || ! Elementor_Props::available() ) {
			return $this->error( __( 'Default styles are not available in this Elementor version.', 'smarto-smart-mcp' ) );
		}

		$converted = Elementor_Props::style_props( $styles );
		if ( $converted['errors'] ) {
			return $this->error( Elementor_Classes::props_error( $converted['errors'] )->get_error_message() );
		}

		try {
			$repository = \Elementor\Modules\DefaultStyles\Default_Styles_Repository::make();
			$current    = $repository->get( $tag );
			$variants   = Elementor_Props::merge_variant(
				is_array( $current ) ? (array) ( $current['variants'] ?? array() ) : array(),
				$converted['props'],
				$this->breakpoint( $args ),
				$this->state( $args )
			);

			if ( ! $repository->put( $tag, array( 'type' => 'class', 'variants' => $variants ) ) ) {
				return $this->error( __( 'Failed to update default style. The tag may not be allowed.', 'smarto-smart-mcp' ) );
			}

			$this->flush_css();

			return $this->success( array(
				'updated' => true,
				'tag'     => $tag,
			) );
		} catch ( \Throwable $e ) {
			return $this->error( __( 'Failed to update default style.', 'smarto-smart-mcp' ) );
		}
	}

	/**
	 * Breakpoint argument.
	 *
	 * @param array $args Arguments.
	 */
	private function breakpoint( array $args ): string {
		$breakpoint = isset( $args['breakpoint'] ) ? sanitize_key( (string) $args['breakpoint'] ) : '';
		return '' === $breakpoint ? 'desktop' : $breakpoint;
	}

	/**
	 * State argument (hover, focus, active) or null.
	 *
	 * @param array $args Arguments.
	 */
	private function state( array $args ): ?string {
		$state = isset( $args['state'] ) ? sanitize_key( (string) $args['state'] ) : '';
		return in_array( $state, array( 'hover', 'focus', 'active' ), true ) ? $state : null;
	}
}
