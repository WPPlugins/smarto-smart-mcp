<?php
/**
 * VS Code connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * VS Code connects via .vscode/mcp.json using the "servers" envelope.
 */
class Client_Vscode extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'vscode';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'VS Code', 'smarto-smart-mcp' );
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
						'title' => __( 'Open .vscode/mcp.json', 'smarto-smart-mcp' ),
						'body'  => __( 'Open your workspace\'s .vscode/mcp.json (or user settings → MCP).', 'smarto-smart-mcp' ),
					),
					array(
						'title' => __( 'Add this server', 'smarto-smart-mcp' ),
						'body'  => __( 'Add the remote server URL:', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->vscode_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to mcp.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				__( 'Workspace', 'smarto-smart-mcp' ) => '.vscode/mcp.json',
				__( 'User', 'smarto-smart-mcp' ) => __( 'Run: MCP: Open User Configuration (command palette)', 'smarto-smart-mcp' ),
			),
		);
	}
}
