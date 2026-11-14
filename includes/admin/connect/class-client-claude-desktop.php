<?php
/**
 * Claude Desktop connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Claude Desktop does not connect to remote servers written in
 * claude_desktop_config.json. Remote servers are custom connectors (which
 * accept a fixed request header, so an API key works), or a local bridge
 * started from the config file for sites the internet cannot reach.
 */
class Client_Claude_Desktop extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'claude-desktop';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Claude Desktop', 'smarto-smart-mcp' );
	}

	/**
	 * Config for one auth mode.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $mode     'key' | 'oauth' (or a mode added via `smartmcp_connect_auth_modes`).
	 * @return array<string, mixed>
	 */
	public function get_config( string $endpoint, string $mode ): array {
		$open = array(
			'title' => __( 'Open connectors', 'smarto-smart-mcp' ),
			'body'  => __( 'In Claude Desktop, open Customize > Connectors, click + Add, then Add custom connector.', 'smarto-smart-mcp' ),
		);
		$url  = array(
			'title' => __( 'Paste the server URL', 'smarto-smart-mcp' ),
			'body'  => __( 'Name it Smart MCP, paste this URL and click Continue.', 'smarto-smart-mcp' ),
			'code'  => $endpoint,
		);
		$chat = array(
			'title' => __( 'Start a new chat', 'smarto-smart-mcp' ),
			'body'  => __( 'Smart MCP tools load in new chats. Turn Smart MCP on in the chat tools menu if it is off.', 'smarto-smart-mcp' ),
		);

		if ( 'oauth' === $mode ) {
			return array(
				'kind'  => 'steps',
				'hint'  => __( 'Works on public https:// sites. Claude reaches your site from its own servers.', 'smarto-smart-mcp' ),
				'steps' => array(
					$open,
					$url,
					array(
						'title' => __( 'Sign in', 'smarto-smart-mcp' ),
						'body'  => __( 'Under Authentication keep "Sign in now" and the suggested OAuth client, then click Add. Your browser opens: log in to WordPress as an administrator and click Approve.', 'smarto-smart-mcp' ),
					),
					$chat,
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'hint'         => __( 'Works on public https:// sites. Claude reaches your site from its own servers.', 'smarto-smart-mcp' ),
			'steps'        => array(
				$open,
				$url,
				array(
					'title' => __( 'Add the key as a request header', 'smarto-smart-mcp' ),
					'body'  => __( 'Under Authentication choose "No sign in". Under Request headers, add the name Authorization with this value, then click Add. If your Claude Desktop has no Request headers field, use the config file method below or the message above.', 'smarto-smart-mcp' ),
					'code'  => $header,
				),
				$chat,
			),
			'alternatives' => array(
				array(
					'title' => __( 'Local or private site: use the config file (needs Node.js)', 'smarto-smart-mcp' ),
					'steps' => array(
						array(
							'title' => __( 'Open the config file', 'smarto-smart-mcp' ),
							'body'  => __( 'In Claude Desktop, open Settings > Developer > Edit config.', 'smarto-smart-mcp' ),
						),
						array(
							'title' => __( 'Add this server', 'smarto-smart-mcp' ),
							'body'  => __( 'Paste this into the file. If it already has "mcpServers", add only the "smart-mcp" part inside it.', 'smarto-smart-mcp' ),
							'code'  => (string) wp_json_encode(
								array(
									'mcpServers' => array(
										self::SERVER_NAME => array(
											'command' => 'npx',
											'args'    => array( '-y', 'mcp-remote', $endpoint, '--header', 'Authorization: ' . $header ),
										),
									),
								),
								JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
							),
						),
						array(
							'title' => __( 'Quit and reopen Claude Desktop', 'smarto-smart-mcp' ),
							'body'  => __( 'Quit it fully (also from the system tray), open it again and start a new chat.', 'smarto-smart-mcp' ),
						),
					),
					'paths' => array(
						'macOS'   => '~/Library/Application Support/Claude/claude_desktop_config.json',
						'Windows' => '%APPDATA%\\Claude\\claude_desktop_config.json',
					),
				),
			),
		);
	}
}
