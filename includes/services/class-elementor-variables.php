<?php
/**
 * Elementor 4 design tokens (global variables).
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
 * Color, font and size tokens stored in the active Elementor kit. Uses
 * Elementor's public variables service so its validation and limits apply.
 */
final class Elementor_Variables {

	public const TYPES = array(
		'color' => 'global-color-variable',
		'font'  => 'global-font-variable',
		'size'  => 'global-size-variable',
	);

	/**
	 * Whether design tokens are available on this site.
	 */
	public static function available(): bool {
		return did_action( 'elementor/loaded' )
			&& class_exists( '\Elementor\Modules\Variables\Services\Variables_Service' )
			&& class_exists( '\Elementor\Modules\Variables\Storage\Variables_Repository' )
			&& class_exists( '\Elementor\Modules\Variables\Services\Batch_Operations\Batch_Processor' )
			&& null !== \Elementor\Plugin::$instance->kits_manager->get_active_kit();
	}

	/**
	 * Which token kinds this site supports. Size tokens need Elementor Pro.
	 *
	 * @return string[]
	 */
	public static function kinds(): array {
		$kinds = array( 'color', 'font' );
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$kinds[] = 'size';
		}
		return $kinds;
	}

	/**
	 * All live tokens.
	 *
	 * @return array<int, array{id: string, kind: string, type: string, label: string, value: string}>
	 */
	public static function all(): array {
		if ( ! self::available() ) {
			return array();
		}
		try {
			$data = self::service()->load()['data'] ?? array();
		} catch ( \Throwable $e ) {
			return array();
		}

		$out = array();
		foreach ( (array) $data as $id => $variable ) {
			if ( ! empty( $variable['deleted'] ) || ! empty( $variable['deleted_at'] ) ) {
				continue;
			}
			$kind  = array_search( $variable['type'] ?? '', self::TYPES, true );
			$out[] = array(
				'id'    => (string) $id,
				'kind'  => false === $kind ? (string) ( $variable['type'] ?? '' ) : $kind,
				'type'  => (string) ( $variable['type'] ?? '' ),
				'label' => (string) ( $variable['label'] ?? '' ),
				'value' => is_scalar( $variable['value'] ?? '' ) ? (string) $variable['value'] : '',
			);
		}
		return $out;
	}

	/**
	 * Find a token by label or id.
	 *
	 * @param string $needle Label or id.
	 * @return array{id: string, kind: string, type: string, label: string, value: string}|null
	 */
	public static function find( string $needle ): ?array {
		$needle = ltrim( trim( $needle ), '-' );
		foreach ( self::all() as $variable ) {
			if ( $variable['id'] === $needle || strtolower( $variable['label'] ) === strtolower( $needle ) ) {
				return $variable;
			}
		}
		return null;
	}

	/**
	 * Create a token.
	 *
	 * @param string $kind  color, font or size.
	 * @param string $label Label (no spaces).
	 * @param string $value Value.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create( string $kind, string $label, string $value ) {
		$check = self::check( $kind, $label, $value );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return self::call(
			static fn( $service ) => $service->create(
				array(
					'type'  => self::TYPES[ $kind ],
					'label' => $check['label'],
					'value' => $check['value'],
				)
			)
		);
	}

	/**
	 * Update a token's label or value.
	 *
	 * @param string      $needle Label or id.
	 * @param string|null $label  New label.
	 * @param string|null $value  New value.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update( string $needle, ?string $label, ?string $value ) {
		$variable = self::find( $needle );
		if ( ! $variable ) {
			return new WP_Error( 'smartmcp_variable', __( 'Design token not found.', 'smarto-smart-mcp' ) );
		}
		$check = self::check( $variable['kind'], $label ?? $variable['label'], $value ?? $variable['value'] );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return self::call(
			static fn( $service ) => $service->update(
				$variable['id'],
				array(
					'label' => $check['label'],
					'value' => $check['value'],
				)
			)
		);
	}

	/**
	 * Delete a token (Elementor keeps it restorable).
	 *
	 * @param string $needle Label or id.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function delete( string $needle ) {
		$variable = self::find( $needle );
		if ( ! $variable ) {
			return new WP_Error( 'smartmcp_variable', __( 'Design token not found.', 'smarto-smart-mcp' ) );
		}
		return self::call( static fn( $service ) => $service->delete( $variable['id'] ) );
	}

	/**
	 * Validate kind, label and value.
	 *
	 * @param string $kind  Kind.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return array{label: string, value: string}|WP_Error
	 */
	private static function check( string $kind, string $label, string $value ) {
		if ( ! in_array( $kind, self::kinds(), true ) ) {
			return new WP_Error( 'smartmcp_variable', __( 'Unsupported token kind on this site. Use color or font (size tokens need Elementor Pro).', 'smarto-smart-mcp' ) );
		}
		$label = sanitize_key( str_replace( ' ', '-', $label ) );
		$value = trim( sanitize_text_field( $value ) );
		if ( '' === $label || strlen( $label ) > 50 ) {
			return new WP_Error( 'smartmcp_variable', __( 'Use a short label without spaces, such as brand-primary.', 'smarto-smart-mcp' ) );
		}
		if ( '' === $value || strlen( $value ) > 100 || preg_match( '/[<>{};\\\\]|url\s*\(/i', $value ) ) {
			return new WP_Error( 'smartmcp_variable', __( 'Use a plain value such as #1a73e8, Inter or 16px.', 'smarto-smart-mcp' ) );
		}
		if ( 'color' === $kind && ! preg_match( '/^(#[0-9a-f]{3,8}|(rgb|rgba|hsl|hsla)\([0-9\s.,%\/+-]+\)|[a-z]{3,20})$/i', $value ) ) {
			return new WP_Error( 'smartmcp_variable', __( 'Use a color such as #1a73e8.', 'smarto-smart-mcp' ) );
		}
		if ( 'size' === $kind && ! preg_match( '/^-?\d*\.?\d+(px|%|em|rem|vw|vh)$/', $value ) ) {
			return new WP_Error( 'smartmcp_variable', __( 'Use a size such as 16px or 1.5rem.', 'smarto-smart-mcp' ) );
		}
		return array(
			'label' => $label,
			'value' => $value,
		);
	}

	/**
	 * Run a service call and normalize errors.
	 *
	 * @param callable $callback Receives the service.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function call( callable $callback ) {
		if ( ! self::available() ) {
			return new WP_Error( 'smartmcp_variable', __( 'Design tokens need Elementor 4 with variables enabled.', 'smarto-smart-mcp' ) );
		}
		try {
			$result = (array) $callback( self::service() );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'smartmcp_variable', sanitize_text_field( $e->getMessage() ) );
		}
		Elementor_Tree::clear_cache();
		return $result;
	}

	/**
	 * Elementor's variables service for the active kit.
	 *
	 * @return \Elementor\Modules\Variables\Services\Variables_Service
	 */
	private static function service() {
		$repository = new \Elementor\Modules\Variables\Storage\Variables_Repository(
			\Elementor\Plugin::$instance->kits_manager->get_active_kit()
		);
		return new \Elementor\Modules\Variables\Services\Variables_Service(
			$repository,
			new \Elementor\Modules\Variables\Services\Batch_Operations\Batch_Processor()
		);
	}
}
