<?php
/**
 * Edit a live page on a draft copy first.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Change_Tracker;
use SmartMCP\Services\Elementor_Sanitizer;
use SmartMCP\Services\Elementor_Tree;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * start makes a private draft copy of a page, the AI edits the copy and
 * shares a preview link, publish copies the result onto the live page.
 */
class Safe_Edit_Tool extends Abstract_Tool {

	private const META = '_smartmcp_safe_edit_of';

	private const SKIP_META = array( self::META, Change_Tracker::META, '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_elementor_css', '_elementor_page_assets', '_elementor_element_cache' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'safe_edit';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Change a live page without visitors seeing work in progress. start makes a draft copy and returns copy_id and a preview link: make all edits on copy_id with the normal tools, share the preview link, then call publish when the user is happy (the live page gets the new content, its address stays the same) or discard to throw the copy away. Use for bigger changes to published pages.', 'smarto-smart-mcp' );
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
					'type' => 'string',
					'enum' => array( 'start', 'publish', 'discard' ),
				),
				'post_id' => array(
					'type'        => 'integer',
					'description' => __( 'Live page id (start).', 'smarto-smart-mcp' ),
				),
				'copy_id' => array(
					'type'        => 'integer',
					'description' => __( 'Draft copy id (publish/discard).', 'smarto-smart-mcp' ),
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
		$action = (string) ( $arguments['action'] ?? '' );

		if ( 'start' === $action ) {
			return $this->start( absint( $arguments['post_id'] ?? 0 ), $user );
		}

		$copy_id     = absint( $arguments['copy_id'] ?? 0 );
		$original_id = (int) get_post_meta( $copy_id, self::META, true );
		if ( ! $copy_id || ! $original_id || ! get_post( $original_id ) ) {
			return $this->error( __( 'copy_id is not a safe edit copy.', 'smarto-smart-mcp' ) );
		}
		if ( ! user_can( $user, 'edit_post', $copy_id ) || ! user_can( $user, 'edit_post', $original_id ) ) {
			return $this->error( __( 'You cannot edit this page.', 'smarto-smart-mcp' ) );
		}

		if ( 'discard' === $action ) {
			wp_delete_post( $copy_id, true );
			return $this->success(
				array(
					'discarded' => true,
					'post_id'   => $original_id,
				)
			);
		}

		if ( 'publish' !== $action ) {
			return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
		}

		$copy = get_post( $copy_id );
		Elementor_Sanitizer::without(
			function () use ( $copy, $original_id ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'           => $original_id,
							'post_title'   => $copy->post_title,
							'post_content' => $copy->post_content,
							'post_excerpt' => $copy->post_excerpt,
						)
					)
				);
				$this->copy_meta( $copy->ID, $original_id );
				$this->copy_terms( $copy->ID, $original_id, $copy->post_type );
			}
		);
		wp_delete_post( $copy_id, true );
		Elementor_Tree::clear_cache();

		return $this->success(
			array(
				'published' => true,
				'post_id'   => $original_id,
				'url'       => get_permalink( $original_id ),
			)
		);
	}

	/**
	 * Create (or reuse) the draft copy.
	 *
	 * @param int     $post_id Live page id.
	 * @param WP_User $user    User.
	 * @return array<string, mixed>
	 */
	private function start( int $post_id, WP_User $user ): array {
		$post = get_post( $post_id );
		if ( ! $post || ! user_can( $user, 'edit_post', $post_id ) ) {
			return $this->error( __( 'A post_id you can edit is required.', 'smarto-smart-mcp' ) );
		}
		if ( get_post_meta( $post_id, self::META, true ) ) {
			return $this->error( __( 'This is already a draft copy. Edit it directly.', 'smarto-smart-mcp' ) );
		}

		$existing = get_posts(
			array(
				'post_type'   => $post->post_type,
				'post_status' => 'draft',
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- Small lookup for an existing copy.
				'meta_value'  => $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value -- Small lookup for an existing copy.
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		if ( $existing ) {
			return $this->copy_result( (int) $existing[0], $post_id, true );
		}

		$copy_id = Elementor_Sanitizer::without(
			function () use ( $post, $user ) {
				$id = wp_insert_post(
					wp_slash(
						array(
							'post_type'      => $post->post_type,
							'post_status'    => 'draft',
							'post_title'     => $post->post_title,
							'post_content'   => $post->post_content,
							'post_excerpt'   => $post->post_excerpt,
							'post_parent'    => $post->post_parent,
							'menu_order'     => $post->menu_order,
							'comment_status' => $post->comment_status,
							'post_author'    => $user->ID,
						)
					),
					true
				);
				if ( ! is_wp_error( $id ) ) {
					$this->copy_meta( $post->ID, (int) $id );
					$this->copy_terms( $post->ID, (int) $id, $post->post_type );
					update_post_meta( (int) $id, self::META, $post->ID );
				}
				return $id;
			}
		);

		if ( is_wp_error( $copy_id ) ) {
			return $this->error( $copy_id->get_error_message() );
		}

		return $this->copy_result( (int) $copy_id, $post_id, false );
	}

	/**
	 * Result for a copy.
	 *
	 * @param int  $copy_id  Copy id.
	 * @param int  $post_id  Live page id.
	 * @param bool $existing Whether the copy already existed.
	 * @return array<string, mixed>
	 */
	private function copy_result( int $copy_id, int $post_id, bool $existing ): array {
		return $this->success(
			array(
				'copy_id'     => $copy_id,
				'post_id'     => $post_id,
				'existing'    => $existing,
				'preview_url' => Content_Access::site_scheme( (string) get_preview_post_link( $copy_id ) ),
				'next'        => __( 'Edit copy_id with the normal tools, share preview_url, then call safe_edit publish or discard.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Replace the target's meta with the source's meta.
	 *
	 * @param int $from Source post id.
	 * @param int $to   Target post id.
	 */
	private function copy_meta( int $from, int $to ): void {
		$source = (array) get_post_meta( $from );
		foreach ( array_keys( (array) get_post_meta( $to ) ) as $key ) {
			if ( ! isset( $source[ $key ] ) && ! in_array( (string) $key, self::SKIP_META, true ) ) {
				delete_post_meta( $to, $key );
			}
		}
		foreach ( $source as $key => $values ) {
			if ( in_array( (string) $key, self::SKIP_META, true ) ) {
				continue;
			}
			delete_post_meta( $to, $key );
			foreach ( (array) $values as $value ) {
				add_post_meta( $to, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Copy taxonomy terms.
	 *
	 * @param int    $from      Source post id.
	 * @param int    $to        Target post id.
	 * @param string $post_type Post type.
	 */
	private function copy_terms( int $from, int $to, string $post_type ): void {
		foreach ( get_object_taxonomies( $post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $from, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				wp_set_object_terms( $to, $terms, $taxonomy );
			}
		}
	}
}
