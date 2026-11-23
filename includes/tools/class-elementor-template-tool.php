<?php
/**
 * Elementor template operations — save, apply, import, export, theme templates.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Tree;
use WP_User;

/**
 * Manage Elementor templates: save as template, apply template, import/export, theme templates, set conditions.
 */
class Elementor_Template_Tool extends Abstract_Tool {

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
		return 'elementor_template';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage Elementor templates: save as template, apply template, import/export JSON, create theme templates, set display conditions.', 'smarto-smart-mcp' );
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
				'action'       => array(
					'type'        => 'string',
					'enum'        => array( 'save_template', 'apply_template', 'import_template', 'export_page', 'create_theme_template', 'set_conditions' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'page_id'      => array(
					'type'        => 'integer',
					'description' => __( 'Page/post ID to save/export/apply to.', 'smarto-smart-mcp' ),
				),
				'template_id'  => array(
					'type'        => 'integer',
					'description' => __( 'Template ID (apply_template, set_conditions).', 'smarto-smart-mcp' ),
				),
				'name'         => array(
					'type'        => 'string',
					'description' => __( 'Template name (save_template, create_theme_template).', 'smarto-smart-mcp' ),
				),
				'type'         => array(
					'type'        => 'string',
					'enum'        => array( 'page', 'section', 'header', 'footer', 'archive', 'single', 'popup' ),
					'description' => __( 'Template type.', 'smarto-smart-mcp' ),
				),
				'json_data'    => array(
					'type'        => 'string',
					'description' => __( 'JSON string of Elementor data (import_template).', 'smarto-smart-mcp' ),
				),
				'conditions'   => array(
					'type'        => 'array',
					'description' => __( 'Display conditions for theme templates, e.g. [{"include":"archive","include_ids":[]}].', 'smarto-smart-mcp' ),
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

		$denied = $this->check_access( (string) $action, $arguments, $user );
		if ( '' !== $denied ) {
			return $this->error( $denied );
		}

		return match ( $action ) {
			'save_template'        => $this->save_template( $arguments ),
			'apply_template'       => $this->apply_template( $arguments ),
			'import_template'      => $this->import_template( $arguments ),
			'export_page'          => $this->export_page( $arguments ),
			'create_theme_template' => $this->create_theme_template( $arguments ),
			'set_conditions'       => $this->set_conditions( $arguments ),
			default                => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Check the user's rights on the page or template an action reads or changes.
	 *
	 * @param string  $action    Action.
	 * @param array   $arguments Arguments.
	 * @param WP_User $user      Invoking user.
	 * @return string Error message, or '' when allowed.
	 */
	private function check_access( string $action, array $arguments, WP_User $user ): string {
		$page_id     = (int) ( $arguments['page_id'] ?? 0 );
		$template_id = (int) ( $arguments['template_id'] ?? 0 );

		$checks = match ( $action ) {
			'save_template', 'export_page' => array( array( 'read_post', $page_id ) ),
			'apply_template'               => array( array( 'edit_post', $page_id ), array( 'read_post', $template_id ) ),
			'set_conditions'               => array( array( 'edit_post', $template_id ) ),
			default                        => array(),
		};

		foreach ( $checks as list( $cap, $id ) ) {
			if ( $id && ! user_can( $user, $cap, $id ) ) {
				return __( 'You are not allowed to edit this item.', 'smarto-smart-mcp' );
			}
		}
		return '';
	}

	/**
	 * Save a page as a template.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function save_template( array $args ): array {
		$page_id = (int) ( $args['page_id'] ?? 0 );
		$name    = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : '';
		$type    = $args['type'] ?? 'page';

		if ( ! $page_id || '' === $name ) {
			return $this->error( __( 'page_id and name are required.', 'smarto-smart-mcp' ) );
		}

		$elementor_data = get_post_meta( $page_id, '_elementor_data', true );

		if ( ! $elementor_data ) {
			return $this->error( __( 'Page is not built with Elementor.', 'smarto-smart-mcp' ) );
		}

		$template_id = wp_insert_post( array(
			'post_title'   => $name,
			'post_type'    => \Elementor\TemplateLibrary\Source_Local::CPT,
			'post_status'  => 'publish',
			'meta_input'   => array(
				'_elementor_data'          => wp_slash( $elementor_data ),
				'_elementor_edit_mode'     => 'builder',
				'_elementor_template_type' => $type,
			),
		) );

		if ( is_wp_error( $template_id ) ) {
			return $this->error( $template_id->get_error_message() );
		}

		return $this->success( array(
			'created'     => true,
			'template_id' => $template_id,
			'name'        => $name,
			'type'        => $type,
		) );
	}

	/**
	 * Apply a saved template to a page.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function apply_template( array $args ): array {
		$page_id     = (int) ( $args['page_id'] ?? 0 );
		$template_id = (int) ( $args['template_id'] ?? 0 );

		if ( ! $page_id || ! $template_id ) {
			return $this->error( __( 'page_id and template_id are required.', 'smarto-smart-mcp' ) );
		}

		$template_data = get_post_meta( $template_id, '_elementor_data', true );

		if ( ! $template_data ) {
			return $this->error( __( 'Template has no Elementor data.', 'smarto-smart-mcp' ) );
		}

		update_post_meta( $page_id, '_elementor_data', wp_slash( $template_data ) );
		update_post_meta( $page_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.0.0' );

		Elementor_Tree::clear_cache();

		return $this->success( array(
			'applied'     => true,
			'page_id'     => $page_id,
			'template_id' => $template_id,
		) );
	}

	/**
	 * Import a JSON template.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function import_template( array $args ): array {
		$json_data = isset( $args['json_data'] ) ? (string) $args['json_data'] : '';
		$name      = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : __( 'Imported Template', 'smarto-smart-mcp' );
		$type      = $args['type'] ?? 'page';

		if ( '' === $json_data ) {
			return $this->error( __( 'json_data is required.', 'smarto-smart-mcp' ) );
		}

		$decoded = json_decode( $json_data, true );

		if ( ! is_array( $decoded ) ) {
			return $this->error( __( 'Invalid JSON data.', 'smarto-smart-mcp' ) );
		}

		$template_id = wp_insert_post( array(
			'post_title'   => $name,
			'post_type'    => \Elementor\TemplateLibrary\Source_Local::CPT,
			'post_status'  => 'publish',
			'meta_input'   => array(
				'_elementor_data'          => wp_slash( $json_data ),
				'_elementor_edit_mode'     => 'builder',
				'_elementor_template_type' => $type,
			),
		) );

		if ( is_wp_error( $template_id ) ) {
			return $this->error( $template_id->get_error_message() );
		}

		return $this->success( array(
			'created'     => true,
			'template_id' => $template_id,
			'name'        => $name,
			'type'        => $type,
		) );
	}

	/**
	 * Export a page as JSON.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function export_page( array $args ): array {
		$page_id = (int) ( $args['page_id'] ?? 0 );

		if ( ! $page_id ) {
			return $this->error( __( 'page_id is required.', 'smarto-smart-mcp' ) );
		}

		$elementor_data = get_post_meta( $page_id, '_elementor_data', true );

		if ( ! $elementor_data ) {
			return $this->error( __( 'Page is not built with Elementor.', 'smarto-smart-mcp' ) );
		}

		$post = get_post( $page_id );

		$export = array(
			'version'       => '1.0',
			'title'         => $post->post_title,
			'type'          => 'page',
			'content'       => json_decode( $elementor_data, true ),
			'exported_at'   => current_time( 'c' ),
		);

		return $this->success( array(
			'export' => $export,
			'json'   => wp_json_encode( $export, JSON_PRETTY_PRINT ),
		) );
	}

	/**
	 * Create a theme template (header, footer, etc.).
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_theme_template( array $args ): array {
		$name = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : '';
		$type = $args['type'] ?? 'section';

		if ( '' === $name ) {
			return $this->error( __( 'name is required.', 'smarto-smart-mcp' ) );
		}

		$valid_types = array( 'section', 'header', 'footer', 'archive', 'single', 'popup' );
		if ( ! in_array( $type, $valid_types, true ) ) {
			return $this->error( __( 'Invalid template type.', 'smarto-smart-mcp' ) );
		}

		$template_id = wp_insert_post( array(
			'post_title'   => $name,
			'post_type'    => \Elementor\TemplateLibrary\Source_Local::CPT,
			'post_status'  => 'publish',
			'meta_input'   => array(
				'_elementor_data'          => '[]',
				'_elementor_edit_mode'     => 'builder',
				'_elementor_template_type' => $type,
			),
		) );

		if ( is_wp_error( $template_id ) ) {
			return $this->error( $template_id->get_error_message() );
		}

		// Set conditions if provided.
		if ( isset( $args['conditions'] ) && is_array( $args['conditions'] ) ) {
			$this->set_template_conditions( $template_id, $args['conditions'] );
		}

		return $this->success( array(
			'created'     => true,
			'template_id' => $template_id,
			'name'        => $name,
			'type'        => $type,
		) );
	}

	/**
	 * Set display conditions for a theme template.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function set_conditions( array $args ): array {
		$template_id = (int) ( $args['template_id'] ?? 0 );
		$conditions  = $args['conditions'] ?? array();

		if ( ! $template_id ) {
			return $this->error( __( 'template_id is required.', 'smarto-smart-mcp' ) );
		}

		$post = get_post( $template_id );
		if ( ! $post || \Elementor\TemplateLibrary\Source_Local::CPT !== $post->post_type ) {
			return $this->error( __( 'Template not found.', 'smarto-smart-mcp' ) );
		}

		if ( ! is_array( $conditions ) ) {
			return $this->error( __( 'conditions must be an array.', 'smarto-smart-mcp' ) );
		}

		$this->set_template_conditions( $template_id, $conditions );

		return $this->success( array(
			'updated'     => true,
			'template_id' => $template_id,
			'conditions'  => $conditions,
		) );
	}

	/**
	 * Set template conditions in post meta.
	 *
	 * @param int   $template_id Template post ID.
	 * @param array $conditions  Conditions array.
	 */
	private function set_template_conditions( int $template_id, array $conditions ): void {
		update_post_meta( $template_id, '_elementor_conditions', $conditions );
	}
}