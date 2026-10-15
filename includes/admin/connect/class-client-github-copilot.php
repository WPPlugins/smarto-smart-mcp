<?php
/**
 * GitHub Copilot connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * GitHub Copilot connects via .github/copilot/mcp.json (servers envelope).
 */
class Client_GitHub_Copilot extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'github-copilot';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'GitHub Copilot', 'smarto-smart-mcp' );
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
						'body'  => __( 'In VS Code, open the command palette and run "MCP: Open User Configuration".', 'smarto-smart-mcp' ),
					),
					array(
						'title' => __( 'Add this server', 'smarto-smart-mcp' ),
						'body'  => __( 'Add a server with type "http" and this URL:', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->vscode_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to .github/copilot/mcp.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				__( 'Project', 'smarto-smart-mcp' ) => '.github/copilot/mcp.json',
			),
		);
	}
}