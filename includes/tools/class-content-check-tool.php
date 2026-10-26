<?php
/**
 * Content quality check and site audit.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Page_Checker;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reports problems on one page, or across a batch of pages.
 */
class Content_Check_Tool extends Abstract_Tool {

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
		return 'content_check';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Check page quality. check_page lists problems on one post or page (Elementor or blocks): empty headings, buttons or images, missing alt text, heading order, buttons without links, broken internal links, hand-typed colors, missing meta description. audit_site checks a batch of pages and returns a score per page; continue with next_offset. Read only.', 'smarto-smart-mcp' );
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
				'action'    => array(
					'type' => 'string',
					'enum' => array( 'check_page', 'audit_site' ),
				),
				'post_id'   => array(
					'type'        => 'integer',
					'description' => __( 'Post or page id (check_page).', 'smarto-smart-mcp' ),
				),
				'post_type' => array(
					'type'        => 'string',
					'description' => __( 'Post type for audit_site (default page).', 'smarto-smart-mcp' ),
				),
				'limit'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 20,
					'description' => __( 'Pages per batch (default 10).', 'smarto-smart-mcp' ),
				),
				'offset'    => array(
					'type'        => 'integer',
					'description' => __( 'Batch offset (audit_site).', 'smarto-smart-mcp' ),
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
		$checker = new Page_Checker();

		if ( 'check_page' === ( $arguments['action'] ?? '' ) ) {
			$post_id = absint( $arguments['post_id'] ?? 0 );
			if ( ! $post_id || ! get_post( $post_id ) || ! user_can( $user, 'edit_post', $post_id ) ) {
				return $this->error( __( 'A post_id you can edit is required.', 'smarto-smart-mcp' ) );
			}
			return $this->success( $checker->check( $post_id ) );
		}

		if ( 'audit_site' !== ( $arguments['action'] ?? '' ) ) {
			return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
		}

		$post_type = sanitize_key( (string) ( $arguments['post_type'] ?? 'page' ) );
		if ( ! post_type_exists( $post_type ) ) {
			return $this->error( __( 'Unknown post type.', 'smarto-smart-mcp' ) );
		}
		$limit  = max( 1, min( 20, (int) ( $arguments['limit'] ?? 10 ) ) );
		$offset = max( 0, (int) ( $arguments['offset'] ?? 0 ) );

		$query = new \WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => false,
			)
		);

		$pages = array();
		foreach ( $query->posts as $post_id ) {
			if ( ! user_can( $user, 'edit_post', (int) $post_id ) ) {
				continue;
			}
			$result  = $checker->check( (int) $post_id );
			$pages[] = array(
				'post_id' => $result['post_id'],
				'title'   => $result['title'],
				'score'   => $result['score'],
				'counts'  => $result['counts'],
				'top'     => array_map( static fn( $i ) => $i['message'], array_slice( $result['issues'], 0, 3 ) ),
			);
		}
		usort( $pages, static fn( $a, $b ) => $a['score'] <=> $b['score'] );

		$next = $offset + $limit;
		return $this->success(
			array(
				'post_type'   => $post_type,
				'checked'     => count( $pages ),
				'total'       => (int) $query->found_posts,
				'pages'       => $pages,
				'next_offset' => $next < (int) $query->found_posts ? $next : null,
			)
		);
	}
}
