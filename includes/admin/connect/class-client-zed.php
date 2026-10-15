<?php
/**
 * Zed connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Zed connects via settings.json using the "context_servers" envelope.
 */
class Client_Zed extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'zed';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Zed', 'smarto-smart-mcp' );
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
						'title' => __( 'Open settings.json', 'smarto-smart-mcp' ),
						'body'  => __( 'Zed → Settings → MCP, or edit your project\'s .zed/settings.json.', 'smarto-smart-mcp' ),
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
			'code' => $this->zed_servers_json( $endpoint, $header ),
			'hint' => __( 'Add to settings.json.', 'smarto-smart-mcp' ),
			'paths' => array(
				'macOS / Linux' => '~/.config/zed/settings.json',
			),
		);
	}
}
