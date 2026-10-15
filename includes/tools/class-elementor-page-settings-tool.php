<?php
/**
 * Elementor page settings tool — get/set the page template.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Tree;
use WP_User;

/**
 * Get and set page-level Elementor settings stored in `_elementor_page_settings`,
 * primarily the page `template`. The page template is stored with
 * sanitize_key() so only safe template slugs are accepted.
 */
class Elementor_Page_Settings_Tool extends Abstract_Tool {

	/**
	 * Meta key Elementor uses for page-level settings.
	 */
	private const PAGE_SETTINGS_META = '_elementor_page_settings';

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
		return 'elementor_page_settings';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Get or set the page-level Elementor template (e.g. elementor_canvas, elementor_header_footer). Only available when Elementor is active.', 'smarto-smart-mcp' );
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
				'page_id'  => array(
					'type'        => 'integer',
					'description' => __( 'The WordPress page/post ID.', 'smarto-smart-mcp' ),
				),
				'action'   => array(
					'type'        => 'string',
					'enum'        => array( 'get', 'set' ),
					'description' => __( 'get = read current settings, set = update settings.', 'smarto-smart-mcp' ),
				),
				'template' => array(
					'type'        => 'string',
					'description' => __( 'Page template, e.g. elementor_canvas, elementor_header_footer, or default. Use an empty string to reset to the default template.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'page_id', 'action' ),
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
			return $this->error( __( 'Elementor is not active on this site. Install and activate Elementor first.', 'smarto-smart-mcp' ) );
		}

		$page_id = (int) ( $arguments['page_id'] ?? 0 );
		$action  = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : '';

		if ( $page_id <= 0 ) {
			return $this->error( __( 'A valid page_id is required.', 'smarto-smart-mcp' ) );
		}

		if ( ! in_array( $action, array( 'get', 'set' ), true ) ) {
			return $this->error( __( 'action must be "get" or "set".', 'smarto-smart-mcp' ) );
		}

		$post = get_post( $page_id );

		if ( ! $post ) {
			return $this->error( __( 'Page not found.', 'smarto-smart-mcp' ) );
		}

		if ( 'get' === $action ) {
			return $this->get_settings( $page_id );
		}

		return $this->set_settings( $page_id, $arguments );
	}

	/**
	 * Read the current page settings.
	 *
	 * @param int $page_id Page ID.
	 * @return array<string, mixed>
	 */
	private function get_settings( int $page_id ): array {
		$settings = get_post_meta( $page_id, self::PAGE_SETTINGS_META, true );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return $this->success(
			array(
				'page_id'  => $page_id,
				'template' => (string) ( $settings['template'] ?? '' ),
			)
		);
	}

	/**
	 * Update the page settings and refresh the Elementor CSS cache.
	 *
	 * @param int                  $page_id   Page ID.
	 * @param array<string, mixed> $arguments Arguments.
	 * @return array<string, mixed>
	 */
	private function set_settings( int $page_id, array $arguments ): array {
		$settings = get_post_meta( $page_id, self::PAGE_SETTINGS_META, true );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		if ( ! isset( $arguments['template'] ) ) {
			return $this->error( __( 'Provide a template to update.', 'smarto-smart-mcp' ) );
		}

		$settings['template'] = sanitize_key( (string) $arguments['template'] );

		update_post_meta( $page_id, self::PAGE_SETTINGS_META, wp_slash( wp_json_encode( $settings ) ) );

		// Regenerate the page CSS so the change shows up immediately.
		Elementor_Tree::clear_cache();

		return $this->success(
			array(
				'page_id'  => $page_id,
				'template' => (string) ( $settings['template'] ?? '' ),
				'message'  => __( 'Elementor page template saved and CSS refreshed.', 'smarto-smart-mcp' ),
			)
		);
	}
}
