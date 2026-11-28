<?php
/**
 * Pending updates list tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Lists the WordPress, plugin and theme updates waiting on this site. Read-only.
 */
class Updates_List_Tool extends Abstract_Tool {

	/**
	 * Shortest time between two fresh checks asked for by a caller.
	 */
	private const REFRESH_AFTER = HOUR_IN_SECONDS;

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
		return 'updates_list';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'List the WordPress, plugin and theme updates waiting on this site, with the installed and the new version, plus the WordPress and PHP version. Read-only.', 'smarto-smart-mcp' );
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
				'refresh' => array(
					'type'        => 'boolean',
					'description' => __( 'Ask WordPress to look for new updates first. Skipped when the last check is less than an hour old.', 'smarto-smart-mcp' ),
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
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! empty( $arguments['refresh'] ) ) {
			$this->refresh();
		}

		$plugin_updates = get_site_transient( 'update_plugins' );
		$theme_updates  = get_site_transient( 'update_themes' );
		$installed      = get_plugins();
		$plugins        = array();
		$themes         = array();

		if ( is_object( $plugin_updates ) && ! empty( $plugin_updates->response ) && is_array( $plugin_updates->response ) ) {
			foreach ( $plugin_updates->response as $file => $update ) {
				$file = (string) $file;
				if ( ! isset( $installed[ $file ] ) ) {
					continue;
				}

				$update = (object) $update;
				$slug   = isset( $update->slug ) ? (string) $update->slug : '';
				if ( '' === $slug ) {
					$slug = false === strpos( $file, '/' ) ? basename( $file, '.php' ) : dirname( $file );
				}

				$plugins[] = array(
					'file'        => $file,
					'slug'        => $slug,
					'name'        => (string) ( $installed[ $file ]['Name'] ?? $file ),
					'version'     => (string) ( $installed[ $file ]['Version'] ?? '' ),
					'new_version' => isset( $update->new_version ) ? (string) $update->new_version : '',
					'active'      => is_plugin_active( $file ),
				);
			}
		}

		if ( is_object( $theme_updates ) && ! empty( $theme_updates->response ) && is_array( $theme_updates->response ) ) {
			$current = get_stylesheet();
			$parent  = get_template();

			foreach ( $theme_updates->response as $stylesheet => $update ) {
				$stylesheet = (string) $stylesheet;
				$theme      = wp_get_theme( $stylesheet );
				if ( ! $theme->exists() ) {
					continue;
				}

				$update = (array) $update;

				$themes[] = array(
					'slug'        => $stylesheet,
					'name'        => (string) $theme->get( 'Name' ),
					'version'     => (string) $theme->get( 'Version' ),
					'new_version' => isset( $update['new_version'] ) ? (string) $update['new_version'] : '',
					'active'      => $stylesheet === $current || $stylesheet === $parent,
				);
			}
		}

		$checked = is_object( $plugin_updates ) && ! empty( $plugin_updates->last_checked ) ? (int) $plugin_updates->last_checked : 0;
		$report  = \SmartMCP\Mcp\Mcp_Server::access_report( $user );

		return $this->success(
			array(
				'plugins'       => $plugins,
				'themes'        => $themes,
				'core'          => $this->core(),
				'wp_version'    => get_bloginfo( 'version' ),
				'php_version'   => PHP_VERSION,
				'last_checked'  => $checked ? gmdate( 'c', $checked ) : '',
				'access'        => $report['access'],
				'access_reason' => $report['reason'],
			)
		);
	}

	/**
	 * The WordPress update that waits, empty when WordPress is current.
	 *
	 * @return array<string, string>
	 */
	private function core(): array {
		if ( ! function_exists( 'get_preferred_from_update_core' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}

		$update  = get_preferred_from_update_core();
		$current = get_bloginfo( 'version' );
		$new     = is_object( $update ) && isset( $update->current ) ? (string) $update->current : '';
		$status  = is_object( $update ) && isset( $update->response ) ? (string) $update->response : 'latest';

		if ( 'latest' === $status || 'up_to_date' === $status || '' === $new || version_compare( $new, $current, '<=' ) ) {
			return array();
		}

		return array(
			'version'     => $current,
			'new_version' => $new,
		);
	}

	/**
	 * Ask WordPress to look for updates, at most once an hour.
	 */
	private function refresh(): void {
		$plugin_updates = get_site_transient( 'update_plugins' );
		$checked        = is_object( $plugin_updates ) && ! empty( $plugin_updates->last_checked ) ? (int) $plugin_updates->last_checked : 0;

		if ( $checked && ( time() - $checked ) < self::REFRESH_AFTER ) {
			return;
		}

		if ( ! function_exists( 'wp_update_plugins' ) ) {
			require_once ABSPATH . 'wp-includes/update.php';
		}

		wp_version_check();
		wp_update_plugins();
		wp_update_themes();
	}
}
