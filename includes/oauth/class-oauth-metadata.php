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
 * - /.well-known/openid-configuration/<issuer-path>
 * - /<issuer-path>/.well-known/openid-configuration
 */
class OAuth_Metadata {

	/**
	 * Issuer path used when another plugin on the site also offers
	 * browser sign-in and owns the root well-known documents.
	 */
	public const ISSUER_PATH = 'smart-mcp';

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
	 * @param string $issuer Issuer the document was requested for (empty: the current issuer).
	 * @return array<string, mixed>
	 */
	public function authorization_server( string $issuer = '' ): array {
		$base = untrailingslashit( rest_url( 'smart-mcp/v1/oauth' ) );

		$document = array(
			'issuer'                                => '' !== $issuer ? $issuer : $this->issuer_url(),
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

		// Apps can only register themselves while that is allowed.
		if ( ! OAuth_Manager::dcr_enabled() ) {
			unset( $document['registration_endpoint'] );
		}

		return $document;
	}

	/**
	 * Whether another plugin on the site also offers browser sign-in, so
	 * Smart MCP uses its own issuer path and leaves the root documents alone.
	 */
	public function shares_site(): bool {
		return 1 === (int) Settings::get_instance()->get( 'mcp_oauth_shared_site', 0 );
	}

	/**
	 * The OAuth issuer URL. The host root by default, so existing
	 * connections keep their issuer; the path issuer when the site is shared.
	 *
	 * @return string
	 */
	public function issuer_url(): string {
		$settings = Settings::get_instance();
		$issuer   = (string) $settings->get( 'mcp_oauth_issuer', '' );

		if ( '' !== $issuer ) {
			return esc_url_raw( $issuer );
		}

		return $this->shares_site() ? $this->path_issuer_url() : esc_url_raw( home_url( '/' ) );
	}

	/**
	 * The issuer with Smart MCP's own path (https://site/smart-mcp).
	 */
	public function path_issuer_url(): string {
		return esc_url_raw( home_url( '/' . self::ISSUER_PATH ) );
	}
}
