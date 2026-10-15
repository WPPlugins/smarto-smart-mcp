<?php
/**
 * Edit block theme templates and template parts.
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
 * Saves a customized version of a template or template part, the same way
 * the Site Editor does, or resets a customization back to the theme file.
 * Markup is filtered with the post content rules, so no scripts are saved.
 */
class Site_Editor_Edit_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_theme_options';
		$this->risk       = self::RISK_HIGH;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'site_editor_edit';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Change a block theme template or template part (header, footer). update: save new block markup as a customized version. reset: remove the customization and go back to the theme\'s original. Read the template with site_editor_read first.', 'smarto-smart-mcp' );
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
					'enum'        => array( 'update', 'reset' ),
					'description' => __( 'update or reset.', 'smarto-smart-mcp' ),
				),
				'type'   => array(
					'type'        => 'string',
					'enum'        => array( 'wp_template', 'wp_template_part' ),
					'description' => __( 'wp_template or wp_template_part. Default wp_template.', 'smarto-smart-mcp' ),
				),
				'id'     => array(
					'type'        => 'string',
					'description' => __( 'Template ID, e.g. "twentytwentyfive//header".', 'smarto-smart-mcp' ),
				),
				'markup' => array(
					'type'        => 'string',
					'description' => __( 'Complete new block markup for update.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action', 'id' ),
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
		if ( ! wp_is_block_theme() ) {
			return $this->error( __( 'The active theme is not a block theme, so it has no Site Editor templates.', 'smarto-smart-mcp' ) );
		}

		$type     = Site_Editor_Read_Tool::template_type( $arguments );
		$template = get_block_template( sanitize_text_field( (string) ( $arguments['id'] ?? '' ) ), $type );
		if ( ! $template ) {
			return $this->error( __( 'Template not found.', 'smarto-smart-mcp' ) );
		}
		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );

		if ( 'reset' === $action ) {
			if ( empty( $template->wp_id ) || 'custom' !== $template->source ) {
				return $this->error( __( 'This template has no customization to reset.', 'smarto-smart-mcp' ) );
			}
			if ( empty( $template->has_theme_file ) ) {
				return $this->error( __( 'This template was created on the site and has no theme original, so it is not reset here.', 'smarto-smart-mcp' ) );
			}
			if ( ! user_can( $user, 'delete_post', (int) $template->wp_id ) ) {
				return $this->error( __( 'You are not allowed to reset this template.', 'smarto-smart-mcp' ) );
			}
			wp_delete_post( (int) $template->wp_id, true );
			return $this->success(
				array(
					'id'      => $template->id,
					'message' => __( 'Customization removed. The theme\'s original template is used again.', 'smarto-smart-mcp' ),
				)
			);
		}

		if ( 'update' !== $action ) {
			return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
		}

		$markup = Content_Access::clean_html( (string) ( $arguments['markup'] ?? '' ) );
		if ( ! has_blocks( $markup ) ) {
			return $this->error( __( 'Provide the template as block markup.', 'smarto-smart-mcp' ) );
		}

		if ( ! empty( $template->wp_id ) ) {
			if ( ! user_can( $user, 'edit_post', (int) $template->wp_id ) ) {
				return $this->error( __( 'You are not allowed to edit this template.', 'smarto-smart-mcp' ) );
			}
			$result = wp_update_post(
				wp_slash(
					array(
						'ID'           => (int) $template->wp_id,
						'post_content' => $markup,
					)
				),
				true
			);
		} else {
			// First customization of a theme file: store it like the Site Editor does.
			$result = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => $type,
						'post_status'  => 'publish',
						'post_name'    => $template->slug,
						'post_title'   => $template->title ? $template->title : $template->slug,
						'post_excerpt' => (string) $template->description,
						'post_content' => $markup,
					)
				),
				true
			);
			if ( ! is_wp_error( $result ) ) {
				wp_set_object_terms( (int) $result, $template->theme, 'wp_theme' );
				if ( 'wp_template_part' === $type && ! empty( $template->area ) ) {
					wp_set_object_terms( (int) $result, $template->area, 'wp_template_part_area' );
				}
			}
		}

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		return $this->success(
			array(
				'id'      => $template->id,
				'type'    => $type,
				'message' => __( 'Template saved. It can be reset to the theme original at any time.', 'smarto-smart-mcp' ),
			)
		);
	}
}
