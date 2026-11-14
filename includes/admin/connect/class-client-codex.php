<?php
/**
 * Codex app (ChatGPT desktop) connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * The Codex desktop app reads MCP servers from ~/.codex/config.toml. It can
 * also write that file itself when asked in a chat.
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
		return __( 'ChatGPT desktop (Codex app)', 'smarto-smart-mcp' );
	}

	/**
	 * Config for one auth mode.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $mode     'key' | 'oauth' (or a mode added via `smartmcp_connect_auth_modes`).
	 * @return array<string, mixed>
	 */
	public function get_config( string $endpoint, string $mode ): array {
		$restart = array(
			'title' => __( 'Restart Codex', 'smarto-smart-mcp' ),
			'body'  => __( 'Quit and reopen the app, then start a new chat so it loads the Smart MCP tools.', 'smarto-smart-mcp' ),
		);

		if ( 'oauth' === $mode ) {
			return array(
				'steps' => array(
					array(
						'title' => __( 'Add this to config.toml', 'smarto-smart-mcp' ),
						'body'  => __( 'Open the file below in a text editor and add:', 'smarto-smart-mcp' ),
						'code'  => $this->codex_toml( $endpoint, '' ),
					),
					array(
						'title' => __( 'Sign in', 'smarto-smart-mcp' ),
						'body'  => __( 'Run this in a terminal and approve in your browser:', 'smarto-smart-mcp' ),
						'code'  => 'codex mcp login ' . self::SERVER_NAME,
					),
					$restart,
				),
				'paths' => $this->codex_paths(),
			);
		}

		return array(
			'steps' => array(
				array(
					'title' => __( 'Add this to config.toml', 'smarto-smart-mcp' ),
					'body'  => __( 'Open the file below in a text editor and add:', 'smarto-smart-mcp' ),
					'code'  => $this->codex_toml( $endpoint, $this->auth_header( $mode ) ),
				),
				$restart,
			),
			'paths' => $this->codex_paths(),
		);
	}
}
