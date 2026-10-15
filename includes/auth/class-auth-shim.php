<?php
/**
 * Early REST identity resolution for Smart MCP's external endpoints.
 *
 * Some third-party plugins hook `determine_current_user` globally and treat
 * any `Authorization: Bearer` header as their own credential, rejecting it if
 * it does not validate as one of their tokens. That can turn Smart MCP's own
 * Bearer API key into a 401 before this plugin's MCP auth ever runs.
 *
 * This shim establishes a WordPress identity for Smart MCP's own
 * Bearer-authenticated routes at an earlier priority, so those requests
 * authenticate here first. Plugins that run afterwards see an existing
 * identity and leave the request alone. It never touches other routes, and on
 * failure it returns the incoming user unchanged so other authenticators still
 * get their turn.
 *
 * Note: this deliberately avoids calling Mcp_Auth::authenticate() (which calls
 * wp_validate_auth_cookie() and can re-enter determine_current_user). It only
 * performs the lightweight API-key comparison needed to prove identity.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Auth;

use SmartMCP\Mcp\Mcp_Auth;
use SmartMCP\Settings\Settings;

/**
 * Establishes a WordPress user early for Smart MCP's external REST routes.
 */
class Auth_Shim {

	/**
	 * REST routes that accept external Bearer credentials.
	 */
	private const BEARER_ROUTES = array(
		'/smart-mcp/v1/mcp',
	);

	/**
	 * Register the early identity hook.
	 *
	 * Priority 25: after WordPress cookie auth (20), but before plugins that
	 * globally intercept Bearer headers (typically 30). Establishing identity
	 * here makes later authenticators skip their own Bearer validation.
	 */
	public function register_hooks(): void {
		add_filter( 'determine_current_user', array( $this, 'resolve_identity' ), 25 );
	}

	/**
	 * Resolve identity for Smart MCP's external routes.
	 *
	 * @param int|false $user Existing user id, or false when none yet.
	 * @return int|false
	 */
	public function resolve_identity( $user ) {
		if ( $user ) {
			return $user;
		}

		// Only intercept requests that present a Bearer credential. Same-site
		// (nonce) and Basic auth requests are handled by the normal flow and
		// must not be touched here.
		$authorization = isset( $_SERVER['HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) ) : '';
		if ( 0 !== strpos( $authorization, 'Bearer ' ) ) {
			return $user;
		}

		// Route detection works from the URL alone; REST_REQUEST may not be
		// defined on the earliest determine_current_user pass.
		$route = $this->current_rest_route();
		if ( ! in_array( $route, self::BEARER_ROUTES, true ) ) {
			return $user;
		}

		// Minimal API-key check (no user loading, no auth-cookie validation).
		if ( 1 !== (int) Settings::get_instance()->get( 'allow_external_mcp', 0 ) ) {
			return $user;
		}

		$token    = trim( substr( $authorization, 7 ) );
		$expected = (string) Settings::get_instance()->get( 'mcp_api_key', '' );

		if ( '' === $expected || ! hash_equals( $expected, (string) wp_hash( $token, 'smartmcp_mcp' ) ) ) {
			return $user;
		}

		// API-key auth has no specific user; resolve the external actor. The
		// free plugin caps this to a non-administrative user (Pro can override
		// the actor through the `smartmcp_mcp_external_user_id` filter).
		$user_id = Mcp_Auth::external_actor_user_id( 0 );

		return $user_id > 0 ? $user_id : 0;
	}

	/**
	 * Resolve the current REST route, mirroring WP_REST_Server::get_route().
	 *
	 * @return string Route with leading slash, or '' when not a REST request.
	 */
	private function current_rest_route(): string {
		if ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '/' . ltrim( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( '' === $path ) {
			return '';
		}

		// Strip the site's path when WordPress lives in a subdirectory.
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '/' !== $home_path ) {
			$path = substr( $path, strlen( rtrim( $home_path, '/' ) ) );
		}

		$prefix = (string) rest_get_url_prefix();
		if ( 0 === strpos( $path, '/' . $prefix ) ) {
			return '/' . ltrim( substr( $path, strlen( $prefix ) + 1 ), '/' );
		}

		return '';
	}
}
