<?php
/**
 * Turns plain style values into Elementor 4 typed props.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use WP_Error;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the live Elementor style schema and converts values such as "18px",
 * "#333" or "16px 24px" into the typed shape Elementor stores, then checks
 * the result with the prop type's own validator. Raw CSS is never accepted.
 */
final class Elementor_Props {

	private const SIDES = array(
		array( 'block-start', 'start-start' ),
		array( 'inline-end', 'start-end' ),
		array( 'block-end', 'end-end' ),
		array( 'inline-start', 'end-start' ),
	);

	private const ALIASES = array(
		'top'          => array( 'block-start', 'start-start' ),
		'right'        => array( 'inline-end', 'start-end' ),
		'bottom'       => array( 'block-end', 'end-end' ),
		'left'         => array( 'inline-start', 'end-start' ),
		'top-left'     => array( 'start-start' ),
		'top-right'    => array( 'start-end' ),
		'bottom-right' => array( 'end-end' ),
		'bottom-left'  => array( 'end-start' ),
	);

	private const SIZE_UNITS = array( 'px', '%', 'em', 'rem', 'vw', 'vh', 'vmin', 'vmax', 'ch', 'fr', 's', 'ms', 'deg' );

	/**
	 * Converting widget content (text, links) instead of styles.
	 *
	 * @var bool
	 */
	private static bool $content = false;

	/**
	 * Conversion warnings for the current request.
	 *
	 * @var string[]
	 */
	private static array $warnings = array();

	/**
	 * Props schemas by element type.
	 *
	 * @var array<string, array<string, object>>
	 */
	private static array $schemas = array();

	/**
	 * Whether Elementor 4 atomic styles are available.
	 */
	public static function available(): bool {
		return class_exists( '\Elementor\Modules\AtomicWidgets\Styles\Style_Schema' );
	}

	/**
	 * Style prop name => prop type.
	 *
	 * @return array<string, object>
	 */
	public static function style_schema(): array {
		return self::available() ? (array) \Elementor\Modules\AtomicWidgets\Styles\Style_Schema::get() : array();
	}

	/**
	 * Short list of supported style properties and their value kinds.
	 *
	 * @return array<string, string>
	 */
	public static function describe_style_schema(): array {
		$out = array();
		foreach ( self::style_schema() as $name => $type ) {
			$out[ $name ] = self::describe( $type );
		}
		return $out;
	}

	/**
	 * Convert plain style values. A null or empty value removes the prop.
	 *
	 * @param array<string, mixed> $plain Property => value.
	 * @return array{props: array<string, mixed>, errors: array<string, string>}
	 */
	public static function style_props( array $plain ): array {
		$schema = self::style_schema();
		$props  = array();
		$errors = array();
		$plain  = self::shorthands( array_change_key_case( $plain, CASE_LOWER ) );

		foreach ( $plain as $name => $value ) {
			$name = trim( (string) $name );
			if ( 'line-height' === $name && is_numeric( $value ) ) {
				$value .= 'em';
			} elseif ( 'text-align' === $name && is_string( $value ) ) {
				$value = array(
					'left'  => 'start',
					'right' => 'end',
				)[ strtolower( $value ) ] ?? $value;
			}
			if ( ! isset( $schema[ $name ] ) ) {
				$errors[ $name ] = __( 'Not a supported style property.', 'smarto-smart-mcp' );
				continue;
			}
			if ( null === $value || '' === $value ) {
				$props[ $name ] = null;
				continue;
			}
			$typed = self::convert( $schema[ $name ], $value );
			if ( is_wp_error( $typed ) ) {
				$errors[ $name ] = $typed->get_error_message();
				continue;
			}
			$props[ $name ] = $typed;
		}

		return array(
			'props'  => $props,
			'errors' => $errors,
		);
	}

	/**
	 * Fold CSS-style background longhands into Elementor's background prop:
	 * background-color, background-image (media id, URL or url(...)),
	 * background-size, background-position, background-repeat,
	 * background-attachment.
	 *
	 * @param array<string, mixed> $plain Property => value.
	 * @return array<string, mixed>
	 */
	private static function shorthands( array $plain ): array {
		$keys = array( 'background-color', 'background-image', 'background-size', 'background-position', 'background-repeat', 'background-attachment' );
		if ( ! array_intersect( $keys, array_keys( $plain ) ) ) {
			return $plain;
		}

		$background = isset( $plain['background'] ) && is_array( $plain['background'] ) ? $plain['background'] : array();
		if ( isset( $plain['background'] ) && is_string( $plain['background'] ) ) {
			$background['color'] = $plain['background'];
		}
		if ( isset( $plain['background-color'] ) ) {
			$background['color'] = $plain['background-color'];
		}

		if ( isset( $plain['background-image'] ) && '' !== $plain['background-image'] ) {
			$image = $plain['background-image'];
			if ( is_string( $image ) && preg_match( '/^url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)$/i', trim( $image ), $m ) ) {
				$image = $m[1];
			}
			$src   = is_numeric( $image ) ? array( 'id' => (int) $image ) : array( 'url' => esc_url_raw( (string) $image ) );
			$layer = array(
				'image' => array(
					'src'  => $src,
					'size' => 'full',
				),
			);
			foreach ( array( 'size', 'position', 'repeat', 'attachment' ) as $part ) {
				if ( isset( $plain[ 'background-' . $part ] ) ) {
					$layer[ $part ] = 'position' === $part ? self::position( (string) $plain['background-position'] ) : $plain[ 'background-' . $part ];
				}
			}
			$background['background-overlay'] = array( $layer );
		}

		foreach ( $keys as $key ) {
			unset( $plain[ $key ] );
		}
		$plain['background'] = $background;
		return $plain;
	}

	/**
	 * Keyword positions in Elementor's order, vertical first: "center bottom"
	 * and "bottom" both become "bottom center". Other values pass through.
	 *
	 * @param string $value CSS position.
	 */
	private static function position( string $value ): string {
		$words = preg_split( '/\s+/', strtolower( trim( $value ) ) );
		$words = is_array( $words ) ? $words : array();
		if ( ! $words || count( $words ) > 2 || array_diff( $words, array( 'top', 'bottom', 'left', 'right', 'center' ) ) ) {
			return $value;
		}
		$vertical   = array_values( array_intersect( $words, array( 'top', 'bottom' ) ) )[0] ?? 'center';
		$horizontal = array_values( array_intersect( $words, array( 'left', 'right' ) ) )[0] ?? 'center';
		return $vertical . ' ' . $horizontal;
	}

	/**
	 * Convert plain widget or container settings using the element's own
	 * props schema. Typed values and unknown keys are kept as they are.
	 * Text is filtered as post content, never treated as CSS.
	 *
	 * @param string               $type     Widget or element type, e.g. e-heading.
	 * @param array<string, mixed> $settings Settings.
	 * @return array{settings: array<string, mixed>, errors: array<string, string>}
	 */
	public static function element_settings( string $type, array $settings ): array {
		$schema = self::element_schema( $type );
		$errors = array();
		if ( ! $schema ) {
			return array(
				'settings' => $settings,
				'errors'   => $errors,
			);
		}

		self::$content = true;
		try {
			foreach ( $settings as $key => $value ) {
				if ( ! isset( $schema[ $key ] ) || ( is_array( $value ) && isset( $value['$$type'] ) ) || null === $value ) {
					continue;
				}
				if ( 'classes' === $key && is_array( $value ) ) {
					$settings[ $key ] = array(
						'$$type' => 'classes',
						'value'  => array_values( array_map( 'strval', $value ) ),
					);
					continue;
				}
				$typed = self::convert( $schema[ $key ], $value );
				if ( is_wp_error( $typed ) ) {
					$errors[ $key ] = $typed->get_error_message();
					continue;
				}
				$settings[ $key ] = $typed;
			}
		} finally {
			self::$content = false;
		}

		return array(
			'settings' => $settings,
			'errors'   => $errors,
		);
	}

	/**
	 * Convert plain settings and plain styles on every Elementor 4 node of a
	 * tree. Native data passes through unchanged.
	 *
	 * Plain styles on a node: {"color": "#111"} for desktop, or
	 * {"desktop": {...}, "tablet": {...}, "mobile": {...}, "hover": {...}}.
	 *
	 * @param array<int, mixed> $elements Elements.
	 * @return array<int, mixed>
	 */
	public static function prepare_tree( array $elements ): array {
		if ( ! self::available() ) {
			return $elements;
		}
		foreach ( $elements as $i => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$type = (string) ( $node['widgetType'] ?? '' );
			$type = '' === $type ? (string) ( $node['elType'] ?? '' ) : $type;

			if ( str_starts_with( $type, 'e-' ) ) {
				$id = (string) ( $node['id'] ?? '' );
				if ( isset( $node['settings'] ) && is_array( $node['settings'] ) ) {
					$result           = self::element_settings( $type, $node['settings'] );
					$node['settings'] = $result['settings'];
					foreach ( $result['errors'] as $key => $message ) {
						self::$warnings[] = $id . ' ' . $key . ': ' . $message;
					}
				}
				if ( isset( $node['styles'] ) && is_array( $node['styles'] ) && $node['styles'] && ! self::is_native_styles( $node['styles'] ) ) {
					$node = self::apply_plain_styles( $node, $node['styles'] );
				}
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$node['elements'] = self::prepare_tree( $node['elements'] );
			}
			$elements[ $i ] = $node;
		}
		return $elements;
	}

	/**
	 * Warnings from conversions in this request, then cleared.
	 *
	 * @return string[]
	 */
	public static function take_warnings(): array {
		$warnings       = array_values( array_unique( self::$warnings ) );
		self::$warnings = array();
		return $warnings;
	}

	/**
	 * Check that the styles sent for an Elementor 4 element are stored.
	 *
	 * @param array<string, mixed> $sent   Styles as sent (plain or native).
	 * @param array<string, mixed> $stored Styles read back from the page.
	 * @param string               $label  Element label for messages.
	 * @return string[] Problems.
	 */
	public static function check_styles( array $sent, array $stored, string $label ): array {
		if ( ! self::available() || ! $sent ) {
			return array();
		}
		$problems = array();

		if ( self::is_native_styles( $sent ) ) {
			foreach ( array_keys( $sent ) as $style_id ) {
				if ( ! isset( $stored[ $style_id ] ) ) {
					/* translators: 1: element label, 2: style id. */
					$problems[] = sprintf( __( '%1$s.style %2$s: not stored.', 'smarto-smart-mcp' ), $label, $style_id );
				}
			}
			return $problems;
		}

		$groups = array( 'desktop', 'widescreen', 'laptop', 'tablet_extra', 'tablet', 'mobile_extra', 'mobile', 'hover', 'focus', 'active' );
		$by     = array_diff( array_keys( $sent ), $groups ) ? array( 'desktop' => $sent ) : $sent;
		foreach ( $by as $group => $values ) {
			if ( ! is_array( $values ) ) {
				continue;
			}
			$state      = in_array( $group, array( 'hover', 'focus', 'active' ), true ) ? $group : null;
			$breakpoint = null === $state ? $group : 'desktop';
			$converted  = self::style_props( $values );
			foreach ( $converted['errors'] as $prop => $message ) {
				/* translators: 1: element label, 2: group, 3: property, 4: reason. */
				$problems[] = sprintf( __( '%1$s.style %2$s %3$s: not stored (%4$s)', 'smarto-smart-mcp' ), $label, $group, $prop, $message );
			}
			foreach ( $converted['props'] as $prop => $typed ) {
				if ( null === $typed ) {
					continue;
				}
				$want  = wp_json_encode( self::to_plain( $typed ) );
				$found = false;
				foreach ( $stored as $style ) {
					foreach ( (array) ( $style['variants'] ?? array() ) as $variant ) {
						$meta = (array) ( $variant['meta'] ?? array() );
						if ( ( $meta['breakpoint'] ?? 'desktop' ) === $breakpoint && ( $meta['state'] ?? null ) === $state
							&& isset( $variant['props'][ $prop ] ) && wp_json_encode( self::to_plain( $variant['props'][ $prop ] ) ) === $want ) {
							$found = true;
							break 2;
						}
					}
				}
				if ( ! $found ) {
					/* translators: 1: element label, 2: group, 3: property. */
					$problems[] = sprintf( __( '%1$s.style %2$s %3$s: not stored as sent.', 'smarto-smart-mcp' ), $label, $group, $prop );
				}
			}
		}
		return $problems;
	}

	/**
	 * Whether a styles map is already in Elementor's stored shape.
	 *
	 * @param array<string, mixed> $styles Styles.
	 */
	private static function is_native_styles( array $styles ): bool {
		foreach ( $styles as $style ) {
			if ( ! is_array( $style ) || ! isset( $style['variants'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Turn plain styles into a local style and attach it.
	 *
	 * @param array<string, mixed> $node   Node.
	 * @param array<string, mixed> $styles Plain styles.
	 * @return array<string, mixed>
	 */
	private static function apply_plain_styles( array $node, array $styles ): array {
		$groups = array( 'desktop', 'widescreen', 'laptop', 'tablet_extra', 'tablet', 'mobile_extra', 'mobile', 'hover', 'focus', 'active' );
		$by     = array_diff( array_keys( $styles ), $groups ) ? array( 'desktop' => $styles ) : $styles;
		$id     = (string) ( $node['id'] ?? '' );
		$local  = 'e-' . $id . '-' . substr( md5( wp_generate_uuid4() ), 0, 7 );
		$list   = array();

		foreach ( $by as $group => $values ) {
			if ( ! is_array( $values ) ) {
				continue;
			}
			$state     = in_array( $group, array( 'hover', 'focus', 'active' ), true ) ? $group : null;
			$converted = self::style_props( $values );
			foreach ( $converted['errors'] as $prop => $message ) {
				self::$warnings[] = $id . ' style ' . $prop . ': ' . $message;
			}
			$list = self::merge_variant( $list, $converted['props'], null === $state ? $group : 'desktop', $state );
		}

		$node['styles'] = array(
			$local => array(
				'id'       => $local,
				'label'    => 'local',
				'type'     => 'class',
				'variants' => $list,
			),
		);

		$classes = $node['settings']['classes']['value'] ?? array();
		array_unshift( $classes, $local );
		$node['settings']['classes'] = array(
			'$$type' => 'classes',
			'value'  => array_values( array_unique( $classes ) ),
		);
		return $node;
	}

	/**
	 * Props schema of a widget or element type, cached per request.
	 *
	 * @param string $type Type.
	 * @return array<string, object>
	 */
	private static function element_schema( string $type ): array {
		if ( isset( self::$schemas[ $type ] ) ) {
			return self::$schemas[ $type ];
		}
		$class = null;
		try {
			$plugin = \Elementor\Plugin::$instance;
			$class  = $plugin->widgets_manager->get_widget_types( $type ) ?? $plugin->elements_manager->get_element_types( $type );
		} catch ( \Throwable $e ) {
			$class = null;
		}
		$schema                 = $class && method_exists( $class, 'get_props_schema' ) ? (array) $class::get_props_schema() : array();
		self::$schemas[ $type ] = $schema;
		return $schema;
	}

	/**
	 * One style variant in Elementor's stored shape.
	 *
	 * @param array<string, mixed> $props      Typed props.
	 * @param string               $breakpoint Breakpoint id.
	 * @param string|null          $state      hover, focus, active or null.
	 * @return array<string, mixed>
	 */
	public static function variant( array $props, string $breakpoint = 'desktop', ?string $state = null ): array {
		return array(
			'meta'       => array(
				'breakpoint' => '' === $breakpoint ? 'desktop' : $breakpoint,
				'state'      => $state,
			),
			'props'      => $props,
			'custom_css' => null,
		);
	}

	/**
	 * Merge props into the matching variant of a variants list.
	 *
	 * @param array<int, array<string, mixed>> $variants   Existing variants.
	 * @param array<string, mixed>             $props      Typed props (null removes).
	 * @param string                           $breakpoint Breakpoint.
	 * @param string|null                      $state      State.
	 * @return array<int, array<string, mixed>>
	 */
	public static function merge_variant( array $variants, array $props, string $breakpoint, ?string $state ): array {
		foreach ( $variants as $i => $variant ) {
			$meta = $variant['meta'] ?? array();
			if ( ( $meta['breakpoint'] ?? 'desktop' ) === $breakpoint && ( $meta['state'] ?? null ) === $state ) {
				$merged                       = array_merge( (array) ( $variant['props'] ?? array() ), $props );
				$variants[ $i ]['props']      = array_filter( $merged, static fn( $v ) => null !== $v );
				$variants[ $i ]['custom_css'] = null;
				return array_values( $variants );
			}
		}

		$variants[] = self::variant( array_filter( $props, static fn( $v ) => null !== $v ), $breakpoint, $state );
		return array_values( $variants );
	}

	/**
	 * Convert a plain value for a prop type.
	 *
	 * @param object $type  Elementor prop type.
	 * @param mixed  $value Plain value.
	 * @return mixed|WP_Error Typed value.
	 */
	public static function convert( $type, $value ) {
		if ( is_array( $value ) && isset( $value['$$type'] ) ) {
			return self::checked( $type, self::clean_typed( $value ) );
		}

		if ( is_array( $value ) && isset( $value['variable'] ) ) {
			$variable = Elementor_Variables::find( (string) $value['variable'] );
			if ( ! $variable ) {
				return new WP_Error( 'smartmcp_variable', __( 'Design token not found.', 'smarto-smart-mcp' ) );
			}
			return self::checked(
				$type,
				array(
					'$$type' => $variable['type'],
					'value'  => $variable['id'],
				)
			);
		}

		if ( $type instanceof \Elementor\Modules\AtomicWidgets\PropTypes\Union_Prop_Type ) {
			foreach ( $type->get_prop_types() as $sub ) {
				$typed = self::convert( $sub, $value );
				if ( ! is_wp_error( $typed ) && $type->validate( $typed ) ) {
					return $typed;
				}
			}
			return new WP_Error( 'smartmcp_value', __( 'This value does not fit the property.', 'smarto-smart-mcp' ) );
		}

		$key = method_exists( $type, 'get_key' ) ? $type::get_key() : '';

		if ( 'size' === $key ) {
			$size = self::parse_size( $value );
			return null === $size ? new WP_Error( 'smartmcp_value', __( 'Use a size such as 16px, 1.5rem or 50%.', 'smarto-smart-mcp' ) ) : self::checked(
				$type,
				array(
					'$$type' => 'size',
					'value'  => $size,
				)
			);
		}

		if ( $type instanceof \Elementor\Modules\AtomicWidgets\PropTypes\Base\Object_Prop_Type ) {
			return self::convert_object( $type, $key, $value );
		}

		if ( $type instanceof \Elementor\Modules\AtomicWidgets\PropTypes\Base\Array_Prop_Type ) {
			if ( ! is_array( $value ) ) {
				$value = array( $value );
			}
			$items = array();
			foreach ( array_values( $value ) as $item ) {
				$typed = self::convert( $type->get_item_type(), $item );
				if ( is_wp_error( $typed ) ) {
					return $typed;
				}
				$items[] = $typed;
			}
			return self::checked(
				$type,
				array(
					'$$type' => $key,
					'value'  => $items,
				)
			);
		}

		return self::convert_plain( $type, $key, $value );
	}

	/**
	 * Typed value back to a readable plain value.
	 *
	 * @param mixed $typed Typed value.
	 * @return mixed
	 */
	public static function to_plain( $typed ) {
		if ( ! is_array( $typed ) ) {
			return $typed;
		}
		if ( isset( $typed['$$type'] ) ) {
			$value = $typed['value'] ?? null;
			if ( 'size' === $typed['$$type'] && is_array( $value ) ) {
				return ( $value['size'] ?? '' ) . ( 'custom' === ( $value['unit'] ?? '' ) ? '' : ( $value['unit'] ?? '' ) );
			}
			if ( str_starts_with( (string) $typed['$$type'], 'global-' ) ) {
				$variable = Elementor_Variables::find( (string) $value );
				return array( 'variable' => $variable ? $variable['label'] : $value );
			}
			return self::to_plain( $value );
		}
		return array_map( array( self::class, 'to_plain' ), $typed );
	}

	/**
	 * Convert an object prop type.
	 *
	 * @param object $type  Prop type.
	 * @param string $key   Type key.
	 * @param mixed  $value Plain value.
	 * @return mixed|WP_Error
	 */
	private static function convert_object( $type, string $key, $value ) {
		$shape  = $type->get_shape();
		$values = array();

		if ( is_array( $value ) ) {
			foreach ( $value as $field => $field_value ) {
				$field = strtolower( (string) $field );
				foreach ( self::ALIASES[ $field ] ?? array( $field ) as $candidate ) {
					if ( isset( $shape[ $candidate ] ) ) {
						$values[ $candidate ] = $field_value;
						break;
					}
				}
			}
		} elseif ( isset( $shape['color'] ) && ! self::has_sides( $shape ) ) {
			$values['color'] = $value;
		} elseif ( self::has_sides( $shape ) ) {
			$values = self::expand_sides( $shape, (string) $value );
		}

		if ( ! $values ) {
			return new WP_Error( 'smartmcp_value', __( 'This value does not fit the property.', 'smarto-smart-mcp' ) );
		}

		$typed = array();
		foreach ( $values as $field => $field_value ) {
			if ( ! isset( $shape[ $field ] ) ) {
				continue;
			}
			$converted = self::convert( $shape[ $field ], $field_value );
			if ( is_wp_error( $converted ) ) {
				return $converted;
			}
			$typed[ $field ] = $converted;
		}

		return self::checked(
			$type,
			array(
				'$$type' => $key,
				'value'  => $typed,
			)
		);
	}

	/**
	 * Convert a plain (string, number, boolean, color) prop.
	 *
	 * @param object $type  Prop type.
	 * @param string $key   Type key.
	 * @param mixed  $value Plain value.
	 * @return mixed|WP_Error
	 */
	private static function convert_plain( $type, string $key, $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return new WP_Error( 'smartmcp_value', __( 'Expected a single value.', 'smarto-smart-mcp' ) );
		}

		if ( 'number' === $key || ( ( is_int( $value ) || is_float( $value ) ) && ! in_array( $key, array( 'string', 'color', 'url' ), true ) ) ) {
			if ( ! is_numeric( $value ) ) {
				return new WP_Error( 'smartmcp_value', __( 'Expected a number.', 'smarto-smart-mcp' ) );
			}
			$value = 0 + $value;
		} elseif ( 'boolean' === $key ) {
			$value = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
		} elseif ( 'url' === $key ) {
			$value = str_starts_with( (string) $value, '#' ) ? sanitize_text_field( (string) $value ) : esc_url_raw( (string) $value );
		} elseif ( self::$content ) {
			$value = \SmartMCP\Tools\Content_Access::clean_html( (string) $value );
		} else {
			$value = trim( (string) $value );
			if ( ! self::is_safe_string( $value ) ) {
				return new WP_Error( 'smartmcp_value', __( 'Plain values only, no CSS code.', 'smarto-smart-mcp' ) );
			}
			if ( 'color' === $key && ! self::is_color( $value ) ) {
				return new WP_Error( 'smartmcp_value', __( 'Use a color such as #1a73e8, rgb(0 0 0 / 50%) or a color name.', 'smarto-smart-mcp' ) );
			}
		}

		return self::checked(
			$type,
			array(
				'$$type' => $key,
				'value'  => $value,
			)
		);
	}

	/**
	 * Validate a typed value with the prop type.
	 *
	 * @param object $type  Prop type.
	 * @param mixed  $typed Typed value.
	 * @return mixed|WP_Error
	 */
	private static function checked( $type, $typed ) {
		if ( method_exists( $type, 'validate' ) && ! $type->validate( $typed ) ) {
			return new WP_Error( 'smartmcp_value', __( 'This value does not fit the property.', 'smarto-smart-mcp' ) );
		}
		return $typed;
	}

	/**
	 * Drop unsafe strings from an already typed value.
	 *
	 * @param mixed $typed Typed value.
	 * @return mixed
	 */
	private static function clean_typed( $typed ) {
		if ( is_string( $typed ) ) {
			if ( self::$content ) {
				return \SmartMCP\Tools\Content_Access::clean_html( $typed );
			}
			return self::is_safe_string( $typed ) ? $typed : '';
		}
		if ( is_array( $typed ) ) {
			return array_map( array( self::class, 'clean_typed' ), $typed );
		}
		return $typed;
	}

	/**
	 * Parse "16px", "1.5rem", "50%", "auto" or a bare number (px).
	 *
	 * @param mixed $value Plain value.
	 * @return array{size: float|int|string|null, unit: string}|null
	 */
	private static function parse_size( $value ): ?array {
		if ( is_array( $value ) && isset( $value['unit'] ) ) {
			return array(
				'size' => $value['size'] ?? null,
				'unit' => (string) $value['unit'],
			);
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return array(
				'size' => $value,
				'unit' => 'px',
			);
		}
		$value = strtolower( trim( (string) $value ) );
		if ( 'auto' === $value ) {
			return array(
				'size' => '',
				'unit' => 'auto',
			);
		}
		if ( ! preg_match( '/^(-?\d*\.?\d+)\s*([a-z%]*)$/', $value, $m ) ) {
			return null;
		}
		$unit = '' === $m[2] ? 'px' : $m[2];
		if ( ! in_array( $unit, self::SIZE_UNITS, true ) ) {
			return null;
		}
		return array(
			'size' => 0 + $m[1],
			'unit' => $unit,
		);
	}

	/**
	 * Whether a shape describes four sides or corners.
	 *
	 * @param array<string, mixed> $shape Shape.
	 */
	private static function has_sides( array $shape ): bool {
		return isset( $shape['block-start'] ) || isset( $shape['start-start'] );
	}

	/**
	 * Expand CSS-style shorthand (1 to 4 values) onto side keys.
	 *
	 * @param array<string, mixed> $shape Shape.
	 * @param string               $value Shorthand.
	 * @return array<string, string>
	 */
	private static function expand_sides( array $shape, string $value ): array {
		$parts = preg_split( '/\s+/', trim( $value ) );
		$parts = is_array( $parts ) ? $parts : array();
		$count = count( $parts );
		if ( $count < 1 || $count > 4 ) {
			return array();
		}
		$order = array(
			1 => array( 0, 0, 0, 0 ),
			2 => array( 0, 1, 0, 1 ),
			3 => array( 0, 1, 2, 1 ),
			4 => array( 0, 1, 2, 3 ),
		);
		$out   = array();
		foreach ( self::SIDES as $i => $keys ) {
			foreach ( $keys as $candidate ) {
				if ( isset( $shape[ $candidate ] ) ) {
					$out[ $candidate ] = $parts[ $order[ $count ][ $i ] ];
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Reject anything that could carry CSS or markup.
	 *
	 * @param string $value Value.
	 */
	private static function is_safe_string( string $value ): bool {
		if ( strlen( $value ) > 200 || preg_match( '/[<>{};\\\\]/', $value ) ) {
			return false;
		}
		return ! preg_match( '/(url\s*\(|expression\s*\(|@import|javascript:)/i', $value );
	}

	/**
	 * Whether a string looks like a CSS color.
	 *
	 * @param string $value Value.
	 */
	private static function is_color( string $value ): bool {
		return (bool) preg_match( '/^(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla)\([0-9\s.,%\/+-]+\)|[a-z]{3,20})$/i', $value );
	}

	/**
	 * Short description of a prop type for the AI.
	 *
	 * @param object $type Prop type.
	 */
	private static function describe( $type ): string {
		if ( $type instanceof \Elementor\Modules\AtomicWidgets\PropTypes\Union_Prop_Type ) {
			$kinds = array();
			foreach ( $type->get_prop_types() as $sub ) {
				$kinds[] = self::describe( $sub );
			}
			return implode( ' | ', array_unique( $kinds ) );
		}
		$key  = method_exists( $type, 'get_key' ) ? $type::get_key() : 'value';
		$enum = method_exists( $type, 'get_setting' ) ? $type->get_setting( 'enum' ) : null;
		if ( is_array( $enum ) && $enum ) {
			return 'one of: ' . implode( ', ', array_slice( $enum, 0, 12 ) );
		}
		$labels = array(
			'size'          => 'size (16px, 1.5rem, 50%)',
			'color'         => 'color (#hex, rgb(), name)',
			'dimensions'    => 'sides ("16px" or "8px 16px")',
			'border-radius' => 'corners ("8px" or "8px 0")',
			'border-width'  => 'sides ("1px")',
			'background'    => 'background (a color)',
		);
		return $labels[ $key ] ?? $key;
	}
}
