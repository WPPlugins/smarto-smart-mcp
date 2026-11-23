<?php
/**
 * Draft mode: content the AI makes waits for a person to publish it.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use SmartMCP\Settings\Settings;
use SmartMCP\Tools\Tool_Runner;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * With the "drafts" setting, while a Smart MCP tool runs:
 *
 * - new posts, pages and products are saved as drafts instead of published,
 *   scheduled or private;
 * - content that is not live yet stays unpublished when the AI tries to
 *   publish it, so a draft cannot be published in a second call.
 *
 * Edits to content that is already live are not held. Only public content
 * types count; templates, menus, blocks and media keep working as before.
 */
final class Draft_Mode {

	public const OFF = 'off';

	public const DRAFTS = 'drafts';

	private const HELD = array( 'publish', 'future', 'private' );

	/**
	 * Post meta that marks a draft the AI made while draft mode was on. It is
	 * what the Dashboard counts as "waiting for review"; it stops counting once
	 * a person publishes the post.
	 */
	public const META = '_smartmcp_held_draft';

	/**
	 * Public types that are building blocks rather than content, never held.
	 */
	private const SKIP_TYPES = array( 'attachment', 'nav_menu_item', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'elementor_library', 'et_pb_layout', 'product_variation', 'smartmcp_skill' );

	/**
	 * Whether the next inserted post was held.
	 *
	 * @var bool
	 */
	private static bool $pending = false;

	/**
	 * Post ids held during this request.
	 *
	 * @var array<int, true>
	 */
	private static array $held = array();

	/**
	 * Hook WordPress writes.
	 */
	public static function register(): void {
		add_filter( 'wp_insert_post_data', array( self::class, 'filter' ), 99, 2 );
		add_action( 'wp_insert_post', array( self::class, 'inserted' ), 10, 1 );
	}

	/**
	 * Whether draft mode is on.
	 */
	public static function enabled(): bool {
		return self::DRAFTS === Settings::get_instance()->get( 'draft_mode', self::OFF );
	}

	/**
	 * Keep AI-made content unpublished.
	 *
	 * @param array<string, mixed> $data    Sanitized post fields.
	 * @param array<string, mixed> $postarr Raw post fields.
	 * @return array<string, mixed>
	 */
	public static function filter( $data, $postarr ) {
		if ( ! is_array( $data ) || ! Tool_Runner::is_running() || Change_Tracker::is_restoring() || ! self::enabled() ) {
			return $data;
		}
		$status = (string) ( $data['post_status'] ?? '' );
		$type   = (string) ( $data['post_type'] ?? '' );
		if ( ! in_array( $status, self::HELD, true ) || ! self::applies( $type ) ) {
			return $data;
		}

		$id  = (int) ( $postarr['ID'] ?? 0 );
		$old = $id ? get_post_status( $id ) : false;
		if ( $old && in_array( $old, self::HELD, true ) ) {
			return $data; // Already live: edits go through as before.
		}

		$data['post_status'] = $old && 'pending' === $old ? 'pending' : 'draft';
		if ( $id ) {
			self::$held[ $id ] = true;
		} else {
			self::$pending = true;
		}
		return $data;
	}

	/**
	 * Remember the id of a new post that was held.
	 *
	 * @param int $post_id Post id.
	 */
	public static function inserted( $post_id ): void {
		if ( self::$pending ) {
			self::$pending                = false;
			self::$held[ (int) $post_id ] = true;
		}
	}

	/**
	 * Return and clear the held post ids.
	 *
	 * @return int[]
	 */
	public static function take_held(): array {
		$ids           = array_keys( self::$held );
		self::$held    = array();
		self::$pending = false;
		return $ids;
	}

	/**
	 * Remember posts that were held, so the Dashboard can list them.
	 *
	 * @param int[] $ids Post ids.
	 */
	public static function mark( array $ids ): void {
		foreach ( $ids as $id ) {
			update_post_meta( (int) $id, self::META, time() );
		}
	}

	/**
	 * Drafts the AI made in draft mode that still wait for review.
	 *
	 * @param int $limit How many to list.
	 * @return array{total: int, items: array<int, array{title: string, url: string}>}
	 */
	public static function waiting( int $limit = 3 ): array {
		$query = new \WP_Query(
			array(
				'post_type'              => 'any',
				'post_status'            => array( 'draft', 'pending' ),
				'meta_key'               => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small indexed lookup of our own flag, on the Dashboard only.
				'posts_per_page'         => max( 1, $limit ),
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => false,
				'update_post_term_cache' => false,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			$url = get_edit_post_link( $post->ID, 'raw' );
			if ( ! $url ) {
				continue;
			}
			$title   = get_the_title( $post );
			$items[] = array(
				'title' => '' !== $title ? $title : __( '(no title)', 'smarto-smart-mcp' ),
				'url'   => $url,
			);
		}

		return array(
			'total' => (int) $query->found_posts,
			'items' => $items,
		);
	}

	/**
	 * Whether a post type is content draft mode holds.
	 *
	 * @param string $type Post type.
	 */
	private static function applies( string $type ): bool {
		$applies = '' !== $type && ! in_array( $type, self::SKIP_TYPES, true ) && is_post_type_viewable( $type );
		/**
		 * Filters whether draft mode holds content of this post type.
		 *
		 * @param bool   $applies Whether it holds.
		 * @param string $type    Post type.
		 */
		return (bool) apply_filters( 'smartmcp_draft_mode_applies', $applies, $type );
	}
}
