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
	 * Authenticate the current request.
	 *
	 * @return int|false Authenticated user id (0 = same-site current user or
	 *                   the Bearer API key, which has no bound user), or false
	 *                   when unauthenticated.
	 */
	public function authenticate(): int|false {
		$this->external = false;

		// Same-site admin via REST nonce.
		if ( wp_validate_auth_cookie( '', 'logged_in' ) || is_user_logged_in() ) {
			$nonce = isset( $_SERVER['HTTP_X_WP_NONCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ) : '';
			if ( '' !== $nonce && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				$this->authenticated_user_id = 0;
				return 0;
			}
		}

		$authorization = isset( $_SERVER['HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) ) : '';

		if ( 1 === (int) Settings::get_instance()->get( 'allow_external_mcp', 0 ) ) {
			// External client via Bearer key.
			if ( 0 === strpos( $authorization, 'Bearer ' ) ) {
				$token    = trim( substr( $authorization, 7 ) );
				$expected = (string) Settings::get_instance()->get( 'mcp_api_key', '' );

				if ( '' !== $expected && hash_equals( $expected, (string) wp_hash( $token, 'smartmcp_mcp' ) ) ) {
					$this->external               = true;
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
				$this->authenticated_user_id = $user_id;

				return $user_id;
			}
		}

		// External client via OAuth access token.
		if ( $this->oauth_enabled() && 0 === strpos( $authorization, 'Bearer ' ) ) {
			$token = trim( substr( $authorization, 7 ) );

			$user_id = ( new OAuth_Manager() )->validate_access_token( $token );
			if ( $user_id > 0 ) {
				$this->external               = true;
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
		$default = self::is_non_admin_editor( $authenticated_id ) ? $authenticated_id : self::non_admin_user_id();

		$user_id = (int) apply_filters(
			'smartmcp_mcp_external_user_id',
			$default,
			$authenticated_id
		);

		return $user_id > 0 ? $user_id : 0;
	}

	/**
	 * Find the first non-administrative user who can edit posts.
	 *
	 * This keeps external MCP clients on content-management capabilities in
	 * the free plugin, matching the wordpress.org guideline that remote
	 * features stay limited to non-administrative work.
	 *
	 * @return int User id, or 0 when no non-administrative editor exists.
	 */
	public static function non_admin_user_id(): int {
		$candidates = get_users(
			array(
				'capability__in' => array( 'edit_posts' ),
				'number'         => 200,
				'fields'         => 'ID',
			)
		);

		foreach ( $candidates as $candidate_id ) {
			if ( self::is_non_admin_editor( (int) $candidate_id ) ) {
				return (int) $candidate_id;
			}
		}

		return 0;
	}

	/**
	 * Whether a user can edit posts but cannot administer the site.
	 *
	 * @param int $user_id User id.
	 */
	private static function is_non_admin_editor( int $user_id ): bool {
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
	 * Generate a new MCP API key (plaintext) and store its hash.
	 *
	 * @return string Plaintext key.
	 */
	public function generate_key(): string {
		$plain = wp_generate_password( 32, true, false );
		Settings::get_instance()->set( 'mcp_api_key', (string) wp_hash( $plain, 'smartmcp_mcp' ) );

		return $plain;
	}

	/**
	 * Whether external MCP access is enabled.
	 */
	public function is_enabled(): bool {
		return 1 === (int) Settings::get_instance()->get( 'mcp_enabled', 1 );
	}
}
