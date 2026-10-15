<?php
/**
 * OpenCode connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * OpenCode connects via opencode.json using the "mcp" envelope.
 */
class Client_Opencode extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'opencode';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'OpenCode', 'smarto-smart-mcp' );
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
						'title' => __( 'Open opencode.json', 'smarto-smart-mcp' ),
						'body'  => __( 'Edit your project\'s opencode.json (mcp section).', 'smarto-smart-mcp' ),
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
			'code' => $this->opencode_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to opencode.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				__( 'Project', 'smarto-smart-mcp' ) => 'opencode.json',
				__( 'Global', 'smarto-smart-mcp' ) => '~/.config/opencode/opencode.json',
			),
		);
	}
}
