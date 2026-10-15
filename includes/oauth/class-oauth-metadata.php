<?php
/**
 * OAuth metadata documents.
 *
 * @package SmartMCP
 */

namespace SmartMCP\OAuth;

use SmartMCP\Settings\Settings;

/**
 * Builds the RFC 9728 protected-resource metadata and RFC 8414
 * authorization-server metadata documents that MCP clients (Claude)
 * read to discover the OAuth endpoints. Served at:
 *
 * - /.well-known/oauth-protected-resource/<mcp-path>
 * - /.well-known/oauth-protected-resource
 * - /.well-known/oauth-authorization-server
 * - /.well-known/oauth-authorization-server/<issuer-path>
 */
class OAuth_Metadata {

	/**
	 * Whether OAuth is enabled.
	 */
	public function is_enabled(): bool {
		return ( new OAuth_Manager() )->is_enabled();
	}

	/**
	 * Protected resource metadata (RFC 9728). The `resource` must match
	 * the MCP server URL exactly; `authorization_servers` lists the
	 * issuer.
	 *
	 * @param string $mcp_url The exact MCP endpoint URL.
	 * @return array<string, mixed>
	 */
	public function protected_resource( string $mcp_url ): array {
		return array(
			'resource'              => $mcp_url,
			'authorization_servers' => array(
				$this->issuer_url(),
			),
			'scopes_supported'      => array( 'offline_access' ),
		);
	}

	/**
	 * Authorization server metadata (RFC 8414 / OIDC discovery).
	 *
	 * @return array<string, mixed>
	 */
	public function authorization_server(): array {
		$base = untrailingslashit( rest_url( 'smart-mcp/v1/oauth' ) );

		return array(
			'issuer'                                => $this->issuer_url(),
			'authorization_endpoint'                => esc_url_raw( rest_url( 'smart-mcp/v1/oauth/authorize' ) ),
			'token_endpoint'                        => esc_url_raw( rest_url( 'smart-mcp/v1/oauth/token' ) ),
			'revocation_endpoint'                   => esc_url_raw( rest_url( 'smart-mcp/v1/oauth/revoke' ) ),
			'registration_endpoint'                 => esc_url_raw( rest_url( 'smart-mcp/v1/oauth/register' ) ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'scopes_supported'                      => array( 'offline_access' ),
			'base'                                  => $base,
		);
	}

	/**
	 * The OAuth issuer URL (host root, so Claude can resolve the auth
	 * server metadata at /.well-known/oauth-authorization-server).
	 *
	 * @return string
	 */
	public function issuer_url(): string {
		$settings = Settings::get_instance();
		$issuer   = (string) $settings->get( 'mcp_oauth_issuer', '' );

		if ( '' !== $issuer ) {
			return esc_url_raw( $issuer );
		}

		return esc_url_raw( home_url( '/' ) );
	}
}
