<?php
/**
 * Get Elementor schema — available widget types and their settings keys.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Discovery;
use WP_User;

/**
 * Get the current Elementor version's available widget types, their settings keys,
 * and whether container (Flexbox) mode is active.
 */
class Elementor_Schema_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_schema';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Get the current Elementor version\'s available widget types, their settings keys, and whether container (Flexbox) mode is active. Use this before building pages to know what widgets and fields are available.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(),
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
		$elementor_active = did_action( 'elementor/loaded' );

		if ( ! $elementor_active ) {
			return $this->success(
				array(
					'elementor_active' => false,
					'message'          => __( 'Elementor is not active on this site.', 'smarto-smart-mcp' ),
				)
			);
		}

		$elementor_version = ELEMENTOR_VERSION;

		// Detect container mode.
		$container_enabled = false;
		if ( version_compare( $elementor_version, '3.6', '>=' ) ) {
			$experiments = \Elementor\Plugin::$instance->experiments;
			if ( $experiments && method_exists( $experiments, 'is_feature_active' ) ) {
				$container_enabled = $experiments->is_feature_active( 'container' );
			}
		}

		$el_type = $container_enabled ? 'container' : 'section';

		// Common widget types with their key settings fields.
		$widgets = array(
			'heading' => array(
				'label'       => __( 'Heading', 'smarto-smart-mcp' ),
				'settings'    => array(
					'title'        => array( 'type' => 'text', 'description' => 'Heading text' ),
					'size'         => array( 'type' => 'select', 'options' => array( 'default', 'small', 'medium', 'large', 'xl', 'xxl' ), 'description' => 'Heading size' ),
					'header_size'  => array( 'type' => 'select', 'options' => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), 'description' => 'HTML tag' ),
					'align'        => array( 'type' => 'select', 'options' => array( 'left', 'center', 'right' ), 'description' => 'Alignment' ),
					'title_color'  => array( 'type' => 'color', 'description' => 'Text color (hex or global color ID)' ),
				),
			),
			'text-editor' => array(
				'label'       => __( 'Text Editor', 'smarto-smart-mcp' ),
				'settings'    => array(
					'editor'          => array( 'type' => 'html', 'description' => 'HTML content' ),
					'text_color'      => array( 'type' => 'color', 'description' => 'Text color' ),
					'typography_typography' => array( 'type' => 'select', 'options' => array( 'custom', 'global' ), 'description' => 'Typography mode' ),
				),
			),
			'image' => array(
				'label'       => __( 'Image', 'smarto-smart-mcp' ),
				'settings'    => array(
					'image'        => array( 'type' => 'media', 'description' => 'Image attachment (use id, url, or size)' ),
					'image_size'   => array( 'type' => 'select', 'description' => 'Image size (thumbnail, medium, large, full)' ),
					'align'        => array( 'type' => 'select', 'options' => array( 'left', 'center', 'right' ), 'description' => 'Alignment' ),
					'caption'      => array( 'type' => 'text', 'description' => 'Image caption' ),
					'link_to'      => array( 'type' => 'select', 'options' => array( 'none', 'file', 'custom', 'media' ), 'description' => 'Image link' ),
				),
			),
			'button' => array(
				'label'       => __( 'Button', 'smarto-smart-mcp' ),
				'settings'    => array(
					'text'             => array( 'type' => 'text', 'description' => 'Button text' ),
					'link'             => array( 'type' => 'url', 'description' => 'Button URL' ),
					'align'            => array( 'type' => 'select', 'options' => array( 'left', 'center', 'right', 'justify' ), 'description' => 'Alignment' ),
					'button_background_color' => array( 'type' => 'color', 'description' => 'Background color' ),
					'button_text_color'       => array( 'type' => 'color', 'description' => 'Text color' ),
					'size'                    => array( 'type' => 'select', 'options' => array( 'sm', 'md', 'lg', 'xl' ), 'description' => 'Button size' ),
				),
			),
			'icon-box' => array(
				'label'       => __( 'Icon Box', 'smarto-smart-mcp' ),
				'settings'    => array(
					'title_text'              => array( 'type' => 'text', 'description' => 'Title' ),
					'description_text'        => array( 'type' => 'html', 'description' => 'Description' ),
					'icon'                    => array( 'type' => 'icon', 'description' => 'Icon class (e.g. "fas fa-star")' ),
					'position'                => array( 'type' => 'select', 'options' => array( 'top', 'left', 'right' ), 'description' => 'Icon position' ),
					'title_color'             => array( 'type' => 'color', 'description' => 'Title color' ),
					'section_title_typography_typography' => array( 'type' => 'select', 'options' => array( 'custom', 'global' ), 'description' => 'Typography mode' ),
				),
			),
			'image-box' => array(
				'label'       => __( 'Image Box', 'smarto-smart-mcp' ),
				'settings'    => array(
					'title_text'       => array( 'type' => 'text', 'description' => 'Title' ),
					'description_text' => array( 'type' => 'html', 'description' => 'Description' ),
					'image'            => array( 'type' => 'media', 'description' => 'Image attachment' ),
					'position'         => array( 'type' => 'select', 'options' => array( 'top', 'left', 'right' ), 'description' => 'Image position' ),
					'title_color'      => array( 'type' => 'color', 'description' => 'Title color' ),
				),
			),
			'spacer' => array(
				'label'       => __( 'Spacer', 'smarto-smart-mcp' ),
				'settings'    => array(
					'spacer_height' => array( 'type' => 'number', 'description' => 'Height in px' ),
				),
			),
			'divider' => array(
				'label'       => __( 'Divider', 'smarto-smart-mcp' ),
				'settings'    => array(
					'divider_style'  => array( 'type' => 'select', 'options' => array( 'solid', 'double', 'dotted', 'dashed' ), 'description' => 'Divider style' ),
					'divider_weight' => array( 'type' => 'number', 'description' => 'Divider weight (px)' ),
					'divider_color'  => array( 'type' => 'color', 'description' => 'Divider color' ),
					'align'          => array( 'type' => 'select', 'options' => array( 'left', 'center', 'right' ), 'description' => 'Alignment' ),
				),
			),
			'icon-list' => array(
				'label'       => __( 'Icon List', 'smarto-smart-mcp' ),
				'settings'    => array(
					'icon_list'               => array( 'type' => 'repeater', 'description' => 'Array of {text, icon, link}' ),
					'icon_list_icon'          => array( 'type' => 'icon', 'description' => 'Default icon' ),
					'icon_list_text_color'    => array( 'type' => 'color', 'description' => 'Text color' ),
				),
			),
			'video' => array(
				'label'       => __( 'Video', 'smarto-smart-mcp' ),
				'settings'    => array(
					'youtube_url'  => array( 'type' => 'text', 'description' => 'YouTube URL' ),
					'vimeo_url'    => array( 'type' => 'text', 'description' => 'Vimeo URL' ),
					'image_overlay' => array( 'type' => 'media', 'description' => 'Overlay image' ),
					'autoplay'     => array( 'type' => 'boolean', 'description' => 'Autoplay' ),
				),
			),
			'google_maps' => array(
				'label'       => __( 'Google Maps', 'smarto-smart-mcp' ),
				'settings'    => array(
					'address' => array( 'type' => 'text', 'description' => 'Location address' ),
					'zoom'    => array( 'type' => 'number', 'description' => 'Zoom level (1-20)' ),
					'height'  => array( 'type' => 'number', 'description' => 'Height in px' ),
				),
			),
		);

		return $this->success(
			array(
				'elementor_active'   => true,
				'elementor_version'  => $elementor_version,
				'container_mode'     => $container_enabled,
				'atomic_active'      => Elementor_Discovery::is_atomic_active(),
				'el_type'            => $el_type,
				'widgets'            => $widgets,
				'legacy_widgets'     => Elementor_Discovery::legacy_widgets(),
				'atomic_widgets'     => Elementor_Discovery::atomic_widgets(),
				'layout_types'       => Elementor_Discovery::layout_types(),
				'note'               => __( 'Use elementor_section_create to build section/container/grid scaffolding, then elementor_widget to add widgets. Always use elementor_style_kit to get global colors/fonts before picking colors.', 'smarto-smart-mcp' ),
			)
		);
	}
}