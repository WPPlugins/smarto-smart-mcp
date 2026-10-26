<?php
/**
 * Elementor 4 global classes.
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
 * Reusable style classes stored by Elementor's global classes repository.
 * Styles arrive as plain values and are converted by Elementor_Props.
 */
final class Elementor_Classes {

	/**
	 * Whether global classes are available.
	 */
	public static function available(): bool {
		return did_action( 'elementor/loaded' )
			&& class_exists( '\Elementor\Modules\GlobalClasses\Global_Classes_Repository' )
			&& Elementor_Props::available();
	}

	/**
	 * All classes in order, with readable styles.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$data = self::data();
		$out  = array();
		foreach ( $data['order'] as $id ) {
			if ( ! isset( $data['items'][ $id ] ) ) {
				continue;
			}
			$item  = $data['items'][ $id ];
			$out[] = array(
				'id'     => (string) $id,
				'label'  => (string) ( $item['label'] ?? $id ),
				'styles' => self::readable_variants( (array) ( $item['variants'] ?? array() ) ),
			);
		}
		return $out;
	}

	/**
	 * Find a class by id or label.
	 *
	 * @param string $needle Id or label.
	 * @return array<string, mixed>|null
	 */
	public static function find( string $needle ): ?array {
		$needle = ltrim( trim( $needle ), '.' );
		foreach ( self::data()['items'] as $id => $item ) {
			if ( (string) $id === $needle || strtolower( (string) ( $item['label'] ?? '' ) ) === strtolower( $needle ) ) {
				return array( 'id' => (string) $id ) + $item;
			}
		}
		return null;
	}

	/**
	 * Create a class.
	 *
	 * @param string               $label      Class name.
	 * @param array<string, mixed> $styles     Plain style values.
	 * @param string               $breakpoint Breakpoint.
	 * @param string|null          $state      State.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create( string $label, array $styles, string $breakpoint = 'desktop', ?string $state = null ) {
		$label = self::clean_label( $label );
		if ( '' === $label ) {
			return new WP_Error( 'smartmcp_class', __( 'Use a class name with letters, numbers and dashes, such as card-title.', 'smarto-smart-mcp' ) );
		}
		if ( self::find( $label ) ) {
			return new WP_Error( 'smartmcp_class', __( 'A class with this name already exists. Update it instead.', 'smarto-smart-mcp' ) );
		}
		$converted = Elementor_Props::style_props( $styles );
		if ( $converted['errors'] ) {
			return self::props_error( $converted['errors'] );
		}

		$data = self::data();
		$id   = self::new_id( array_keys( $data['items'] ) );

		$data['items'][ $id ] = array(
			'id'       => $id,
			'type'     => 'class',
			'label'    => $label,
			'variants' => array( Elementor_Props::variant( array_filter( $converted['props'], static fn( $v ) => null !== $v ), $breakpoint, $state ) ),
		);
		$data['order'][]      = $id;

		$saved = self::save( $data );
		return is_wp_error( $saved ) ? $saved : array(
			'id'    => $id,
			'label' => $label,
		);
	}

	/**
	 * Update a class's name or styles.
	 *
	 * @param string                    $needle     Id or label.
	 * @param string|null               $label      New name.
	 * @param array<string, mixed>|null $styles     Plain style values (null removes one).
	 * @param string                    $breakpoint Breakpoint.
	 * @param string|null               $state      State.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update( string $needle, ?string $label, ?array $styles, string $breakpoint = 'desktop', ?string $state = null ) {
		$class = self::find( $needle );
		if ( ! $class ) {
			return new WP_Error( 'smartmcp_class', __( 'Global class not found.', 'smarto-smart-mcp' ) );
		}
		$data = self::data();
		$item = $data['items'][ $class['id'] ];

		if ( null !== $label ) {
			$label = self::clean_label( $label );
			if ( '' === $label ) {
				return new WP_Error( 'smartmcp_class', __( 'Use a class name with letters, numbers and dashes.', 'smarto-smart-mcp' ) );
			}
			$item['label'] = $label;
		}
		if ( $styles ) {
			$converted = Elementor_Props::style_props( $styles );
			if ( $converted['errors'] ) {
				return self::props_error( $converted['errors'] );
			}
			$item['variants'] = Elementor_Props::merge_variant( (array) ( $item['variants'] ?? array() ), $converted['props'], $breakpoint, $state );
		}

		$data['items'][ $class['id'] ] = $item;
		$saved                         = self::save( $data );
		return is_wp_error( $saved ) ? $saved : array(
			'id'    => $class['id'],
			'label' => $item['label'],
		);
	}

	/**
	 * Delete a class. Elementor removes it from elements that use it.
	 *
	 * @param string $needle Id or label.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function delete( string $needle ) {
		$class = self::find( $needle );
		if ( ! $class ) {
			return new WP_Error( 'smartmcp_class', __( 'Global class not found.', 'smarto-smart-mcp' ) );
		}
		$data = self::data();
		unset( $data['items'][ $class['id'] ] );
		$data['order'] = array_values( array_diff( $data['order'], array( $class['id'] ) ) );
		$saved         = self::save( $data );
		return is_wp_error( $saved ) ? $saved : array( 'id' => $class['id'] );
	}

	/**
	 * Set the class order.
	 *
	 * @param string[] $order Ids or labels.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function reorder( array $order ) {
		$data = self::data();
		$ids  = array();
		foreach ( $order as $needle ) {
			$class = self::find( (string) $needle );
			if ( $class ) {
				$ids[] = $class['id'];
			}
		}
		$rest          = array_values( array_diff( $data['order'], $ids ) );
		$data['order'] = array_values( array_unique( array_merge( $ids, $rest ) ) );
		$saved         = self::save( $data );
		return is_wp_error( $saved ) ? $saved : array( 'order' => $data['order'] );
	}

	/**
	 * Variants as breakpoint/state => plain props.
	 *
	 * @param array<int, array<string, mixed>> $variants Variants.
	 * @return array<string, mixed>
	 */
	public static function readable_variants( array $variants ): array {
		$out = array();
		foreach ( $variants as $variant ) {
			$meta        = (array) ( $variant['meta'] ?? array() );
			$key         = ( $meta['breakpoint'] ?? 'desktop' ) . ( empty( $meta['state'] ) ? '' : ':' . $meta['state'] );
			$out[ $key ] = Elementor_Props::to_plain( (array) ( $variant['props'] ?? array() ) );
		}
		return $out;
	}

	/**
	 * Error listing the properties that failed.
	 *
	 * @param array<string, string> $errors Property => message.
	 */
	public static function props_error( array $errors ): WP_Error {
		$parts = array();
		foreach ( $errors as $prop => $message ) {
			$parts[] = $prop . ': ' . $message;
		}
		return new WP_Error(
			'smartmcp_styles',
			sprintf(
				/* translators: %s: list of property errors. */
				__( 'Some styles were not accepted (%s). Call elementor_design with action style_properties to see what each property takes.', 'smarto-smart-mcp' ),
				implode( '; ', $parts )
			)
		);
	}

	/**
	 * Items and order from the repository.
	 *
	 * @return array{items: array<string, array<string, mixed>>, order: string[]}
	 */
	private static function data(): array {
		if ( ! self::available() ) {
			return array(
				'items' => array(),
				'order' => array(),
			);
		}
		try {
			$all = \Elementor\Modules\GlobalClasses\Global_Classes_Repository::make()->all()->get();
		} catch ( \Throwable $e ) {
			$all = array();
		}
		return array(
			'items' => (array) ( $all['items'] ?? array() ),
			'order' => array_values( array_map( 'strval', (array) ( $all['order'] ?? array() ) ) ),
		);
	}

	/**
	 * Save items and order through the repository.
	 *
	 * @param array{items: array<string, mixed>, order: string[]} $data Data.
	 * @return true|WP_Error
	 */
	private static function save( array $data ) {
		if ( ! self::available() ) {
			return new WP_Error( 'smartmcp_class', __( 'Global classes need Elementor 4.', 'smarto-smart-mcp' ) );
		}
		try {
			\Elementor\Modules\GlobalClasses\Global_Classes_Repository::make()->put( $data['items'], $data['order'] );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'smartmcp_class', sanitize_text_field( $e->getMessage() ) );
		}
		Elementor_Tree::clear_cache();
		return true;
	}

	/**
	 * Keep a CSS-safe class name.
	 *
	 * @param string $label Label.
	 */
	private static function clean_label( string $label ): string {
		$label = strtolower( preg_replace( '/[^A-Za-z0-9_-]+/', '-', trim( ltrim( $label, '.' ) ) ) ?? '' );
		$label = trim( $label, '-' );
		if ( '' === $label || preg_match( '/^[0-9]/', $label ) || strlen( $label ) > 50 ) {
			return '';
		}
		return $label;
	}

	/**
	 * New unique class id.
	 *
	 * @param string[] $existing Existing ids.
	 */
	private static function new_id( array $existing ): string {
		do {
			$id = 'g-' . substr( md5( wp_generate_uuid4() ), 0, 7 );
		} while ( in_array( $id, $existing, true ) );
		return $id;
	}
}
