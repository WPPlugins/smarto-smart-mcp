<?php
/**
 * Plugin read info tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Reads detailed information about an installed plugin, merged with
 * WordPress.org metadata when available.
 */
class Plugin_Read_Info_Tool extends Abstract_Tool {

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
		return 'plugin_read_info';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Read detailed information about an installed plugin, including version, author, and WordPress.org data.', 'smarto-smart-mcp' );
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
				'slug'          => array(
					'type'        => 'string',
					'description' => __( 'Plugin slug (directory name).', 'smarto-smart-mcp' ),
				),
				'file'          => array(
					'type'        => 'string',
					'description' => __( 'Plugin file relative to the plugins directory, e.g. "my-plugin/my-plugin.php".', 'smarto-smart-mcp' ),
				),
				'include_wporg' => array(
					'type'        => 'boolean',
					'description' => __( 'Fetch extra WordPress.org metadata.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array(),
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
		$file = isset( $arguments['file'] ) ? sanitize_text_field( (string) $arguments['file'] ) : '';
		$slug = isset( $arguments['slug'] ) ? sanitize_key( (string) $arguments['slug'] ) : '';

		if ( '' === $file && '' === $slug ) {
			return $this->error( __( 'Provide a plugin slug or file.', 'smarto-smart-mcp' ) );
		}

		if ( '' === $file ) {
			$file = $this->find_file_for_slug( $slug );
		}

		if ( '' === $file || ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			return $this->error( __( 'Plugin not found.', 'smarto-smart-mcp' ) );
		}

		if ( '' === $slug ) {
			$slug = dirname( $file );
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );

		$result = array(
			'slug'         => $slug,
			'file'         => $file,
			'name'         => (string) ( $data['Name'] ?? '' ),
			'version'      => (string) ( $data['Version'] ?? '' ),
			'author'       => (string) ( $data['Author'] ?? '' ),
			'description'  => (string) ( $data['Description'] ?? '' ),
			'active'       => is_plugin_active( $file ),
			'requires'     => (string) ( $data['RequiresWP'] ?? '' ),
			'requires_php' => (string) ( $data['RequiresPHP'] ?? '' ),
			'text_domain'  => (string) ( $data['TextDomain'] ?? '' ),
		);

		// Optionally merge WordPress.org metadata.
		if ( ! empty( $arguments['include_wporg'] ) ) {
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

			if ( ! is_wp_error( $api ) ) {
				$result['wporg'] = array(
					'name'            => (string) ( $api->name ?? '' ),
					'version'         => (string) ( $api->version ?? '' ),
					'rating'          => (float) ( $api->rating ?? 0 ),
					'active_installs' => (int) ( $api->active_installs ?? 0 ),
					'last_updated'    => (string) ( $api->last_updated ?? '' ),
					'homepage'        => (string) ( $api->homepage ?? '' ),
					'download_link'   => (string) ( $api->download_link ?? '' ),
					'tested'          => (string) ( $api->tested ?? '' ),
					'requires'        => (string) ( $api->requires ?? '' ),
					'requires_php'    => (string) ( $api->requires_php ?? '' ),
				);
			}
		}

		return $this->success( $result );
	}

	/**
	 * Find the main plugin file for a slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return string
	 */
	private function find_file_for_slug( string $slug ): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( get_plugins() as $file => $data ) {
			if ( 0 === strpos( $file, $slug . '/' ) ) {
				return $file;
			}
		}

		return '';
	}
}
