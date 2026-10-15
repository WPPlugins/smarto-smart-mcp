<?php
/**
 * Plugin search (WordPress.org) tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Searches the WordPress.org plugin directory.
 */
class Plugin_Search_Wp_Tool extends Abstract_Tool {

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
		return 'plugin_search_wporg';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Search the WordPress.org plugin directory for plugins matching a query.', 'smarto-smart-mcp' );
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
				'search'   => array(
					'type'        => 'string',
					'description' => __( 'Search query.', 'smarto-smart-mcp' ),
				),
				'per_page' => array(
					'type'        => 'integer',
					'description' => __( 'Number of results per page (1-50).', 'smarto-smart-mcp' ),
				),
				'page'     => array(
					'type'        => 'integer',
					'description' => __( 'Page number.', 'smarto-smart-mcp' ),
				),
				'browse'   => array(
					'type'        => 'string',
					'enum'        => array( 'popular', 'new', 'beta', 'recommended' ),
					'description' => __( 'Browse category when no search query is given.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'search' ),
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
		$search   = isset( $arguments['search'] ) ? sanitize_text_field( (string) $arguments['search'] ) : '';
		$per_page = isset( $arguments['per_page'] ) ? min( 50, max( 1, (int) $arguments['per_page'] ) ) : 10;
		$page     = isset( $arguments['page'] ) ? max( 1, (int) $arguments['page'] ) : 1;
		$browse   = isset( $arguments['browse'] ) ? sanitize_key( (string) $arguments['browse'] ) : '';

		if ( '' === $search && '' === $browse ) {
			return $this->error( __( 'Provide a search query or a browse category.', 'smarto-smart-mcp' ) );
		}

		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}

		$args = array(
			'per_page' => $per_page,
			'page'     => $page,
			'fields'   => array(
				'short_description' => true,
				'icons'             => false,
				'tested'            => true,
				'requires'          => true,
				'rating'            => true,
				'downloaded'        => true,
				'last_updated'      => true,
				'active_installs'   => true,
			),
		);

		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		if ( '' !== $browse ) {
			$args['browse'] = $browse;
		}

		$api = plugins_api( 'query_plugins', $args );

		if ( is_wp_error( $api ) ) {
			return $this->error( $api->get_error_message() );
		}

		$plugins = array();

		foreach ( (array) ( $api->plugins ?? array() ) as $plugin ) {
			$plugins[] = array(
				'slug'              => (string) ( $plugin->slug ?? '' ),
				'name'              => (string) ( $plugin->name ?? '' ),
				'version'           => (string) ( $plugin->version ?? '' ),
				'rating'            => (float) ( $plugin->rating ?? 0 ),
				'active_installs'   => (int) ( $plugin->active_installs ?? 0 ),
				'last_updated'      => (string) ( $plugin->last_updated ?? '' ),
				'short_description' => (string) ( $plugin->short_description ?? '' ),
			);
		}

		return $this->success(
			array(
				'count'   => count( $plugins ),
				'page'    => $page,
				'plugins' => $plugins,
			)
		);
	}
}
