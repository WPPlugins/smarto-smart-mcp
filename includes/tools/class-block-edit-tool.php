<?php
/**
 * Edit the blocks of a post.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use InvalidArgumentException;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Insert, replace, update, move or remove blocks in a post's content, using
 * the paths from block_read. All markup is filtered with the post content
 * rules (no scripts or event handlers) and the post is saved through
 * wp_update_post(), which keeps a revision.
 */
class Block_Edit_Tool extends Abstract_Tool {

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
		return 'block_edit';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Edit the blocks of a post or page. insert: add block markup before/after a path, inside a container block, or at the end. replace: swap the block at a path for new markup. update_attrs: merge attributes into a block (best for dynamic blocks). move: move a block up or down. remove: delete a block. Get paths from block_read post_blocks first.', 'smarto-smart-mcp' );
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
				'post_id'    => array(
					'type'        => 'integer',
					'description' => __( 'Post ID.', 'smarto-smart-mcp' ),
				),
				'action'     => array(
					'type'        => 'string',
					'enum'        => array( 'insert', 'replace', 'update_attrs', 'move', 'remove' ),
					'description' => __( 'Edit to perform.', 'smarto-smart-mcp' ),
				),
				'path'       => array(
					'type'        => 'string',
					'description' => __( 'Block path from block_read, e.g. "3" or "1.0.2". Optional for insert (appends to the end).', 'smarto-smart-mcp' ),
				),
				'position'   => array(
					'type'        => 'string',
					'enum'        => array( 'before', 'after', 'inside' ),
					'description' => __( 'For insert with a path: before or after that block, or inside it (appended to a container such as a group or column). Default after.', 'smarto-smart-mcp' ),
				),
				'markup'     => array(
					'type'        => 'string',
					'description' => __( 'Serialized block markup for insert and replace, e.g. <!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->.', 'smarto-smart-mcp' ),
				),
				'attrs_json' => array(
					'type'        => 'string',
					'description' => __( 'JSON object of attributes to merge, for update_attrs.', 'smarto-smart-mcp' ),
				),
				'direction'  => array(
					'type'        => 'string',
					'enum'        => array( 'up', 'down' ),
					'description' => __( 'For move.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'post_id', 'action' ),
		);
	}

	/**
	 * Parse a path like "1.0.2" into indexes.
	 *
	 * @param string $path Path.
	 * @return int[]
	 */
	private function parse_path( string $path ): array {
		if ( ! preg_match( '/^\d{1,4}(\.\d{1,4}){0,15}$/', $path ) ) {
			throw new InvalidArgumentException( esc_html__( 'Invalid block path. Use the paths from block_read, like "2" or "2.0.1".', 'smarto-smart-mcp' ) );
		}
		return array_map( 'intval', explode( '.', $path ) );
	}

	/**
	 * Parse new markup into named blocks after filtering it.
	 *
	 * @param string $markup Markup.
	 * @return array<int, array<string, mixed>>
	 */
	private function parse_markup( string $markup ): array {
		$blocks = Block_Read_Tool::top_blocks( parse_blocks( Content_Access::clean_html( $markup ) ) );
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] ) {
				throw new InvalidArgumentException( esc_html__( 'Markup must be block markup with <!-- wp:... --> comments, not plain HTML.', 'smarto-smart-mcp' ) );
			}
		}
		if ( ! $blocks ) {
			throw new InvalidArgumentException( esc_html( Content_Access::with_removed_tags( __( 'No blocks found in the markup.', 'smarto-smart-mcp' ) ) ) );
		}
		return $blocks;
	}

	/**
	 * Walk to the parent of the last path index and run $callback( container, index ).
	 * The document root is a pseudo block with 'root' => true.
	 *
	 * @param array<string, mixed> $node Current node (by reference).
	 * @param int[]                $path Remaining path.
	 * @param callable            $callback   Callback receiving the parent by reference.
	 * @return mixed
	 */
	private function apply( array &$node, array $path, callable $callback ) {
		$index = array_shift( $path );
		if ( ! $path ) {
			return $callback( $node, $index );
		}
		if ( ! isset( $node['innerBlocks'][ $index ] ) ) {
			throw new InvalidArgumentException( esc_html__( 'No block exists at that path.', 'smarto-smart-mcp' ) );
		}
		return $this->apply( $node['innerBlocks'][ $index ], $path, $callback );
	}

	/**
	 * Positions of the inner-block placeholders (null) in a block's innerContent.
	 *
	 * @param array<string, mixed> $container Parent block.
	 * @return int[]
	 */
	private function placeholders( array $container ): array {
		return array_keys( $container['innerContent'], null, true );
	}

	/**
	 * Insert blocks into a parent at child index $at, keeping innerContent in sync.
	 *
	 * @param array<string, mixed>             $container Parent (by reference).
	 * @param int                              $at     Child index.
	 * @param array<int, array<string, mixed>> $blocks_to_add    Blocks to insert.
	 */
	private function insert_children( array &$container, int $at, array $blocks_to_add ): void {
		$count = count( $container['innerBlocks'] );
		$at    = max( 0, min( $at, $count ) );

		if ( empty( $container['root'] ) ) {
			$slots = $this->placeholders( $container );
			if ( $at < count( $slots ) ) {
				$pos = $slots[ $at ];
			} elseif ( $slots ) {
				$pos = end( $slots ) + 1;
			} elseif ( count( $container['innerContent'] ) >= 2 ) {
				// Empty container: place the blocks before the closing markup.
				$pos = count( $container['innerContent'] ) - 1;
			} else {
				throw new InvalidArgumentException( esc_html__( 'This block cannot hold inner blocks.', 'smarto-smart-mcp' ) );
			}
			array_splice( $container['innerContent'], $pos, 0, array_fill( 0, count( $blocks_to_add ), null ) );
		}
		array_splice( $container['innerBlocks'], $at, 0, $blocks_to_add );
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$post = Content_Access::editable_post( (int) ( $arguments['post_id'] ?? 0 ), $user );
		if ( is_string( $post ) ) {
			return $this->error( $post );
		}
		if ( Content_Access::is_elementor_post( $post ) ) {
			return $this->error( __( 'This page is built with Elementor. Use the Elementor tools instead.', 'smarto-smart-mcp' ) );
		}

		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );
		$root   = array(
			'root'        => true,
			'innerBlocks' => Block_Read_Tool::top_blocks( parse_blocks( $post->post_content ) ),
		);

		try {
			switch ( $action ) {
				case 'insert':
					$blocks_to_add = $this->parse_markup( (string) ( $arguments['markup'] ?? '' ) );
					$path          = (string) ( $arguments['path'] ?? '' );
					if ( '' === $path ) {
						$this->insert_children( $root, count( $root['innerBlocks'] ), $blocks_to_add );
						break;
					}
					$indexes  = $this->parse_path( $path );
					$position = sanitize_key( (string) ( $arguments['position'] ?? 'after' ) );
					if ( 'inside' === $position ) {
						$indexes[] = PHP_INT_MAX; // Append to the target's children.
					}
					$this->apply(
						$root,
						$indexes,
						function ( array &$container, int $index ) use ( $blocks_to_add, $position ) {
							if ( PHP_INT_MAX !== $index && ! isset( $container['innerBlocks'][ $index ] ) ) {
								throw new InvalidArgumentException( esc_html__( 'No block exists at that path.', 'smarto-smart-mcp' ) );
							}
							$at = PHP_INT_MAX === $index ? count( $container['innerBlocks'] ) : ( 'before' === $position ? $index : $index + 1 );
							$this->insert_children( $container, $at, $blocks_to_add );
						}
					);
					break;

				case 'replace':
					$blocks_to_add = $this->parse_markup( (string) ( $arguments['markup'] ?? '' ) );
					if ( 1 !== count( $blocks_to_add ) ) {
						throw new InvalidArgumentException( esc_html__( 'replace takes markup for exactly one block. Use insert for more.', 'smarto-smart-mcp' ) );
					}
					$this->apply(
						$root,
						$this->parse_path( (string) ( $arguments['path'] ?? '' ) ),
						static function ( array &$container, int $index ) use ( $blocks_to_add ) {
							if ( ! isset( $container['innerBlocks'][ $index ] ) ) {
								throw new InvalidArgumentException( esc_html__( 'No block exists at that path.', 'smarto-smart-mcp' ) );
							}
							$container['innerBlocks'][ $index ] = $blocks_to_add[0];
						}
					);
					break;

				case 'update_attrs':
					$attrs = json_decode( (string) ( $arguments['attrs_json'] ?? '' ), true );
					if ( ! is_array( $attrs ) ) {
						throw new InvalidArgumentException( esc_html__( 'attrs_json must be a JSON object.', 'smarto-smart-mcp' ) );
					}
					$attrs = Content_Access::clean_value( $attrs );
					$this->apply(
						$root,
						$this->parse_path( (string) ( $arguments['path'] ?? '' ) ),
						static function ( array &$container, int $index ) use ( $attrs ) {
							if ( ! isset( $container['innerBlocks'][ $index ]['blockName'] ) ) {
								throw new InvalidArgumentException( esc_html__( 'No block exists at that path.', 'smarto-smart-mcp' ) );
							}
							$container['innerBlocks'][ $index ]['attrs'] = array_merge( (array) $container['innerBlocks'][ $index ]['attrs'], $attrs );
						}
					);
					break;

				case 'move':
					$direction = sanitize_key( (string) ( $arguments['direction'] ?? '' ) );
					$this->apply(
						$root,
						$this->parse_path( (string) ( $arguments['path'] ?? '' ) ),
						static function ( array &$container, int $index ) use ( $direction ) {
							$target = 'up' === $direction ? $index - 1 : $index + 1;
							if ( ! isset( $container['innerBlocks'][ $index ], $container['innerBlocks'][ $target ] ) ) {
								throw new InvalidArgumentException( esc_html__( 'The block cannot move further in that direction.', 'smarto-smart-mcp' ) );
							}
							// Placeholders in innerContent are identical, so only the order of blocks changes.
							$swap                                = $container['innerBlocks'][ $index ];
							$container['innerBlocks'][ $index ]  = $container['innerBlocks'][ $target ];
							$container['innerBlocks'][ $target ] = $swap;
						}
					);
					break;

				case 'remove':
					$this->apply(
						$root,
						$this->parse_path( (string) ( $arguments['path'] ?? '' ) ),
						function ( array &$container, int $index ) {
							if ( ! isset( $container['innerBlocks'][ $index ] ) ) {
								throw new InvalidArgumentException( esc_html__( 'No block exists at that path.', 'smarto-smart-mcp' ) );
							}
							if ( empty( $container['root'] ) ) {
								$slots = $this->placeholders( $container );
								array_splice( $container['innerContent'], $slots[ $index ], 1 );
							}
							array_splice( $container['innerBlocks'], $index, 1 );
						}
					);
					break;

				default:
					return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
			}
		} catch ( InvalidArgumentException $e ) {
			return $this->error( $e->getMessage() );
		}

		$content = implode( "\n\n", array_map( 'serialize_block', $root['innerBlocks'] ) );
		$result  = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		return $this->success(
			array(
				'post_id' => $post->ID,
				'action'  => $action,
				'blocks'  => count( $root['innerBlocks'] ),
			)
		);
	}
}
