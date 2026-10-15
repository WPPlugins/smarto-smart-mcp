<?php
/**
 * Elementor document publishing, preview links, and best-practice guidance.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Publish Elementor documents, generate preview/edit links, and expose
 * Elementor design + WordPress best-practice guidance.
 */
class Elementor_Advanced_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_advanced';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Publish Elementor documents, generate preview/edit links, and read Elementor style + WordPress best-practice guidance.', 'smarto-smart-mcp' );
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
				'action'  => array(
					'type'        => 'string',
					'enum'        => array( 'publish_document', 'create_preview_link', 'get_style_best_practices', 'get_wordpress_best_practices' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'post_id' => array(
					'type'        => 'integer',
					'description' => __( 'Post ID (publish_document, create_preview_link).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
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
			return $this->error( __( 'Elementor is not active on this site.', 'smarto-smart-mcp' ) );
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'publish_document'            => $this->publish_document( $arguments ),
			'create_preview_link'         => $this->create_preview_link( $arguments ),
			'get_style_best_practices'    => $this->get_style_best_practices(),
			'get_wordpress_best_practices' => $this->get_wordpress_best_practices(),
			default                       => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Publish an Elementor document.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function publish_document( array $args ): array {
		$post_id = (int) ( $args['post_id'] ?? 0 );

		if ( ! $post_id ) {
			return $this->error( __( 'post_id is required.', 'smarto-smart-mcp' ) );
		}

		$post = get_post( $post_id );

		if ( ! $post || ! get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return $this->error( __( 'Post not found or not built with Elementor.', 'smarto-smart-mcp' ) );
		}

		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		return $this->success( array(
			'published' => true,
			'post_id'   => $post_id,
			'view_url'  => get_permalink( $post_id ),
		) );
	}

	/**
	 * Generate a preview and edit link for an Elementor document.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_preview_link( array $args ): array {
		$post_id = (int) ( $args['post_id'] ?? 0 );

		if ( ! $post_id ) {
			return $this->error( __( 'post_id is required.', 'smarto-smart-mcp' ) );
		}

		$post = get_post( $post_id );

		if ( ! $post || ! get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return $this->error( __( 'Post not found or not built with Elementor.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'post_id'    => $post_id,
			'preview_url' => get_preview_post_link( $post_id ),
			'view_url'   => get_permalink( $post_id ),
			'edit_url'   => get_edit_post_link( $post_id, 'raw' ),
		) );
	}

	/**
	 * Style best-practice guidance.
	 *
	 * @return array<string, mixed>
	 */
	private function get_style_best_practices(): array {
		return $this->success( array(
			'guidance' => implode( "\n", array(
				'- Start from the active kit\'s global colors, typography, and spacing instead of hardcoded hex values.',
				'- Prefer global classes and design tokens over inline element styles; reuse before you restyle.',
				'- Keep a deliberate, limited palette and a consistent type scale; avoid one-off colors and font sizes.',
				'- Use whitespace and alignment intentionally to build visual hierarchy, not decoration.',
				'- Reserve motion for feedback and emphasis; keep transitions short and purposeful.',
				'- For atomic layouts, set grid/flex tracks explicitly and confirm they match the number of children.',
			) ),
		) );
	}

	/**
	 * WordPress best-practice guidance.
	 *
	 * @return array<string, mixed>
	 */
	private function get_wordpress_best_practices(): array {
		return $this->success( array(
			'guidance' => implode( "\n", array(
				'- Prefer a single reusable template over duplicating the same layout across many pages.',
				'- Scope theme templates with include-all + exclude-exceptions conditions rather than listing many pages.',
				'- Use the Post Content widget to place dynamic content, and dynamic tags for post fields.',
				'- Use Elementor\'s native widgets and dynamic data instead of hand-written HTML/JS in custom code widgets.',
				'- Publish and preview documents to verify frontend rendering before sharing links.',
			) ),
		) );
	}
}
