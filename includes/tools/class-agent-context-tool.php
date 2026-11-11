<?php
/**
 * Agent context tool: returns site information, environment, guidance.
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
		);

		// Active theme.
		$theme        = wp_get_theme();
		$active_theme = array(
			'name'        => $theme->get( 'Name' ),
			'version'     => $theme->get( 'Version' ),
			'author'      => $theme->get( 'Author' ),
			'slug'        => get_option( 'stylesheet' ),
			'template'    => $theme->get( 'Template' ),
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
			$experiments          = \Elementor\Plugin::$instance->experiments;
			if ( $experiments && method_exists( $experiments, 'is_feature_active' ) ) {
				$elementor['container_mode'] = $experiments->is_feature_active( 'container' );
			}
		}

		// Plugin settings summary.
		$plugin_settings = array(
			'provider'          => $settings->get( 'provider', 'openai' ),
			'default_model'     => $settings->get( 'default_model', \SmartMCP\Settings\Settings::RECOMMENDED_OPENAI_MODEL ),
			'permission_policy' => $settings->get( 'permission_policy', 'standard' ),
			'allow_critical'    => (bool) $settings->get( 'allow_critical', 0 ),
			'telegram_enabled'  => (bool) $settings->get( 'telegram_enabled', 0 ),
		);

		$registry = Tool_Registry::get_instance();
		// Only what this client can actually call: registered and switched on for this channel.
		$offered = static function ( string $name ) use ( $registry ): bool {
			$tool = $registry->get( $name );
			return null !== $tool && $registry->is_available( $tool );
		};

		/**
		 * Filters what this connection can do beyond the tools list, so the
		 * agent does not assume a capability exists when it does not.
		 *
		 * @param array<string, mixed> $capabilities Capability => availability.
		 * @param WP_User              $user         Acting user.
		 */
		$capabilities = (array) apply_filters(
			'smartmcp_agent_capabilities',
			array(
				'edit_existing_elementor_pages' => did_action( 'elementor/loaded' ) && $offered( 'elementor_page_build' ),
				'elementor_diagnostics'         => did_action( 'elementor/loaded' ) && $offered( 'elementor_page_settings' ),
				'elementor_v4_design'           => \SmartMCP\Services\Elementor_Props::available() && $offered( 'elementor_design' ),
				'undo_conversation'             => $offered( 'undo_changes' ),
				'safe_edit_live_pages'          => $offered( 'safe_edit' ),
				'quality_check'                 => $offered( 'content_check' ),
				'wp_cli'                        => $offered( 'wp_cli' ),
				'error_logs'                    => $offered( 'error_log_read' ),
				'plugin_management'             => $offered( 'plugin_activate' ),
				'custom_code'                   => $offered( 'elementor_custom_code' ) || $offered( 'code_snippets' ),
			),
			$user
		);

		return $this->success(
			array(
				'environment'     => $environment,
				'capabilities'    => $capabilities,
				'channel'         => $registry->get_channel(),
				'tool_list_note'  => __( 'Capabilities marked true have a tool this connection can call. If such a tool is missing from your tool list, your client is using an older copy of the list: refresh or reconnect the connector.', 'smarto-smart-mcp' ),
				'theme'           => $active_theme,
				'active_plugins'  => $active_plugins,
				'elementor'       => $elementor,
				'site_profile'    => \SmartMCP\Services\Site_Profile::build(),
				'how_to_work'     => \SmartMCP\Rest\Rest_Chat_Controller::work_rules(),
				'plugin_settings' => $plugin_settings,
				'note'            => __( 'You have access to the Smart MCP tools for this site: content (posts, pages, comments, media, taxonomies, menus), read-only plugin and theme inspection, WooCommerce (when active), and Elementor page building. Use the most appropriate tool for each task.', 'smarto-smart-mcp' ),
			)
		);
	}
}
