<?php
/**
 * Connect client contract.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * A third-party AI client that can connect to the Smart MCP server.
 * Each implementation describes how that client is configured for each
 * authentication mode: API key (Bearer) and OAuth, plus any mode added
 * through the `smartmcp_connect_auth_modes` filter.
 */
interface Connect_Client_Interface {

	/**
	 * Unique client id (slug used in data attributes and the config blob).
	 */
	public function get_id(): string;

	/**
	 * Human-readable label shown on the client pill.
	 */
	public function get_label(): string;

	/**
	 * Whether this client supports the given auth mode.
	 *
	 * @param string $mode 'key' | 'oauth' (or an extension mode).
	 */
	public function supports( string $mode ): bool;

	/**
	 * Build the configuration for one auth mode.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $mode     'key' | 'oauth' (or an extension mode).
	 * @return array<string, mixed> {
	 *   'code'  => string snippet with __SMARTMCP_*__ credential slots,
	 *   'hint'  => string instruction,
	 *   'paths' => array<string,string> platform => config file path,
	 *   'steps' => array<int, array{title: string, body: string, code?: string}> (OAuth mode),
	 *   'kind'  => string 'code' | 'steps' | 'connector' | 'deeplink' (OAuth),
	 *   'connector' => string URL (optional, Claude.ai prefill),
	 *   'deeplink'  => string URL (optional, Cursor one-click),
	 * }
	 */
	public function get_config( string $endpoint, string $mode ): array;
}
