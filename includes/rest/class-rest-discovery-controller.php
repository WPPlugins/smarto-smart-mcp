<?php
/**
 * MCP discovery controller.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Settings\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Serves GET /.well-known/mcp.json so external MCP clients (Claude
 * Desktop, Claude Code, Cursor) can discover the endpoint URL. The
 * discovery file only advertises the URL — the real Bearer key is never
 * exposed publicly; clients still authenticate at the endpoint.
 */
class Rest_Discovery_Controller extends Rest_Base {

	/**
	 * Register the well-known discovery route.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->rest_namespace(),
			'/.well-known/mcp.json',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * GET /.well-known/mcp.json.
	 *
	 * Returns the MCP endpoint URL and a Bearer header placeholder so
	 * clients know where to authenticate. Only served when the MCP server
	 * is enabled and external access is allowed; otherwise 404.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		$settings = Settings::get_instance();

		if ( 1 !== (int) $settings->get( 'mcp_enabled', 1 ) || 1 !== (int) $settings->get( 'allow_external_mcp', 0 ) ) {
			return new WP_REST_Response(
				array(
					'code'    => 'rest_no_route',
					'message' => 'No route was found matching the URL and request method.',
					'data'    => array( 'status' => 404 ),
				),
				404
			);
		}

		return new WP_REST_Response( $this->discovery_payload(), 200 );
	}

	/**
	 * Build the discovery document. Exposed publicly so the same payload
	 * can be served at the site root (/.well-known/mcp.json) for clients
	 * that only look there.
	 *
	 * @return array<string, mixed>
	 */
	public function discovery_payload(): array {
		$endpoint = esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) );

		$server = array(
			'url'     => $endpoint,
			'headers' => array(
				'Authorization' => 'Bearer <your-smart-mcp-api-key>',
			),
		);

		// Advertise the OAuth endpoints when the OAuth server is enabled,
		// so clients can use the authorization-code flow instead of (or in
		// addition to) the API key.
		if ( ( new \SmartMCP\OAuth\OAuth_Manager() )->is_enabled() ) {
			$server['oauth'] = array(
				'authorizationUrl' => esc_url_raw( rest_url( 'smart-mcp/v1/oauth/authorize' ) ),
				'tokenUrl'         => esc_url_raw( rest_url( 'smart-mcp/v1/oauth/token' ) ),
				'scopes'           => array(),
			);
		}

		return array(
			'mcpServers' => array(
				'smart-mcp' => $server,
			),
		);
	}
}
