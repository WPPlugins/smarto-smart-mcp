<?php
/**
 * REST proxy for the MCP server.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Mcp\Mcp_Activity;
use SmartMCP\Mcp\Mcp_Auth;
use SmartMCP\Mcp\Mcp_Keys;
use SmartMCP\Mcp\Mcp_Rate_Limit;
use SmartMCP\Mcp\Mcp_Server;
use SmartMCP\Mcp\Mcp_Tool_Sync;
use SmartMCP\OAuth\OAuth_Metadata;
use SmartMCP\Permissions\Connection_Access;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

/**
 * Exposes the JSON-RPC MCP endpoint at /smart-mcp/v1/mcp.
 * Same-site admin requests authenticate via nonce; external clients
 * via a Bearer API key.
 */
class Rest_Mcp_Controller extends Rest_Base {

	/**
	 * Register the MCP route (POST for JSON-RPC, GET for a validation
	 * probe so external clients and browsers get a JSON-RPC response
	 * instead of a REST 404).
	 */
	public function register_routes(): void {
		if ( ! has_filter( 'rest_post_dispatch', array( self::class, 'no_store' ) ) ) {
			add_filter( 'rest_post_dispatch', array( self::class, 'no_store' ), 10, 3 );
		}
		$this->register_route(
			'/mcp',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/mcp',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'probe' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/mcp/.well-known/oauth-protected-resource',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'protected_resource_metadata' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * GET /mcp — validation probe. Returns a JSON-RPC initialize-style
	 * payload when authenticated, so connection UIs don't see a 404.
	 * The 401 includes a WWW-Authenticate header pointing at the OAuth
	 * protected-resource metadata, which is how Claude discovers the
	 * authorization server.
	 *
	 * Streamable HTTP clients send GET with Accept: text/event-stream to open
	 * a server stream. This server has none, and the MCP spec says to answer
	 * 405 then; a 200 JSON made Claude Desktop and Claude Code reconnect in a
	 * loop (tens of thousands of requests a day). The 405 comes before any
	 * sign-in work, so it costs almost nothing.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function probe( WP_REST_Request $request ): WP_REST_Response {
		if ( false !== stripos( (string) $request->get_header( 'accept' ), 'text/event-stream' ) ) {
			$response = new WP_REST_Response(
				array(
					'jsonrpc' => '2.0',
					'error'   => array(
						'code'    => -32000,
						'message' => 'Method Not Allowed: this server has no event stream. Send JSON-RPC requests with POST.',
					),
				),
				405
			);
			$response->header( 'Allow', 'POST' );
			return $response;
		}

		$blocked = $this->rate_limited();
		if ( $blocked ) {
			return $blocked;
		}

		$auth = new Mcp_Auth();

		if ( ! $auth->is_enabled() || false === $auth->authenticate() ) {
			self::record_sign_in_failure();
			return $this->unauthorized( $auth );
		}

		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'result'  => array(
					'protocolVersion' => ( new Mcp_Server() )->protocol_version(),
					'capabilities'    => array(
						'tools'     => array(
							'listChanged' => false,
						),
						'resources' => array(
							'listChanged' => false,
							'subscribe'   => false,
						),
						'prompts'   => array(
							'listChanged' => false,
						),
					),
					'serverInfo'      => array(
						'name'    => 'smart-mcp',
						'version' => SMART_MCP_VERSION,
					),
				),
			),
			200
		);
	}

	/**
	 * GET /mcp/.well-known/oauth-protected-resource — serves the RFC 9728
	 * protected-resource metadata at the exact URL advertised in the 401
	 * WWW-Authenticate header. Without this route, clients like ChatGPT
	 * that follow the header verbatim get a 404 and fail OAuth discovery.
	 *
	 * @return WP_REST_Response
	 */
	public function protected_resource_metadata(): WP_REST_Response {
		$metadata = new OAuth_Metadata();

		if ( ! $metadata->is_enabled() ) {
			return new WP_REST_Response( array( 'error' => 'OAuth is disabled.' ), 404 );
		}

		return new WP_REST_Response(
			$metadata->protected_resource( esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) ) ),
			200
		);
	}

	/**
	 * Handle JSON-RPC requests.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		// Anything that site code prints while the request runs (a PHP notice, a warning, a stray echo)
		// would land in front of the JSON and break the app's parser. Hold it back and report it instead.
		$level = ob_get_level();
		ob_start();
		try {
			$response = $this->dispatch( $request );
		} finally {
			$stray = '';
			while ( ob_get_level() > $level ) {
				$stray = (string) ob_get_clean() . $stray;
			}
		}

		return self::with_stray_output( $response, $stray );
	}

	/**
	 * Add output that was held back during the request to the result, as a short plain-text note.
	 * It goes under `_meta` of the result, which MCP clients allow, so a strict client still accepts the reply.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param string           $stray    Output held back.
	 */
	private static function with_stray_output( WP_REST_Response $response, string $stray ): WP_REST_Response {
		$note = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $stray ) ) );
		$data = $response->get_data();
		if ( '' === $note || ! is_array( $data ) || ! isset( $data['result'] ) || ! is_array( $data['result'] ) ) {
			return $response;
		}
		$data['result']['_meta']['smartmcp_stray_output'] = mb_substr( $note, 0, 500 );
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Handle one MCP request.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	private function dispatch( WP_REST_Request $request ): WP_REST_Response {
		$blocked = $this->rate_limited();
		if ( $blocked ) {
			return $blocked;
		}

		$auth = new Mcp_Auth();

		if ( ! $auth->is_enabled() || false === $auth->authenticate() ) {
			self::record_sign_in_failure();
			return $this->unauthorized( $auth );
		}

		// Per-connection access narrows the tools this request may see and use.
		Connection_Access::set_current( $auth->connection() );

		if ( $auth->is_external() && Mcp_Rate_Limit::over_credential_limit( $auth->credential() ) ) {
			return $this->too_many( 60 );
		}

		$user = $this->resolve_actor( $auth );

		$body = $request->get_json_params();

		// Fallback: read the raw request body when get_json_params() fails
		// (some external MCP clients send JSON without a proper Content-Type).
		// The raw body is sanitized before use.
		if ( ! is_array( $body ) ) {
			$body = $this->raw_json_body();
		}

		if ( ! is_array( $body ) ) {
			return new WP_REST_Response(
				array(
					'jsonrpc' => '2.0',
					'error'   => array(
						'code'    => -32700,
						'message' => 'Parse error',
					),
				),
				400
			);
		}

		// Notifications return 202 Accepted with no body.
		$method = isset( $body['method'] ) ? (string) $body['method'] : '';

		if ( $auth->is_external() ) {
			$this->record_activity( $auth->credential(), $method, $body );
		}
		if ( 0 === strpos( $method, 'notifications/' ) ) {
			( new Mcp_Server() )->handle( $body, $user );

			return new WP_REST_Response( null, 202 );
		}

		$response = ( new Mcp_Server() )->handle( $body, $user );

		if ( empty( $response ) ) {
			return new WP_REST_Response( null, 204 );
		}

		if ( $auth->is_external() ) {
			$response = $this->sync_tool_list( '' !== $auth->credential() ? $auth->credential() : 'other', $method, $response );
		}

		return new WP_REST_Response( $response, 200 );
	}

	/**
	 * Remember the tool list an app loads, and add a reconnect note to tool
	 * results while the app still holds an older list.
	 *
	 * @param string               $credential Credential id.
	 * @param string               $method     JSON-RPC method.
	 * @param array<string, mixed> $response   JSON-RPC response.
	 * @return array<string, mixed>
	 */
	private function sync_tool_list( string $credential, string $method, array $response ): array {
		if ( 'tools/list' === $method && isset( $response['result'] ) ) {
			Mcp_Tool_Sync::listed( $credential );
		} elseif ( 'tools/call' === $method && isset( $response['result']['content'] ) && is_array( $response['result']['content'] ) && Mcp_Tool_Sync::is_stale( $credential ) ) {
			$response['result']['content'][] = array(
				'type' => 'text',
				'text' => Mcp_Tool_Sync::stale_note(),
			);
		}

		return $response;
	}

	/**
	 * Resolve the WordPress actor for the authenticated request.
	 *
	 * Same-site requests keep the current user. External requests are capped
	 * to a non-administrative user by the free plugin (Pro can override the
	 * actor through the `smartmcp_mcp_external_user_id` filter).
	 *
	 * @param Mcp_Auth $auth Authentication result.
	 * @return WP_User
	 */
	/**
	 * Note the request for the Connect page check and the key list.
	 *
	 * @param string               $credential Credential id.
	 * @param string               $method     JSON-RPC method.
	 * @param array<string, mixed> $body       Request body.
	 */
	private function record_activity( string $credential, string $method, array $body ): void {
		$client = '';
		if ( 'initialize' === $method && isset( $body['params']['clientInfo']['name'] ) && is_string( $body['params']['clientInfo']['name'] ) ) {
			$client = sanitize_text_field( $body['params']['clientInfo']['name'] );
		}

		Mcp_Activity::record( '' !== $credential ? $credential : 'other', $method, $client );
		Mcp_Activity::count( '' !== $credential ? $credential : 'other' );

		if ( 0 === strpos( $credential, 'key:' ) ) {
			Mcp_Keys::touch( substr( $credential, 4 ), $client );
		}
	}

	private function resolve_actor( Mcp_Auth $auth ): WP_User {
		if ( ! $auth->is_external() ) {
			return wp_get_current_user();
		}

		// An API key may work as a chosen account; see Mcp_Auth::key_actor_user_id().
		$connection = $auth->connection();
		$user_id    = 0 === strpos( $connection, 'key:' )
			? Mcp_Auth::key_actor_user_id( substr( $connection, 4 ) )
			: Mcp_Auth::external_actor_user_id( $auth->authenticated_user_id() );

		if ( $user_id > 0 ) {
			$user = get_user_by( 'ID', $user_id );
			if ( $user ) {
				return $user;
			}
		}

		return new WP_User( 0 );
	}

	/**
	 * Count a failed sign-in toward the IP limit. A real key that an
	 * administrator paused or that expired is not counted: the app retrying
	 * it must not block the IP for every other key.
	 */
	private static function record_sign_in_failure(): void {
		if ( in_array( Mcp_Keys::last_refusal(), array( 'paused', 'expired' ), true ) ) {
			return;
		}
		Mcp_Rate_Limit::record_failure();
	}

	/**
	 * A 403 when the client address is not on the allowlist, a 429 when this
	 * client IP failed to sign in too often, or null.
	 */
	private function rate_limited(): ?WP_REST_Response {
		if ( ! Mcp_Rate_Limit::ip_allowed() ) {
			return new WP_REST_Response(
				array(
					'jsonrpc' => '2.0',
					'error'   => array(
						'code'    => -32000,
						'message' => __( 'This site only accepts AI app requests from approved addresses. An administrator can change this under Smart MCP > Settings > General.', 'smarto-smart-mcp' ),
					),
				),
				403
			);
		}
		$wait = Mcp_Rate_Limit::blocked_for();
		return $wait > 0 ? $this->too_many( $wait ) : null;
	}

	/**
	 * 429 Too Many Requests with Retry-After.
	 *
	 * @param int $seconds Seconds to wait.
	 */
	private function too_many( int $seconds ): WP_REST_Response {
		$response = new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'error'   => array(
					'code'    => -32000,
					'message' => __( 'Too many requests. Wait a moment and try again.', 'smarto-smart-mcp' ),
				),
			),
			429
		);
		$response->header( 'Retry-After', (string) $seconds );
		return $response;
	}

	/**
	 * MCP answers are per request and per credential: never cache them
	 * (a cached probe or error behind a CDN would be served to other clients).
	 *
	 * @param \WP_HTTP_Response|mixed $response Response.
	 * @param mixed                    $server   Server.
	 * @param WP_REST_Request|mixed    $request  Request.
	 * @return \WP_HTTP_Response|mixed
	 */
	public static function no_store( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof \WP_HTTP_Response && $request instanceof WP_REST_Request && 0 === strpos( $request->get_route(), '/smart-mcp/v1/mcp' ) ) {
			$response->header( 'Cache-Control', 'no-store' );
		}
		return $response;
	}

	/**
	 * 401 JSON-RPC error with a hint and, when OAuth is on, the discovery header.
	 *
	 * @param Mcp_Auth $auth Auth.
	 */
	private function unauthorized( Mcp_Auth $auth ): WP_REST_Response {
		$response = new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'error'   => array(
					'code'    => -32000,
					'message' => __( 'Unauthorized.', 'smarto-smart-mcp' ) . ' ' . $this->unauthorized_hint( $auth ),
				),
			),
			401
		);

		$this->add_auth_challenge_header( $response );

		return $response;
	}

	/**
	 * Why the request was refused, in words the site owner can act on.
	 * Without browser sign-in the 401 carries no discovery pointer, so say so.
	 *
	 * @param Mcp_Auth $auth Auth.
	 */
	private function unauthorized_hint( Mcp_Auth $auth ): string {
		$settings = \SmartMCP\Settings\Settings::get_instance();
		if ( ! $auth->is_enabled() ) {
			return __( 'The MCP server is off. Turn it on in Smart MCP > Connections.', 'smarto-smart-mcp' );
		}
		$refusal = Mcp_Keys::last_refusal();
		if ( 'paused' === $refusal ) {
			return __( 'This key is paused. An administrator can resume it on Smart MCP > Connections.', 'smarto-smart-mcp' );
		}
		if ( 'expired' === $refusal ) {
			return __( 'This key has expired. Create a new key on Smart MCP > Connections.', 'smarto-smart-mcp' );
		}
		$bearer = 0 === strpos( Mcp_Auth::authorization_header(), 'Bearer ' );
		if ( 1 !== (int) $settings->get( 'allow_external_mcp', 0 ) && ! ( new OAuth_Metadata() )->is_enabled() ) {
			return __( 'Access for AI apps is off. Turn it on in Smart MCP > Connections.', 'smarto-smart-mcp' );
		}
		if ( ! ( new OAuth_Metadata() )->is_enabled() ) {
			return $bearer
				? __( 'The API key is not valid. Create a new key in Smart MCP > Connections. Browser sign-in is off.', 'smarto-smart-mcp' )
				: __( 'Browser sign-in is off. Turn it on in Smart MCP > Connections, or use an API key.', 'smarto-smart-mcp' );
		}
		return $bearer ? __( 'The key or sign-in is not valid or has expired. Sign in again, or create a new key in Smart MCP > Connections.', 'smarto-smart-mcp' ) : __( 'Sign in or use an API key.', 'smarto-smart-mcp' );
	}

	/**
	 * Attach a WWW-Authenticate header pointing at the OAuth
	 * protected-resource metadata so Claude can discover the
	 * authorization server. Only added when OAuth is enabled.
	 *
	 * @param WP_REST_Response $response Response to decorate.
	 */
	private function add_auth_challenge_header( WP_REST_Response $response ): void {
		$metadata = new OAuth_Metadata();

		if ( ! $metadata->is_enabled() ) {
			return;
		}

		$mcp_url = esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) );

		$response->header(
			'WWW-Authenticate',
			'Bearer resource_metadata="' . $mcp_url . '/.well-known/oauth-protected-resource"'
		);
	}
}
