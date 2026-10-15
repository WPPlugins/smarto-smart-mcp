<?php
/**
 * Cline connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Cline connects via its MCP servers settings (mcpServers JSON).
 */
class Client_Cline extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'cline';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Cline', 'smarto-smart-mcp' );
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
						'body'  => __( 'Cline → MCP servers → Edit configurations → add this URL:', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->mcp_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to cline_mcp_settings.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				__( 'Via UI', 'smarto-smart-mcp' ) => __( 'Cline sidebar → MCP Servers → Configure MCP Servers', 'smarto-smart-mcp' ),
			),
		);
	}
}
