<?php
/**
 * Claude.ai (web) connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Claude.ai connects via its custom connector settings. The plugin's
 * OAuth server supports dynamic client registration with the claude.ai
 * callback, so Claude.ai handles the whole sign-in itself once the
 * connector is added.
 */
class Client_Claude_Ai extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'claude-ai';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Claude.ai (website)', 'smarto-smart-mcp' );
	}

	/**
	 * Claude.ai is a cloud client: only the OAuth flow works.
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
		$connector = 'https://claude.ai/customize/connectors?modal=add-custom-connector'
			. '&connectorName=' . rawurlencode( 'Smart MCP' )
			. '&connectorUrl=' . rawurlencode( $endpoint );

		return array(
			'kind'      => 'connector',
			'connector' => $connector,
			'cta'       => __( 'Add the connector to Claude.ai', 'smarto-smart-mcp' ),
			'hint'      => __( 'Opens claude.ai with the connector pre-filled. Requires a Claude plan that includes custom connectors, and a site Claude can reach over HTTPS.', 'smarto-smart-mcp' ),
			'steps'     => array(
				array(
					'title' => __( 'Add the connector', 'smarto-smart-mcp' ),
					'body'  => __( 'Click the button above. claude.ai opens with the connector pre-filled. Confirm to add it.', 'smarto-smart-mcp' ),
				),
				$this->sign_in_step(),
				array(
					'title' => __( 'Changed your permalinks or site address?', 'smarto-smart-mcp' ),
					'body'  => __( 'A connector keeps the address it was added with. Remove the old Smart MCP connector in Claude, then add it again with the button above.', 'smarto-smart-mcp' ),
				),
			),
		);
	}
}
