<?php
/**
 * Abstract connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Shared helpers for per-client config builders: JSON envelopes, the
 * standard "sign in" OAuth step, and slot placeholders the page JS fills.
 */
abstract class Abstract_Client implements Connect_Client_Interface {

	/**
	 * Server name used in snippets.
	 */
	protected const SERVER_NAME = 'smart-mcp';

	/**
	 * Build the standard mcpServers JSON envelope used by most clients.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $header   Authorization header value (see auth_header()).
	 * @return string JSON.
	 */
	protected function mcp_servers_json( string $endpoint, string $header ): string {
		return wp_json_encode(
			array(
				'mcpServers' => array(
					self::SERVER_NAME => array(
						'url'     => $endpoint,
						'headers' => array( 'Authorization' => $header ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * VS Code / Copilot use a "servers" envelope inside .vscode/mcp.json.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $header   Authorization header value.
	 * @return string JSON.
	 */
	protected function vscode_servers_json( string $endpoint, string $header ): string {
		return wp_json_encode(
			array(
				'servers' => array(
					self::SERVER_NAME => array(
						'type'    => 'http',
						'url'     => $endpoint,
						'headers' => array( 'Authorization' => $header ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Zed uses a "context_servers" envelope in settings.json.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $header   Authorization header value.
	 * @return string JSON.
	 */
	protected function zed_servers_json( string $endpoint, string $header ): string {
		return wp_json_encode(
			array(
				'context_servers' => array(
					self::SERVER_NAME => array(
						'type'     => 'http',
						'url'      => $endpoint,
						'headers'  => array( 'Authorization' => $header ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * OpenCode uses an "mcp" envelope in opencode.json.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $header   Authorization header value.
	 * @return string JSON.
	 */
	protected function opencode_servers_json( string $endpoint, string $header ): string {
		return wp_json_encode(
			array(
				'mcp' => array(
					self::SERVER_NAME => array(
						'type'    => 'http',
						'url'     => $endpoint,
						'headers' => array( 'Authorization' => $header ),
						'enabled' => true,
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * The standard final OAuth step: "Sign in" or "Restart and sign in".
	 *
	 * @param bool $restart Whether the client needs a restart before sign-in.
	 * @return array{title: string, body: string}
	 */
	/**
	 * Codex config.toml entry for a remote server.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $header   Authorization header value, or '' for OAuth.
	 */
	protected function codex_toml( string $endpoint, string $header ): string {
		$toml = '[mcp_servers.' . self::SERVER_NAME . "]\nurl = \"" . $endpoint . "\"\n";
		if ( '' !== $header ) {
			$toml .= 'http_headers = { "Authorization" = "' . $header . "\" }\n";
		}
		return $toml;
	}

	/**
	 * Where Codex keeps config.toml.
	 *
	 * @return array<string, string>
	 */
	protected function codex_paths(): array {
		return array(
			'macOS / Linux' => '~/.codex/config.toml',
			'Windows'       => '%USERPROFILE%\\.codex\\config.toml',
		);
	}

	protected function sign_in_step( bool $restart = false ): array {
		if ( $restart ) {
			return array(
				'title' => __( 'Restart and sign in', 'smarto-smart-mcp' ),
				'body'  => __( 'Restart your AI client so it loads the server. On the next start your browser opens to sign in and authorize. Approve to finish.', 'smarto-smart-mcp' ),
			);
		}

		return array(
			'title' => __( 'Sign in', 'smarto-smart-mcp' ),
			'body'  => __( 'The next time your AI client connects, your browser opens so you can authorize it. Approve to finish connecting.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Authorization header for a non-OAuth auth mode.
	 *
	 * The free plugin ships the Bearer API key only. Extensions that add an
	 * auth mode through `smartmcp_connect_auth_modes` supply its header
	 * (with a `__SMARTMCP_*__` slot their page JS fills) via this filter.
	 *
	 * @param string $mode Auth mode.
	 * @return string
	 */
	protected function auth_header( string $mode ): string {
		/**
		 * Filters the Authorization header used in a client config snippet.
		 *
		 * @param string $header Header value.
		 * @param string $mode   Auth mode.
		 * @param string $client Client id.
		 */
		return (string) apply_filters( 'smartmcp_connect_auth_header', 'Bearer __SMARTMCP_KEY__', $mode, $this->get_id() );
	}

	/**
	 * Default capability matrix: every client supports the API key and
	 * OAuth, plus any mode an extension adds via `smartmcp_connect_auth_modes`.
	 *
	 * @param string $mode Auth mode.
	 * @return bool
	 */
	public function supports( string $mode ): bool {
		return in_array( $mode, Client_Registry::auth_modes(), true );
	}
}
