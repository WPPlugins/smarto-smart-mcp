<?php
/**
 * ChatGPT (web) connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * ChatGPT on the web connects through developer-mode connectors: the
 * admin pastes the server URL and ChatGPT runs the OAuth sign-in itself.
 */
class Client_Chatgpt extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'chatgpt';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'ChatGPT', 'smarto-smart-mcp' );
	}

	/**
	 * ChatGPT web is a cloud client: only the OAuth flow works.
	 *
	 * @param string $mode 'key' | 'oauth' (or a mode added via `smartmcp_connect_auth_modes`).
	 */
	public function supports( string $mode ): bool {
		return 'oauth' === $mode;
	}

	/**
	 * Config for one auth mode.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $mode     'key' | 'oauth' (or a mode added via `smartmcp_connect_auth_modes`).
	 * @return array<string, mixed>
	 */
	public function get_config( string $endpoint, string $mode ): array {
		return array(
			'kind'  => 'steps',
			'steps' => array(
				array(
					'title' => __( 'Enable developer mode', 'smarto-smart-mcp' ),
					'body'  => __( 'In ChatGPT, go to Settings → Connectors → Advanced → Developer mode.', 'smarto-smart-mcp' ),
				),
				array(
					'title' => __( 'Add this server', 'smarto-smart-mcp' ),
					'body'  => __( 'Create a new connector and paste this MCP server URL:', 'smarto-smart-mcp' ),
					'code'  => $endpoint,
				),
				$this->sign_in_step(),
			),
		);
	}
}
