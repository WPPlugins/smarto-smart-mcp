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
						'body'  => __( 'Run this command in any terminal, then type /mcp in Claude Code to sign in:', 'smarto-smart-mcp' ),
						'code'  => 'claude mcp add --transport http --scope user ' . self::SERVER_NAME . ' ' . $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'steps' => array(
				array(
					'title' => __( 'Run this command', 'smarto-smart-mcp' ),
					'body'  => __( 'In any terminal. --scope user makes Smart MCP work in all your projects.', 'smarto-smart-mcp' ),
					'code'  => 'claude mcp add --transport http --scope user ' . self::SERVER_NAME . ' ' . $endpoint . ' --header "Authorization: ' . $header . '"',
				),
				array(
					'title' => __( 'Start a new session', 'smarto-smart-mcp' ),
					'body'  => __( 'Sessions that were already running do not see new tools. Type /mcp to check that smart-mcp is connected.', 'smarto-smart-mcp' ),
				),
			),
		);
	}
}
