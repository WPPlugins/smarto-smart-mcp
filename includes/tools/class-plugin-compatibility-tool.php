<?php
/**
 * Plugin compatibility check tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Checks whether a plugin's required WordPress/PHP versions are
 * compatible with this site.
 */
class Plugin_Compatibility_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'read';
		$this->risk       = self::RISK_LOW;
		$this->internal   = true;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'plugin_compatibility_check';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Check whether a plugin is compatible with this WordPress and PHP version.', 'smarto-smart-mcp' );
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
				'slug'         => array(
					'type'        => 'string',
					'description' => __( 'Plugin slug.', 'smarto-smart-mcp' ),
				),
				'requires_wp'  => array(
					'type'        => 'string',
					'description' => __( 'Minimum WordPress version (overrides WordPress.org data).', 'smarto-smart-mcp' ),
				),
				'requires_php' => array(
					'type'        => 'string',
					'description' => __( 'Minimum PHP version (overrides WordPress.org data).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'slug' ),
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
		$slug = isset( $arguments['slug'] ) ? sanitize_key( (string) $arguments['slug'] ) : '';

		if ( '' === $slug ) {
			return $this->error( __( 'Provide a plugin slug.', 'smarto-smart-mcp' ) );
		}

		$requires_wp  = isset( $arguments['requires_wp'] ) ? sanitize_text_field( (string) $arguments['requires_wp'] ) : '';
		$requires_php = isset( $arguments['requires_php'] ) ? sanitize_text_field( (string) $arguments['requires_php'] ) : '';
		$tested       = '';

		// Pull WordPress.org metadata when no overrides were given.
		if ( '' === $requires_wp || '' === $requires_php ) {
			if ( ! function_exists( 'plugins_api' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
			}

			$api = plugins_api(
				'plugin_information',
				array(
					'slug'   => $slug,
					'fields' => array( 'sections' => false ),
				)
			);

			if ( is_wp_error( $api ) ) {
				return $this->error( $api->get_error_message() );
			}

			if ( '' === $requires_wp ) {
				$requires_wp = (string) ( $api->requires ?? '' );
			}

			if ( '' === $requires_php ) {
				$requires_php = (string) ( $api->requires_php ?? '' );
			}

			$tested = (string) ( $api->tested ?? '' );
		}

		$wp_ok     = is_wp_version_compatible( $requires_wp );
		$php_ok    = is_php_version_compatible( $requires_php );
		$tested_ok = ( '' === $tested ) ? true : version_compare( get_bloginfo( 'version' ), $tested, '<=' );

		$compatible = $wp_ok && $php_ok && $tested_ok;

		return $this->success(
			array(
				'slug'       => $slug,
				'compatible' => $compatible,
				'checks'     => array(
					'wp_version'  => array(
						'ok'       => $wp_ok,
						'required' => $requires_wp,
						'current'  => get_bloginfo( 'version' ),
					),
					'php_version' => array(
						'ok'       => $php_ok,
						'required' => $requires_php,
						'current'  => PHP_VERSION,
					),
					'tested'      => array(
						'ok'      => $tested_ok,
						'tested'  => $tested,
						'current' => get_bloginfo( 'version' ),
					),
				),
			)
		);
	}
}
