<?php
/**
 * Agent context tool — returns site information, environment, guidance.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Settings\Settings;
use WP_User;

/**
 * Returns comprehensive site context for the AI agent: environment
 * details, active plugins/themes, WordPress version, PHP version,
 * and available tools summary.
 */
class Agent_Context_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'read';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'agent_context';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Get comprehensive site context: environment info, active plugins/themes, available tools, and guidance for the AI agent.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		global $wpdb, $wp_version;

		$settings = Settings::get_instance();

		// WordPress environment.
		$environment = array(
			'wordpress'  => $wp_version,
			'php'        => PHP_VERSION,
			'mysql'      => $wpdb->db_version(),
			'site_url'   => get_site_url(),
			'home_url'   => get_home_url(),
			'admin_url'  => admin_url(),
			'rest_url'   => rest_url(),
			'locale'     => get_locale(),
			'multisite'  => is_multisite(),
			'debug_mode' => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'wp_cli'     => defined( 'WP_CLI' ) && WP_CLI,
		);

		// Active theme.
		$theme = wp_get_theme();
		$active_theme = array(
			'name'       => $theme->get( 'Name' ),
			'version'    => $theme->get( 'Version' ),
			'author'     => $theme->get( 'Author' ),
			'slug'       => get_option( 'stylesheet' ),
			'template'   => $theme->get( 'Template' ),
			'child_theme' => is_child_theme(),
		);

		// Active plugins.
		$active_plugins = array();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins = get_plugins();
		$active      = (array) get_option( 'active_plugins', array() );

		foreach ( $all_plugins as $file => $data ) {
			if ( in_array( $file, $active, true ) ) {
				$active_plugins[] = array(
					'slug'    => dirname( $file ),
					'name'    => $data['Name'],
					'version' => $data['Version'],
				);
			}
		}

		// Elementor info.
		$elementor = array(
			'active' => did_action( 'elementor/loaded' ),
		);
		if ( $elementor['active'] ) {
			$elementor['version'] = ELEMENTOR_VERSION;
			$experiments = \Elementor\Plugin::$instance->experiments;
			if ( $experiments && method_exists( $experiments, 'is_feature_active' ) ) {
				$elementor['container_mode'] = $experiments->is_feature_active( 'container' );
			}
		}

		// Plugin settings summary.
		$plugin_settings = array(
			'provider'          => $settings->get( 'provider', 'openai' ),
			'default_model'     => $settings->get( 'default_model', 'gpt-4o-mini' ),
			'permission_policy' => $settings->get( 'permission_policy', 'standard' ),
			'allow_critical'    => (bool) $settings->get( 'allow_critical', 0 ),
			'telegram_enabled'  => (bool) $settings->get( 'telegram_enabled', 0 ),
		);

		return $this->success(
			array(
				'environment'     => $environment,
				'theme'           => $active_theme,
				'active_plugins'  => $active_plugins,
				'elementor'       => $elementor,
				'plugin_settings' => $plugin_settings,
				'note'            => __( 'You have access to the Smart MCP tools for this site: content (posts, pages, comments, media, taxonomies, menus), read-only plugin and theme inspection, WooCommerce (when active), and Elementor page building. Use the most appropriate tool for each task.', 'smarto-smart-mcp' ),
			)
		);
	}
}