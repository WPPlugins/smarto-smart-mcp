<?php
/**
 * Roo Code connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Roo Code connects via its MCP servers settings (mcpServers JSON).
 */
class Client_Roo extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'roo-code';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Roo Code', 'smarto-smart-mcp' );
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
						'body'  => __( 'Roo Code → MCP servers → add this URL:', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->mcp_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to mcp.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				__( 'Project', 'smarto-smart-mcp' ) => '.roo/mcp.json',
				__( 'Via UI', 'smarto-smart-mcp' ) => __( 'Roo Code sidebar → MCP Servers → Configure MCP Servers', 'smarto-smart-mcp' ),
			),
		);
	}
}
