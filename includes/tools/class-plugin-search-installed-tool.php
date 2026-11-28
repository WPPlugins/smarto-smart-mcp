<?php
/**
 * Plugin search (installed) tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Lists or searches the plugins installed on this site.
 */
class Plugin_Search_Installed_Tool extends Abstract_Tool {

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
		return 'plugin_search_installed';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Search and list plugins installed on this site, including status, version and active state.', 'smarto-smart-mcp' );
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
				'search' => array(
					'type'        => 'string',
					'description' => __( 'Optional text to match against the plugin name or slug.', 'smarto-smart-mcp' ),
				),
				'status' => array(
					'type'        => 'string',
					'enum'        => array( 'active', 'inactive', 'all' ),
					'description' => __( 'Filter by activation status.', 'smarto-smart-mcp' ),
				),
				'max'    => array(
					'type'        => 'integer',
					'description' => __( 'Maximum number of results (1-200).', 'smarto-smart-mcp' ),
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

		$plugins = get_plugins();
		$active  = (array) get_option( 'active_plugins', array() );
		$search  = isset( $arguments['search'] ) ? strtolower( sanitize_text_field( (string) $arguments['search'] ) ) : '';
		$status  = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : 'all';
		$max     = isset( $arguments['max'] ) ? min( 200, max( 1, (int) $arguments['max'] ) ) : 25;

		$results = array();
		$count   = 0;

		foreach ( $plugins as $file => $data ) {
			$is_active = in_array( $file, $active, true );

			if ( 'active' === $status && ! $is_active ) {
				continue;
			}

			if ( 'inactive' === $status && $is_active ) {
				continue;
			}

			$name = (string) ( $data['Name'] ?? $file );
			$slug = dirname( $file );

			if ( '' !== $search && false === strpos( strtolower( $name ), $search ) && false === strpos( strtolower( $slug ), $search ) ) {
				continue;
			}

			$results[] = array(
				'slug'       => $slug,
				'file'       => $file,
				'name'       => $name,
				'version'    => (string) ( $data['Version'] ?? '' ),
				'active'     => $is_active,
				'has_update' => $this->has_update( $file ),
			);

			++$count;

			if ( $count >= $max ) {
				break;
			}
		}

		return $this->success(
			array(
				'total'   => count( $plugins ),
				'count'   => $count,
				'plugins' => $results,
			)
		);
	}

	/**
	 * Whether an update is available for a plugin file.
	 *
	 * @param string $file Plugin file relative to the plugins dir.
	 */
	private function has_update( string $file ): bool {
		$updates = get_site_transient( 'update_plugins' );

		return isset( $updates->response[ $file ] );
	}
}
