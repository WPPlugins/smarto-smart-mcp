<?php
/**
 * Claude Code connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Claude Code connects via a shell command (claude mcp add --transport http).
 */
class Client_Claude_Code extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'claude-code';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Claude Code', 'smarto-smart-mcp' );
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
						'body'  => __( 'Run this command in your terminal inside your project directory:', 'smarto-smart-mcp' ),
						'code'  => 'claude mcp add --transport http ' . self::SERVER_NAME . ' ' . $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => 'claude mcp add --transport http ' . self::SERVER_NAME . ' ' . $endpoint . ' --header "Authorization: ' . $header . '"',
			'hint' => __( 'Run in your terminal inside your project directory.', 'smarto-smart-mcp' ),
			'paths' => array(),
			'is_shell' => true,
		);
	}
}
