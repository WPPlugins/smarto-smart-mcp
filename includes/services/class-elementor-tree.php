<?php
/**
 * Central Elementor element tree engine.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use WP_Error;

/**
 * Reliable recursive manipulation of native Elementor `_elementor_data` trees,
 * plus the shared load/save/cache helpers used by every Elementor tool.
 *
 * All mutation methods are immutable: they return a new tree (or a WP_Error)
 * and never mutate the caller's array in place. This avoids the subtle
 * reference bugs that come from passing nested arrays by reference.
 */
class Elementor_Tree {

	/**
	 * Characters used for generated element IDs.
	 */
	private const ID_CHARS = 'abcdef0123456789';

	/**
	 * Load and decode a page's `_elementor_data`.
	 *
	 * @param int $page_id Page ID.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function load( int $page_id ): array|WP_Error {
		$raw = get_post_meta( $page_id, '_elementor_data', true );

		if ( ! $raw ) {
			return new WP_Error(
				'smartmcp_elementor_empty',
				__( 'Page has no Elementor data.', 'smarto-smart-mcp' )
			);
		}

		return Elementor_Data::decode( $raw );
	}

	/**
	 * Validate and persist an element tree, then clear Elementor CSS cache.
	 *
	 * @param int                            $page_id  Page ID.
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @return true|WP_Error
	 */
	public static function save( int $page_id, array $elements ): bool|WP_Error {
		$valid = Elementor_Data::validate( $elements );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$json = Elementor_Data::encode( $elements );

		if ( is_wp_error( $json ) ) {
			return $json;
		}

		update_post_meta( $page_id, '_elementor_data', wp_slash( $json ) );

		self::clear_cache();

		return true;
	}

	/**
	 * Clear Elementor's CSS cache using the correct Plugin::$instance pattern.
	 */
	public static function clear_cache(): void {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}

		$instance = \Elementor\Plugin::$instance;

		if ( ! $instance || ! isset( $instance->files_manager ) ) {
			return;
		}

		try {
			$instance->files_manager->clear_cache();
		} catch ( \Throwable $e ) {
			// Cache clearing is best-effort.
		}
	}

	/**
	 * Generate a unique 10-character hex element ID.
	 */
	public static function generate_id(): string {
		$id = '';

		for ( $i = 0; $i < 10; $i++ ) {
			$id .= self::ID_CHARS[ wp_rand( 0, 15 ) ];
		}

		return $id;
	}

	/**
	 * Recursively fill in any missing element IDs.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @return array<int, array<string, mixed>>
	 */
	public static function ensure_ids( array $elements ): array {
		foreach ( $elements as &$element ) {
			if ( empty( $element['id'] ) ) {
				$element['id'] = self::generate_id();
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::ensure_ids( $element['elements'] );
			}
		}

		return $elements;
	}

	/**
	 * Find an element node by ID.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @return array<string, mixed>|null
	 */
	public static function find( array $elements, string $element_id ): ?array {
		foreach ( $elements as $element ) {
			if ( ( $element['id'] ?? '' ) === $element_id ) {
				return $element;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found = self::find( $element['elements'], $element_id );

				if ( null !== $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * Whether an element ID exists anywhere in the tree.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 */
	public static function contains( array $elements, string $element_id ): bool {
		return in_array( $element_id, self::collect_ids( $elements ), true );
	}

	/**
	 * Collect every element ID in the tree, depth-first.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @return array<int, string>
	 */
	public static function collect_ids( array $elements ): array {
		$ids = array();

		foreach ( $elements as $element ) {
			if ( isset( $element['id'] ) && '' !== $element['id'] ) {
				$ids[] = (string) $element['id'];
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$ids = array_merge( $ids, self::collect_ids( $element['elements'] ) );
			}
		}

		return $ids;
	}

	/**
	 * Count every element recursively.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 */
	public static function count_elements( array $elements ): int {
		return count( self::collect_ids( $elements ) );
	}

	/**
	 * Insert a node under a parent (or at root when parent_id is empty).
	 *
	 * @param array<int, array<string, mixed>> $elements  Element tree.
	 * @param string                           $parent_id Parent ID ('' for root).
	 * @param array<string, mixed>             $node      Node to insert.
	 * @param int|null                         $position  Position (null = append).
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function insert( array $elements, string $parent_id, array $node, ?int $position = null ): array|WP_Error {
		if ( '' === $parent_id ) {
			$index = self::resolve_position( $elements, $position );
			array_splice( $elements, $index, 0, array( $node ) );

			return $elements;
		}

		$result = self::insert_into( $elements, $parent_id, $node, $position );

		if ( null === $result ) {
			return new WP_Error(
				'smartmcp_elementor_parent_not_found',
				__( 'Parent element not found.', 'smarto-smart-mcp' )
			);
		}

		return $result;
	}

	/**
	 * Remove an element and its subtree.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function remove( array $elements, string $element_id ): array|WP_Error {
		$result = self::remove_from( $elements, $element_id );

		if ( null === $result ) {
			return new WP_Error(
				'smartmcp_elementor_not_found',
				__( 'Element not found.', 'smarto-smart-mcp' )
			);
		}

		return $result;
	}

	/**
	 * Merge settings into an element.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @param array<string, mixed>             $settings   Settings to merge.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function update( array $elements, string $element_id, array $settings ): array|WP_Error {
		$result = self::update_in( $elements, $element_id, $settings );

		if ( null === $result ) {
			return new WP_Error(
				'smartmcp_elementor_not_found',
				__( 'Element not found.', 'smarto-smart-mcp' )
			);
		}

		return $result;
	}

	/**
	 * Merge top-level node fields (e.g. V4 style/classes/interactions/version)
	 * into an element without touching its `settings`.
	 *
	 * A `null` value removes the key.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @param array<string, mixed>             $fields     Top-level fields.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function set_node_fields( array $elements, string $element_id, array $fields ): array|WP_Error {
		$result = self::set_fields_in( $elements, $element_id, $fields );

		if ( null === $result ) {
			return new WP_Error(
				'smartmcp_elementor_not_found',
				__( 'Element not found.', 'smarto-smart-mcp' )
			);
		}

		return $result;
	}

	/**
	 * Move an element to a new parent and position.
	 *
	 * @param array<int, array<string, mixed>> $elements      Element tree.
	 * @param string                           $element_id    Element to move.
	 * @param string                           $new_parent_id Destination parent ('' for root).
	 * @param int|null                         $position      Destination position (null = append).
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function move( array $elements, string $element_id, string $new_parent_id, ?int $position = null ): array|WP_Error {
		$node = self::find( $elements, $element_id );

		if ( null === $node ) {
			return new WP_Error(
				'smartmcp_elementor_not_found',
				__( 'Element not found.', 'smarto-smart-mcp' )
			);
		}

		if ( $new_parent_id === $element_id ) {
			return new WP_Error(
				'smartmcp_elementor_cycle',
				__( 'Cannot move an element into itself.', 'smarto-smart-mcp' )
			);
		}

		if ( '' !== $new_parent_id && self::contains( $node['elements'] ?? array(), $new_parent_id ) ) {
			return new WP_Error(
				'smartmcp_elementor_cycle',
				__( 'Cannot move an element into its own subtree.', 'smarto-smart-mcp' )
			);
		}

		$without = self::remove( $elements, $element_id );

		if ( is_wp_error( $without ) ) {
			return $without;
		}

		return self::insert( $without, $new_parent_id, $node, $position );
	}

	/**
	 * Reorder the direct children of a parent (or root when parent_id is empty).
	 *
	 * @param array<int, array<string, mixed>> $elements  Element tree.
	 * @param string                           $parent_id Parent ID ('' for root).
	 * @param array<int, string>               $order     Ordered child IDs.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function reorder( array $elements, string $parent_id, array $order ): array|WP_Error {
		$order = array_values( array_map( 'strval', $order ) );

		if ( '' === $parent_id ) {
			$children = $elements;
		} else {
			$parent = self::find( $elements, $parent_id );

			if ( null === $parent ) {
				return new WP_Error(
					'smartmcp_elementor_not_found',
					__( 'Parent element not found.', 'smarto-smart-mcp' )
				);
			}

			$children = isset( $parent['elements'] ) && is_array( $parent['elements'] ) ? $parent['elements'] : array();
		}

		$reordered = self::reorder_list( $children, $order );

		if ( is_wp_error( $reordered ) ) {
			return $reordered;
		}

		if ( '' === $parent_id ) {
			return $reordered;
		}

		return self::replace_children( $elements, $parent_id, $reordered );
	}

	/**
	 * Duplicate an element, inserting the clone immediately after the original.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @return array{0: array<int, array<string, mixed>>, 1: string}|WP_Error
	 */
	public static function duplicate( array $elements, string $element_id ): array|WP_Error {
		$node = self::find( $elements, $element_id );

		if ( null === $node ) {
			return new WP_Error(
				'smartmcp_elementor_not_found',
				__( 'Element not found.', 'smarto-smart-mcp' )
			);
		}

		$clone  = self::clone_with_new_ids( $node );
		$result = self::duplicate_into( $elements, $element_id, $clone );

		if ( null === $result ) {
			return new WP_Error(
				'smartmcp_elementor_not_found',
				__( 'Element not found.', 'smarto-smart-mcp' )
			);
		}

		return array( $result, $clone['id'] );
	}

	/**
	 * Find the first column/container element depth-first.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @return string|null Element ID or null.
	 */
	public static function find_first_container( array $elements ): ?string {
		foreach ( $elements as $element ) {
			$type = $element['elType'] ?? '';

			if ( 'column' === $type || 'container' === $type || Elementor_Data::is_atomic_layout_type( $type ) ) {
				return (string) ( $element['id'] ?? '' );
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found = self::find_first_container( $element['elements'] );

				if ( null !== $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * Insert a node under a specific parent.
	 *
	 * @param array<int, array<string, mixed>> $elements  Element tree.
	 * @param string                           $parent_id Parent ID.
	 * @param array<string, mixed>             $node      Node to insert.
	 * @param int|null                         $position  Position.
	 * @return array<int, array<string, mixed>>|null
	 */
	private static function insert_into( array $elements, string $parent_id, array $node, ?int $position ): ?array {
		foreach ( $elements as $i => $element ) {
			if ( ( $element['id'] ?? '' ) === $parent_id ) {
				$children = isset( $element['elements'] ) && is_array( $element['elements'] ) ? $element['elements'] : array();
				$index    = self::resolve_position( $children, $position );
				array_splice( $children, $index, 0, array( $node ) );
				$elements[ $i ]['elements'] = $children;

				return $elements;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$child_result = self::insert_into( $element['elements'], $parent_id, $node, $position );

				if ( null !== $child_result ) {
					$elements[ $i ]['elements'] = $child_result;

					return $elements;
				}
			}
		}

		return null;
	}

	/**
	 * Remove an element from a tree.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @return array<int, array<string, mixed>>|null
	 */
	private static function remove_from( array $elements, string $element_id ): ?array {
		foreach ( $elements as $i => $element ) {
			if ( ( $element['id'] ?? '' ) === $element_id ) {
				array_splice( $elements, $i, 1 );

				return $elements;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$child_result = self::remove_from( $element['elements'], $element_id );

				if ( null !== $child_result ) {
					$elements[ $i ]['elements'] = $child_result;

					return $elements;
				}
			}
		}

		return null;
	}

	/**
	 * Merge settings into an element in a tree.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @param array<string, mixed>             $settings   Settings.
	 * @return array<int, array<string, mixed>>|null
	 */
	private static function update_in( array $elements, string $element_id, array $settings ): ?array {
		foreach ( $elements as $i => $element ) {
			if ( ( $element['id'] ?? '' ) === $element_id ) {
				if ( ! isset( $element['settings'] ) || ! is_array( $element['settings'] ) ) {
					$element['settings'] = array();
				}

				foreach ( $settings as $key => $value ) {
					$element['settings'][ $key ] = $value;
				}

				$elements[ $i ] = $element;

				return $elements;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$child_result = self::update_in( $element['elements'], $element_id, $settings );

				if ( null !== $child_result ) {
					$elements[ $i ]['elements'] = $child_result;

					return $elements;
				}
			}
		}

		return null;
	}

	/**
	 * Merge top-level fields into an element in a tree.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @param array<string, mixed>             $fields     Fields to merge (null removes).
	 * @return array<int, array<string, mixed>>|null
	 */
	private static function set_fields_in( array $elements, string $element_id, array $fields ): ?array {
		foreach ( $elements as $i => $element ) {
			if ( ( $element['id'] ?? '' ) === $element_id ) {
				foreach ( $fields as $key => $value ) {
					if ( null === $value ) {
						unset( $element[ $key ] );
					} else {
						$element[ $key ] = $value;
					}
				}

				$elements[ $i ] = $element;

				return $elements;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$child_result = self::set_fields_in( $element['elements'], $element_id, $fields );

				if ( null !== $child_result ) {
					$elements[ $i ]['elements'] = $child_result;

					return $elements;
				}
			}
		}

		return null;
	}

	/**
	 * Reorder a flat list of children according to an ID order.
	 *
	 * @param array<int, array<string, mixed>> $children Children.
	 * @param array<int, string>               $order    Ordered IDs.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function reorder_list( array $children, array $order ): array|WP_Error {
		$by_id = array();

		foreach ( $children as $child ) {
			$by_id[ (string) ( $child['id'] ?? '' ) ] = $child;
		}

		$result = array();
		$seen   = array();

		foreach ( $order as $id ) {
			if ( ! isset( $by_id[ $id ] ) ) {
				return new WP_Error(
					'smartmcp_elementor_invalid_order',
					sprintf(
						/* translators: %s: element ID. */
						__( 'Element ID "%s" is not a direct child of the parent.', 'smarto-smart-mcp' ),
						$id
					)
				);
			}

			$result[] = $by_id[ $id ];
			$seen[ $id ] = true;
		}

		foreach ( $children as $child ) {
			$id = (string) ( $child['id'] ?? '' );

			if ( ! isset( $seen[ $id ] ) ) {
				$result[] = $child;
			}
		}

		return $result;
	}

	/**
	 * Replace the direct children of a parent element.
	 *
	 * @param array<int, array<string, mixed>> $elements     Element tree.
	 * @param string                           $parent_id    Parent ID.
	 * @param array<int, array<string, mixed>> $new_children New children.
	 * @return array<int, array<string, mixed>>
	 */
	private static function replace_children( array $elements, string $parent_id, array $new_children ): array {
		foreach ( $elements as $i => $element ) {
			if ( ( $element['id'] ?? '' ) === $parent_id ) {
				$elements[ $i ]['elements'] = $new_children;

				return $elements;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$elements[ $i ]['elements'] = self::replace_children( $element['elements'], $parent_id, $new_children );
			}
		}

		return $elements;
	}

	/**
	 * Duplicate an element, inserting the clone after the original.
	 *
	 * @param array<int, array<string, mixed>> $elements   Element tree.
	 * @param string                           $element_id Element ID.
	 * @param array<string, mixed>             $clone      Pre-cloned node.
	 * @return array<int, array<string, mixed>>|null
	 */
	private static function duplicate_into( array $elements, string $element_id, array $clone ): ?array {
		foreach ( $elements as $i => $element ) {
			if ( ( $element['id'] ?? '' ) === $element_id ) {
				array_splice( $elements, $i + 1, 0, array( $clone ) );

				return $elements;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$child_result = self::duplicate_into( $element['elements'], $element_id, $clone );

				if ( null !== $child_result ) {
					$elements[ $i ]['elements'] = $child_result;

					return $elements;
				}
			}
		}

		return null;
	}

	/**
	 * Clone a node, regenerating every ID in its subtree.
	 *
	 * @param array<string, mixed> $element Element node.
	 * @return array<string, mixed>
	 */
	private static function clone_with_new_ids( array $element ): array {
		$clone = $element;
		$clone['id'] = self::generate_id();

		if ( ! empty( $clone['elements'] ) && is_array( $clone['elements'] ) ) {
			$cloned = array();

			foreach ( $clone['elements'] as $child ) {
				if ( is_array( $child ) ) {
					$cloned[] = self::clone_with_new_ids( $child );
				}
			}

			$clone['elements'] = $cloned;
		}

		return $clone;
	}

	/**
	 * Resolve a position index (null/negative = append).
	 *
	 * @param array<int, array<string, mixed>> $children Children.
	 * @param int|null                         $position Position.
	 */
	private static function resolve_position( array $children, ?int $position ): int {
		if ( null === $position || $position < 0 ) {
			return count( $children );
		}

		return min( $position, count( $children ) );
	}
}
