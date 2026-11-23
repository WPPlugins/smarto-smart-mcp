<?php
/**
 * Elementor data validation and encoding helpers.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use WP_Error;

/**
 * Validates, encodes, and decodes native Elementor `_elementor_data` trees.
 *
 * Elementor stores `_elementor_data` as a JSON list of element nodes. Each
 * node must have an `id`, a valid `elType`, and (for widgets) a valid
 * `widgetType`. This helper keeps the MCP tools from writing structures that
 * Elementor itself cannot open.
 */
class Elementor_Data {

	/**
	 * Valid legacy (V3) elType values.
	 */
	private const VALID_EL_TYPES = array( 'section', 'column', 'container', 'widget' );

	/**
	 * Valid atomic (V4) layout elType values.
	 */
	private const ATOMIC_LAYOUT_TYPES = array( 'e-div-block', 'e-flexbox', 'e-grid' );

	/**
	 * Maximum tree depth to guard against runaway recursion.
	 */
	private const MAX_DEPTH = 50;

	/**
	 * Encode an element tree to JSON, or return a WP_Error.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @return string|WP_Error
	 */
	public static function encode( array $elements ): string|WP_Error {
		$json = wp_json_encode( $elements );

		if ( false === $json ) {
			return new WP_Error(
				'smartmcp_elementor_json_encode_failed',
				__( 'Elementor data could not be encoded as JSON.', 'smarto-smart-mcp' )
			);
		}

		return $json;
	}

	/**
	 * Decode a raw `_elementor_data` meta value, or return a WP_Error.
	 *
	 * @param mixed $raw Raw meta value (string or array).
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public static function decode( mixed $raw ): array|WP_Error {
		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return new WP_Error(
				'smartmcp_elementor_empty',
				__( 'Elementor data is empty.', 'smarto-smart-mcp' )
			);
		}

		// get_post_meta() already returns the raw DB value. WordPress
		// unslashes meta values in update_metadata(), so applying wp_unslash()
		// here would strip legitimate JSON escapes (\" and \\), corrupting
		// valid Elementor data.
		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'smartmcp_elementor_invalid_json',
				sprintf(
					/* translators: %s: JSON error message. */
					__( 'Invalid Elementor JSON: %s', 'smarto-smart-mcp' ),
					json_last_error_msg()
				)
			);
		}

		return $decoded;
	}

	/**
	 * Validate an element tree before writing it to `_elementor_data`.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @param array<string, string>             $kept     HTML and code widgets already saved on the page (id => hash from widget_hash()). One that is still there unchanged is allowed.
	 * @return true|WP_Error
	 */
	public static function validate( array $elements, array $kept = array() ): bool|WP_Error {
		if ( ! self::is_list( $elements ) ) {
			return new WP_Error(
				'smartmcp_elementor_invalid_structure',
				__( 'Elementor data must be a list of elements.', 'smarto-smart-mcp' )
			);
		}

		$seen_ids = array();

		foreach ( $elements as $element ) {
			$result = self::validate_node( $element, 0, $seen_ids, $kept );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return true;
	}

	/**
	 * Fingerprint of a widget, to tell whether an HTML or code widget that was
	 * already on the page is still exactly as it was.
	 *
	 * @param array<string, mixed> $element Widget node.
	 */
	public static function widget_hash( array $element ): string {
		return md5( strtolower( (string) ( $element['widgetType'] ?? '' ) ) . '|' . (string) wp_json_encode( $element['settings'] ?? array() ) );
	}

	/**
	 * HTML and code widgets in a tree: id => widget_hash().
	 *
	 * @param array<int|string, mixed> $elements Element tree.
	 * @return array<string, string>
	 */
	public static function blocked_widgets( array $elements ): array {
		$found = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( isset( $element['widgetType'], $element['id'] ) && is_string( $element['id'] ) && Elementor_Sanitizer::is_blocked_widget( (string) $element['widgetType'] ) ) {
				$found[ $element['id'] ] = self::widget_hash( $element );
			}
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found += self::blocked_widgets( $element['elements'] );
			}
		}
		return $found;
	}

	/**
	 * Ids of the HTML and code widgets in a tree that are the same as the ones
	 * saved on the page before.
	 *
	 * @param array<int|string, mixed> $elements Element tree.
	 * @param array<string, string>    $kept     Saved widgets: id => hash.
	 * @return array<string, true>
	 */
	public static function unchanged_blocked( array $elements, array $kept ): array {
		$same = array();
		foreach ( self::blocked_widgets( $elements ) as $id => $hash ) {
			if ( isset( $kept[ $id ] ) && $kept[ $id ] === $hash ) {
				$same[ $id ] = true;
			}
		}
		return $same;
	}

	/**
	 * Validate a single element node.
	 *
	 * @param mixed              $element  Element node.
	 * @param int                $depth    Current recursion depth.
	 * @param array<string, bool> $seen_ids IDs already seen during validation.
	 * @param array<string, string> $kept   Saved HTML and code widgets: id => hash.
	 * @return true|WP_Error
	 */
	private static function validate_node( mixed $element, int $depth = 0, array &$seen_ids = array(), array $kept = array() ): bool|WP_Error {
		if ( $depth > self::MAX_DEPTH ) {
			return new WP_Error(
				'smartmcp_elementor_too_deep',
				__( 'Elementor element tree is too deep.', 'smarto-smart-mcp' )
			);
		}

		if ( ! is_array( $element ) ) {
			return new WP_Error(
				'smartmcp_elementor_invalid_node',
				__( 'Each Elementor element must be an object.', 'smarto-smart-mcp' )
			);
		}

		$id     = $element['id'] ?? '';
		$el_type = $element['elType'] ?? '';

		// Only for this plugin's tools; extension tools (Smart MCP Pro custom code) may add HTML widgets.
		// An HTML or code widget that was already on the page and is unchanged stays as it is.
		if ( isset( $element['widgetType'] ) && \SmartMCP\Tools\Tool_Runner::is_running_core() && Elementor_Sanitizer::is_blocked_widget( (string) $element['widgetType'] ) ) {
			$unchanged = is_string( $id ) && isset( $kept[ $id ] ) && $kept[ $id ] === self::widget_hash( $element );
			if ( ! $unchanged ) {
				return new WP_Error(
					'smartmcp_elementor_blocked_widget',
					__( 'AI tools cannot add or change HTML and custom code widgets. An HTML widget that is already on the page can stay as it is. Use a text-editor, heading, button or other content widget instead.', 'smarto-smart-mcp' )
				);
			}
		}

		if ( '' === $id || ! is_string( $id ) ) {
			return new WP_Error(
				'smartmcp_elementor_missing_id',
				__( 'Each Elementor element must have a string id.', 'smarto-smart-mcp' )
			);
		}

		if ( isset( $seen_ids[ $id ] ) ) {
			return new WP_Error(
				'smartmcp_elementor_duplicate_id',
				sprintf(
					/* translators: %s: element ID. */
					__( 'Duplicate Elementor element id: %s.', 'smarto-smart-mcp' ),
					$id
				)
			);
		}

		$seen_ids[ $id ] = true;

		if ( ! self::is_valid_el_type( $el_type ) ) {
			return new WP_Error(
				'smartmcp_elementor_invalid_eltype',
				sprintf(
					/* translators: %s: elType value. */
					__( 'Invalid Elementor elType: %s.', 'smarto-smart-mcp' ),
					is_string( $el_type ) && '' !== $el_type ? $el_type : __( '(missing)', 'smarto-smart-mcp' )
				)
			);
		}

		if ( 'widget' === $el_type ) {
			$widget_type = $element['widgetType'] ?? '';

			if ( '' === $widget_type || ! is_string( $widget_type ) ) {
				return new WP_Error(
					'smartmcp_elementor_invalid_widget_type',
					__( 'Elementor widgets must have a string widgetType.', 'smarto-smart-mcp' )
				);
			}
		}

		if ( isset( $element['settings'] ) && ! is_array( $element['settings'] ) ) {
			return new WP_Error(
				'smartmcp_elementor_invalid_settings',
				__( 'Elementor element settings must be an object.', 'smarto-smart-mcp' )
			);
		}

		if ( isset( $element['elements'] ) ) {
			if ( ! is_array( $element['elements'] ) || ! self::is_list( $element['elements'] ) ) {
				return new WP_Error(
					'smartmcp_elementor_invalid_children',
					__( 'Elementor element children must be a list.', 'smarto-smart-mcp' )
				);
			}

			foreach ( $element['elements'] as $child ) {
				$result = self::validate_node( $child, $depth + 1, $seen_ids, $kept );

				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}

		return true;
	}

	/**
	 * Remove legacy column settings from Flexbox container nodes.
	 *
	 * Elementor 4 rejects container elements that carry `_column_size`,
	 * `_inline_size`, `_inline_size_tablet`, or `_inline_size_mobile` because
	 * those controls only belong on legacy `column` elements. This walks the
	 * full tree and strips them from every `container` node.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize( array $elements ): array {
		return self::sanitize_list( $elements );
	}

	/**
	 * Recursively sanitize a list of element nodes.
	 *
	 * @param array<int, array<string, mixed>> $elements Element list.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sanitize_list( array $elements ): array {
		foreach ( $elements as &$element ) {
			if ( is_array( $element ) ) {
				$element = self::sanitize_node( $element );
			}
		}

		return $elements;
	}

	/**
	 * Sanitize a single element node and its children.
	 *
	 * @param array<string, mixed> $element Element node.
	 * @return array<string, mixed>
	 */
	private static function sanitize_node( array $element ): array {
		if ( 'container' === ( $element['elType'] ?? '' ) && isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
			unset(
				$element['settings']['_column_size'],
				$element['settings']['_inline_size'],
				$element['settings']['_inline_size_tablet'],
				$element['settings']['_inline_size_mobile']
			);
		}

		if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
			$element['elements'] = self::sanitize_list( $element['elements'] );
		}

		return $element;
	}

	/**
	 * Whether a node uses an atomic (V4) element type.
	 *
	 * Atomic widgets and layout elements are namespaced with an `e-` prefix
	 * (e-heading, e-image, e-div-block, e-flexbox, e-grid, ...).
	 *
	 * @param array<string, mixed> $element Element node.
	 * @return bool
	 */
	public static function is_atomic_element( array $element ): bool {
		return self::is_atomic_el_type( (string) ( $element['elType'] ?? '' ) );
	}

	/**
	 * Whether an elType is an atomic layout container.
	 *
	 * @param string $el_type Element type.
	 * @return bool
	 */
	public static function is_atomic_layout_type( string $el_type ): bool {
		return in_array( $el_type, self::ATOMIC_LAYOUT_TYPES, true );
	}

	/**
	 * Detect which Elementor layout generation(s) a tree uses.
	 *
	 * @param array<int, array<string, mixed>> $elements Element tree.
	 * @return string `v3-section`, `v3-container`, `v4-atomic`, `mixed`, or `empty`.
	 */
	public static function detect_layout_mode( array $elements ): string {
		$has_atomic    = false;
		$has_container = false;
		$has_legacy    = false;

		self::scan_layout_modes( $elements, $has_atomic, $has_container, $has_legacy );

		if ( $has_atomic && $has_legacy ) {
			return 'mixed';
		}

		if ( $has_atomic ) {
			return 'v4-atomic';
		}

		if ( $has_container ) {
			return 'v3-container';
		}

		return $has_legacy ? 'v3-section' : 'empty';
	}

	/**
	 * Whether an elType value is a valid legacy or atomic element type.
	 *
	 * @param string $el_type Element type.
	 * @return bool
	 */
	private static function is_valid_el_type( string $el_type ): bool {
		return in_array( $el_type, self::VALID_EL_TYPES, true ) || self::is_atomic_el_type( $el_type );
	}

	/**
	 * Whether an elType value uses the atomic `e-` namespace.
	 *
	 * @param string $el_type Element type.
	 * @return bool
	 */
	private static function is_atomic_el_type( string $el_type ): bool {
		return '' !== $el_type && 'e-' === substr( $el_type, 0, 2 );
	}

	/**
	 * Walk a tree and classify each node as atomic, legacy, or container.
	 *
	 * @param array<int, array<string, mixed>> $elements      Element tree.
	 * @param bool                             $has_atomic    Whether any atomic node was found.
	 * @param bool                             $has_container Whether any flexbox container was found.
	 * @param bool                             $has_legacy    Whether any legacy V3 node was found.
	 */
	private static function scan_layout_modes( array $elements, bool &$has_atomic, bool &$has_container, bool &$has_legacy ): void {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$el_type     = (string) ( $element['elType'] ?? '' );
			$widget_type = (string) ( $element['widgetType'] ?? '' );

			if ( self::is_atomic_el_type( $el_type ) || self::is_atomic_el_type( $widget_type ) ) {
				$has_atomic = true;
			} elseif ( 'container' === $el_type ) {
				$has_container = true;
				$has_legacy    = true;
			} elseif ( in_array( $el_type, self::VALID_EL_TYPES, true ) ) {
				$has_legacy = true;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::scan_layout_modes( $element['elements'], $has_atomic, $has_container, $has_legacy );
			}
		}
	}

	/**
	 * Whether an array is a sequential list (not an associative object).
	 *
	 * An empty array is a valid list.
	 *
	 * @param array<int|string, mixed> $value Array.
	 * @return bool
	 */
	private static function is_list( array $value ): bool {
		$count = count( $value );

		if ( 0 === $count ) {
			return true;
		}

		return array_keys( $value ) === range( 0, $count - 1 );
	}
}
