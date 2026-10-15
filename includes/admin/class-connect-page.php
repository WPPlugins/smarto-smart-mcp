<?php
/**
 * Connect admin page: connect third-party AI clients to the MCP server.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Admin\Connect\Client_Registry;
use SmartMCP\Settings\Settings;

/**
 * Renders the Connect subpage: a redesigned step wizard that lets an admin
 * connect AI clients (Claude Code, Claude Desktop, Claude.ai, Cursor,
 * VS Code, Codex, …) to the Smart MCP server.
 *
 * The page markup is purely presentational: the same ids, classes, and
 * data attributes are preserved so connect.js keeps the existing behavior.
 */
class Connect_Page {

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = Settings::get_instance()->get_all();
		$endpoint  = esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) );
		$discovery = esc_url_raw( rest_url( 'smart-mcp/v1/.well-known/mcp.json' ) );

		$registry     = new Client_Registry();
		$capabilities = $registry->capabilities( $endpoint );
		$configs      = $registry->configs( $endpoint );
		$clients      = $registry->all();

		$oauth_recommended = is_ssl() || 'local' === wp_get_environment_type();

		$state = array(
			'mcp_enabled'       => (int) ( $settings['mcp_enabled'] ?? 1 ),
			'allow_external'    => (int) ( $settings['allow_external_mcp'] ?? 0 ),
			'oauth_enabled'     => (int) ( $settings['mcp_oauth_enabled'] ?? 0 ),
			'has_key'           => ! empty( $settings['mcp_api_key'] ),
			'has_oauth'         => ! empty( $settings['mcp_oauth_client_id'] ),
			'username'          => wp_get_current_user()->user_login ?? '',
			'oauth_recommended' => $oauth_recommended,
		);

		echo '<div class="wrap">';
		echo '<div class="smcp-connect-page" id="smartmcp-connect-page">';

		$this->render_header( $state );

		echo '<div id="smartmcp-connect-state" data-state="' . esc_attr( wp_json_encode( $state ) ) . '" data-endpoint="' . esc_attr( $endpoint ) . '" data-discovery="' . esc_attr( $discovery ) . '"></div>';
		echo '<div id="smartmcp-connect-configs" data-configs="' . esc_attr( wp_json_encode( $configs ) ) . '"></div>';

		$this->render_step_access( $state );
		( new Mcp_Actor_Section() )->render();

		/**
		 * Fires after the "Account used by AI clients" section, for add-ons
		 * that offer settings for external AI clients.
		 */
		do_action( 'smartmcp_connect_page_sections' );
		$this->render_step_clients( $clients, $capabilities );
		$this->render_step_auth( $oauth_recommended );
		$this->render_step_connect( $endpoint, $discovery );

		echo '</div>';
		echo '</div>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- print_clipboard_script() outputs a static script with esc_js() on all dynamic strings.
		Page_Helpers::print_clipboard_script();
	}

	/**
	 * Modern page header with a live-looking status badge.
	 *
	 * @param array<string, mixed> $state Connect state.
	 */
	private function render_header( array $state ): void {
		$active = ! empty( $state['mcp_enabled'] );

		echo '<header class="smcp-connect-header">';
		echo '<div class="smcp-connect-title-group">';
		echo '<h1>' . esc_html__( 'Connect AI Clients', 'smarto-smart-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Connect third-party AI assistants, IDE extensions, and tools to this site\'s MCP server.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $active is a boolean coerced to a static class name.
		echo '<div class="smcp-connect-status-badge ' . ( $active ? 'is-active' : 'is-off' ) . '">';
		echo '<span class="smcp-connect-status-dot"></span>';
		echo '<span>' . esc_html( $active ? __( 'MCP Server Active', 'smarto-smart-mcp' ) : __( 'MCP Server Off', 'smarto-smart-mcp' ) ) . '</span>';
		echo '</div>';
		echo '</header>';
	}

	/**
	 * Step 1: enable external access.
	 *
	 * @param array<string, mixed> $state Connect state.
	 */
	private function render_step_access( array $state ): void {
		echo '<section class="smcp-connect-step-card">';
		$this->render_step_heading( 1, __( 'Enable external access', 'smarto-smart-mcp' ), __( 'External clients need a few settings enabled. Configure them once here.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-toggle-group">';

		$this->render_toggle(
			'smcp-connect-mcp-enabled',
			__( 'MCP Server', 'smarto-smart-mcp' ),
			__( 'Enable background MCP core server listeners', 'smarto-smart-mcp' ),
			! empty( $state['mcp_enabled'] )
		);

		$this->render_toggle(
			'smcp-connect-external',
			__( 'External access', 'smarto-smart-mcp' ),
			__( 'Allow external MCP clients to request connection', 'smarto-smart-mcp' ),
			! empty( $state['allow_external'] )
		);

		$this->render_toggle(
			'smcp-connect-oauth',
			__( 'OAuth Authentication', 'smarto-smart-mcp' ),
			__( 'Enable OAuth 2.0 authorization endpoints', 'smarto-smart-mcp' ),
			! empty( $state['oauth_enabled'] )
		);

		echo '</div>';

		echo '<div class="smcp-connect-subtab">';
		echo '<div class="smcp-tab-buttons" role="tablist" aria-label="' . esc_attr__( 'Credential to generate', 'smarto-smart-mcp' ) . '">';
		echo '<button type="button" class="smcp-credential-tab smcp-tab-btn is-active" id="smcp-tab-key" role="tab" aria-selected="true" aria-controls="smcp-credential-panel" data-credential="key">' . esc_html__( 'API Key', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="smcp-credential-tab smcp-tab-btn" id="smcp-tab-oauth" role="tab" aria-selected="false" aria-controls="smcp-credential-panel" data-credential="oauth">' . esc_html__( 'OAuth Client', 'smarto-smart-mcp' ) . '</button>';

		/**
		 * Fires after the built-in credential tabs on the Connect page.
		 * Extensions can add a `.smcp-credential-tab` button here.
		 */
		do_action( 'smartmcp_connect_credential_tabs' );
		echo '</div>';

		echo '<div class="smcp-credential-panel" id="smcp-credential-panel" role="tabpanel" aria-labelledby="smcp-tab-key">';

		// API Key pane.
		echo '<div class="smcp-credential-pane" data-pane="key">';
		echo '<div class="smcp-tab-action-box">';
		echo '<button type="button" class="smcp-btn smcp-btn-secondary" id="smcp-connect-gen-key">' . esc_html__( 'Generate MCP API key', 'smarto-smart-mcp' ) . ' <span id="smcp-connect-key-status" class="smcp-status"></span></button>';
		echo '</div>';
		echo wp_kses_post(
			'<div id="smcp-connect-key-box" class="smcp-secret-box hidden"><p><strong>' . esc_html__( 'API Key', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-connect-key-value"></code> ' . Page_Helpers::copy_button_html( 'smcp-connect-key-value' ) . '<p class="description">' . esc_html__( 'Shown once. Copy it now.', 'smarto-smart-mcp' ) . '</p></div>'
		);
		echo '</div>';

		// OAuth pane.
		echo '<div class="smcp-credential-pane" data-pane="oauth" hidden>';
		echo '<div class="smcp-tab-action-box">';
		echo '<button type="button" class="smcp-btn smcp-btn-secondary" id="smcp-connect-gen-oauth">' . esc_html__( 'Generate OAuth Client', 'smarto-smart-mcp' ) . ' <span id="smcp-connect-oauth-status" class="smcp-status"></span></button>';
		echo '</div>';
		echo wp_kses_post(
			'<div id="smcp-connect-oauth-box" class="smcp-secret-box hidden"><p><strong>' . esc_html__( 'Client ID', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-connect-oauth-client"></code> ' . Page_Helpers::copy_button_html( 'smcp-connect-oauth-client' ) . '<p><strong>' . esc_html__( 'Client Secret', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-connect-oauth-secret"></code> ' . Page_Helpers::copy_button_html( 'smcp-connect-oauth-secret' ) . '<p class="description">' . esc_html__( 'Copy these now. The secret will not be shown again.', 'smarto-smart-mcp' ) . '</p></div>'
		);
		echo '</div>';

		/**
		 * Fires after the built-in credential panes on the Connect page.
		 * Extensions can add a matching `.smcp-credential-pane` here.
		 */
		do_action( 'smartmcp_connect_credential_panes' );

		echo '</div>';
		echo '</div>';

		echo '<div class="smcp-connect-save-row">';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" id="smcp-connect-save-access">' . esc_html__( 'Save access settings', 'smarto-smart-mcp' ) . '</button>';
		echo '<span id="smcp-connect-save-status" class="smcp-save-status"></span>';
		echo '</div>';

		echo '</section>';
	}

	/**
	 * Step 2: choose an AI client.
	 *
	 * @param array<string, object> $clients      Client id => client object.
	 * @param array<string, mixed>  $capabilities Per-client capability flags.
	 */
	private function render_step_clients( array $clients, array $capabilities ): void {
		echo '<section class="smcp-connect-step-card">';
		$this->render_step_heading( 2, __( 'Choose your AI client', 'smarto-smart-mcp' ), __( 'Select the AI client or IDE you want to connect to construct custom setups.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-client-grid">';

		foreach ( $clients as $id => $client ) {
			$cap = $capabilities[ $id ];

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cap flags are booleans coerced to 'true'/'false'; $id is esc_attr()'d.
			echo '<button type="button" class="smartmcp-client-tab smcp-client-chip" data-client="' . esc_attr( $id ) . '"'
				. ' data-key-supported="' . ( $cap['key'] ? 'true' : 'false' ) . '"'
				. ' data-oauth-supported="' . ( $cap['oauth'] ? 'true' : 'false' ) . '"'
				. ' aria-pressed="false">';
			echo '<span class="smcp-client-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="4"></rect><path d="M9 12h6M12 9v6"></path></svg></span>';
			echo '<span class="smcp-client-name">' . esc_html( $client->get_label() ) . '</span>';
			echo '</button>';
		}

		echo '</div>';
		echo '<p id="smcp-connect-selected-client" class="smcp-connect-selected-client"></p>';

		echo '</section>';
	}

	/**
	 * Step 3: choose authentication method.
	 *
	 * @param bool $oauth_recommended Whether OAuth is recommended.
	 */
	private function render_step_auth( bool $oauth_recommended ): void {
		$oauth_badge = $oauth_recommended ? ' <span class="smcp-rec-tag">' . esc_html__( 'Recommended', 'smarto-smart-mcp' ) . '</span>' : '';

		echo '<section class="smcp-connect-step-card">';
		$this->render_step_heading( 3, __( 'Choose authentication method', 'smarto-smart-mcp' ), __( 'Choose how your selected client authorizes requests to your WordPress server.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-auth-grid">';

		echo '<button type="button" class="smartmcp-method-card smcp-auth-card" data-method="key" data-transport-available="true" disabled aria-disabled="true">';
		echo '<span class="smcp-auth-header"><span class="smcp-auth-title">' . esc_html__( 'API Key', 'smarto-smart-mcp' ) . '</span><span class="smcp-radio-circle" aria-hidden="true"></span></span>';
		echo '<span class="smcp-auth-desc">' . esc_html__( 'Simplest: paste the Bearer key directly into your client config file.', 'smarto-smart-mcp' ) . '</span>';
		echo '</button>';

		echo '<button type="button" class="smartmcp-method-card smcp-auth-card" data-method="oauth" data-transport-available="true" disabled aria-disabled="true">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $oauth_badge is built from esc_html__() and is a static, trusted string.
		echo '<span class="smcp-auth-header"><span class="smcp-auth-title">' . esc_html__( 'OAuth', 'smarto-smart-mcp' ) . $oauth_badge . '</span><span class="smcp-radio-circle" aria-hidden="true"></span></span>';
		echo '<span class="smcp-auth-desc">' . esc_html__( 'Sign in securely through the browser, no static passwords or keys to copy.', 'smarto-smart-mcp' ) . '</span>';
		echo '</button>';

		/**
		 * Fires after the built-in authentication method cards on the
		 * Connect page. Extensions can add a `.smartmcp-method-card` here.
		 */
		do_action( 'smartmcp_connect_auth_cards' );

		echo '</div>';
		echo '<div id="smcp-connect-no-methods" class="smcp-connect-no-methods" hidden><p></p></div>';

		echo '</section>';
	}

	/**
	 * Step 4: connect the selected client.
	 *
	 * @param string $endpoint  MCP endpoint URL.
	 * @param string $discovery Discovery URL.
	 */
	private function render_step_connect( string $endpoint, string $discovery ): void {
		echo '<section class="smcp-connect-step-card">';
		$this->render_step_heading( 4, __( 'Connect your client', 'smarto-smart-mcp' ), __( 'Follow the quick steps below to pair your client with this server.', 'smarto-smart-mcp' ) );

		echo '<div id="smcp-connect-snippet-box" class="hidden">';

		// OAuth content.
		echo '<div id="smcp-connect-oauth-content" style="display:none;">';
		echo '<div id="smcp-connect-oauth-connector-wrap" style="display:none; margin-bottom:12px;">';
		echo '<a id="smcp-connect-oauth-connector-btn" class="smcp-btn smcp-btn-primary" href="#" target="_blank" rel="noopener">' . esc_html__( 'Add the connector', 'smarto-smart-mcp' ) . '</a>';
		echo '</div>';
		echo '<div id="smcp-connect-oauth-deeplink-wrap" style="display:none; margin-bottom:12px;">';
		echo '<a id="smcp-connect-oauth-deeplink-btn" class="smcp-btn smcp-btn-primary" href="#">' . esc_html__( 'One-click install', 'smarto-smart-mcp' ) . '</a>';
		echo '</div>';
		echo '<div id="smcp-connect-oauth-hint" class="smcp-connect-hint"></div>';
		echo '<div id="smcp-connect-oauth-steps" style="display:none;"><ol class="smcp-connect-steps"></ol></div>';
		echo '<div id="smcp-connect-oauth-manual-btn-wrap" style="display:none;">';
		echo '<hr class="smcp-connect-divider">';
		echo '<button type="button" class="smcp-btn smcp-btn-secondary" id="smcp-connect-oauth-manual-toggle">' . esc_html__( 'Manual configuration', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '<div id="smcp-connect-oauth-manual" style="display:none;"></div>';
		echo '</div>';

		// API key (and extension auth mode) content.
		echo '<div id="smcp-connect-key-config" style="display:none;">';
		echo '<div id="smcp-connect-panel"></div>';
		echo '<p class="smcp-credential-warning hidden" id="smcp-connect-cred-warning">' . esc_html__( 'Warning: this snippet contains a credential that grants access to your site. Do not share it.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '</div>';

		echo '<div class="smcp-url-row-group">';
		$this->render_url_row( __( 'Endpoint', 'smarto-smart-mcp' ), 'smcp-connect-endpoint', $endpoint );
		$this->render_url_row( __( 'Discovery URL', 'smarto-smart-mcp' ), 'smcp-connect-discovery', $discovery );
		echo '</div>';

		echo '</section>';
	}

	/**
	 * Step card heading.
	 *
	 * @param int    $number      Step number.
	 * @param string $title       Step title (may contain safe HTML).
	 * @param string $description Step description.
	 */
	private function render_step_heading( int $number, string $title, string $description ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $number/$title/$description are escaped with esc_html().
		echo '<div class="smcp-connect-step-header">';
		echo '<div class="smcp-connect-step-number">' . esc_html( (string) $number ) . '</div>';
		echo '<div class="smcp-connect-step-title-area">';
		echo '<h2>' . esc_html( $title ) . '</h2>';
		echo '<p>' . esc_html( $description ) . '</p>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Switch-style toggle row.
	 *
	 * @param string $id      Checkbox id.
	 * @param string $label   Toggle label.
	 * @param string $sub     Toggle sub-label.
	 * @param bool   $checked Initial checked state.
	 */
	private function render_toggle( string $id, string $label, string $sub, bool $checked ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $label/$sub are escaped with esc_html(); $id with esc_attr().
		echo '<div class="smcp-toggle-row">';
		echo '<div class="smcp-toggle-info"><span class="smcp-toggle-label">' . esc_html( $label ) . '</span><span class="smcp-toggle-sub">' . esc_html( $sub ) . '</span></div>';
		echo '<label class="smcp-switch">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" value="1" ' . checked( $checked, true, false ) . '>';
		echo '<span class="smcp-slider"></span>';
		echo '</label>';
		echo '</div>';
	}

	/**
	 * URL row with a copy button.
	 *
	 * @param string $label   Row label.
	 * @param string $id      Element id (copy target).
	 * @param string $url     URL value.
	 */
	private function render_url_row( string $label, string $id, string $url ): void {
		echo '<div class="smcp-url-row">';
		echo '<div class="smcp-url-meta"><span class="smcp-url-label">' . esc_html( $label ) . '</span><span class="smcp-url-text" id="' . esc_attr( $id ) . '">' . esc_html( $url ) . '</span></div>';
		echo '<button type="button" class="smcp-copy-sm smartmcp-copy-btn" data-copy-target="' . esc_attr( $id ) . '">' . esc_html__( 'Copy', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
	}
}
