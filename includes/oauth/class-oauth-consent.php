<?php
/**
 * OAuth consent screen.
 *
 * @package SmartMCP
 */

namespace SmartMCP\OAuth;

use SmartMCP\Admin\Assets;
use SmartMCP\Permissions\Connection_Access;

/**
 * Renders the consent page shown during the OAuth authorization-code flow.
 * The admin approves/denies granting a remote client access to the site's
 * MCP tools. The PKCE challenge and redirect URI from the original authorize
 * request are carried as hidden fields.
 *
 * The page is a standalone document (echoed on template_redirect) styled
 * with the same design tokens as the plugin's admin pages.
 */
class OAuth_Consent {

	/**
	 * Friendly names for well-known clients, by redirect host suffix.
	 */
	private const KNOWN_CLIENTS = array(
		'chatgpt.com'   => 'ChatGPT',
		'openai.com'    => 'ChatGPT',
		'claude.ai'     => 'Claude',
		'claude.com'    => 'Claude',
		'anthropic.com' => 'Claude',
	);

	/**
	 * Render the consent page HTML.
	 *
	 * @param string $client_id      Requesting client id.
	 * @param string $approve_url    Action URL for the approve form.
	 * @param string $code_challenge PKCE challenge to carry through.
	 * @param string $redirect_uri   Redirect URI to carry through.
	 * @param string $state          OAuth state to carry through.
	 * @param string $scope          Requested scope to carry through.
	 * @return string HTML.
	 */
	public function render( string $client_id, string $approve_url, string $code_challenge = '', string $redirect_uri = '', string $state = '', string $scope = '' ): string {
		$site     = (string) get_bloginfo( 'name' );
		$admin    = wp_get_current_user();
		$host     = '' !== $redirect_uri ? (string) wp_parse_url( $redirect_uri, PHP_URL_HOST ) : '';
		$client   = $this->client_label( $host );
		$actor_id = \SmartMCP\Mcp\Mcp_Auth::external_actor_user_id( (int) $admin->ID );
		$actor    = $actor_id ? get_userdata( $actor_id ) : false;

		wp_enqueue_style(
			'smart-mcp-oauth-consent',
			SMART_MCP_PLUGIN_URL . 'assets/admin/oauth-consent.css',
			array(),
			Assets::version( 'assets/admin/oauth-consent.css' )
		);

		ob_start();
		wp_print_styles( array( 'smart-mcp-oauth-consent' ) );
		$styles = ob_get_clean();

		$hidden  = '<input type="hidden" name="client_id" value="' . esc_attr( $client_id ) . '">';
		$hidden .= '<input type="hidden" name="code_challenge" value="' . esc_attr( $code_challenge ) . '">';
		$hidden .= '<input type="hidden" name="redirect_uri" value="' . esc_attr( $redirect_uri ) . '">';
		$hidden .= '<input type="hidden" name="state" value="' . esc_attr( $state ) . '">';
		$hidden .= '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';

		$rows = '';
		if ( $admin->exists() ) {
			$rows .= $this->row(
				__( 'Approving as', 'smarto-smart-mcp' ),
				'<span class="smcp-user">' . get_avatar( $admin->ID, 24, '', '', array( 'class' => 'smcp-avatar' ) ) . '<strong>' . esc_html( (string) $admin->display_name ) . '</strong> <span class="smcp-muted">' . esc_html( (string) $admin->user_login ) . '</span></span>'
			);
		}
		if ( $actor ) {
			$roles = implode( ', ', array_map( 'translate_user_role', array_map( 'ucfirst', (array) $actor->roles ) ) );
			$rows .= $this->row(
				__( 'AI works as', 'smarto-smart-mcp' ),
				'<strong>' . esc_html( (string) $actor->display_name ) . '</strong> <span class="smcp-muted">' . esc_html( $roles ) . '</span>'
			);
		}
		if ( '' !== $host ) {
			$rows .= $this->row(
				__( 'Returns to', 'smarto-smart-mcp' ),
				'<strong>' . esc_html( $host ) . '</strong><span class="smcp-chip">' . esc_html( $redirect_uri ) . '</span>'
			);
		}
		if ( '' !== $scope ) {
			$rows .= $this->row( __( 'Requested access', 'smarto-smart-mcp' ), '<span class="smcp-chip">' . esc_html( $scope ) . '</span>' );
		}
		$rows .= $this->row( __( 'Client ID', 'smarto-smart-mcp' ), '<span class="smcp-chip">' . esc_html( $client_id ) . '</span>' );

		$choice   = \SmartMCP\Admin\Mcp_Actor_Section::choice_fieldset();
		$no_actor = $actor || '' !== $choice ? '' : '<div class="smcp-alert">' . esc_html__( 'No WordPress account is set up for AI clients yet, so tools will be refused after you approve. Choose one on Smart MCP > Connections > Permissions > What can AI apps do on this site?', 'smarto-smart-mcp' ) . '</div>';

		$check = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
		$lock  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';

		$allows = '<ul class="smcp-allows">'
			. '<li>' . $check . esc_html__( 'Use this site\'s MCP tools within that account\'s permissions.', 'smarto-smart-mcp' ) . '</li>'
			. '<li>' . $check . esc_html__( 'Every action is recorded in the Audit Log.', 'smarto-smart-mcp' ) . '</li>'
			. '<li>' . $check . esc_html__( 'You can turn off external access at any time on Smart MCP > Connections.', 'smarto-smart-mcp' ) . '</li>'
			. '</ul>';

		if ( '' !== $client ) {
			/* translators: 1: client name such as ChatGPT or Claude, 2: site name. */
			$heading = sprintf( __( 'Connect %1$s to %2$s', 'smarto-smart-mcp' ), $client, $site );
			/* translators: %s: client name such as ChatGPT or Claude. */
			$lead = sprintf( __( '%s is asking to use this site\'s MCP tools. Only approve if you started this connection yourself.', 'smarto-smart-mcp' ), $client );
		} else {
			/* translators: %s: site name. */
			$heading = sprintf( __( 'Connect an MCP client to %s', 'smarto-smart-mcp' ), $site );
			$lead    = __( 'An MCP client is asking to use this site\'s MCP tools. Only approve if you started this connection yourself.', 'smarto-smart-mcp' );
		}

		$initial = '' !== $client ? strtoupper( substr( $client, 0, 1 ) ) : 'AI';

		return '<!DOCTYPE html>
<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>' . esc_html__( 'Authorize MCP client', 'smarto-smart-mcp' ) . ' - ' . esc_html( $site ) . '</title>
' . $styles . '
</head>
<body class="smcp-consent">
<main class="smcp-wrap">
	<div class="smcp-brand"><span class="smcp-brand-mark" aria-hidden="true">' . \SmartMCP\Admin\Connect\App_Logos::svg( 'smart-mcp' ) . '</span><span>' . esc_html__( 'Smart MCP', 'smarto-smart-mcp' ) . '</span></div>
	<div class="smcp-card">
		<div class="smcp-link" aria-hidden="true">
			<span class="smcp-node smcp-node-client">' . esc_html( $initial ) . '</span>
			<span class="smcp-link-line"></span>
			<span class="smcp-node smcp-node-site"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M7 6.5h.01M10 6.5h.01"/></svg></span>
		</div>
		<h1 class="smcp-title">' . esc_html( $heading ) . '</h1>
		<p class="smcp-lead">' . esc_html( $lead ) . '</p>
		' . $no_actor . '
		<dl class="smcp-details">' . $rows . '</dl>
		<div class="smcp-section-label">' . esc_html__( 'Approving lets it', 'smarto-smart-mcp' ) . '</div>
		' . $allows . '
		<form method="post" action="' . esc_url( $approve_url ) . '" class="smcp-form">
			' . $hidden . '
			' . $choice . '
			' . $this->access_fieldset( $client_id, (int) $admin->ID ) . '
			' . wp_nonce_field( 'smartmcp_oauth_consent', '_wpnonce', true, false ) . '
			<div class="smcp-actions">
			<button type="submit" class="smcp-approve">' . esc_html__( 'Approve', 'smarto-smart-mcp' ) . '</button>
			<button type="submit" name="deny" value="1" class="smcp-deny">' . esc_html__( 'Deny', 'smarto-smart-mcp' ) . '</button>
			</div>
		</form>
	</div>
	<p class="smcp-foot">' . $lock . esc_html( sprintf( /* translators: %s: site name. */ __( 'Secured by Smart MCP on %s', 'smarto-smart-mcp' ), $site ) ) . '</p>
</main>
' . $this->access_script() . '
</body>
</html>';
	}

	/**
	 * Save the access chosen on the approval screen for this app and account.
	 * Call only after the nonce and the client id were checked. Full access
	 * stores nothing, so the default applies.
	 *
	 * @param string $client_id OAuth client id.
	 * @param int    $user_id   Approving account.
	 */
	public static function save_posted_access( string $client_id, int $user_id ): void {
		// The account for AI apps, when the page asked for one. A failure leaves it unset;
		// the app is then told why tools are refused.
		\SmartMCP\Admin\Mcp_Actor_Section::apply_posted_choice();

		$level =isset( $_POST['smartmcp_access'] ) ? sanitize_key( wp_unslash( $_POST['smartmcp_access'] ) ) : 'full'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! in_array( $level, Connection_Access::LEVELS, true ) ) {
			$level = 'full';
		}

		// Only the custom level keeps areas, and only areas that exist.
		$areas = array();
		if ( 'custom' === $level && isset( $_POST['smartmcp_areas'] ) && is_array( $_POST['smartmcp_areas'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$known = array_column( Connection_Access::area_list(), null, 'key' );
			foreach ( wp_unslash( $_POST['smartmcp_areas'] ) as $key => $flags ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$key = sanitize_key( (string) $key );
				if ( isset( $known[ $key ] ) && is_array( $flags ) ) {
					$areas[ $key ] = $flags;
				}
			}
		}

		Connection_Access::set( 'oauth:' . $client_id . ':' . $user_id, $level, $areas );
	}

	/**
	 * Access choice block: levels, then the area grid for Custom.
	 */
	private function access_fieldset( string $client_id, int $user_id ): string {
		$saved   = Connection_Access::get( 'oauth:' . $client_id . ':' . $user_id );
		$exists  = 'full' !== $saved['level'] || ! empty( $saved['areas'] );
		$current = $exists ? $saved['level'] : 'full';

		$levels = array(
			'full'   => array( Connection_Access::label( 'full' ), __( 'Every tool that account is allowed to use.', 'smarto-smart-mcp' ) ),
			'read'   => array( Connection_Access::label( 'read' ), __( 'Look at things only. Nothing can be changed.', 'smarto-smart-mcp' ) ),
			'editor' => array( Connection_Access::label( 'editor' ), __( 'Only what a WordPress Editor can do.', 'smarto-smart-mcp' ) ),
			'custom' => array( Connection_Access::label( 'custom' ), __( 'Choose what it can read and change, area by area.', 'smarto-smart-mcp' ) ),
		);

		$out = '<fieldset class="smcp-access"><legend class="smcp-section-label">' . esc_html__( 'Access for this app', 'smarto-smart-mcp' ) . '</legend>';
		if ( $exists ) {
			$out .= '<p class="smcp-access-note smcp-access-existing">' . esc_html__( 'This app already has access on this site. Approving keeps the choice below.', 'smarto-smart-mcp' ) . '</p>';
		}
		foreach ( $levels as $value => $text ) {
			$out .= '<label class="smcp-level"><input type="radio" name="smartmcp_access" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . '>'
				. '<span class="smcp-level-text"><strong>' . esc_html( $text[0] ) . '</strong><span class="smcp-muted">' . esc_html( $text[1] ) . '</span></span></label>';
		}

		$out .= '<div class="smcp-areas" id="smcp-areas"><div class="smcp-areas-bar"><span class="smcp-areas-title">' . esc_html__( 'Areas', 'smarto-smart-mcp' ) . '</span>'
			. '<span class="smcp-areas-tools"><button type="button" class="smcp-link-btn" data-smcp-all="1">' . esc_html__( 'Select all', 'smarto-smart-mcp' ) . '</button>'
			. '<button type="button" class="smcp-link-btn" data-smcp-all="0">' . esc_html__( 'Clear', 'smarto-smart-mcp' ) . '</button></span></div>'
			. '<div class="smcp-area smcp-area-head" aria-hidden="true"><span>' . esc_html__( 'Area', 'smarto-smart-mcp' ) . '</span><span>' . esc_html__( 'Read', 'smarto-smart-mcp' ) . '</span><span>' . esc_html__( 'Write', 'smarto-smart-mcp' ) . '</span></div>';
		foreach ( Connection_Access::area_list() as $area ) {
			$key   = (string) $area['key'];
			$label = (string) $area['label'];
			$flags = 'custom' === $current && isset( $saved['areas'][ $key ] ) ? $saved['areas'][ $key ] : array();
			$out  .= '<div class="smcp-area"><span class="smcp-area-name">' . esc_html( $label ) . '</span>'
				. '<label class="smcp-check"><input type="checkbox" name="smartmcp_areas[' . esc_attr( $key ) . '][read]" value="1"' . checked( ! empty( $flags['read'] ), true, false ) . '><span class="smcp-sr">' . esc_html( sprintf( /* translators: %s: area name. */ __( 'Read %s', 'smarto-smart-mcp' ), $label ) ) . '</span></label>'
				. '<label class="smcp-check"><input type="checkbox" name="smartmcp_areas[' . esc_attr( $key ) . '][write]" value="1"' . checked( ! empty( $flags['write'] ), true, false ) . '><span class="smcp-sr">' . esc_html( sprintf( /* translators: %s: area name. */ __( 'Write %s', 'smarto-smart-mcp' ), $label ) ) . '</span></label></div>';
		}
		$out .= '<p class="smcp-areas-hint" id="smcp-areas-hint" role="status" hidden>' . esc_html__( 'With nothing ticked, this app can use no tools.', 'smarto-smart-mcp' ) . '</p></div>'
			. '<p class="smcp-access-note">' . esc_html__( 'You can change this any time on Smart MCP > Connections.', 'smarto-smart-mcp' ) . '</p></fieldset>';

		return $out;
	}

	/**
	 * Small script: reveal the grid only for Custom and run Select all and Clear.
	 * Without JS the grid stays visible and the buttons stay hidden.
	 */
	private function access_script(): string {
		$js = "(function(){var d=document;d.documentElement.classList.add('smcp-js');"
			. "var f=d.querySelector('.smcp-access');if(!f){return;}"
			. "var g=d.getElementById('smcp-areas');"
			. "function sync(){var r=f.querySelector('input[name=smartmcp_access]:checked');var c=!!r&&r.value==='custom';g.hidden=!c;var h=d.getElementById('smcp-areas-hint');if(h){h.hidden=!(c&&!g.querySelector('input[type=checkbox]:checked'));}}"
			. "f.addEventListener('change',sync);sync();"
			. "f.querySelectorAll('[data-smcp-all]').forEach(function(b){b.addEventListener('click',function(){var on=b.getAttribute('data-smcp-all')==='1';g.querySelectorAll('input[type=checkbox]').forEach(function(c){c.checked=on;});sync();});});"
			. '})();';
		return wp_get_inline_script_tag( $js );
	}

	/**
	 * A friendly client name from the redirect host, or '' when unknown.
	 *
	 * @param string $host Redirect host.
	 */
	/**
	 * Friendly app name for a redirect URI, or an empty string.
	 *
	 * @param string $redirect_uri Redirect URI.
	 */
	public static function label_for_redirect( string $redirect_uri ): string {
		return ( new self() )->client_label( (string) wp_parse_url( $redirect_uri, PHP_URL_HOST ) );
	}

	/**
	 * Friendly app name for a redirect host, or an empty string.
	 *
	 * @param string $host Redirect host.
	 */
	private function client_label( string $host ): string {
		$host = strtolower( $host );
		foreach ( self::KNOWN_CLIENTS as $suffix => $label ) {
			if ( $host === $suffix || str_ends_with( $host, '.' . $suffix ) ) {
				return $label;
			}
		}
		return '';
	}

	/**
	 * One detail row. Values are escaped by the caller.
	 *
	 * @param string $label Label.
	 * @param string $value Escaped HTML value.
	 */
	private function row( string $label, string $value ): string {
		return '<div class="smcp-detail"><dt>' . esc_html( $label ) . '</dt><dd>' . $value . '</dd></div>';
	}
}
