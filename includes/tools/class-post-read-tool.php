<?php
/**
 * Post tools: read, create, edit, trash.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Search and read posts/pages.
 */
class Post_Read_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'post_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Search and read WordPress posts, pages, and custom post types.', 'smarto-smart-mcp' );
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
				'query'       => array(
					'type'        => 'string',
					'description' => __( 'Search keyword.', 'smarto-smart-mcp' ),
				),
				'post_type'   => array(
					'type'        => 'string',
					'description' => __( 'Post type to search (any public type, e.g. "post", "page", "product"). Defaults to all public types.', 'smarto-smart-mcp' ),
				),
				'post_status' => array(
					'type'        => 'string',
					'description' => __( 'Post status filter (any, publish, draft, pending, trash, etc.).', 'smarto-smart-mcp' ),
				),
				'author'      => array(
					'type'        => 'integer',
					'description' => __( 'Filter by author user id.', 'smarto-smart-mcp' ),
				),
				'limit'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 50,
					'description' => __( 'Maximum number of results.', 'smarto-smart-mcp' ),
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
		$post_type = isset( $arguments['post_type'] ) ? sanitize_key( (string) $arguments['post_type'] ) : '';

		// Validate against real post types; default to all public ones.
		if ( '' !== $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				return $this->error( __( 'Post type does not exist.', 'smarto-smart-mcp' ) );
			}

			$post_types = $post_type;
		} else {
			$post_types = array_values( (array) get_post_types( array( 'public' => true ), 'names' ) );
			$post_types = array_diff( $post_types, array( 'attachment' ) );
		}

		$args = array(
			'post_type'      => $post_types,
			'post_status'    => isset( $arguments['post_status'] ) ? sanitize_key( (string) $arguments['post_status'] ) : 'any',
			'posts_per_page' => min( 50, (int) ( $arguments['limit'] ?? 10 ) ),
			'no_found_rows'  => true,
		);

		if ( ! empty( $arguments['query'] ) ) {
			$args['s'] = sanitize_text_field( (string) $arguments['query'] );
		}

		if ( ! empty( $arguments['author'] ) ) {
			$args['author'] = (int) $arguments['author'];
		}

		$query = new \WP_Query( $args );
		$note  = '';
		if ( ! $query->posts && 'any' !== $args['post_status'] && isset( $args['s'] ) ) {
			// Nothing with that status: look in every status so a draft is not reported as missing.
			$args['post_status'] = 'any';
			$query               = new \WP_Query( $args );
			if ( $query->posts ) {
				$note = __( 'Nothing matched with the requested status, so these results include every status.', 'smarto-smart-mcp' );
			}
		}
		$posts = array();

		foreach ( $query->posts as $post ) {
			$posts[] = array(
				'id'        => (int) $post->ID,
				'title'     => get_the_title( $post ),
				'status'    => $post->post_status,
				'type'      => $post->post_type,
				'date'      => $post->post_date,
				'permalink' => get_permalink( $post ),
			);
		}

		return $this->success( array( 'posts' => $posts ) + ( '' !== $note ? array( 'note' => $note ) : array() ) );
	}
}
