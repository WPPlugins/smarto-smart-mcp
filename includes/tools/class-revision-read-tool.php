<?php
/**
 * Read post revisions.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_Post;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * List, view and compare revisions of a post or page.
 */
class Revision_Read_Tool extends Abstract_Tool {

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
		return 'revision_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Work with saved revisions of a post or page: list them, read one, or compare a revision with another revision or with the current version.', 'smarto-smart-mcp' );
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
					'enum'        => array( 'list', 'get', 'compare' ),
					'description' => __( 'list: revisions of post_id. get: one revision_id. compare: revision_id against compare_to (another revision ID, or omitted for the current version).', 'smarto-smart-mcp' ),
				),
				'post_id'     => array(
					'type'        => 'integer',
					'description' => __( 'Post ID (for list).', 'smarto-smart-mcp' ),
				),
				'revision_id' => array(
					'type'        => 'integer',
					'description' => __( 'Revision ID (for get and compare).', 'smarto-smart-mcp' ),
				),
				'compare_to'  => array(
					'type'        => 'integer',
					'description' => __( 'Optional revision ID to compare with. Omit to compare with the current version.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Load a revision whose parent post the user may edit.
	 *
	 * @param int     $revision_id Revision ID.
	 * @param WP_User $user        Invoking user.
	 * @return WP_Post|string
	 */
	public static function editable_revision( int $revision_id, WP_User $user ) {
		$revision = $revision_id > 0 ? wp_get_post_revision( $revision_id ) : null;
		if ( ! $revision instanceof WP_Post ) {
			return __( 'Revision not found.', 'smarto-smart-mcp' );
		}
		$parent = Content_Access::editable_post( (int) $revision->post_parent, $user );
		return is_string( $parent ) ? $parent : $revision;
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );

		if ( 'list' === $action ) {
			$post = Content_Access::editable_post( (int) ( $arguments['post_id'] ?? 0 ), $user );
			if ( is_string( $post ) ) {
				return $this->error( $post );
			}
			if ( ! wp_revisions_enabled( $post ) ) {
				return $this->error( __( 'Revisions are disabled for this content type.', 'smarto-smart-mcp' ) );
			}
			$list = array();
			foreach ( wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 50 ) ) as $revision ) {
				$list[] = array(
					'revision_id' => $revision->ID,
					'date'        => $revision->post_modified,
					'author'      => get_the_author_meta( 'display_name', (int) $revision->post_author ),
					'title'       => $revision->post_title,
					'autosave'    => wp_is_post_autosave( $revision ) ? true : false,
				);
			}
			return $this->success(
				array(
					'post_id'   => $post->ID,
					'title'     => get_the_title( $post ),
					'revisions' => $list,
				)
			);
		}

		$revision = self::editable_revision( (int) ( $arguments['revision_id'] ?? 0 ), $user );
		if ( is_string( $revision ) ) {
			return $this->error( $revision );
		}

		if ( 'get' === $action ) {
			return $this->success(
				array(
					'revision_id' => $revision->ID,
					'post_id'     => (int) $revision->post_parent,
					'date'        => $revision->post_modified,
					'title'       => $revision->post_title,
					'excerpt'     => $revision->post_excerpt,
					'content'     => Content_Access::truncate( $revision->post_content ),
				)
			);
		}

		if ( 'compare' === $action ) {
			$compare_to = (int) ( $arguments['compare_to'] ?? 0 );
			if ( $compare_to > 0 ) {
				$other = self::editable_revision( $compare_to, $user );
				if ( is_string( $other ) ) {
					return $this->error( $other );
				}
				if ( (int) $other->post_parent !== (int) $revision->post_parent ) {
					return $this->error( __( 'Both revisions must belong to the same post.', 'smarto-smart-mcp' ) );
				}
				$label = sprintf( 'revision %d', $other->ID );
			} else {
				$other = get_post( (int) $revision->post_parent );
				$label = 'current version';
			}

			return $this->success(
				array(
					'from'          => sprintf( 'revision %d', $revision->ID ),
					'to'            => $label,
					'title_changed' => $revision->post_title !== $other->post_title,
					'title_from'    => $revision->post_title,
					'title_to'      => $other->post_title,
					'content_diff'  => Content_Access::line_diff( $revision->post_content, $other->post_content ),
				)
			);
		}

		return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
	}
}
