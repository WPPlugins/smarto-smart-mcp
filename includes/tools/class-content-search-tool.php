<?php
/**
 * Search content across post types.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_Query;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Full-text search over posts, pages and custom post types.
 */
class Content_Search_Tool extends Abstract_Tool {

	private const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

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
		return 'content_search';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Search posts, pages and custom post types by keyword. Returns IDs, titles, types, statuses, dates, links and short excerpts.', 'smarto-smart-mcp' );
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
				'query'     => array(
					'type'        => 'string',
					'description' => __( 'Search words.', 'smarto-smart-mcp' ),
				),
				'post_type' => array(
					'type'        => 'string',
					'description' => __( 'Post type to search, or "any" for all editable types. Default "any".', 'smarto-smart-mcp' ),
				),
				'status'    => array(
					'type'        => 'array',
					'items'       => array(
						'type' => 'string',
						'enum' => self::STATUSES,
					),
					'description' => __( 'Statuses to include. Default: publish, draft, pending, private, future.', 'smarto-smart-mcp' ),
				),
				'per_page'  => array(
					'type'        => 'integer',
					'description' => __( 'Results per page, 1 to 50. Default 20.', 'smarto-smart-mcp' ),
				),
				'page'      => array(
					'type'        => 'integer',
					'description' => __( 'Page number. Default 1.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'query' ),
		);
	}

	/**
	 * Post types the user may see in the admin.
	 *
	 * @return string[]
	 */
	private function searchable_types(): array {
		return array_values( array_diff( get_post_types( array( 'show_ui' => true ) ), array( 'attachment', 'wp_block', 'wp_navigation' ) ) );
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$query = sanitize_text_field( (string) ( $arguments['query'] ?? '' ) );
		if ( '' === $query ) {
			return $this->error( __( 'Enter search words.', 'smarto-smart-mcp' ) );
		}

		$types     = $this->searchable_types();
		$requested = sanitize_key( (string) ( $arguments['post_type'] ?? 'any' ) );
		if ( 'any' !== $requested && '' !== $requested ) {
			if ( ! in_array( $requested, $types, true ) ) {
				return $this->error( __( 'Unknown or unsupported post type.', 'smarto-smart-mcp' ) );
			}
			$types = array( $requested );
		}

		$statuses = array_values( array_intersect( (array) ( $arguments['status'] ?? self::STATUSES ), self::STATUSES ) );
		if ( ! $statuses ) {
			$statuses = self::STATUSES;
		}

		$per_page = max( 1, min( 50, (int) ( $arguments['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $arguments['page'] ?? 1 ) );

		$wp_query = new WP_Query(
			array(
				's'                   => $query,
				'post_type'           => $types,
				'post_status'         => $statuses,
				'posts_per_page'      => $per_page,
				'paged'               => $page,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => false,
			)
		);

		$results = array();
		foreach ( $wp_query->posts as $post ) {
			// Unpublished items are only listed for users who may edit them.
			if ( 'publish' !== $post->post_status && ! user_can( $user, 'edit_post', $post->ID ) ) {
				continue;
			}
			$results[] = array(
				'id'      => $post->ID,
				'title'   => get_the_title( $post ),
				'type'    => $post->post_type,
				'status'  => $post->post_status,
				'date'    => $post->post_date,
				'link'    => get_permalink( $post ),
				'excerpt' => wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 30 ),
			);
		}

		return $this->success(
			array(
				'query'       => $query,
				'total'       => (int) $wp_query->found_posts,
				'total_pages' => (int) $wp_query->max_num_pages,
				'page'        => $page,
				'results'     => $results,
			)
		);
	}
}
