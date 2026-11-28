<?php
/**
 * Plugin Name:       Smart MCP – AI Chat for WordPress, Connect Claude, ChatGPT & AI Agents
 * Plugin URI:        https://wpsmarto.com/smart-mcp/
 * Description:       Chat with your WordPress site, or connect Claude, ChatGPT and other AI clients over MCP. Manage content and media, and inspect plugins and themes, with approvals and audit logs.
 * Version:           1.1.2
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            WP Smarto
 * Author URI:        https://wpsmarto.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smarto-smart-mcp
 *
 * @package SmartMCP
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMART_MCP_VERSION', '1.1.2' );
// Add-ons check this to know the Tools page can show and save their feature switches.
define( 'SMART_MCP_TOOLS_GROUPS', 1 );
define( 'SMART_MCP_PLUGIN_FILE', __FILE__ );
define( 'SMART_MCP_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'SMART_MCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Load the autoloader for the SmartMCP\ namespace.
require_once SMART_MCP_PLUGIN_PATH . 'includes/autoload.php';

// Registered at file scope: during activation WordPress loads this file after
// plugins_loaded has already run, so a hook added later would never fire.
register_activation_hook( __FILE__, array( \SmartMCP\Activator::class, 'activate' ) );

/**
 * Begins execution of the plugin.
 */
function smart_mcp_run() {
	\SmartMCP\Core::get_instance();
}

add_action( 'plugins_loaded', 'smart_mcp_run' );
