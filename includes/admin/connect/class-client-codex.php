<?php
/**
 * ChatGPT (Codex) app connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * The ChatGPT / Codex desktop app connects via its developer-mode MCP
 * settings (config.toml style steps).
 */
class Client_Codex extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'codex';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Codex', 'smarto-smart-mcp' );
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
				'steps' => array(
					array(
						'title' => __( 'Open MCP servers', 'smarto-smart-mcp' ),
						'body'  => __( 'In ChatGPT desktop, enable developer mode and open Settings → MCP servers.', 'smarto-smart-mcp' ),
					),
					array(
						'title' => __( 'Add a remote server', 'smarto-smart-mcp' ),
						'body'  => __( 'Add this URL as a remote MCP server:', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->mcp_servers_json( $endpoint, $header ),
			'hint' => __( 'Add the remote server in ChatGPT desktop developer mode.', 'smarto-smart-mcp' ),
			'paths' => array(),
		);
	}
}
