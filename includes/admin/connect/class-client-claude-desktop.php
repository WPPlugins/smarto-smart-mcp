<?php
/**
 * Claude Desktop connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Claude Desktop connects via claude_desktop_config.json (mcpServers).
 */
class Client_Claude_Desktop extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'claude-desktop';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Claude Desktop', 'smarto-smart-mcp' );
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
						'title' => __( 'Open your config', 'smarto-smart-mcp' ),
						'body'  => __( 'Claude → Settings → Developer → MCP servers → Edit config.', 'smarto-smart-mcp' ),
					),
					array(
						'title' => __( 'Add this server', 'smarto-smart-mcp' ),
						'body'  => __( 'Add the remote server URL. Leave the OAuth Client ID and Secret (under Advanced settings) empty.', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->mcp_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to claude_desktop_config.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				'macOS'   => '~/Library/Application Support/Claude/claude_desktop_config.json',
				'Windows' => '%APPDATA%\\Claude\\claude_desktop_config.json',
			),
		);
	}
}
