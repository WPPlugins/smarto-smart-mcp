<?php
/**
 * Elementor element/container manipulation — add, update, move, duplicate, remove.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Tree;
use WP_User;

/**
 * Manipulate Elementor elements and containers: add, update, move, duplicate, remove, reorder.
 */
class Elementor_Element_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_element';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manipulate Elementor elements and containers: add, update, move, duplicate, remove, reorder, batch update, set label.', 'smarto-smart-mcp' );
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
				'action'       => array(
					'type'        => 'string',
					'enum'        => array( 'add_container', 'update_container', 'update_element', 'batch_update', 'reorder', 'move_element', 'remove_element', 'duplicate_element', 'set_element_label' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'page_id'      => array(
					'type'        => 'integer',
					'description' => __( 'Page/post ID.', 'smarto-smart-mcp' ),
				),
				'element_id'   => array(
					'type'        => 'string',
					'description' => __( 'Target element ID.', 'smarto-smart-mcp' ),
				),
				'parent_id'    => array(
					'type'        => 'string',
					'description' => __( 'Parent element ID to add under, or to reorder children of. Omit for the page root.', 'smarto-smart-mcp' ),
				),
				'position'     => array(
					'type'        => 'integer',
					'description' => __( 'Position index (0 = first child). Omit to append at the end.', 'smarto-smart-mcp' ),
				),
				'new_parent_id' => array(
					'type'        => 'string',
					'description' => __( 'New parent ID for move_element. Omit to move to the page root.', 'smarto-smart-mcp' ),
				),
				'new_position' => array(
					'type'        => 'integer',
					'description' => __( 'New position for move_element (0 = first child). Omit to append.', 'smarto-smart-mcp' ),
				),
				'label'        => array(
					'type'        => 'string',
					'description' => __( 'Element label (set_element_label).', 'smarto-smart-mcp' ),
				),
				'settings'     => array(
					'type'        => 'object',
					'description' => __( 'Settings to update (key-value).', 'smarto-smart-mcp' ),
				),
				'style'        => array(
					'type'        => 'string',
					'description' => __( 'V4 local style CSS for update_element/batch_update.', 'smarto-smart-mcp' ),
				),
				'classes'      => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'V4 global class labels to attach.', 'smarto-smart-mcp' ),
				),
				'interactions' => array(
					'type'        => 'array',
					'description' => __( 'V4 interactions array (native shape).', 'smarto-smart-mcp' ),
				),
				'elements'     => array(
					'type'        => 'array',
					'description' => __( 'Element children structure for add_container. Each child is a native Elementor node with id, elType, settings, and elements.', 'smarto-smart-mcp' ),
				),
				'layout' => array(
					'type'        => 'string',
					'enum'        => array( 'section', 'container', 'grid', 'flexbox', 'div_block' ),
					'description' => __( 'Layout type for add_container.', 'smarto-smart-mcp' ),
				),
				'columns'      => array(
					'type'        => 'integer',
					'description' => __( 'Number of columns (section layout only).', 'smarto-smart-mcp' ),
				),
				'content_width' => array(
					'type'        => 'string',
					'enum'        => array( 'boxed', 'full_width' ),
					'description' => __( 'Content width.', 'smarto-smart-mcp' ),
				),
				'updates'       => array(
					'type'        => 'array',
					'description' => __( 'Array of {element_id, settings} objects for batch_update.', 'smarto-smart-mcp' ),
				),
				'order'         => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Ordered array of element IDs for reorder (direct children of parent_id).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action', 'page_id' ),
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
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->error( __( 'Elementor is not active on this site.', 'smarto-smart-mcp' ) );
		}

		if ( ! empty( $arguments['page_id'] ) ) {
			$page = Content_Access::editable_post( (int) $arguments['page_id'], $user );
			if ( is_string( $page ) ) {
				return $this->error( $page );
			}
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'add_container'    => $this->add_container( $arguments ),
			'update_container' => $this->update_container( $arguments ),
			'update_element'   => $this->update_element( $arguments ),
			'batch_update'     => $this->batch_update( $arguments ),
			'reorder'          => $this->reorder( $arguments ),
			'move_element'     => $this->move_element( $arguments ),
			'remove_element'   => $this->remove_element( $arguments ),
			'duplicate_element' => $this->duplicate_element( $arguments ),
			'set_element_label' => $this->set_element_label( $arguments ),
			default            => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Add a container/section to a page, optionally nested under a parent.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_container( array $args ): array {
		$page_id = (int) ( $args['page_id'] ?? 0 );
		$layout  = $args['layout'] ?? 'section';
		$columns = max( 1, min( 6, (int) ( $args['columns'] ?? 1 ) ) );

		if ( ! $page_id ) {
			return $this->error( __( 'page_id is required.', 'smarto-smart-mcp' ) );
		}

		if ( in_array( $layout, array( 'grid', 'flexbox', 'div_block' ), true ) ) {
			$el_type = 'div_block' === $layout ? 'e-div-block' : 'e-' . $layout;

			$new_element = array(
				'id'       => Elementor_Tree::generate_id(),
				'elType'   => $el_type,
				'settings' => array(
					'tag'   => 'div',
					'_title' => sanitize_text_field( (string) ( $args['label'] ?? ucfirst( str_replace( '_', ' ', $layout ) ) ) ),
				),
				'elements' => array(),
			);

			if ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) {
				$new_element['settings'] = array_merge( $new_element['settings'], $args['settings'] );
			}

			if ( isset( $args['elements'] ) && is_array( $args['elements'] ) ) {
				$new_element['elements'] = Elementor_Tree::ensure_ids( $args['elements'] );
			}
		} else {
			$new_element = array(
				'id'       => Elementor_Tree::generate_id(),
				'elType'   => 'container' === $layout ? 'container' : 'section',
				'settings' => array(
					'content_width' => $args['content_width'] ?? 'full',
					'_title'        => sanitize_text_field( (string) ( $args['label'] ?? ucfirst( $layout ) ) ),
				),
				'elements' => array(),
			);

			if ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) {
				$new_element['settings'] = array_merge( $new_element['settings'], $args['settings'] );
			}
		}

		// Persist caller-provided children, falling back to column scaffolding
		// for legacy section layouts.
		if ( isset( $args['elements'] ) && is_array( $args['elements'] ) ) {
			$new_element['elements'] = Elementor_Tree::ensure_ids( $args['elements'] );
		} elseif ( 'section' === $layout ) {
			$new_element['elements'] = $this->build_columns( $columns );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			if ( 'smartmcp_elementor_empty' !== $elements->get_error_code() ) {
				return $this->error( $elements->get_error_message() );
			}

			$elements = array();
		}

		$parent_id = isset( $args['parent_id'] ) ? sanitize_key( (string) $args['parent_id'] ) : '';
		$position  = isset( $args['position'] ) ? (int) $args['position'] : null;

		$result = Elementor_Tree::insert( $elements, $parent_id, $new_element, $position );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		$saved = Elementor_Tree::save( $page_id, $result );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'element_id' => $new_element['id'],
			'page_id'    => $page_id,
			'layout'     => $layout,
			'columns'    => 'section' === $layout ? $columns : 0,
		) );
	}

	/**
	 * Update container/section settings.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_container( array $args ): array {
		return $this->update_element( $args );
	}

	/**
	 * Update any element settings.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_element( array $args ): array {
		$page_id    = (int) ( $args['page_id'] ?? 0 );
		$element_id = sanitize_key( (string) ( $args['element_id'] ?? '' ) );

		if ( ! $page_id || '' === $element_id ) {
			return $this->error( __( 'page_id and element_id are required.', 'smarto-smart-mcp' ) );
		}

		$settings = array_key_exists( 'settings', $args ) ? $args['settings'] : array();

		if ( ! is_array( $settings ) ) {
			return $this->error( __( 'settings must be an object.', 'smarto-smart-mcp' ) );
		}

		// V4 `classes` is a prop inside settings, not a top-level field.
		if ( array_key_exists( 'classes', $args ) && is_array( $args['classes'] ) ) {
			$existing            = isset( $settings['classes'] ) && is_array( $settings['classes'] ) ? $settings['classes'] : array();
			$settings['classes'] = array_values( array_unique( array_merge( $args['classes'], $existing ) ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}
		$before = $elements;

		if ( ! empty( $settings ) ) {
			$elements = Elementor_Tree::update( $elements, $element_id, $settings );

			if ( is_wp_error( $elements ) ) {
				return $this->error( $elements->get_error_message() );
			}
		}

		$node_fields = array();
		if ( array_key_exists( 'style', $args ) ) {
			$node_fields['styles'] = $args['style'];
		}
		if ( array_key_exists( 'interactions', $args ) ) {
			$node_fields['interactions'] = $args['interactions'];
		}

		if ( ! empty( $node_fields ) ) {
			$elements = Elementor_Tree::set_node_fields( $elements, $element_id, $node_fields );

			if ( is_wp_error( $elements ) ) {
				return $this->error( $elements->get_error_message() );
			}
		}

		$saved = Elementor_Tree::save( $page_id, $elements );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'updated'    => true,
			'element_id' => $element_id,
			'page_id'    => $page_id,
			'receipt'    => Elementor_Tree::receipt( $page_id, array( $element_id => $settings ), $before, array( $element_id => $node_fields ) ),
		) );
	}

	/**
	 * Batch update multiple elements.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function batch_update( array $args ): array {
		$page_id = (int) ( $args['page_id'] ?? 0 );
		$updates = $args['updates'] ?? array();

		if ( ! $page_id || ! is_array( $updates ) || empty( $updates ) ) {
			return $this->error( __( 'page_id and updates array are required.', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$before   = $elements;
		$expected = array();
		$failed   = array();
		$sent_fields = array();
		foreach ( $updates as $i => $update ) {
			$el_id    = is_array( $update ) ? sanitize_key( (string) ( $update['element_id'] ?? '' ) ) : '';
			$settings = is_array( $update ) ? ( $update['settings'] ?? array() ) : null;

			if ( '' === $el_id || ! is_array( $settings ) ) {
				/* translators: %d: position in the updates list, starting at 0. */
				$failed[] = sprintf( __( 'updates[%d]: element_id and a settings object are required.', 'smarto-smart-mcp' ), $i );
				continue;
			}

			if ( isset( $update['classes'] ) && is_array( $update['classes'] ) ) {
				$existing            = isset( $settings['classes'] ) && is_array( $settings['classes'] ) ? $settings['classes'] : array();
				$settings['classes'] = array_values( array_unique( array_merge( $update['classes'], $existing ) ) );
			}

			$result = ! empty( $settings )
				? Elementor_Tree::update( $elements, $el_id, $settings )
				: $elements;

			if ( is_wp_error( $result ) ) {
				$failed[] = $el_id . ': ' . $result->get_error_message();
				continue;
			}

			$elements = $result;

			$node_fields  = array();
			$field_result = null;
			if ( array_key_exists( 'style', $update ) ) {
				$node_fields['styles'] = $update['style'];
			}
			if ( array_key_exists( 'interactions', $update ) ) {
				$node_fields['interactions'] = $update['interactions'];
			}

			if ( ! empty( $node_fields ) ) {
				$field_result = Elementor_Tree::set_node_fields( $elements, $el_id, $node_fields );

				if ( is_wp_error( $field_result ) ) {
					$failed[] = $el_id . ' style: ' . $field_result->get_error_message();
					if ( empty( $settings ) ) {
						continue;
					}
				} else {
					$elements = $field_result;
				}
			}

			$expected[ $el_id ] = array_merge( $expected[ $el_id ] ?? array(), $settings );
			if ( $node_fields && ! is_wp_error( $field_result ?? null ) ) {
				$sent_fields[ $el_id ] = $node_fields;
			}
		}

		if ( ! $expected ) {
			return $this->error( __( 'Nothing was changed: ', 'smarto-smart-mcp' ) . implode( ' ', array_slice( $failed, 0, 10 ) ) );
		}

		$saved = Elementor_Tree::save( $page_id, $elements );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		$result = array(
			'updated' => count( $expected ),
			'page_id' => $page_id,
			'receipt' => Elementor_Tree::receipt( $page_id, $expected, $before, $sent_fields ),
		);
		if ( $failed ) {
			$result['failed']      = array_slice( $failed, 0, 15 );
			$result['failed_note'] = __( 'Only some updates were applied. Tell the user which elements were not changed.', 'smarto-smart-mcp' );
		}

		return $this->success( $result );
	}

	/**
	 * Reorder direct children of a parent (or the root).
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function reorder( array $args ): array {
		$page_id   = (int) ( $args['page_id'] ?? 0 );
		$order     = $args['order'] ?? array();
		$parent_id = isset( $args['parent_id'] ) ? sanitize_key( (string) $args['parent_id'] ) : '';

		if ( ! $page_id || ! is_array( $order ) || empty( $order ) ) {
			return $this->error( __( 'page_id and order array are required.', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$order = array_map( 'sanitize_key', $order );

		$result = Elementor_Tree::reorder( $elements, $parent_id, $order );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		$saved = Elementor_Tree::save( $page_id, $result );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'reordered' => true,
			'page_id'   => $page_id,
			'parent_id' => $parent_id,
		) );
	}

	/**
	 * Move an element to a new parent/position.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function move_element( array $args ): array {
		$page_id       = (int) ( $args['page_id'] ?? 0 );
		$element_id    = sanitize_key( (string) ( $args['element_id'] ?? '' ) );
		$new_parent_id = isset( $args['new_parent_id'] ) ? sanitize_key( (string) $args['new_parent_id'] ) : '';
		$new_position  = isset( $args['new_position'] ) ? (int) $args['new_position'] : null;

		if ( ! $page_id || '' === $element_id ) {
			return $this->error( __( 'page_id and element_id are required.', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$result = Elementor_Tree::move( $elements, $element_id, $new_parent_id, $new_position );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		$saved = Elementor_Tree::save( $page_id, $result );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'moved'      => true,
			'element_id' => $element_id,
			'page_id'    => $page_id,
		) );
	}

	/**
	 * Remove an element.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function remove_element( array $args ): array {
		$page_id    = (int) ( $args['page_id'] ?? 0 );
		$element_id = sanitize_key( (string) ( $args['element_id'] ?? '' ) );

		if ( ! $page_id || '' === $element_id ) {
			return $this->error( __( 'page_id and element_id are required.', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$removed = Elementor_Tree::remove( $elements, $element_id );

		if ( is_wp_error( $removed ) ) {
			return $this->error( $removed->get_error_message() );
		}

		$saved = Elementor_Tree::save( $page_id, $removed );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'removed'    => true,
			'element_id' => $element_id,
			'page_id'    => $page_id,
		) );
	}

	/**
	 * Duplicate an element.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function duplicate_element( array $args ): array {
		$page_id    = (int) ( $args['page_id'] ?? 0 );
		$element_id = sanitize_key( (string) ( $args['element_id'] ?? '' ) );

		if ( ! $page_id || '' === $element_id ) {
			return $this->error( __( 'page_id and element_id are required.', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$duplicated = Elementor_Tree::duplicate( $elements, $element_id );

		if ( is_wp_error( $duplicated ) ) {
			return $this->error( $duplicated->get_error_message() );
		}

		list( $new_elements, $new_element_id ) = $duplicated;

		$saved = Elementor_Tree::save( $page_id, $new_elements );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'duplicated'     => true,
			'original_id'    => $element_id,
			'new_element_id' => $new_element_id,
			'page_id'        => $page_id,
		) );
	}

	/**
	 * Set element label in Navigator.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function set_element_label( array $args ): array {
		$page_id    = (int) ( $args['page_id'] ?? 0 );
		$element_id = sanitize_key( (string) ( $args['element_id'] ?? '' ) );
		$label      = sanitize_text_field( (string) ( $args['label'] ?? '' ) );

		if ( ! $page_id || '' === $element_id || '' === $label ) {
			return $this->error( __( 'page_id, element_id, and label are required.', 'smarto-smart-mcp' ) );
		}

		return $this->update_element( array(
			'page_id'    => $page_id,
			'element_id' => $element_id,
			'settings'   => array( '_title' => $label ),
		) );
	}

	/**
	 * Build legacy section columns.
	 *
	 * @param int $columns Number of columns.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_columns( int $columns ): array {
		$col_width = floor( 100 / $columns );
		$result    = array();

		for ( $i = 0; $i < $columns; $i++ ) {
			$result[] = array(
				'id'       => Elementor_Tree::generate_id(),
				'elType'   => 'column',
				'settings' => array(
					'_column_size' => $col_width,
					'_inline_size' => $col_width,
				),
				'elements' => array(),
			);
		}

		return $result;
	}
}
