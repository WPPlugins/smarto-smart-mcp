<?php
/**
 * Read block editor data: block types, patterns and the blocks of a post.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets the AI understand block content before editing it with block_edit.
 */
class Block_Read_Tool extends Abstract_Tool {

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
		return 'block_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Read block editor (Gutenberg) data. list_types: registered block types. list_patterns / get_pattern: block patterns. post_blocks: the blocks of a post with their paths (like "2" or "2.0.1") for use with block_edit.', 'smarto-smart-mcp' );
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
					'enum'        => array( 'list_types', 'list_patterns', 'get_pattern', 'post_blocks' ),
					'description' => __( 'What to read.', 'smarto-smart-mcp' ),
				),
				'search'  => array(
					'type'        => 'string',
					'description' => __( 'Optional filter for list_types and list_patterns (name, title or category).', 'smarto-smart-mcp' ),
				),
				'name'    => array(
					'type'        => 'string',
					'description' => __( 'Pattern name for get_pattern.', 'smarto-smart-mcp' ),
				),
				'post_id' => array(
					'type'        => 'integer',
					'description' => __( 'Post ID for post_blocks.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Top-level blocks without the empty whitespace blocks parse_blocks() adds.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>>
	 */
	public static function top_blocks( array $blocks ): array {
		return array_values(
			array_filter(
				$blocks,
				static function ( $block ) {
					return null !== $block['blockName'] || '' !== trim( (string) $block['innerHTML'] );
				}
			)
		);
	}

	/**
	 * Flatten blocks into a readable outline with paths.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @param string                           $prefix Path prefix.
	 * @param array<int, array<string, mixed>> $out    Accumulator.
	 * @return array<int, array<string, mixed>>
	 */
	private function outline( array $blocks, string $prefix = '', array &$out = array() ): array {
		foreach ( $blocks as $i => $block ) {
			$path  = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$attrs = wp_json_encode( $block['attrs'] ?? array() );
			$out[] = array(
				'path'     => $path,
				'name'     => $block['blockName'] ?? 'core/freeform',
				'attrs'    => strlen( (string) $attrs ) > 600 ? substr( (string) $attrs, 0, 600 ) . '...' : $attrs,
				'text'     => wp_trim_words( wp_strip_all_tags( (string) $block['innerHTML'] ), 25 ),
				'children' => count( $block['innerBlocks'] ?? array() ),
			);
			if ( ! empty( $block['innerBlocks'] ) ) {
				$this->outline( $block['innerBlocks'], $path, $out );
			}
		}
		return $out;
	}

	/**
	 * Case-insensitive match against several strings.
	 *
	 * @param string   $search  Search text.
	 * @param string[] $haystack Candidate strings.
	 */
	private function matches( string $search, array $haystack ): bool {
		if ( '' === $search ) {
			return true;
		}
		foreach ( $haystack as $value ) {
			if ( false !== stripos( (string) $value, $search ) ) {
				return true;
			}
		}
		return false;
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
		$search = sanitize_text_field( (string) ( $arguments['search'] ?? '' ) );

		switch ( $action ) {
			case 'list_types':
				$types = array();
				foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $type ) {
					if ( ! $this->matches( $search, array( $type->name, $type->title, $type->category ) ) ) {
						continue;
					}
					$types[] = array(
						'name'        => $type->name,
						'title'       => $type->title,
						'category'    => $type->category,
						'description' => wp_trim_words( (string) $type->description, 20 ),
						'dynamic'     => $type->is_dynamic(),
					);
				}
				return $this->success(
					array(
						'count' => count( $types ),
						'types' => array_slice( $types, 0, 250 ),
					)
				);

			case 'list_patterns':
				$patterns = array();
				foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
					$categories = (array) ( $pattern['categories'] ?? array() );
					if ( ! $this->matches( $search, array_merge( array( $pattern['name'], $pattern['title'] ), $categories ) ) ) {
						continue;
					}
					$patterns[] = array(
						'name'       => $pattern['name'],
						'title'      => $pattern['title'],
						'categories' => $categories,
					);
				}
				return $this->success(
					array(
						'count'    => count( $patterns ),
						'patterns' => array_slice( $patterns, 0, 250 ),
					)
				);

			case 'get_pattern':
				$name    = sanitize_text_field( (string) ( $arguments['name'] ?? '' ) );
				$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
				if ( ! $pattern ) {
					return $this->error( __( 'Pattern not found.', 'smarto-smart-mcp' ) );
				}
				return $this->success(
					array(
						'name'    => $pattern['name'],
						'title'   => $pattern['title'],
						'content' => Content_Access::truncate( (string) $pattern['content'] ),
					)
				);

			case 'post_blocks':
				$post = Content_Access::editable_post( (int) ( $arguments['post_id'] ?? 0 ), $user );
				if ( is_string( $post ) ) {
					return $this->error( $post );
				}
				if ( Content_Access::is_elementor_post( $post ) ) {
					return $this->error( __( 'This page is built with Elementor. Use the Elementor tools instead.', 'smarto-smart-mcp' ) );
				}
				$blocks = self::top_blocks( parse_blocks( $post->post_content ) );
				return $this->success(
					array(
						'post_id'    => $post->ID,
						'has_blocks' => has_blocks( $post->post_content ),
						'blocks'     => $this->outline( $blocks ),
					)
				);
		}

		return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
	}
}
