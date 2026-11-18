<?php
/**
 * Other / custom agent connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Any MCP client that is not listed: self-built agents, agent frameworks
 * and less common apps. Gives the plain connection details every MCP client
 * needs, a common JSON config and a terminal test.
 */
class Client_Custom extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'custom';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Other or custom agent', 'smarto-smart-mcp' );
	}

	/**
	 * Config for one auth mode.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $mode     'key' | 'oauth' (or a mode added via `smartmcp_connect_auth_modes`).
	 * @return array<string, mixed>
	 */
	public function get_config( string $endpoint, string $mode ): array {
		if ( 'oauth' === $mode ) {
			return array(
				'kind'  => 'steps',
				'hint'  => __( 'For agents that support MCP sign-in (OAuth with dynamic client registration). Otherwise use an API key.', 'smarto-smart-mcp' ),
				'steps' => array(
					array(
						'title' => __( 'Add a remote MCP server', 'smarto-smart-mcp' ),
						'body'  => __( 'In your agent, add a remote MCP server over HTTP (Streamable HTTP) with this address. The agent finds the sign-in pages by itself.', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'kind'  => 'steps',
			'hint'  => __( 'Works with any agent or app that speaks MCP over HTTP, including agents you built yourself.', 'smarto-smart-mcp' ),
			'steps' => array(
				array(
					'title' => __( 'Server address', 'smarto-smart-mcp' ),
					'body'  => __( 'Add a remote MCP server over HTTP (Streamable HTTP, JSON-RPC sent with POST) with this address.', 'smarto-smart-mcp' ),
					'code'  => $endpoint,
				),
				array(
					'title' => __( 'Authorization header', 'smarto-smart-mcp' ),
					'body'  => __( 'Send this header with every request.', 'smarto-smart-mcp' ),
					'code'  => 'Authorization: ' . $header,
				),
				array(
					'title' => __( 'Config file (if your agent uses one)', 'smarto-smart-mcp' ),
					'body'  => __( 'Most agents accept this common format. Rename keys if your agent expects others.', 'smarto-smart-mcp' ),
					'code'  => $this->mcp_servers_json( $endpoint, $header ),
				),
				array(
					'title' => __( 'Test it (optional)', 'smarto-smart-mcp' ),
					'body'  => __( 'Run this in a terminal. A list of tools means the address and key work.', 'smarto-smart-mcp' ),
					'code'  => "curl -s -X POST '" . $endpoint . "' -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' -H 'Authorization: " . $header . "' -d '{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/list\"}'",
				),
			),
		);
	}
}
