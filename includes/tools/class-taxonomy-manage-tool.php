<?php
/**
 * Taxonomy manage tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Creates, updates, or deletes terms in a taxonomy.
 */
class Taxonomy_Manage_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_categories';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'taxonomy_manage';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Create, update, or delete taxonomy terms (categories, tags, custom taxonomies). To put a post in a category, use the categories field of post_create or post_edit instead.', 'smarto-smart-mcp' );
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
				'action'      => array(
					'type'        => 'string',
					'enum'        => array( 'create', 'update', 'delete' ),
					'description' => __( 'What to do.', 'smarto-smart-mcp' ),
				),
				'taxonomy'    => array(
					'type'        => 'string',
					'description' => __( 'Taxonomy slug, e.g. "category".', 'smarto-smart-mcp' ),
				),
				'name'        => array(
					'type'        => 'string',
					'description' => __( 'Term name.', 'smarto-smart-mcp' ),
				),
				'slug'        => array(
					'type'        => 'string',
					'description' => __( 'Term slug.', 'smarto-smart-mcp' ),
				),
				'term_id'     => array(
					'type'        => 'integer',
					'description' => __( 'Term id (required for update/delete).', 'smarto-smart-mcp' ),
				),
				'parent'      => array(
					'type'        => 'integer',
					'description' => __( 'Parent term id (for hierarchical taxonomies).', 'smarto-smart-mcp' ),
				),
				'description' => array(
					'type'        => 'string',
					'description' => __( 'Term description.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action', 'taxonomy' ),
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
		$action      = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : '';
		$taxonomy    = isset( $arguments['taxonomy'] ) ? sanitize_key( (string) $arguments['taxonomy'] ) : '';
		$name        = isset( $arguments['name'] ) ? sanitize_text_field( (string) $arguments['name'] ) : '';
		$slug        = isset( $arguments['slug'] ) ? sanitize_title( (string) $arguments['slug'] ) : '';
		$term_id     = isset( $arguments['term_id'] ) ? (int) $arguments['term_id'] : 0;
		$parent      = isset( $arguments['parent'] ) ? (int) $arguments['parent'] : 0;
		$description = isset( $arguments['description'] ) ? sanitize_textarea_field( (string) $arguments['description'] ) : '';

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return $this->error( __( 'Taxonomy does not exist.', 'smarto-smart-mcp' ) );
		}

		$args = array(
			'description' => $description,
		);

		if ( '' !== $slug ) {
			$args['slug'] = $slug;
		}

		switch ( $action ) {
			case 'create':
				if ( '' === $name ) {
					return $this->error( __( 'Provide a term name.', 'smarto-smart-mcp' ) );
				}

				if ( $parent > 0 ) {
					$args['parent'] = $parent;
				}

				$result = wp_insert_term( $name, $taxonomy, $args );
				break;

			case 'update':
				if ( $term_id <= 0 ) {
					return $this->error( __( 'Provide a term id.', 'smarto-smart-mcp' ) );
				}

				if ( $parent > 0 ) {
					$args['parent'] = $parent;
				}

				if ( '' !== $name ) {
					$args['name'] = $name;
				}

				$result = wp_update_term( $term_id, $taxonomy, $args );
				break;

			case 'delete':
				if ( $term_id <= 0 ) {
					return $this->error( __( 'Provide a term id.', 'smarto-smart-mcp' ) );
				}

				$result = wp_delete_term( $term_id, $taxonomy );
				break;

			default:
				return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
		}

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		if ( true === $result ) {
			return $this->success(
				array(
					'deleted' => true,
					'message' => __( 'Term deleted.', 'smarto-smart-mcp' ),
				)
			);
		}

		return $this->success(
			array(
				'term_id' => (int) ( $result['term_id'] ?? $term_id ),
				'action'  => $action,
				'message' => __( 'Term saved.', 'smarto-smart-mcp' ),
			)
		);
	}
}
