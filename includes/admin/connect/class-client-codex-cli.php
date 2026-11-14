<?php
/**
 * Codex CLI connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Codex CLI connects via `codex mcp add` plus `codex mcp login` for OAuth.
 */
class Client_Codex_Cli extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'codex-cli';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Codex CLI', 'smarto-smart-mcp' );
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
						'title' => __( 'Add the server', 'smarto-smart-mcp' ),
						'body'  => __( 'Run this command:', 'smarto-smart-mcp' ),
						'code'  => 'codex mcp add ' . self::SERVER_NAME . ' --url ' . $endpoint,
					),
					array(
						'title' => __( 'Sign in with OAuth', 'smarto-smart-mcp' ),
						'body'  => __( 'Run this command and approve the authorization request in your browser.', 'smarto-smart-mcp' ),
						'code'  => 'codex mcp login ' . self::SERVER_NAME,
					),
				),
			);
		}

		return array(
			'steps' => array(
				array(
					'title' => __( 'Add this to config.toml', 'smarto-smart-mcp' ),
					'body'  => __( 'Open the file below in a text editor and add:', 'smarto-smart-mcp' ),
					'code'  => $this->codex_toml( $endpoint, $this->auth_header( $mode ) ),
				),
				array(
					'title' => __( 'Start Codex again', 'smarto-smart-mcp' ),
					'body'  => __( 'Open a new Codex session so it loads the Smart MCP tools.', 'smarto-smart-mcp' ),
				),
			),
			'paths' => $this->codex_paths(),
		);
	}
}
