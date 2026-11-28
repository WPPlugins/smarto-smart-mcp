<?php
/**
 * Cache status and clearing for the cache plugin(s) active on the site.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

use SmartMCP\Tools\Abstract_Tool;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads what is cached and clears caches through each cache plugin's own
 * public functions. It never changes a cache plugin's settings.
 */
class Site_Cache_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'cache';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		$labels = implode( ', ', array_map( static fn( $a ) => $a->label(), Cache_Integrations::active() ) );
		/* translators: %s: cache plugin names. */
		return sprintf( __( 'Page cache of this site (%s). status: what is cached and how. clear: scope post (post_id) after changing one page, urls (full URLs of this site), type (one cache type listed in status, such as minify or object), or all (whole site; use after theme, menu or site-wide changes). Pages changed with Smart MCP tools are cleared automatically, so clear by hand only when the user still sees an old version.', 'smarto-smart-mcp' ), $labels );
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
				'action'  => array(
					'type' => 'string',
					'enum' => array( 'status', 'clear' ),
				),
				'scope'   => array(
					'type' => 'string',
					'enum' => array( 'all', 'post', 'urls', 'type' ),
				),
				'post_id' => array( 'type' => 'integer' ),
				'urls'    => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'type'    => array(
					'type'        => 'string',
					'description' => __( 'scope type: a cache type from status.', 'smarto-smart-mcp' ),
				),
				'plugin'  => array(
					'type'        => 'string',
					'description' => __( 'Only when several cache plugins are active: the plugin id from status. Default all of them.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Status is low risk.
	 *
	 * @param array<string, mixed> $args Arguments.
	 */
	public function get_risk_for_args( array $args ): string {
		return 'status' === ( $args['action'] ?? '' ) ? self::RISK_LOW : self::RISK_MEDIUM;
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$adapters = Cache_Integrations::active();
		$plugin   = sanitize_key( (string) ( $arguments['plugin'] ?? '' ) );
		if ( '' !== $plugin ) {
			if ( ! isset( $adapters[ $plugin ] ) ) {
				/* translators: %s: plugin ids. */
				return $this->error( sprintf( __( 'Unknown plugin. Active cache plugins: %s.', 'smarto-smart-mcp' ), implode( ', ', array_keys( $adapters ) ) ) );
			}
			$adapters = array( $plugin => $adapters[ $plugin ] );
		}
		if ( ! $adapters ) {
			return $this->error( __( 'No supported cache plugin is active.', 'smarto-smart-mcp' ) );
		}
		if ( 'status' === ( $arguments['action'] ?? '' ) ) {
			return $this->status( $adapters );
		}
		if ( 'clear' !== ( $arguments['action'] ?? '' ) ) {
			return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
		}
		return $this->clear( $adapters, $arguments, $user );
	}

	/**
	 * Status of each active cache plugin.
	 *
	 * @param array<string, Cache_Adapter_Interface> $adapters Adapters.
	 * @return array<string, mixed>
	 */
	private function status( array $adapters ): array {
		$out = array();
		foreach ( $adapters as $id => $adapter ) {
			$row  = array(
				'plugin' => $adapter->label(),
				'types'  => $adapter->types(),
			) + $adapter->status();
			$tool = $this->settings_tool( $id );
			if ( '' !== $tool ) {
				/* translators: %s: tool name. */
				$row['settings'] = sprintf( __( 'Use the %s tool to read or change this plugin\'s settings.', 'smarto-smart-mcp' ), $tool );
			}
			$out[ $id ] = $row;
		}
		return $this->success(
			array(
				'cache_plugins' => $out,
				'auto_clear'    => __( 'Pages changed with Smart MCP tools are cleared automatically.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Clear caches.
	 *
	 * @param array<string, Cache_Adapter_Interface> $adapters  Adapters.
	 * @param array<string, mixed>                   $arguments Arguments.
	 * @param WP_User                                $user      User.
	 * @return array<string, mixed>
	 */
	private function clear( array $adapters, array $arguments, WP_User $user ): array {
		$scope = (string) ( $arguments['scope'] ?? '' );
		if ( 'post' === $scope ) {
			$post_id = absint( $arguments['post_id'] ?? 0 );
			if ( ! $post_id || ! get_post( $post_id ) ) {
				return $this->error( __( 'Post not found. Give post_id; find it by title with content_search first.', 'smarto-smart-mcp' ) );
			}
			if ( ! user_can( $user, 'edit_post', $post_id ) ) {
				return $this->error( __( 'You are not allowed to edit this item.', 'smarto-smart-mcp' ) );
			}
		} elseif ( in_array( $scope, array( 'all', 'urls', 'type' ), true ) ) {
			if ( ! user_can( $user, 'edit_others_posts' ) ) {
				return $this->error( __( 'Clearing the cache of the whole site or of other pages needs an editor or administrator.', 'smarto-smart-mcp' ) );
			}
		} else {
			return $this->error( __( 'Give scope post, urls, type or all.', 'smarto-smart-mcp' ) );
		}

		$urls = array();
		if ( 'urls' === $scope ) {
			$checked = $this->site_urls( (array) ( $arguments['urls'] ?? array() ) );
			if ( ! $checked['valid'] ) {
				return $this->error( __( 'Give urls: full URLs of pages on this site.', 'smarto-smart-mcp' ) . ( $checked['refused'] ? ' ' . wp_json_encode( $checked['refused'] ) : '' ) );
			}
			$urls = $checked['valid'];
		}

		$done   = array();
		$errors = array();
		foreach ( $adapters as $id => $adapter ) {
			try {
				switch ( $scope ) {
					case 'all':
						$done[ $id ] = $adapter->clear_all();
						break;
					case 'post':
						$adapter->clear_post( absint( $arguments['post_id'] ) );
						$done[ $id ] = (string) get_permalink( absint( $arguments['post_id'] ) );
						break;
					case 'urls':
						$adapter->clear_urls( $urls );
						$done[ $id ] = implode( ', ', $urls );
						break;
					case 'type':
						$type = sanitize_key( (string) ( $arguments['type'] ?? '' ) );
						if ( ! isset( $adapter->types()[ $type ] ) ) {
							/* translators: 1: plugin, 2: types. */
							$errors[ $id ] = sprintf( __( '%1$s has these types: %2$s.', 'smarto-smart-mcp' ), $adapter->label(), implode( ', ', array_keys( $adapter->types() ) ) );
							break;
						}
						$result = $adapter->clear_type( $type );
						if ( is_wp_error( $result ) ) {
							$errors[ $id ] = $result->get_error_message();
						} else {
							$done[ $id ] = $result;
						}
						break;
				}
			} catch ( \Throwable $e ) {
				/* translators: %s: plugin name. */
				$errors[ $id ] = sprintf( __( '%s could not clear the cache.', 'smarto-smart-mcp' ), $adapter->label() );
			}
		}
		if ( ! $done ) {
			return $this->error( implode( ' ', $errors ) );
		}
		return $this->success(
			array_filter(
				array(
					'cleared'     => $done,
					'not_cleared' => $errors,
				)
			)
		);
	}

	/**
	 * A tool another installed add-on offers for this plugin's settings, if any.
	 *
	 * @param string $id Integration id.
	 */
	private function settings_tool( string $id ): string {
		$manifest = Cache_Integrations::all()[ $id ] ?? array();
		$name     = (string) ( $manifest['settings_tool'] ?? '' );
		if ( '' === $name || ! class_exists( '\SmartMCP\Tools\Tool_Registry' ) ) {
			return '';
		}
		$registry = \SmartMCP\Tools\Tool_Registry::get_instance();
		$tool     = $registry->get( $name );
		return $tool && $registry->is_available( $tool ) ? $name : '';
	}

	/**
	 * Keep URLs of this site's front end only.
	 *
	 * @param array<int, mixed> $urls URLs.
	 * @return array{valid: string[], refused: array<string, string>}
	 */
	private function site_urls( array $urls ): array {
		$host    = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$valid   = array();
		$refused = array();
		foreach ( $urls as $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				continue;
			}
			if ( str_starts_with( $url, '/' ) ) {
				$url = home_url( $url );
			}
			if ( false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
				$refused[ $url ] = 'not a valid URL';
			} elseif ( preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host ) {
				$refused[ $url ] = 'not on this site';
			} elseif ( str_starts_with( $url, admin_url() ) ) {
				$refused[ $url ] = 'admin pages are never cached';
			} else {
				$valid[] = esc_url_raw( $url );
			}
		}
		return array(
			'valid'   => array_values( array_unique( $valid ) ),
			'refused' => $refused,
		);
	}
}
