<?php
/**
 * Theme read info tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Reads detailed information about an installed theme, merged with
 * WordPress.org metadata when available.
 */
class Theme_Read_Info_Tool extends Abstract_Tool {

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
		return 'theme_read_info';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Read detailed information about an installed theme, including version, author, and WordPress.org data.', 'smarto-smart-mcp' );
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
					'description' => __( 'Theme stylesheet/slug.', 'smarto-smart-mcp' ),
				),
				'include_wporg' => array(
					'type'        => 'boolean',
					'description' => __( 'Fetch extra WordPress.org metadata.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'slug' ),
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
		$slug = isset( $arguments['slug'] ) ? $this->stylesheet( (string) $arguments['slug'] ) : '';

		if ( '' === $slug ) {
			return $this->error( __( 'Provide a theme slug.', 'smarto-smart-mcp' ) );
		}

		$theme = wp_get_theme( $slug );

		if ( ! $theme->exists() ) {
			return $this->error( __( 'Theme not found.', 'smarto-smart-mcp' ) );
		}

		$result = array(
			'slug'         => $slug,
			'name'         => (string) $theme->get( 'Name' ),
			'version'      => (string) $theme->get( 'Version' ),
			'author'       => (string) $theme->get( 'Author' ),
			'description'  => (string) $theme->get( 'Description' ),
			'active'       => ( wp_get_theme()->get_stylesheet() === $slug ),
			'parent'       => $theme->parent() ? $theme->parent()->get_stylesheet() : '',
			'requires'     => (string) $theme->get( 'RequiresWP' ),
			'requires_php' => (string) $theme->get( 'RequiresPHP' ),
			'text_domain'  => (string) $theme->get( 'TextDomain' ),
		);

		// Cached data only; it can be up to 12 hours old, so the check time is included.
		$updates = get_site_transient( 'update_themes' );

		if ( is_object( $updates ) ) {
			$pending = isset( $updates->response[ $slug ] ) ? $updates->response[ $slug ] : null;

			$result['update_available'] = null !== $pending;
			$result['new_version']      = null !== $pending ? (string) ( is_object( $pending ) ? ( $pending->new_version ?? '' ) : ( $pending['new_version'] ?? '' ) ) : '';
			$result['update_checked']   = ! empty( $updates->last_checked ) ? gmdate( 'Y-m-d H:i', (int) $updates->last_checked ) . ' UTC' : '';
		}

		if ( ! empty( $arguments['include_wporg'] ) ) {
			if ( ! function_exists( 'themes_api' ) ) {
				require_once ABSPATH . 'wp-admin/includes/theme.php';
			}

			$api = themes_api( 'theme_information', array( 'slug' => strtolower( $slug ) ) );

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
	 * The installed theme's real folder name for a slug in any case ("divi" is "Divi").
	 *
	 * @param string $raw Slug.
	 * @return string
	 */
	private function stylesheet( string $raw ): string {
		$slug = (string) preg_replace( '/[^A-Za-z0-9_\-.]/', '', trim( $raw ) );

		foreach ( array_keys( wp_get_themes() ) as $stylesheet ) {
			if ( 0 === strcasecmp( (string) $stylesheet, $slug ) ) {
				return (string) $stylesheet;
			}
		}

		return $slug;
	}
}
