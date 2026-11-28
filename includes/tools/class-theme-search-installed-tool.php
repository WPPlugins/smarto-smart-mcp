<?php
/**
 * Theme search (installed) tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Lists or searches the themes installed on this site.
 */
class Theme_Search_Installed_Tool extends Abstract_Tool {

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
		return 'theme_search_installed';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Search and list themes installed on this site, including whether each is active or has updates.', 'smarto-smart-mcp' );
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
					'description' => __( 'Optional text to match against the theme name or slug.', 'smarto-smart-mcp' ),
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
		$themes = wp_get_themes();
		$active = wp_get_theme()->get_stylesheet();
		$search = isset( $arguments['search'] ) ? strtolower( sanitize_text_field( (string) $arguments['search'] ) ) : '';
		$status = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : 'all';
		$max    = isset( $arguments['max'] ) ? min( 200, max( 1, (int) $arguments['max'] ) ) : 25;

		$updates    = get_site_transient( 'update_themes' );
		$update_map = isset( $updates->response ) && is_array( $updates->response ) ? $updates->response : array();

		$results = array();
		$count   = 0;

		foreach ( $themes as $stylesheet => $theme ) {
			$is_active = ( $stylesheet === $active );

			if ( 'active' === $status && ! $is_active ) {
				continue;
			}

			if ( 'inactive' === $status && $is_active ) {
				continue;
			}

			$name = (string) $theme->get( 'Name' );

			if ( '' !== $search && false === strpos( strtolower( $name ), $search ) && false === strpos( strtolower( $stylesheet ), $search ) ) {
				continue;
			}

			$results[] = array(
				'slug'       => $stylesheet,
				'name'       => $name,
				'version'    => (string) $theme->get( 'Version' ),
				'active'     => $is_active,
				'has_update' => isset( $update_map[ $stylesheet ] ),
			);

			++$count;

			if ( $count >= $max ) {
				break;
			}
		}

		return $this->success(
			array(
				'total'  => count( $themes ),
				'count'  => $count,
				'themes' => $results,
			)
		);
	}
}
