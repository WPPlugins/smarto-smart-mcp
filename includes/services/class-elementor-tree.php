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
		// HTML and code widgets already on the page may stay, as long as they are unchanged.
		$saved = Elementor_Data::decode( get_post_meta( $page_id, '_elementor_data', true ) );
		$kept  = is_wp_error( $saved ) ? array() : Elementor_Data::blocked_widgets( $saved );
		$valid = Elementor_Data::validate( $elements, $kept );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$json = Elementor_Data::encode( $elements );

		if ( is_wp_error( $json ) ) {
			return $json;
		}

		Elementor_Sanitizer::keeping(
			$kept,
			static function () use ( $page_id, $elements, $json ): void {
				self::store( $page_id, $elements, $json );
			}
		);

		return true;
	}

	/**
	 * Write a page's element data. Goes through Elementor's own document save when a signed-in
	 * user is running (so Elementor stamps the version, rebuilds the page's search text, clears
	 * only this page's styles and keeps its revision history), and falls back to writing the data
	 * and clearing all styles when that is not possible or Elementor changed what was sent.
	 *
	 * @param int                              $page_id  Page ID.
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @param string                           $json     The same tree as JSON.
	 * @return bool True when Elementor's own save was used.
	 */
	public static function store( int $page_id, array $elements, string $json ): bool {
		if ( self::save_through_elementor( $page_id, $elements, $json ) ) {
			self::touch_modified( $page_id );
			return true;
		}

		update_post_meta( $page_id, '_elementor_data', wp_slash( $json ) );
		self::touch_modified( $page_id );
		self::clear_cache();
		return false;
	}

	/**
	 * Save with Elementor's document class.
	 *
	 * @param int                              $page_id  Page ID.
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @param string                           $json     The same tree as JSON.
	 */
	private static function save_through_elementor( int $page_id, array $elements, string $json ): bool {
		if ( ! did_action( 'elementor/loaded' ) || ! is_user_logged_in() ) {
			return false;
		}

		$plugin = \Elementor\Plugin::$instance;

		if ( ! $plugin || empty( $plugin->documents ) ) {
			return false;
		}

		try {
			$document = $plugin->documents->get( $page_id, false );

			if ( ! $document || ! $document->is_editable_by_current_user() || ! $document->save( array( 'elements' => $elements ) ) ) {
				return false;
			}
		} catch ( \Throwable $e ) {
			return false;
		}

		// Elementor builds every element again with its own classes: it leaves out elements it does
		// not know and can reshape settings. What the AI wrote is kept exactly; Elementor's save still
		// stamped the version, rebuilt the search text and cleared this page's styles.
		clean_post_cache( $page_id );
		$after = Elementor_Data::decode( get_post_meta( $page_id, '_elementor_data', true ) );

		if ( is_wp_error( $after ) || self::normalize( $after ) !== self::normalize( $elements ) ) {
			update_post_meta( $page_id, '_elementor_data', wp_slash( $json ) );
			self::clear_page_styles( $page_id );
		}

		return true;
	}

	/**
	 * A tree with every list of settings in the same key order, so two trees can be compared.
	 *
	 * @param mixed $value Tree or part of one.
	 * @return mixed
	 */
	private static function normalize( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$value = array_map( array( self::class, 'normalize' ), $value );
		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}
		return $value;
	}

	/**
	 * Remove one page's generated styles so Elementor builds them again from what is saved now.
	 *
	 * @param int $page_id Page ID.
	 */
	private static function clear_page_styles( int $page_id ): void {
		delete_post_meta( $page_id, '_elementor_css' );
	}

	/**
	 * Mark the page as changed now. Elementor's editor opens a saved autosave instead of the page
	 * when the autosave is newer than the page's modified time. Writing the page data alone leaves
	 * that time as it was, so an older unsaved editor copy would hide the AI's change, and saving
	 * from it would overwrite the change.
	 *
	 * @param int $page_id Page ID.
	 */
	private static function touch_modified( int $page_id ): void {
		global $wpdb;
		$now = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the modified time; wp_update_post() would also run every save hook.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => $now,
				'post_modified_gmt' => get_gmt_from_date( $now ),
			),
			array( 'ID' => $page_id )
		);
		clean_post_cache( $page_id );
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
	 * Read the saved page back and check each element holds the settings that
	 * were sent. Save filters can drop or change values (unsafe HTML or links,
	 * values Elementor 4 cannot convert), so only stored data counts as done.
	 *
	 * Also flags setting names the element's type does not have (read from
	 * Elementor's registry, so Elementor Pro and add-on widgets are covered) and
	 * checks the `style` and `interactions` fields when they were sent.
	 *
	 * @param int                                 $page_id     Page ID.
	 * @param array<string, array<string, mixed>> $expected    Settings sent, by element ID.
	 * @param array<int, array<string, mixed>>    $before      Tree before the change, for before/after values.
	 * @param array<string, array<string, mixed>> $node_fields styles and interactions sent, by element ID.
	 * @return array<string, mixed>
	 */
	public static function receipt( int $page_id, array $expected, array $before = array(), array $node_fields = array() ): array {
		$saved    = self::load( $page_id );
		$changes  = array();
		$problems = array();

		if ( is_wp_error( $saved ) ) {
			$problems[] = __( 'The page could not be read back after saving.', 'smarto-smart-mcp' );
			$saved      = array();
		}

		foreach ( array_keys( $node_fields ) as $element_id ) {
			$expected[ $element_id ] = $expected[ $element_id ] ?? array();
		}

		foreach ( $expected as $element_id => $settings ) {
			$element_id = (string) $element_id;
			$node       = $saved ? self::find( $saved, $element_id ) : null;
			if ( null !== $node ) {
				$type     = (string) ( $node['widgetType'] ?? $node['elType'] ?? '' );
				$problems = array_merge( $problems, self::unknown_settings( $element_id, $type, (array) $settings ), self::check_node_fields( $element_id, $type, $node, (array) ( $node_fields[ $element_id ] ?? array() ) ) );
			}
			if ( null === $node ) {
				if ( $saved ) {
					/* translators: %s: element ID. */
					$problems[] = sprintf( __( '%s: element not found after saving.', 'smarto-smart-mcp' ), $element_id );
				}
				continue;
			}

			$old    = $before ? self::find( $before, $element_id ) : null;
			$stored = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();

			foreach ( (array) $settings as $key => $value ) {
				$label = $element_id . '.' . $key;
				if ( ! array_key_exists( $key, $stored ) ) {
					/* translators: %s: element ID and setting name. */
					$problems[] = sprintf( __( '%s: not saved (removed as unsafe or invalid).', 'smarto-smart-mcp' ), $label );
					continue;
				}

				$after = Elementor_Props::to_plain( $stored[ $key ] );
				if ( ! self::same( Elementor_Props::to_plain( $value ), $after ) ) {
					/* translators: 1: element ID and setting name, 2: stored value. */
					$problems[] = sprintf( __( '%1$s: stored differently, as %2$s.', 'smarto-smart-mcp' ), $label, self::short( $after ) );
				}

				if ( $before && count( $changes ) < 20 ) {
					$was = is_array( $old['settings'] ?? null ) && array_key_exists( $key, $old['settings'] ) ? Elementor_Props::to_plain( $old['settings'][ $key ] ) : null;
					if ( ! self::same( $was, $after ) || ! self::same( $after, $was ) ) {
						$changes[ $label ] = array(
							'before' => self::short( $was ),
							'after'  => self::short( $after ),
						);
					}
				}
			}
		}

		$receipt = array( 'verified' => ! $problems );
		if ( $before ) {
			$receipt['changes'] = $changes ? $changes : __( 'No stored value changed.', 'smarto-smart-mcp' );
		}
		if ( $problems ) {
			$receipt['problems'] = array_slice( $problems, 0, 15 );
			$receipt['note']     = __( 'Read back after saving: these settings are not stored as sent. Tell the user which ones did not apply as asked; do not say they were changed.', 'smarto-smart-mcp' );
		}

		return $receipt;
	}

	/**
	 * Setting names the element type does not have. Elementor keeps them in the
	 * data but never uses them, so the change does nothing on the page.
	 *
	 * @param string               $element_id Element ID.
	 * @param string               $type       Widget type or elType.
	 * @param array<string, mixed> $settings   Settings sent.
	 * @return string[]
	 */
	private static function unknown_settings( string $element_id, string $type, array $settings ): array {
		$known = Elementor_Discovery::setting_keys( $type );
		if ( null === $known ) {
			return array();
		}
		$problems = array();
		foreach ( array_keys( $settings ) as $key ) {
			$key = (string) $key;
			// Common and advanced-tab controls (_margin, _title) and __dynamic__/__globals__ are shared by every element.
			if ( '' === $key || '_' === $key[0] || isset( $known[ $key ] ) ) {
				continue;
			}
			// Elementor adds per-device copies of responsive controls (align_tablet) only when needed.
			$base = (string) preg_replace( '/_(mobile_extra|mobile|tablet_extra|tablet|laptop|widescreen)$/', '', $key );
			if ( $base !== $key && isset( $known[ $base ] ) ) {
				continue;
			}
			/* translators: 1: element ID and setting, 2: widget type. */
			$problems[] = sprintf( __( '%1$s: "%2$s" has no such setting, so it does nothing on the page. Get the real names with elementor_schema.', 'smarto-smart-mcp' ), $element_id . '.' . $key, $type );
		}
		return $problems;
	}

	/**
	 * Check the style and interactions fields sent for an element.
	 *
	 * @param string               $element_id Element ID.
	 * @param string               $type       Widget type or elType.
	 * @param array<string, mixed> $node       Stored node.
	 * @param array<string, mixed> $fields     styles and interactions sent.
	 * @return string[]
	 */
	private static function check_node_fields( string $element_id, string $type, array $node, array $fields ): array {
		$problems = array();
		if ( array_key_exists( 'styles', $fields ) && is_array( $fields['styles'] ) && $fields['styles'] ) {
			if ( ! str_starts_with( $type, 'e-' ) ) {
				/* translators: %s: element ID. */
				$problems[] = sprintf( __( '%s.style: style only works on Elementor 4 elements (e-...). For this element, set the look through its settings, for example the typography and color controls from elementor_schema.', 'smarto-smart-mcp' ), $element_id );
			} else {
				$problems = Elementor_Props::check_styles( $fields['styles'], is_array( $node['styles'] ?? null ) ? $node['styles'] : array(), $element_id );
			}
		}
		if ( array_key_exists( 'interactions', $fields ) && ! self::same( $fields['interactions'], $node['interactions'] ?? null ) ) {
			/* translators: %s: element ID. */
			$problems[] = sprintf( __( '%s.interactions: not stored as sent.', 'smarto-smart-mcp' ), $element_id );
		}
		return $problems;
	}

	/**
	 * Whether a stored value holds what was sent. Extra keys Elementor adds are
	 * fine; scalars compare as text, HTML ignores quote and tag-ending style.
	 *
	 * @param mixed $want Value sent.
	 * @param mixed $got  Value stored.
	 */
	private static function same( $want, $got ): bool {
		if ( is_array( $want ) ) {
			if ( ! is_array( $got ) ) {
				return array() === $want && ( null === $got || '' === $got );
			}
			foreach ( $want as $key => $value ) {
				if ( ! self::same( $value, $got[ $key ] ?? null ) ) {
					return false;
				}
			}
			return true;
		}
		if ( is_array( $got ) ) {
			return ( null === $want || '' === $want ) && array() === $got;
		}
		if ( is_bool( $want ) || is_bool( $got ) ) {
			return (bool) $want === (bool) $got;
		}

		$want = trim( (string) $want );
		$got  = trim( (string) $got );
		if ( $want === $got ) {
			return true;
		}
		if ( false === strpos( $want, '<' ) ) {
			return false;
		}
		$normalize = static fn( string $html ): string => (string) preg_replace( array( '/\s*\/>/', "/'/", '/\s+/' ), array( '>', '"', ' ' ), $html );
		return $normalize( $want ) === $normalize( $got );
	}

	/**
	 * A short readable form of a value for receipts.
	 *
	 * @param mixed $value Value.
	 */
	private static function short( $value ): string {
		if ( null === $value ) {
			return '(not set)';
		}
		$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
		return mb_strlen( $text ) > 160 ? mb_substr( $text, 0, 157 ) . '...' : $text;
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
