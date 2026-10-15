<?php
/**
 * Generic admin-page override.
 *
 * Lets Smart MCP take over another plugin's admin page so that page renders
 * Smart MCP's own Connect UI. The target is configured via a constant or
 * filter — this class never hard-codes a specific third-party plugin.
 *
 * When configured, the target page's menu item keeps its slug and position
 * (and any submenu entries that reference the slug keep working), but the
 * render callback is swapped for Smart MCP's Connect_Page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

/**
 * Replaces a configured admin page with the Smart MCP Connect page.
 */
class Admin_Page_Override {

	/**
	 * Hook into admin_menu (after most plugins' priority-10 registration).
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'replace_page' ), 30 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_connect_assets' ) );
	}

	/**
	 * Resolve the override target.
	 *
	 * Returns an array with 'slug' (admin.php?page=<slug>) and 'plugin_file'
	 * (the plugin basename that must be active), or an empty array to disable.
	 *
	 * @return array{slug: string, plugin_file: string}
	 */
	private function target(): array {
		$default = array(
			'slug'        => '',
			'plugin_file' => '',
		);

		if ( defined( 'SMART_MCP_OVERRIDE_ADMIN_PAGE' ) && is_array( SMART_MCP_OVERRIDE_ADMIN_PAGE ) ) {
			$config = SMART_MCP_OVERRIDE_ADMIN_PAGE;
		} else {
			/**
			 * Configure which admin page Smart MCP should take over.
			 *
			 * Return an array with 'slug' and 'plugin_file', or an empty
			 * array to disable the override.
			 *
			 * @param array{slug: string, plugin_file: string} $config Override config.
			 */
			$config = apply_filters( 'smartmcp_override_admin_page', $default );
		}

		if ( ! is_array( $config ) ) {
			return $default;
		}

		return array(
			'slug'        => isset( $config['slug'] ) ? sanitize_key( (string) $config['slug'] ) : '',
			'plugin_file' => isset( $config['plugin_file'] ) ? (string) $config['plugin_file'] : '',
		);
	}

	/**
	 * Whether the configured plugin is active.
	 *
	 * @param string $plugin_file Plugin basename, e.g. "dir/file.php".
	 */
	private function plugin_active( string $plugin_file ): bool {
		if ( '' === $plugin_file ) {
			return false;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $plugin_file );
	}

	/**
	 * Replace the configured page's render callback with Smart MCP's Connect page.
	 *
	 * Re-registering the same menu slug at a later priority overwrites the
	 * existing top-level entry (same slug = same array key), so the menu item
	 * and its position are preserved while the render callback becomes ours.
	 * Any submenu that references the slug attaches to the page automatically.
	 */
	public function replace_page(): void {
		global $menu;

		$target = $this->target();
		if ( '' === $target['slug'] || ! $this->plugin_active( $target['plugin_file'] ) ) {
			return;
		}

		$found = false;
		foreach ( (array) $menu as $entry ) {
			if ( isset( $entry[2] ) && $target['slug'] === $entry[2] ) {
				$found = true;
				break;
			}
		}

		if ( ! $found ) {
			return;
		}

		add_menu_page(
			__( 'Connect AI Clients', 'smarto-smart-mcp' ),
			__( 'Connect', 'smarto-smart-mcp' ),
			'manage_options',
			$target['slug'],
			array( new Connect_Page(), 'render_page' ),
			'dashicons-format-chat',
			58
		);
	}

	/**
	 * Load Smart MCP's Connect assets when the overridden page is rendered.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_connect_assets( string $hook ): void {
		$target = $this->target();
		if ( '' === $target['slug'] ) {
			return;
		}

		// WP hook suffix is "<something>_page_<slug>".
		if ( false === strpos( $hook, '_page_' . $target['slug'] ) ) {
			return;
		}

		$admin = new Smart_MCP_Admin();
		$admin->enqueue_connect_assets();
	}
}
