<?php
/**
 * Taxonomy read tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Lists taxonomies and their terms. Read-only.
 */
class Taxonomy_Read_Tool extends Abstract_Tool {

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
		return 'taxonomy_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'List the site\'s taxonomies (categories, tags, custom taxonomies) and their terms.', 'smarto-smart-mcp' );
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
				'taxonomy' => array(
					'type'        => 'string',
					'description' => __( 'A specific taxonomy to list terms for (e.g. "category", "post_tag").', 'smarto-smart-mcp' ),
				),
				'search'   => array(
					'type'        => 'string',
					'description' => __( 'Search term names.', 'smarto-smart-mcp' ),
				),
				'limit'    => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 100,
					'description' => __( 'Maximum number of terms per taxonomy (default 25).', 'smarto-smart-mcp' ),
				),
			),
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
		$taxonomy = isset( $arguments['taxonomy'] ) ? sanitize_key( (string) $arguments['taxonomy'] ) : '';
		$search   = isset( $arguments['search'] ) ? sanitize_text_field( (string) $arguments['search'] ) : '';
		$limit    = isset( $arguments['limit'] ) ? min( 100, max( 1, (int) $arguments['limit'] ) ) : 25;

		// All public taxonomies, including custom ones.
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );

		if ( '' !== $taxonomy ) {
			$taxonomies = isset( $taxonomies[ $taxonomy ] ) ? array( $taxonomy => $taxonomies[ $taxonomy ] ) : array();
		}

		if ( empty( $taxonomies ) ) {
			return $this->error( __( 'Taxonomy not found.', 'smarto-smart-mcp' ) );
		}

		$result = array();

		foreach ( $taxonomies as $slug => $tax ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $slug,
					'hide_empty' => false,
					'number'     => $limit,
					'search'     => $search,
				)
			);

			$items = array();

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$items[] = array(
						'id'        => (int) $term->term_id,
						'name'      => $term->name,
						'slug'      => $term->slug,
						'count'     => (int) $term->count,
						'parent'    => (int) $term->parent,
						'permalink' => get_term_link( $term ),
					);
				}
			}

			$result[] = array(
				'slug'         => $slug,
				'name'         => $tax->labels->name ?? $slug,
				'hierarchical' => (bool) $tax->hierarchical,
				'term_count'   => count( $items ),
				'terms'        => $items,
			);
		}

		return $this->success( array( 'taxonomies' => $result ) );
	}
}
