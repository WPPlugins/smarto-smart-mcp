<?php
/**
 * Create Elementor section/container scaffolding.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Create an Elementor section or container with the specified number of columns
 * and widths. Returns the JSON structure you can pass to elementor_page_build.
 */
class Elementor_Section_Tool extends Abstract_Tool {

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
		return 'elementor_section_create';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Create an Elementor section or container with the specified number of columns and widths. Returns the JSON structure you can pass to elementor_page_build.', 'smarto-smart-mcp' );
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
				'layout'         => array(
					'type'        => 'string',
					'enum'        => array( 'section', 'container', 'grid', 'flexbox', 'div_block' ),
					'description' => __( 'Layout type. Defaults to container mode when active, otherwise section.', 'smarto-smart-mcp' ),
				),
				'columns'        => array(
					'type'        => 'integer',
					'description' => __( 'Number of columns (1-6).', 'smarto-smart-mcp' ),
				),
				'widths'         => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Column widths in percentages (e.g. [50, 50] for two equal columns). Must sum to 100.', 'smarto-smart-mcp' ),
				),
				'content_width'  => array(
					'type'        => 'string',
					'description' => __( 'Content width: "boxed" or "full_width".', 'smarto-smart-mcp' ),
				),
				'padding'        => array(
					'type'        => 'object',
					'description' => __( 'Section padding: { top, bottom, left, right, unit }.', 'smarto-smart-mcp' ),
				),
				'background_color' => array(
					'type'        => 'string',
					'description' => __( 'Section background color (hex or global color ID).', 'smarto-smart-mcp' ),
				),
				'css_classes'    => array(
					'type'        => 'string',
					'description' => __( 'Additional CSS classes for the section.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'columns' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$layout = isset( $arguments['layout'] ) ? sanitize_key( (string) $arguments['layout'] ) : '';

		if ( in_array( $layout, array( 'grid', 'flexbox', 'div_block' ), true ) ) {
			return $this->build_atomic_layout( $layout, $arguments );
		}

		$columns = isset( $arguments['columns'] ) ? max( 1, min( 6, (int) $arguments['columns'] ) ) : 1;
		$widths  = isset( $arguments['widths'] ) && is_array( $arguments['widths'] ) ? $arguments['widths'] : array();

		// Auto-calculate equal widths if not provided.
		if ( empty( $widths ) || count( $widths ) !== $columns ) {
			$equal  = floor( 100 / $columns );
			$widths = array_fill( 0, $columns, $equal );
			$sum    = array_sum( $widths );
			if ( $sum < 100 ) {
				$widths[ $columns - 1 ] += 100 - $sum;
			}
		}

		$content_width = isset( $arguments['content_width'] ) && in_array( $arguments['content_width'], array( 'boxed', 'full_width' ), true )
			? $arguments['content_width'] : 'boxed';

		$section_id = $this->generate_id();

		// Detect container mode.
		$container_enabled = false;
		$el_type           = 'section';
		if ( did_action( 'elementor/loaded' ) && version_compare( ELEMENTOR_VERSION, '3.6', '>=' ) ) {
			$experiments = \Elementor\Plugin::$instance->experiments;
			if ( $experiments && method_exists( $experiments, 'is_feature_active' ) ) {
				$container_enabled = $experiments->is_feature_active( 'container' );
			}
			$el_type = $container_enabled ? 'container' : 'section';
		}

		$section = array(
			'id'       => $section_id,
			'elType'   => $el_type,
			'settings' => array(
				'content_width'       => $content_width,
				'padding'             => isset( $arguments['padding'] ) ? $arguments['padding'] : array( 'unit' => 'px', 'top' => '20', 'right' => '20', 'bottom' => '20', 'left' => '20', 'isLinked' => true ),
				'padding_tablet'      => array( 'unit' => 'px', 'top' => '10', 'right' => '10', 'bottom' => '10', 'left' => '10', 'isLinked' => true ),
				'padding_mobile'      => array( 'unit' => 'px', 'top' => '5', 'right' => '5', 'bottom' => '5', 'left' => '5', 'isLinked' => true ),
			),
			'elements' => array(),
		);

		if ( $container_enabled ) {
			$section['settings']['flex_gap'] = array(
				'unit'  => 'px',
				'size'  => '20',
				'sizes' => array(),
			);
		} else {
			$section['settings']['gap'] = 'no';
		}

		if ( isset( $arguments['background_color'] ) ) {
			$section['settings']['background_background'] = 'classic';
			$section['settings']['background_color']      = $arguments['background_color'];
		}

		if ( isset( $arguments['css_classes'] ) ) {
			$section['settings']['css_classes'] = $arguments['css_classes'];
		}

		if ( $container_enabled ) {
			$section['settings']['flex_direction'] = 'row';

			foreach ( $widths as $width ) {
				$section['elements'][] = array(
					'id'       => $this->generate_id(),
					'elType'   => 'container',
					'settings' => array(
						'content_width' => 'full',
						'width'         => array(
							'unit' => '%',
							'size' => $width,
						),
					),
					'elements' => array(),
				);
			}
		} else {
			foreach ( $widths as $width ) {
				$section['elements'][] = array(
					'id'       => $this->generate_id(),
					'elType'   => 'column',
					'settings' => array(
						'_column_size'         => $width,
						'_inline_size'         => $width,
						'_inline_size_tablet'  => null,
						'_inline_size_mobile'  => null,
					),
					'elements' => array(),
				);
			}
		}

		return $this->success(
			array(
				'section' => $section,
				'columns' => $columns,
				'widths'  => $widths,
				'el_type' => $el_type,
				'note'    => __( 'Pass this section object to elementor_page_build. You can add widgets to column elements by pushing to their "elements" array.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Build an atomic (V4) layout node: e-grid, e-flexbox, or e-div-block.
	 *
	 * @param string             $layout    Atomic layout type.
	 * @param array<string, mixed> $arguments Arguments.
	 * @return array<string, mixed>
	 */
	private function build_atomic_layout( string $layout, array $arguments ): array {
		$el_type = 'div_block' === $layout ? 'e-div-block' : 'e-' . $layout;
		$settings = array( 'tag' => 'div' );

		if ( isset( $arguments['css_classes'] ) && '' !== $arguments['css_classes'] ) {
			$settings['css_classes'] = sanitize_text_field( (string) $arguments['css_classes'] );
		}

		if ( isset( $arguments['background_color'] ) && '' !== $arguments['background_color'] ) {
			$settings['background_color'] = sanitize_hex_color( (string) $arguments['background_color'] ) ?: (string) $arguments['background_color'];
		}

		$node = array(
			'id'       => $this->generate_id(),
			'elType'   => $el_type,
			'settings' => $settings,
			'elements' => array(),
		);

		return $this->success(
			array(
				'section' => $node,
				'columns' => 0,
				'widths'  => array(),
				'el_type' => $el_type,
				'note'    => __( 'Atomic layout node. Configure grid/flexbox tracks via the "styles" property with elementor_element.update_element, then add atomic widgets with elementor_widget.add_atomic_widget.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Generate a unique 7-character hex ID.
	 */
	private function generate_id(): string {
		return substr( md5( uniqid( '', true ) ), 0, 7 );
	}
}