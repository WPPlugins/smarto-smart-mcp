<?php
/**
 * OAuth consent screen.
 *
 * @package SmartMCP
 */

namespace SmartMCP\OAuth;

/**
 * Renders the consent page shown during the OAuth authorization-code flow.
 * The admin approves/denies granting a remote client access to the site's
 * MCP tools. The PKCE challenge and redirect URI from the original authorize
 * request are carried as hidden fields.
 *
 * The page is a standalone document (echoed on template_redirect) styled with
 * the same premium design tokens as the admin pages: black brand band, white
 * card, #2271b1 accent, monospace chips.
 */
class OAuth_Consent {

	/**
	 * Render the consent page HTML.
	 *
	 * @param string $client_id      Requesting client id.
	 * @param string $approve_url    Action URL for the approve form.
	 * @param string $code_challenge PKCE challenge to carry through.
	 * @param string $redirect_uri   Redirect URI to carry through.
	 * @param string $state          OAuth state to carry through.
	 * @return string HTML.
	 */
	public function render( string $client_id, string $approve_url, string $code_challenge = '', string $redirect_uri = '', string $state = '', string $scope = '' ): string {
		$site  = get_bloginfo( 'name' );
		$admin = wp_get_current_user();

		wp_enqueue_style(
			'smart-mcp-oauth-consent',
			SMART_MCP_PLUGIN_URL . 'assets/admin/oauth-consent.css',
			array(),
			SMART_MCP_VERSION
		);

		ob_start();
		wp_print_styles( array( 'smart-mcp-oauth-consent' ) );
		$styles = ob_get_clean();

		$hidden  = '<input type="hidden" name="client_id" value="' . esc_attr( $client_id ) . '">';
		$hidden .= '<input type="hidden" name="code_challenge" value="' . esc_attr( $code_challenge ) . '">';
		$hidden .= '<input type="hidden" name="redirect_uri" value="' . esc_attr( $redirect_uri ) . '">';
		$hidden .= '<input type="hidden" name="state" value="' . esc_attr( $state ) . '">';
		$hidden .= '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';

		$scope_html = '' !== $scope
			? '<p class="smcp-row"><span class="smcp-row-label">' . esc_html__( 'Requested access:', 'smarto-smart-mcp' ) . '</span> <span class="smcp-chip">' . esc_html( $scope ) . '</span></p>'
			: '';

		$redirect_html = '' !== $redirect_uri
			? '<p class="smcp-row"><span class="smcp-row-label">' . esc_html__( 'Redirects to:', 'smarto-smart-mcp' ) . '</span> <span class="smcp-chip">' . esc_html( $redirect_uri ) . '</span></p>'
			: '';

		$admin_html = $admin->exists()
			? '<p class="smcp-row"><span class="smcp-row-label">' . esc_html__( 'Approving as:', 'smarto-smart-mcp' ) . '</span> <strong>' . esc_html( (string) $admin->display_name ) . '</strong> (' . esc_html( (string) $admin->user_login ) . ')</p>'
			: '';

		$scope_content = $scope_html . $redirect_html . $admin_html;

		return '<!DOCTYPE html>
<html lang="' . esc_attr( get_locale() ) . '">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>' . esc_html__( 'Authorize MCP client', 'smarto-smart-mcp' ) . '</title>
' . $styles . '
</head>
<body>
<div class="smcp-band"><div class="smcp-band-inner"><span class="smcp-band-mark">SM</span><span class="smcp-band-name">' . esc_html__( 'Smart MCP', 'smarto-smart-mcp' ) . '</span></div></div>
<div class="smcp-wrap">
	<div class="smcp-card">
		<h1 class="smcp-step-heading"><span class="smcp-step-badge">1</span>' . esc_html__( 'Authorize MCP client', 'smarto-smart-mcp' ) . '</h1>
		<p class="smcp-lead">' . esc_html( sprintf( /* translators: %s: site name. */ __( '%s is requesting access to this site\'s MCP tools.', 'smarto-smart-mcp' ), $site ) ) . '</p>
		<p class="smcp-row"><span class="smcp-row-label">' . esc_html__( 'Site:', 'smarto-smart-mcp' ) . '</span> <strong>' . esc_html( (string) $site ) . '</strong></p>
		<p class="smcp-row"><span class="smcp-row-label">' . esc_html__( 'Client:', 'smarto-smart-mcp' ) . '</span> <span class="smcp-chip">' . esc_html( $client_id ) . '</span></p>
		' . $redirect_html . '
		' . $admin_html . '
		<div class="smcp-note">' . esc_html__( 'Approving grants the client access to the same tools the AI chat can use, subject to the permission engine and audit log.', 'smarto-smart-mcp' ) . '</div>
		<form method="post" action="' . esc_url( $approve_url ) . '" class="smcp-actions">
			' . $hidden . '
			' . wp_nonce_field( 'smartmcp_oauth_consent', '_wpnonce', true, false ) . '
			<button type="submit" class="smcp-approve">' . esc_html__( 'Approve', 'smarto-smart-mcp' ) . '</button>
			<button type="submit" name="deny" value="1" class="smcp-deny">' . esc_html__( 'Deny', 'smarto-smart-mcp' ) . '</button>
		</form>
	</div>
</div>
</body>
</html>';
	}
}
