<?php
/**
 * Site info tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Read-only site information (context for the AI).
 */
class Site_Info_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'read';
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'site_info';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Get basic site information: WordPress and PHP versions, active theme and plugins.', 'smarto-smart-mcp' );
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
				'focus' => array(
					'type'        => 'string',
					'description' => __( 'Optional area of focus, e.g. "plugins" or "theme".', 'smarto-smart-mcp' ),
				),
			),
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
		$theme = wp_get_theme();

		$active_plugins = (array) get_option( 'active_plugins', array() );

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();

		// Map plugin file paths to display names, falling back to the path.
		$plugin_names = array();
		foreach ( $active_plugins as $plugin_file ) {
			$plugin_names[] = isset( $all[ $plugin_file ]['Name'] ) ? $all[ $plugin_file ]['Name'] : $plugin_file;
		}

		return $this->success(
			array(
				'site'           => get_bloginfo( 'name' ),
				'url'            => home_url(),
				'wp_version'     => get_bloginfo( 'version' ),
				'php_version'    => PHP_VERSION,
				'active_theme'   => $theme->get( 'Name' ),
				'active_plugins' => $plugin_names,
			)
		);
	}
}
