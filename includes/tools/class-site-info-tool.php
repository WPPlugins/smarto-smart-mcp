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
		return __( 'Get basic site information: WordPress and PHP versions, active theme, exact post and page counts, and exact counts and lists of installed, active and inactive plugins. Report the counts as given; do not count the lists yourself.', 'smarto-smart-mcp' );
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

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();

		$active   = array();
		$inactive = array();
		foreach ( $all as $plugin_file => $data ) {
			$name = ! empty( $data['Name'] ) ? $data['Name'] : $plugin_file;
			if ( is_plugin_active( $plugin_file ) ) {
				$active[] = $name;
			} else {
				$inactive[] = $name;
			}
		}

		$mu_plugins = array_values( wp_list_pluck( get_mu_plugins(), 'Name' ) );

		return $this->success(
			array(
				'site'             => get_bloginfo( 'name' ),
				'url'              => home_url(),
				'wp_version'       => get_bloginfo( 'version' ),
				'php_version'      => PHP_VERSION,
				'active_theme'     => $theme->get( 'Name' ),
				'theme_version'    => (string) $theme->get( 'Version' ),
				'theme_slug'       => $theme->get_stylesheet(),
				'content_counts'   => array(
					'published_posts' => (int) wp_count_posts( 'post' )->publish,
					'draft_posts'     => (int) wp_count_posts( 'post' )->draft,
					'published_pages' => (int) wp_count_posts( 'page' )->publish,
					'draft_pages'     => (int) wp_count_posts( 'page' )->draft,
				),
				'plugin_counts'    => array(
					'installed' => count( $all ),
					'active'    => count( $active ),
					'inactive'  => count( $inactive ),
					'must_use'  => count( $mu_plugins ),
					'note'      => __( 'Same numbers as the Plugins screen. Must-use plugins are listed separately there and are not part of installed.', 'smarto-smart-mcp' ),
				),
				'active_plugins'   => $active,
				'inactive_plugins' => $inactive,
				'must_use_plugins' => $mu_plugins,
			)
		);
	}
}
