<?php
/**
 * Read block theme templates, template parts and global styles.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read the Site Editor data of a block theme.
 */
class Site_Editor_Read_Tool extends Abstract_Tool {

	private const TYPES = array( 'wp_template', 'wp_template_part' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_theme_options';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'site_editor_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Read Site Editor data of a block theme. list: templates or template parts (headers, footers). get: the block markup of one template by ID (like "theme//single"). global_styles: the theme colors, typography and other global styles.', 'smarto-smart-mcp' );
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
				'action' => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'get', 'global_styles' ),
					'description' => __( 'What to read.', 'smarto-smart-mcp' ),
				),
				'type'   => array(
					'type'        => 'string',
					'enum'        => self::TYPES,
					'description' => __( 'wp_template (page templates) or wp_template_part (header, footer and other parts). Default wp_template.', 'smarto-smart-mcp' ),
				),
				'id'     => array(
					'type'        => 'string',
					'description' => __( 'Template ID for get, e.g. "twentytwentyfive//single".', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Template type from the arguments.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 */
	public static function template_type( array $arguments ): string {
		$type = sanitize_key( (string) ( $arguments['type'] ?? 'wp_template' ) );
		return in_array( $type, self::TYPES, true ) ? $type : 'wp_template';
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		if ( ! wp_is_block_theme() ) {
			return $this->error( __( 'The active theme is not a block theme, so it has no Site Editor templates.', 'smarto-smart-mcp' ) );
		}

		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );
		$type   = self::template_type( $arguments );

		if ( 'list' === $action ) {
			$templates = array();
			foreach ( get_block_templates( array(), $type ) as $template ) {
				$templates[] = array(
					'id'          => $template->id,
					'slug'        => $template->slug,
					'title'       => $template->title,
					'description' => $template->description,
					'area'        => $template->area ?? null,
					'source'      => $template->source,
					'customized'  => 'custom' === $template->source,
				);
			}
			return $this->success(
				array(
					'type'      => $type,
					'templates' => $templates,
				)
			);
		}

		if ( 'get' === $action ) {
			$template = get_block_template( sanitize_text_field( (string) ( $arguments['id'] ?? '' ) ), $type );
			if ( ! $template ) {
				return $this->error( __( 'Template not found.', 'smarto-smart-mcp' ) );
			}
			return $this->success(
				array(
					'id'         => $template->id,
					'title'      => $template->title,
					'source'     => $template->source,
					'customized' => 'custom' === $template->source,
					'content'    => Content_Access::truncate( (string) $template->content ),
				)
			);
		}

		if ( 'global_styles' === $action ) {
			$styles = wp_get_global_styles();
			$json   = (string) wp_json_encode( $styles );
			return $this->success(
				array(
					'styles' => strlen( $json ) > 30000 ? Content_Access::truncate( $json, 30000 ) : $styles,
					'colors' => wp_get_global_settings( array( 'color', 'palette' ) ),
				)
			);
		}

		return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
	}
}
