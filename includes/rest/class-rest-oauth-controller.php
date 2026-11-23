<?php
/**
 * OAuth REST controller.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\OAuth\OAuth_Consent;
use SmartMCP\OAuth\OAuth_Manager;
use SmartMCP\Settings\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Implements the OAuth 2.0 authorization-code + PKCE endpoints used by
 * remote MCP clients (Claude Desktop / Claude Code / Cursor).
 */
class Rest_OAuth_Controller extends Rest_Base {

	/**
	 * OAuth manager instance.
	 *
	 * @var OAuth_Manager
	 */
	private OAuth_Manager $manager;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->manager = new OAuth_Manager();
	}

	/**
	 * Register the OAuth routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/oauth/authorize',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'authorize' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/oauth/approve',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'approve' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/oauth/token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'token' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/oauth/refresh',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'refresh' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/oauth/revoke',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'revoke' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/oauth/register',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'register' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * GET /oauth/authorize — entry point. Redirects to the front-end
	 * consent route, which uses auth_redirect() so logged-in admins are
	 * recognized reliably (no REST-cookie login loop).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function authorize( WP_REST_Request $request ): WP_REST_Response {
		if ( ! $this->manager->is_enabled() ) {
			return new WP_REST_Response( array( 'error' => 'OAuth is disabled.' ), 404 );
		}

		$consent_url = add_query_arg( 'smartmcp_oauth', 'authorize', home_url( '/' ) );

		// Forward the full original query (client_id, code_challenge,
		// redirect_uri, state, scope, resource, ...). Values are URL-encoded
		// so add_query_arg() produces a valid, safe query string.
		$forward = array();

		foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( is_string( $value ) ) {
				$forward[ $key ] = rawurlencode( $value );
			}
		}

		$consent_url = add_query_arg( $forward, $consent_url );

		return new WP_REST_Response( null, 302, array( 'Location' => esc_url_raw( $consent_url ) ) );
	}

	/**
	 * POST /oauth/approve — issues an authorization code after consent.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function approve( WP_REST_Request $request ): WP_REST_Response {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_REST_Response( array( 'error' => 'Forbidden.' ), 403 );
		}

		check_admin_referer( 'smartmcp_oauth_consent' );

		$state = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( isset( $_POST['deny'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return new WP_REST_Response(
				null,
				302,
				array( 'Location' => esc_url_raw( $this->redirect_with_error( $state, 'access_denied' ) ) )
			);
		}

		// The client params came from the consent form (populated from the
		// original authorize() request).
		$client_id    = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$redirect_uri = isset( $_POST['redirect_uri'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_uri'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$scope        = isset( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $client_id || ! \SmartMCP\OAuth\OAuth_Manager::valid_client_id( $client_id ) ) {
			return new WP_REST_Response( array( 'error' => 'Missing or invalid client_id.' ), 400 );
		}

		$user = wp_get_current_user();
		\SmartMCP\OAuth\OAuth_Consent::save_posted_access( $client_id, (int) $user->ID );
		$code = $this->manager->issue_code( (int) $user->ID, $client_id, $this->pkce_challenge(), $redirect_uri, $scope );

		$redirect = add_query_arg(
			array(
				'code'  => $code,
				'state' => $state,
			),
			$redirect_uri
		);

		return new WP_REST_Response( null, 302, array( 'Location' => esc_url_raw( $redirect ) ) );
	}

	/**
	 * POST /oauth/token — exchange a code (or refresh) for tokens.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function token( WP_REST_Request $request ): WP_REST_Response {
		try {
			$body = $this->json_body( $request );

			if ( empty( $body ) ) {
				// Also accept form-encoded bodies.
				$body = $request->get_params();
			}

			\SmartMCP\OAuth\OAuth_Manager::debug_log( 'SmartMCP OAuth token: grant_type=' . ( $body['grant_type'] ?? 'none' ) . ' client_id=' . ( $body['client_id'] ?? 'none' ) );

			$grant_type = isset( $body['grant_type'] ) ? sanitize_key( (string) $body['grant_type'] ) : '';

			if ( 'authorization_code' === $grant_type ) {
				$result = $this->manager->exchange_code(
					(string) ( $body['code'] ?? '' ),
					(string) ( $body['client_id'] ?? '' ),
					(string) ( $body['code_verifier'] ?? '' ),
					(string) ( $body['client_secret'] ?? '' ),
					(string) ( $body['redirect_uri'] ?? '' )
				);
			} elseif ( 'refresh_token' === $grant_type ) {
				$result = $this->manager->refresh(
					(string) ( $body['refresh_token'] ?? '' ),
					(string) ( $body['client_id'] ?? '' )
				);
			} else {
				return new WP_REST_Response( array( 'error' => 'unsupported_grant_type' ), 400 );
			}

			if ( is_wp_error( $result ) ) {
				\SmartMCP\OAuth\OAuth_Manager::debug_log( 'SmartMCP OAuth token error: ' . $result->get_error_message() );
				return new WP_REST_Response(
					array(
						'error'             => 'invalid_grant',
						'error_description' => $result->get_error_message(),
					),
					400
				);
			}

			return new WP_REST_Response( $result, 200 );
		} catch ( \Throwable $e ) {
			\SmartMCP\OAuth\OAuth_Manager::debug_log( 'SmartMCP OAuth token exception: ' . $e->getMessage() );
			return new WP_REST_Response(
				array(
					'error'             => 'server_error',
					'error_description' => 'Token exchange failed: ' . $e->getMessage(),
				),
				500
			);
		}
	}

	/**
	 * POST /oauth/refresh — convenience alias for grant_type=refresh_token.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function refresh( WP_REST_Request $request ): WP_REST_Response {
		return $this->token( $request );
	}

	/**
	 * POST /oauth/revoke — revoke an access or refresh token.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function revoke( WP_REST_Request $request ): WP_REST_Response {
		$body  = $this->json_body( $request );
		$token = isset( $body['token'] ) ? sanitize_text_field( (string) $body['token'] ) : '';

		if ( '' !== $token ) {
			$this->manager->revoke( $token );
		}

		return new WP_REST_Response( array(), 200 );
	}

	/**
	 * POST /oauth/register — RFC 7591 dynamic client registration. Claude
	 * and ChatGPT register a client here when they discover the server; the
	 * issued client_id + client_secret are accepted later at /token.
	 *
	 * ChatGPT expects a valid client_secret string (not null), so we
	 * generate one and store it temporarily for later validation.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function register( WP_REST_Request $request ): WP_REST_Response {
		try {
			if ( ! $this->manager->is_enabled() ) {
				return new WP_REST_Response( array( 'error' => 'OAuth is disabled.' ), 404 );
			}

			// An administrator turned off self-registration. Approved connections, refresh and the fixed client are not affected.
			if ( ! $this->manager->dcr_enabled() ) {
				return new WP_REST_Response(
					array(
						'error'             => 'registration_not_supported',
						'error_description' => __( 'This site does not allow apps to register themselves.', 'smarto-smart-mcp' ),
					),
					403
				);
			}

			$body = $request->get_json_params();

			// Fallback: read the raw request body when get_json_params() fails
			// (ChatGPT may send JSON without a proper Content-Type header).
			// The raw body is sanitized before use.
			if ( ! is_array( $body ) ) {
				$body = $this->raw_json_body();
			}

			if ( ! is_array( $body ) ) {
				$body = $request->get_params();
			}

			$client_id     = 'smartmcp_dcr_' . wp_generate_password( 20, false, false );
			\SmartMCP\OAuth\OAuth_Manager::remember_registered( $client_id );

			// Redirect URIs the client declares. If none, default to Claude's.
			$redirect_uris = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? array_map( 'sanitize_text_field', $body['redirect_uris'] ) : array( 'https://claude.ai/api/mcp/auth_callback' );

			// Detect ChatGPT (OpenAI) from redirect_uris or client_name.
			$client_name = isset( $body['client_name'] ) ? sanitize_text_field( (string) $body['client_name'] ) : 'mcp-client';

			// Public client only — PKCE is mandatory, no client secret.
	
			return new WP_REST_Response(
				array(
					'client_id'                  => $client_id,
					'client_id_issued_at'        => time(),
					'client_name'                => $client_name,
					'redirect_uris'              => $redirect_uris,
					'grant_types'                => array( 'authorization_code', 'refresh_token' ),
					'token_endpoint_auth_method' => 'none',
					'response_types'             => array( 'code' ),
				),
				201
			);
		} catch ( \Throwable $e ) {
			return new WP_REST_Response(
				array(
					'error'             => 'server_error',
					'error_description' => 'Registration failed: ' . $e->getMessage(),
				),
				500
			);
		}
	}

	/**
	 * The PKCE challenge for the code being issued. The OAuth_Manager
	 * stores it against the code at issue time; here we surface the
	 * client-provided challenge so approve() can persist it.
	 *
	 * @return string
	 */
	private function pkce_challenge(): string {
		return isset( $_POST['code_challenge'] ) ? sanitize_text_field( wp_unslash( $_POST['code_challenge'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Build a redirect URI carrying an OAuth error. Public so the
	 * front-end consent controller can reuse it.
	 *
	 * @param string $state        State.
	 * @param string $error        Error code.
	 * @param string $redirect_uri Optional redirect URI.
	 * @return string
	 */
	public function redirect_with_error_public( string $state, string $error, string $redirect_uri = '' ): string {
		$redirect = '' !== $redirect_uri ? $redirect_uri : rest_url( 'smart-mcp/v1/oauth/authorize' );

		return add_query_arg(
			array(
				'error' => $error,
				'state' => $state,
			),
			$redirect
		);
	}
}
