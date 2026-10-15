<?php
/**
 * Cursor connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Cursor connects via its MCP settings (remote URL) or a one-click
 * deeplink for OAuth.
 */
class Client_Cursor extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'cursor';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Cursor', 'smarto-smart-mcp' );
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
			$deeplink = 'cursor://anysphere.cursor-deeplink/mcp/install?name=' . rawurlencode( self::SERVER_NAME )
				. '&config=' . rawurlencode( base64_encode( (string) wp_json_encode( array( 'url' => $endpoint ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

			return array(
				'kind'     => 'deeplink',
				'deeplink' => $deeplink,
				'cta'      => __( 'One-click install in Cursor', 'smarto-smart-mcp' ),
				'steps'    => array(
					array(
						'title' => __( 'Install in Cursor', 'smarto-smart-mcp' ),
						'body'  => __( 'Click the one-click install button, or add a remote MCP server with this URL:', 'smarto-smart-mcp' ),
						'code'  => $endpoint,
					),
					$this->sign_in_step( true ),
				),
			);
		}

		$header = $this->auth_header( $mode );

		return array(
			'code' => $this->mcp_servers_json( $endpoint, $header ),
			'hint' => __( 'Cursor → Settings → MCP → Add new MCP server → Type: remote.', 'smarto-smart-mcp' ),
			'paths' => array(),
		);
	}
}
