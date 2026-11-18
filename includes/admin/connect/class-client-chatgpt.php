<?php
/**
 * ChatGPT (web) connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * ChatGPT on the web adds MCP servers as plugins: the admin pastes the
 * server URL and ChatGPT runs the OAuth sign-in itself.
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
		return __( 'ChatGPT (website)', 'smarto-smart-mcp' );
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
		unset( $mode );
		return array(
			'kind'      => 'connector',
			'connector' => 'https://chatgpt.com/plugins',
			'cta'       => __( 'Open ChatGPT plugins', 'smarto-smart-mcp' ),
			'hint'      => __( 'Works on public https:// sites. ChatGPT reaches your site from its own servers, so bot protection on your host or CDN can block it.', 'smarto-smart-mcp' ),
			'steps'     => $this->steps( $endpoint ),
		);
	}

	/**
	 * Setup steps, with a Cloudflare step when the site is behind Cloudflare:
	 * its Bot Fight Mode challenges ChatGPT's servers, which cannot answer.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @return array<int, array<string, string>>
	 */
	private function steps( string $endpoint ): array {
		$steps = array();
		if ( ! empty( $_SERVER['HTTP_CF_RAY'] ) ) {
			$steps[] = array(
				'title' => __( 'Your site is behind Cloudflare', 'smarto-smart-mcp' ),
				'body'  => __( 'Cloudflare Bot Fight Mode blocks ChatGPT, which then says "Some app settings were rejected". Turn it off (Cloudflare > Security > Settings), or keep it on and allow OpenAI\'s ChatGPT addresses with IP Access Rules (see the Cloudflare guide in our docs).', 'smarto-smart-mcp' ),
			);
		}
		return array_merge(
			$steps,
			array(
				array(
					'title' => __( 'Add a custom MCP server', 'smarto-smart-mcp' ),
					'body'  => __( 'On chatgpt.com/plugins, click the + button, then Add custom MCP server. Name it Smart MCP.', 'smarto-smart-mcp' ),
				),
				array(
					'title' => __( 'Paste the server URL', 'smarto-smart-mcp' ),
					'body'  => __( 'Paste this as the Server URL and choose OAuth as the authentication.', 'smarto-smart-mcp' ),
					'code'  => $endpoint,
				),
				array(
					'title' => __( 'Create and install it', 'smarto-smart-mcp' ),
					'body'  => __( 'Confirm the notice, click Create as a plugin, then install the plugin. Your browser opens: log in to WordPress as an administrator and click Approve.', 'smarto-smart-mcp' ),
				),
				array(
					'title' => __( 'Use it in a new chat', 'smarto-smart-mcp' ),
					'body'  => __( 'Start a new chat, type @ and choose Smart MCP. Chats that were already open do not see it.', 'smarto-smart-mcp' ),
				),
				array(
					'title' => __( 'Changed your permalinks or site address?', 'smarto-smart-mcp' ),
					'body'  => __( 'ChatGPT keeps the address the server was added with. Remove the old Smart MCP plugin in ChatGPT, then add it again with the new address above.', 'smarto-smart-mcp' ),
				),
			)
		);
	}
}
