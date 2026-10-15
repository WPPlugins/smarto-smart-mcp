<?php
/**
 * Elementor global settings — update colors, typography, flush CSS, global classes.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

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
		return __( 'Manage Elementor global settings: update colors, typography, flush CSS cache, manage global CSS classes.', 'smarto-smart-mcp' );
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
					'type'        => 'integer',
					'description' => __( 'Global class ID (update/delete).', 'smarto-smart-mcp' ),
				),
				'class_name' => array(
					'type'        => 'string',
					'description' => __( 'Global CSS class name (create/update).', 'smarto-smart-mcp' ),
				),
				'css'       => array(
					'type'        => 'string',
					'description' => __( 'CSS rules for the global class.', 'smarto-smart-mcp' ),
				),
				'order'     => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Ordered global class IDs (reorder_classes).', 'smarto-smart-mcp' ),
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
	 * List global CSS classes (Elementor 4.0+ Class Manager).
	 *
	 * @return array<string, mixed>
	 */
	private function list_global_classes(): array {
		$classes = array();

		// Elementor 4 stores global classes as a custom post type with a
		// repository. Read it when available.
		if ( class_exists( '\Elementor\Modules\GlobalClasses\Global_Classes_Repository' ) ) {
			try {
				$repository = \Elementor\Modules\GlobalClasses\Global_Classes_Repository::make();
				$collection = $repository->all();
				$items      = $collection->get_items()->all();

				foreach ( $items as $id => $item ) {
					$classes[] = array(
						'id'   => (string) ( $item['id'] ?? $id ),
						'name' => $item['label'] ?? $item['name'] ?? (string) ( $item['id'] ?? $id ),
						'css'  => $this->extract_class_css( $item ),
					);
				}
			} catch ( \Throwable $e ) {
				// Fallback below.
			}
		}

		// Legacy fallback: check for global classes in post meta.
		if ( empty( $classes ) ) {
			$kit_id = $this->get_kit_id();
			if ( $kit_id ) {
				$stored = get_post_meta( $kit_id, '_elementor_global_classes', true );
				if ( is_array( $stored ) ) {
					foreach ( $stored as $id => $data ) {
						$classes[] = array(
							'id'   => $id,
							'name' => $data['name'] ?? '',
							'css'  => $data['css'] ?? '',
						);
					}
				}
			}
		}

		return $this->success( array(
			'classes' => $classes,
			'count'   => count( $classes ),
		) );
	}

	/**
	 * Best-effort CSS extraction from an Elementor global class item.
	 *
	 * @param array<string, mixed> $item Global class item.
	 * @return string
	 */
	private function extract_class_css( array $item ): string {
		if ( isset( $item['css'] ) && is_string( $item['css'] ) ) {
			return $item['css'];
		}

		if ( isset( $item['styles'] ) && ( is_array( $item['styles'] ) || is_string( $item['styles'] ) ) ) {
			return is_string( $item['styles'] ) ? $item['styles'] : (string) wp_json_encode( $item['styles'] );
		}

		return '';
	}

	/**
	 * Create a global CSS class.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_global_class( array $args ): array {
		$class_name = isset( $args['class_name'] ) ? sanitize_text_field( (string) $args['class_name'] ) : '';
		$css        = isset( $args['css'] ) ? (string) $args['css'] : '';

		if ( '' === $class_name || '' === $css ) {
			return $this->error( __( 'class_name and css are required.', 'smarto-smart-mcp' ) );
		}

		$kit_id = $this->get_kit_id();
		if ( ! $kit_id ) {
			return $this->error( __( 'No active Elementor kit found.', 'smarto-smart-mcp' ) );
		}

		$stored = get_post_meta( $kit_id, '_elementor_global_classes', true );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$id = count( $stored ) + 1;
		$stored[ $id ] = array(
			'name' => $class_name,
			'css'  => $css,
		);

		update_post_meta( $kit_id, '_elementor_global_classes', $stored );
		$this->flush_css();

		return $this->success( array(
			'created' => true,
			'id'      => $id,
			'name'    => $class_name,
		) );
	}

	/**
	 * Update a global CSS class.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_global_class( array $args ): array {
		$class_id   = (int) ( $args['class_id'] ?? 0 );
		$class_name = isset( $args['class_name'] ) ? sanitize_text_field( (string) $args['class_name'] ) : null;
		$css        = isset( $args['css'] ) ? (string) $args['css'] : null;

		if ( ! $class_id ) {
			return $this->error( __( 'class_id is required.', 'smarto-smart-mcp' ) );
		}

		$kit_id = $this->get_kit_id();
		if ( ! $kit_id ) {
			return $this->error( __( 'No active Elementor kit found.', 'smarto-smart-mcp' ) );
		}

		$stored = get_post_meta( $kit_id, '_elementor_global_classes', true );
		if ( ! is_array( $stored ) || ! isset( $stored[ $class_id ] ) ) {
			return $this->error( __( 'Global class not found.', 'smarto-smart-mcp' ) );
		}

		if ( null !== $class_name ) {
			$stored[ $class_id ]['name'] = $class_name;
		}
		if ( null !== $css ) {
			$stored[ $class_id ]['css'] = $css;
		}

		update_post_meta( $kit_id, '_elementor_global_classes', $stored );
		$this->flush_css();

		return $this->success( array(
			'updated' => true,
			'id'      => $class_id,
		) );
	}

	/**
	 * Delete a global CSS class.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_global_class( array $args ): array {
		$class_id = (int) ( $args['class_id'] ?? 0 );

		if ( ! $class_id ) {
			return $this->error( __( 'class_id is required.', 'smarto-smart-mcp' ) );
		}

		$kit_id = $this->get_kit_id();
		if ( ! $kit_id ) {
			return $this->error( __( 'No active Elementor kit found.', 'smarto-smart-mcp' ) );
		}

		$stored = get_post_meta( $kit_id, '_elementor_global_classes', true );
		if ( ! is_array( $stored ) || ! isset( $stored[ $class_id ] ) ) {
			return $this->error( __( 'Global class not found.', 'smarto-smart-mcp' ) );
		}

		unset( $stored[ $class_id ] );
		update_post_meta( $kit_id, '_elementor_global_classes', $stored );
		$this->flush_css();

		return $this->success( array(
			'deleted' => true,
			'id'      => $class_id,
		) );
	}

	/**
	 * Reorder global classes by ID.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function reorder_classes( array $args ): array {
		$order = $args['order'] ?? array();

		if ( ! is_array( $order ) || empty( $order ) ) {
			return $this->error( __( 'order array is required.', 'smarto-smart-mcp' ) );
		}

		$order = array_values( array_map( 'strval', $order ) );

		if ( class_exists( '\Elementor\Modules\GlobalClasses\Global_Classes_Repository' ) ) {
			try {
				$repository = \Elementor\Modules\GlobalClasses\Global_Classes_Repository::make();
				$repository->update_order_and_labels( $order, array() );
				$this->flush_css();

				return $this->success( array(
					'reordered' => true,
					'order'     => $order,
				) );
			} catch ( \Throwable $e ) {
				// Fall back to the legacy meta path below.
			}
		}

		return $this->success( array(
			'reordered' => false,
			'message'   => __( 'Global class reordering is only available with the Elementor 4 global classes module.', 'smarto-smart-mcp' ),
		) );
	}

	/**
	 * Get site-wide default styles.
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

			$styles = '' === $tag ? $repository->all() : $repository->get( $tag );

			return $this->success( array(
				'styles'    => $styles ?: array(),
				'tag'       => $tag,
				'available' => true,
			) );
		} catch ( \Throwable $e ) {
			return $this->success( array( 'styles' => array(), 'available' => false ) );
		}
	}

	/**
	 * Update a site-wide default style for an HTML tag.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_default_styles( array $args ): array {
		$tag = isset( $args['tag'] ) ? sanitize_key( (string) $args['tag'] ) : '';
		$css = isset( $args['css'] ) ? (string) $args['css'] : '';

		if ( '' === $tag ) {
			return $this->error( __( 'tag is required.', 'smarto-smart-mcp' ) );
		}

		if ( ! class_exists( '\Elementor\Modules\DefaultStyles\Default_Styles_Repository' ) ) {
			return $this->error( __( 'Default styles are not available in this Elementor version.', 'smarto-smart-mcp' ) );
		}

		try {
			$repository = \Elementor\Modules\DefaultStyles\Default_Styles_Repository::make();
			$updated    = $repository->put( $tag, array( 'css' => $css ) );

			if ( ! $updated ) {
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
}