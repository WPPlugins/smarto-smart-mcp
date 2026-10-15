<?php
/**
 * Get Elementor global style kit (colors, fonts, spacing).
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Get the current Elementor global style kit (system colors, fonts, and spacing tokens).
 * Use this before building pages so widgets reference global tokens instead of
 * hardcoded values.
 */
class Elementor_Style_Kit_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_LOW;
		$this->internal   = true;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_style_kit';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Get the current Elementor global style kit (system colors, fonts, and spacing tokens). Use this before building pages so widgets reference global tokens instead of hardcoded values.', 'smarto-smart-mcp' );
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
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->success(
				array(
					'elementor_active' => false,
					'message'          => __( 'Elementor is not active.', 'smarto-smart-mcp' ),
				)
			);
		}

		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();

		if ( ! $kit ) {
			return $this->success(
				array(
					'has_kit' => false,
					'message' => __( 'No active style kit found.', 'smarto-smart-mcp' ),
				)
			);
		}

		$settings = $kit->get_settings();

		$system_colors = array();
		if ( ! empty( $settings['system_colors'] ) ) {
			foreach ( $settings['system_colors'] as $color ) {
				$system_colors[] = array(
					'_id'   => $color['_id'],
					'title' => $color['title'],
					'color' => $color['color'],
				);
			}
		}

		$custom_colors = array();
		if ( ! empty( $settings['custom_colors'] ) ) {
			foreach ( $settings['custom_colors'] as $color ) {
				$custom_colors[] = array(
					'_id'   => $color['_id'],
					'title' => $color['title'],
					'color' => $color['color'],
				);
			}
		}

		$system_typography = array();
		if ( ! empty( $settings['system_typography'] ) ) {
			foreach ( $settings['system_typography'] as $typo ) {
				$system_typography[] = array(
					'_id'   => $typo['_id'],
					'title' => $typo['title'],
				);
			}
		}

		return $this->success(
			array(
				'has_kit'           => true,
				'kit_id'            => $kit->get_id(),
				'kit_title'         => $kit->get_title(),
				'system_colors'     => $system_colors,
				'custom_colors'     => $custom_colors,
				'system_typography' => $system_typography,
				'note'              => __( 'Reference colors by their _id in widget settings using the format "globals/colors?id=<id>".', 'smarto-smart-mcp' ),
			)
		);
	}
}