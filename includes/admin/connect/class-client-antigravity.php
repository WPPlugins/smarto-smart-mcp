<?php
/**
 * Antigravity connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Antigravity connects via its MCP servers settings (mcpServers JSON).
 */
class Client_Antigravity extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'antigravity';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Antigravity', 'smarto-smart-mcp' );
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
						'title' => __( 'Add a remote server', 'smarto-smart-mcp' ),
						'body'  => __( 'Antigravity → Settings → MCP servers → add this URL:', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->mcp_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to mcp_config.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				__( 'Global (macOS / Linux)', 'smarto-smart-mcp' ) => '~/.gemini/config/mcp_config.json',
				__( 'Global (Windows)', 'smarto-smart-mcp' ) => '%USERPROFILE%\\.gemini\\config\\mcp_config.json',
				__( 'Workspace', 'smarto-smart-mcp' ) => '.agents/mcp_config.json',
			),
		);
	}
}
