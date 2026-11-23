<?php
/**
 * MCP authentication.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\OAuth\OAuth_Manager;
use SmartMCP\Settings\Settings;

/**
 * Authenticates MCP clients. Supports:
 * - Bearer API key (external clients like Claude Desktop / Cursor).
 * - Bearer OAuth access token (authorization-code + PKCE flow).
 * - wp_rest nonce (same-site admin usage via the REST proxy).
 *
 * Extensions can accept other external credentials through the
 * `smartmcp_mcp_authenticate` filter.
 *
 * External authentication never elevates the global current user. The REST
 * controller resolves external requests to a non-administrative actor; Pro
 * can override that actor through the `smartmcp_mcp_external_user_id` filter.
 */
class Mcp_Auth {

	/**
	 * User id authenticated by an external credential (OAuth or extension),
	 * or 0 when the request authenticated as the current (same-site) user or
	 * via the Bearer API key (which has no bound user).
	 *
	 * @var int
	 */
	private int $authenticated_user_id = 0;

	/**
	 * Whether the request authenticated via an external credential rather
	 * than the same-site REST nonce.
	 *
	 * @var bool
	 */
	private bool $external = false;

	/**
	 * Which credential authenticated the request: "key:<id>", "oauth",
	 * "other" (an extension credential) or "" (same-site or none).
	 *
	 * @var string
	 */
	private string $credential = '';

	/**
	 * Which connection the request belongs to, for per-connection access:
	 * "key:<id>", "oauth:<client_id>:<user_id>" or "" (same-site, extension
	 * credential or none).
	 *
	 * @var string
	 */
	private string $connection = '';

	/**
	 * The Authorization header. Some hosts (Apache with CGI or FastCGI) move
	 * it to REDIRECT_HTTP_AUTHORIZATION or only expose it via getallheaders().
	 */
	public static function authorization_header(): string {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $server_key ) {
			if ( ! empty( $_SERVER[ $server_key ] ) ) {
				return sanitize_text_field( wp_unslash( $_SERVER[ $server_key ] ) );
			}
		}

		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				if ( 'authorization' === strtolower( (string) $name ) ) {
					return sanitize_text_field( (string) $value );
				}
			}
		}

		return '';
	}

	/**
	 * Authenticate the current request.
	 *
	 * @return int|false Authenticated user id (0 = same-site current user or
	 *                   the Bearer API key, which has no bound user), or false
	 *                   when unauthenticated.
	 */
	public function authenticate(): int|false {
		$this->external   = false;
		$this->credential = '';
		$this->connection = '';

		// Same-site admin via REST nonce.
		if ( wp_validate_auth_cookie( '', 'logged_in' ) || is_user_logged_in() ) {
			$nonce = isset( $_SERVER['HTTP_X_WP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ) : '';
			if ( '' !== $nonce && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				$this->authenticated_user_id = 0;
				return 0;
			}
		}

		$authorization = self::authorization_header();

		if ( 1 === (int) Settings::get_instance()->get( 'allow_external_mcp', 0 ) ) {
			// External client via Bearer key.
			if ( 0 === strpos( $authorization, 'Bearer ' ) ) {
				$key_id = Mcp_Keys::match( trim( substr( $authorization, 7 ) ) );

				if ( '' !== $key_id ) {
					$this->external              = true;
					$this->credential            = 'key:' . $key_id;
					$this->connection            = 'key:' . $key_id;
					$this->authenticated_user_id = 0;

					return 0;
				}
			}

			/**
			 * Filters the user id for an external credential the free plugin
			 * does not handle itself. Return a user id greater than 0 to
			 * authenticate the request as that user.
			 *
			 * @param int    $user_id       0 (unauthenticated).
			 * @param string $authorization Sanitized Authorization header.
			 */
			$user_id = (int) apply_filters( 'smartmcp_mcp_authenticate', 0, $authorization );

			if ( $user_id > 0 ) {
				$this->external              = true;
				$this->credential            = 'other';
				$this->authenticated_user_id = $user_id;

				return $user_id;
			}
		}

		// External client via OAuth access token.
		if ( $this->oauth_enabled() && 0 === strpos( $authorization, 'Bearer ' ) ) {
			$token = trim( substr( $authorization, 7 ) );

			$row     = ( new OAuth_Manager() )->access_token_row( $token );
			$user_id = $row ? (int) $row->user_id : 0;
			if ( $user_id > 0 ) {
				$this->external              = true;
				$this->credential            = 'oauth';
				$this->connection            = 'oauth:' . (string) $row->client_id . ':' . $user_id;
				$this->authenticated_user_id = $user_id;

				return $user_id;
			}
		}

		return false;
	}

	/**
	 * User id authenticated by an external credential (OAuth or extension).
	 *
	 * @return int
	 */
	public function authenticated_user_id(): int {
		return $this->authenticated_user_id;
	}

	/**
	 * Whether the request authenticated via an external credential (API key,
	 * OAuth, or an extension credential) rather than the same-site REST nonce.
	 */
	public function is_external(): bool {
		return $this->external;
	}

	/**
	 * Which credential authenticated the request ("key:<id>", "oauth", "other" or "").
	 */
	public function credential(): string {
		return $this->credential;
	}

	/**
	 * Which connection the request belongs to, for per-connection access
	 * ("key:<id>", "oauth:<client_id>:<user_id>" or "").
	 */
	public function connection(): string {
		return $this->connection;
	}

	/**
	 * Whether an account may be chosen for an API key to work as: a
	 * non-administrative user who can edit posts (the same test
	 * eligible_users() applies to each user), or the administrator who turned
	 * on "act as my account" on the Connect page (admin_actor_id()).
	 *
	 * @param int $user_id User id.
	 */
	public static function key_user_usable( int $user_id ): bool {
		return $user_id > 0 && ( self::is_non_admin_editor( $user_id ) || self::admin_actor_id() === $user_id );
	}

	/**
	 * The user an API key request acts as.
	 *
	 * A key without a chosen account acts as the site's AI account, exactly as
	 * before. A key with a chosen account acts as that account while
	 * key_user_usable() allows it. When the chosen account is deleted or no
	 * longer allowed, this returns 0 (no user, so capabilities block every
	 * tool): it never falls back to the site's AI account. The result for a
	 * usable account still goes through external_actor_user_id() and its filter.
	 *
	 * @param string $key_id Key id.
	 * @return int User id, or 0 when no suitable actor exists.
	 */
	public static function key_actor_user_id( string $key_id ): int {
		$chosen = '' !== $key_id ? Mcp_Keys::user_of( $key_id ) : 0;
		if ( $chosen <= 0 ) {
			return self::external_actor_user_id( 0 );
		}
		return self::key_user_usable( $chosen ) ? self::external_actor_user_id( $chosen ) : 0;
	}

	/**
	 * Resolve the WordPress user that an external MCP request should act as.
	 *
	 * The free plugin caps external MCP to a non-administrative user. Pro can
	 * override the actor through the `smartmcp_mcp_external_user_id` filter to
	 * grant administrator access.
	 *
	 * @param int $authenticated_id User id bound to the credential (0 for the
	 *                              Bearer API key, which has no bound user).
	 * @return int User id, or 0 when no suitable actor exists.
	 */
	public static function external_actor_user_id( int $authenticated_id = 0 ): int {
		/**
		 * Filters the user id an external MCP request runs as.
		 *
		 * @param int $default_user_id  Free-plugin fallback (non-administrative).
		 * @param int $authenticated_id User id bound to the credential, or 0.
		 */
		$admin   = self::admin_actor_id();
		$default = self::is_non_admin_editor( $authenticated_id ) ? $authenticated_id : ( $admin ? $admin : self::default_actor_id() );

		$user_id = (int) apply_filters(
			'smartmcp_mcp_external_user_id',
			$default,
			$authenticated_id
		);

		return $user_id > 0 ? $user_id : 0;
	}

	/**
	 * Capabilities an administrator account never uses for external clients
	 * in the free plugin: plugins, themes, users, settings and site code.
	 */
	private const ADMIN_CAPS = array(
		'manage_options',
		'install_plugins',
		'activate_plugins',
		'update_plugins',
		'delete_plugins',
		'edit_plugins',
		'install_themes',
		'switch_themes',
		'edit_themes',
		'update_themes',
		'delete_themes',
		'edit_theme_options',
		'customize',
		'create_users',
		'delete_users',
		'edit_users',
		'promote_users',
		'remove_users',
		'list_users',
		'update_core',
		'edit_files',
		'unfiltered_upload',
		'import',
		'export',
		'manage_network',
		'manage_sites',
		'manage_network_options',
	);

	/**
	 * The administrator who explicitly let AI clients act as their own
	 * account on the Connect page, or 0 when that is off.
	 */
	public static function admin_actor_id(): int {
		$user_id = (int) Settings::get_instance()->get( 'mcp_admin_actor_id', 0 );
		if ( $user_id <= 0 ) {
			return 0;
		}
		$user = get_user_by( 'ID', $user_id );
		return $user && $user->has_cap( 'manage_options' ) ? $user_id : 0;
	}

	/**
	 * Capabilities external clients may use when they act as an
	 * administrator account: what an Editor (and a WooCommerce Shop Manager)
	 * can do, without any of the administrative capabilities.
	 *
	 * @return array<string, true>
	 */
	public static function content_capabilities(): array {
		$caps = array();
		foreach ( array( 'editor', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				foreach ( $role->capabilities as $cap => $granted ) {
					if ( $granted ) {
						$caps[ $cap ] = true;
					}
				}
			}
		}
		if ( ! $caps ) {
			// The Editor role was removed on this site: use WordPress's default Editor content capabilities.
			foreach ( array( 'read', 'upload_files', 'moderate_comments', 'manage_categories', 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'publish_posts', 'delete_posts', 'delete_others_posts', 'delete_published_posts', 'edit_pages', 'edit_others_pages', 'edit_published_pages', 'publish_pages', 'delete_pages', 'delete_others_pages', 'delete_published_pages' ) as $cap ) {
				$caps[ $cap ] = true;
			}
		}
		foreach ( self::ADMIN_CAPS as $cap ) {
			unset( $caps[ $cap ] );
		}
		return $caps;
	}

	/**
	 * Whether an external client may use a tool as this user.
	 *
	 * Non-administrators are limited by their own capabilities as usual. An
	 * administrator account (only possible after the explicit opt-in) is
	 * limited to content tools, so external clients never perform
	 * administrative actions. Extensions that provide their own external
	 * actor (such as Smart MCP Pro) keep their own rules.
	 *
	 * @param \SmartMCP\Tools\Tool_Interface $tool Tool.
	 * @param \WP_User                        $user Acting user.
	 */
	public static function external_tool_allowed( \SmartMCP\Tools\Tool_Interface $tool, \WP_User $user ): bool {
		if ( ! $user->has_cap( 'manage_options' ) || has_filter( 'smartmcp_mcp_external_user_id' ) ) {
			return true;
		}
		$allowed = isset( self::content_capabilities()[ $tool->get_required_permission() ] );

		/**
		 * Filters whether an external client acting as an administrator may use a tool.
		 *
		 * @param bool                            $allowed Whether the tool only needs content capabilities.
		 * @param \SmartMCP\Tools\Tool_Interface $tool    Tool.
		 * @param \WP_User                        $user    Acting user.
		 */
		return (bool) apply_filters( 'smartmcp_external_admin_tool_allowed', $allowed, $tool, $user );
	}

	/**
	 * The account external clients act as when the credential is not bound
	 * to a non-administrative user: the one chosen on the Connect page, or
	 * otherwise the most capable non-administrative user.
	 */
	public static function default_actor_id(): int {
		$configured = (int) Settings::get_instance()->get( 'mcp_external_user_id', 0 );
		if ( self::is_non_admin_editor( $configured ) ) {
			return $configured;
		}
		return self::non_admin_user_id();
	}

	/**
	 * Non-administrative users who can edit posts, best candidates first.
	 *
	 * Editors come first because page builders such as Elementor need a user
	 * who can edit pages and other people's content.
	 *
	 * @return array<int, array{id: int, name: string, roles: string, can_edit_pages: bool, score: int}>
	 */
	public static function eligible_users(): array {
		$candidates = get_users(
			array(
				'capability__in' => array( 'edit_posts' ),
				'number'         => 200,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$roles = wp_roles()->get_names();
		$users = array();
		foreach ( $candidates as $candidate ) {
			if ( ! self::is_non_admin_editor( (int) $candidate->ID ) ) {
				continue;
			}
			$score   = ( $candidate->has_cap( 'edit_pages' ) ? 4 : 0 )
				+ ( $candidate->has_cap( 'edit_others_posts' ) ? 2 : 0 )
				+ ( $candidate->has_cap( 'publish_posts' ) ? 1 : 0 );
			$users[] = array(
				'id'             => (int) $candidate->ID,
				'name'           => $candidate->display_name,
				'roles'          => implode(
					', ',
					array_map(
						static function ( $role ) use ( $roles ) {
							return isset( $roles[ $role ] ) ? translate_user_role( $roles[ $role ] ) : $role;
						},
						(array) $candidate->roles
					)
				),
				'can_edit_pages' => $candidate->has_cap( 'edit_pages' ),
				'score'          => $score,
			);
		}

		// Highest score first; the oldest account wins a tie.
		usort(
			$users,
			static function ( $a, $b ) {
				return array( $b['score'], $a['id'] ) <=> array( $a['score'], $b['id'] );
			}
		);

		return $users;
	}

	/**
	 * The most capable non-administrative user who can edit posts.
	 *
	 * This keeps external MCP clients on content-management capabilities in
	 * the free plugin, matching the wordpress.org guideline that remote
	 * features stay limited to non-administrative work.
	 *
	 * @return int User id, or 0 when no non-administrative editor exists.
	 */
	public static function non_admin_user_id(): int {
		$users = self::eligible_users();
		return $users ? $users[0]['id'] : 0;
	}

	/**
	 * Whether a user can edit posts but cannot administer the site.
	 *
	 * @param int $user_id User id.
	 */
	public static function is_non_admin_editor( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		$user = get_user_by( 'ID', $user_id );

		return $user
			&& $user->has_cap( 'edit_posts' )
			&& ! $user->has_cap( 'manage_options' )
			&& ! in_array( 'administrator', (array) $user->roles, true );
	}

	/**
	 * Whether the OAuth server is enabled and configured.
	 */
	private function oauth_enabled(): bool {
		return ( new OAuth_Manager() )->is_enabled();
	}

	/**
	 * Create a new MCP API key and return it in plain text (shown once).
	 * Other apps' keys keep working.
	 *
	 * @param string $name Name shown in the key list.
	 * @param string $app  Connect client id, or ''.
	 * @return string Plaintext key.
	 */
	public function generate_key( string $name = '', string $app = '' ): string {
		return Mcp_Keys::create( $name, $app )['plain'];
	}

	/**
	 * Whether external MCP access is enabled.
	 */
	public function is_enabled(): bool {
		return 1 === (int) Settings::get_instance()->get( 'mcp_enabled', 1 );
	}
}
