<?php
/**
 * Connect admin page: connect AI apps to the MCP server.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Admin\Connect\Client_Registry;
use SmartMCP\Mcp\Mcp_Keys;
use SmartMCP\Mcp\Mcp_Tool_Sync;
use SmartMCP\Settings\Settings;

/**
 * One question at a time: which app, set it up (with the method that works
 * best for that app already chosen), then a live check that the app reached
 * the site. connect.js drives the steps; this class renders the frame and
 * the data.
 *
 * Extensions keep their hooks: credential tabs and panes, method cards and
 * page sections still render, and window.smartMcpConnect keeps its API.
 */
class Connect_Page {

	/**
	 * Per app: group (chat or code), shown first, recommended method and
	 * whether the app can add the server itself from a pasted message.
	 * Apps that are not listed are coding tools with the API key.
	 */
	private const APPS = array(
		'claude-desktop' => array( 'chat', true, 'key', true ),
		'codex'          => array( 'chat', true, 'key', true ),
		'claude-ai'      => array( 'chat', true, 'oauth', false ),
		'chatgpt'        => array( 'chat', true, 'oauth', false ),
		'claude-code'    => array( 'code', true, 'key', true ),
		'cursor'         => array( 'code', true, 'key', true ),
		'vscode'         => array( 'code', false, 'key', true ),
		'github-copilot' => array( 'code', false, 'key', true ),
		'codex-cli'      => array( 'code', false, 'key', true ),
		'windsurf'       => array( 'code', false, 'key', true ),
		'antigravity'    => array( 'code', false, 'key', true ),
		'antigravity-cli' => array( 'code', false, 'key', true ),
		'cline'          => array( 'code', false, 'key', true ),
		'roo'            => array( 'code', false, 'key', true ),
		'kilo-code'      => array( 'code', false, 'key', true ),
		'opencode'       => array( 'code', false, 'key', true ),
		'amazon-q'       => array( 'code', false, 'key', true ),
		'zed'            => array( 'code', false, 'key', false ),
		'custom'         => array( 'other', true, 'key', false ),
	);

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

		$registry = new Client_Registry();
		$configs  = $registry->configs( $endpoint );
		$apps     = $this->apps( $registry->all(), $configs );

		$state = array(
			'mcp_enabled'    => (int) ( $settings['mcp_enabled'] ?? 1 ),
			'allow_external' => (int) ( $settings['allow_external_mcp'] ?? 0 ),
			'oauth_enabled'  => (int) ( $settings['mcp_oauth_enabled'] ?? 0 ),
			'oauth_shared'   => (int) ( $settings['mcp_oauth_shared_site'] ?? 0 ),
			'has_key'        => Mcp_Keys::exists(),
			'has_oauth'      => ! empty( $settings['mcp_oauth_client_id'] ),
			'username'       => wp_get_current_user()->user_login ?? '',
		);

		echo '<div class="wrap">';
		echo '<div class="smcp-connect-page smcp-cx" id="smartmcp-connect-page">';
		echo '<hr class="wp-header-end">';

		echo '<div id="smartmcp-connect-state" hidden'
			. ' data-state="' . esc_attr( (string) wp_json_encode( $state ) ) . '"'
			. ' data-endpoint="' . esc_attr( $endpoint ) . '"'
			. ' data-discovery="' . esc_attr( $discovery ) . '"'
			. ' data-apps="' . esc_attr( (string) wp_json_encode( $apps ) ) . '"'
			. ' data-text="' . esc_attr( (string) wp_json_encode( $this->text() ) ) . '"></div>';
		echo '<div id="smartmcp-connect-configs" hidden data-configs="' . esc_attr( (string) wp_json_encode( $configs ) ) . '"></div>';

		// Full width: the server switch and site check stay in view on the left,
		// the steps and the settings for AI clients take the main column.
		echo '<div class="smcp-cx-shell">';
		echo '<aside class="smcp-cx-rail" aria-label="' . esc_attr__( 'Server and site check', 'smarto-smart-mcp' ) . '">';
		$this->render_power( ! empty( $state['mcp_enabled'] ) );
		echo '<section class="smcp-cx-ready" id="smcp-cx-ready" aria-live="polite"><p class="smcp-cx-muted">' . esc_html__( 'Checking your site…', 'smarto-smart-mcp' ) . '</p></section>';
		echo '</aside>';

		echo '<div class="smcp-cx-main">';

		// Three tabs keep the page short: setting up an app, what apps may do, and the rest.
		$tabs = array(
			'connect'     => __( 'Connect an app', 'smarto-smart-mcp' ),
			'apps'        => __( 'Connected apps', 'smarto-smart-mcp' ),
			'permissions' => __( 'Permissions', 'smarto-smart-mcp' ),
			'more'        => __( 'More settings', 'smarto-smart-mcp' ),
		);
		echo '<div class="smcp-cx-tabs" role="tablist" aria-label="' . esc_attr__( 'Connect sections', 'smarto-smart-mcp' ) . '">';
		foreach ( $tabs as $id => $label ) {
			$first = 'connect' === $id;
			echo '<button type="button" role="tab" class="smcp-cx-tab" id="smcp-cx-tab-' . esc_attr( $id ) . '" aria-controls="smcp-cx-panel-' . esc_attr( $id ) . '" aria-selected="' . ( $first ? 'true' : 'false' ) . '"' . ( $first ? '' : ' tabindex="-1"' ) . '>' . esc_html( $label ) . '</button>';
		}
		echo '</div>';

		echo '<div class="smcp-cx-panel" role="tabpanel" id="smcp-cx-panel-connect" aria-labelledby="smcp-cx-tab-connect">';
		if ( Mcp_Tool_Sync::any_stale() ) {
			echo '<div class="smcp-cx-note smcp-cx-reload" role="status"><p><strong>' . esc_html__( 'Reconnect your AI apps to load the new tools', 'smarto-smart-mcp' ) . '</strong></p>'
				. '<p>' . esc_html__( 'Smart MCP was updated or its tool settings changed after an AI app loaded its tool list, and apps keep the list they loaded first. In each app, reconnect Smart MCP (in Claude Desktop, quit and reopen it), then start a new chat. This note goes away once the app loads the new list.', 'smarto-smart-mcp' ) . '</p></div>';
		}
		echo '<div class="smcp-cx-wizard">';
		$this->render_step_app( $apps );
		$this->render_step_setup();
		$this->render_step_check();
		echo '</div>';
		echo '</div>'; // Connect panel.

		echo '<div class="smcp-cx-panel" role="tabpanel" id="smcp-cx-panel-apps" aria-labelledby="smcp-cx-tab-apps" hidden>';
		$this->render_apps_list();
		echo '</div>';

		echo '<div class="smcp-cx-panel" role="tabpanel" id="smcp-cx-panel-permissions" aria-labelledby="smcp-cx-tab-permissions" hidden>';
		( new Mcp_Actor_Section() )->render();

		/**
		 * Fires after "What can AI apps do on this site?" on the Permissions
		 * tab, for add-ons that offer settings for external AI clients.
		 */
		do_action( 'smartmcp_connect_page_sections' );
		echo '</div>';

		echo '<div class="smcp-cx-panel" role="tabpanel" id="smcp-cx-panel-more" aria-labelledby="smcp-cx-tab-more" hidden>';
		/**
		 * Fires on the More settings tab of the Connect page, for add-on
		 * settings that most sites do not need (for example Cloudflare).
		 */
		do_action( 'smartmcp_connect_page_more' );
		$this->render_advanced( $state );
		echo '</div>';
		echo '</div>'; // .smcp-cx-main
		echo '</div>'; // .smcp-cx-shell

		echo '</div>';
		echo '</div>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- print_clipboard_script() outputs a static script with esc_js() on all dynamic strings.
		Page_Helpers::print_clipboard_script();
	}

	/**
	 * App list for the script.
	 *
	 * @param array<string, object>               $clients Client id => client.
	 * @param array<string, array<string, mixed>> $configs Configs per client and mode.
	 * @return array<int, array<string, mixed>>
	 */
	private function apps( array $clients, array $configs ): array {
		$out = array();
		foreach ( $clients as $id => $client ) {
			$meta  = self::APPS[ $id ] ?? array( 'code', false, 'key', false );
			$modes = array_keys( array_filter( (array) ( $configs[ $id ] ?? array() ) ) );
			if ( ! $modes ) {
				continue;
			}
			$out[] = array(
				'id'        => (string) $id,
				'label'     => (string) $client->get_label(),
				'group'     => $meta[0],
				'popular'   => $meta[1],
				'recommend' => in_array( $meta[2], $modes, true ) ? $meta[2] : $modes[0],
				'prompt'    => $meta[3] && in_array( 'key', $modes, true ),
				'modes'     => $modes,
			);
		}
		return $out;
	}

	/**
	 * Step 1: which app.
	 *
	 * @param array<int, array<string, mixed>> $apps Apps.
	 */
	private function render_step_app( array $apps ): void {
		echo '<section class="smcp-cx-step" id="smcp-cx-step-app">';
		$this->render_step_title( 1, __( 'Which app do you use?', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-cx-step-body">';

		$groups = array(
			'chat'  => __( 'Chat apps', 'smarto-smart-mcp' ),
			'code'  => __( 'Coding tools', 'smarto-smart-mcp' ),
			'other' => __( 'Your own agent', 'smarto-smart-mcp' ),
		);
		foreach ( $groups as $group => $label ) {
			$popular = array_filter( $apps, static fn ( $app ) => $group === $app['group'] && $app['popular'] );
			if ( ! $popular ) {
				continue;
			}
			echo '<p class="smcp-cx-group">' . esc_html( $label ) . '</p>';
			echo '<div class="smcp-cx-apps">';
			foreach ( $popular as $app ) {
				$this->render_app_button( $app, true );
			}
			echo '</div>';
		}

		$more = array_filter( $apps, static fn ( $app ) => ! $app['popular'] );
		if ( $more ) {
			echo '<details class="smcp-cx-more" id="smcp-cx-more">';
			/* translators: %d: number of apps. */
			echo '<summary>' . esc_html( sprintf( _n( '%d more app', '%d more apps', count( $more ), 'smarto-smart-mcp' ), count( $more ) ) ) . '</summary>';
			echo '<label class="screen-reader-text" for="smcp-cx-search">' . esc_html__( 'Search apps', 'smarto-smart-mcp' ) . '</label>';
			echo '<input type="search" id="smcp-cx-search" class="smcp-cx-search" placeholder="' . esc_attr__( 'Search apps', 'smarto-smart-mcp' ) . '">';
			echo '<div class="smcp-cx-apps smcp-cx-apps-small">';
			foreach ( $more as $app ) {
				$this->render_app_button( $app, false );
			}
			echo '</div>';
			echo '</details>';
		}

		echo '</div>';
		echo '<div class="smcp-cx-summary" hidden></div>';
		echo '</section>';
	}

	/**
	 * One app button.
	 *
	 * @param array<string, mixed> $app   App.
	 * @param bool                 $large Big card with a description.
	 */
	private function render_app_button( array $app, bool $large ): void {
		$label = (string) $app['label'];
		// Two letters and a soft colour per app, so apps that share a first letter look different.
		$words   = preg_split( '/\s+/', trim( (string) preg_replace( '/\(.*?\)|[^a-z\s]/i', ' ', $label ) ) );
		$initial = strtoupper( isset( $words[1] ) ? $words[0][0] . $words[1][0] : substr( $words[0], 0, 2 ) );
		$tone    = abs( crc32( (string) $app['id'] ) ) % 6;
		$hint    = 'oauth' === $app['recommend'] ? __( 'Sign in through the browser', 'smarto-smart-mcp' ) : ( $app['prompt'] ? __( 'Paste one message into the app', 'smarto-smart-mcp' ) : __( 'With an API key', 'smarto-smart-mcp' ) );

		echo '<button type="button" class="smartmcp-client-tab smcp-cx-app' . ( $large ? '' : ' is-small' ) . '" data-client="' . esc_attr( (string) $app['id'] ) . '" data-search="' . esc_attr( strtolower( $label ) ) . '" aria-pressed="false">';
		echo '<span class="smcp-cx-app-icon is-tone-' . esc_attr( (string) $tone ) . '" aria-hidden="true">' . esc_html( $initial ) . '</span>';
		echo '<span class="smcp-cx-app-text"><span class="smcp-cx-app-name">' . esc_html( $label ) . '</span>';
		if ( $large ) {
			echo '<span class="smcp-cx-app-hint">' . esc_html( $hint ) . '</span>';
		}
		echo '</span></button>';
	}

	/**
	 * Step 2: set it up. Filled by connect.js for the chosen app.
	 */
	private function render_step_setup(): void {
		echo '<section class="smcp-cx-step is-locked" id="smcp-cx-step-setup">';
		$this->render_step_title( 2, __( 'Set it up', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-cx-step-body">';
		echo '<p class="smcp-cx-muted smcp-cx-wait">' . esc_html__( 'Choose your app first.', 'smarto-smart-mcp' ) . '</p>';
		echo '<div id="smcp-cx-method"></div>';
		echo '<div id="smcp-cx-credential"></div>';

		// Credential panes from extensions (for example an application password).
		echo '<div id="smcp-cx-ext-panes" hidden>';
		/**
		 * Fires after the built-in credential panes on the Connect page.
		 * Extensions can add a matching `.smcp-credential-pane` here.
		 */
		do_action( 'smartmcp_connect_credential_panes' );
		echo '</div>';

		echo '<div id="smcp-cx-guide"></div>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Step 3: live check.
	 */
	private function render_step_check(): void {
		echo '<section class="smcp-cx-step is-locked" id="smcp-cx-step-check">';
		$this->render_step_title( 3, __( 'Check that it works', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-cx-step-body"><div id="smcp-cx-check" aria-live="polite"><p class="smcp-cx-muted">' . esc_html__( 'After setup, this shows when your app reaches your site.', 'smarto-smart-mcp' ) . '</p></div></div>';
		echo '</section>';
	}

	/**
	 * Keys per app and recent connections.
	 */
	private function render_apps_list(): void {
		echo '<section class="smcp-cx-card" id="smcp-cx-connected">';
		echo '<h2>' . esc_html__( 'Connected apps', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="smcp-cx-muted">' . esc_html__( 'Every app that can reach this site, grouped by app. An app can have more than one connection, for example a key on each computer. Removing a connection disconnects only that one.', 'smarto-smart-mcp' ) . '</p>';
		echo '<div id="smcp-cx-keys"><p class="smcp-cx-muted">' . esc_html__( 'Loading…', 'smarto-smart-mcp' ) . '</p></div>';
		echo '<h3>' . esc_html__( 'Recent connections', 'smarto-smart-mcp' ) . '</h3>';
		echo '<div id="smcp-cx-recent"><p class="smcp-cx-muted">' . esc_html__( 'Loading…', 'smarto-smart-mcp' ) . '</p></div>';
		echo '</section>';
	}

	/**
	 * The MCP server master switch, always in view at the top.
	 *
	 * @param bool $on Server on.
	 */
	private function render_power( bool $on ): void {
		echo '<section class="smcp-cx-power ' . ( $on ? 'is-on' : 'is-off' ) . '" id="smcp-cx-power">';
		echo '<span class="smcp-cx-power-dot" aria-hidden="true"></span>';
		echo '<div class="smcp-cx-power-text">';
		echo '<label class="smcp-cx-power-title" for="smcp-connect-mcp-enabled">' . esc_html__( 'MCP server', 'smarto-smart-mcp' ) . '</label>';
		echo '<span class="smcp-cx-power-status" id="smcp-cx-power-status">' . esc_html( $on ? __( 'On. AI apps can connect.', 'smarto-smart-mcp' ) : __( 'Off. No AI app can connect until you turn it back on.', 'smarto-smart-mcp' ) ) . '</span>';
		echo '</div>';
		echo '<span class="smcp-cx-power-save" id="smcp-cx-power-save" aria-live="polite"></span>';
		echo '<label class="smcp-switch">';
		echo '<input type="checkbox" id="smcp-connect-mcp-enabled" value="1" aria-describedby="smcp-cx-power-status" ' . checked( $on, true, false ) . '>';
		echo '<span class="smcp-slider" aria-hidden="true"></span>';
		echo '</label>';
		echo '</section>';
	}

	/**
	 * Advanced settings: access switches, the fixed OAuth client and
	 * extension hooks.
	 *
	 * @param array<string, mixed> $state Connect state.
	 */
	private function render_advanced( array $state ): void {
		echo '<section class="smcp-cx-card smcp-cx-advanced" id="smcp-cx-advanced">';
		echo '<h2>' . esc_html__( 'Connection settings', 'smarto-smart-mcp' ) . '</h2>';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'smcp-connect-external', __( 'Access for AI apps', 'smarto-smart-mcp' ), __( 'Lets apps outside wp-admin connect with a key or sign-in. Turned on for you when you create a key.', 'smarto-smart-mcp' ), ! empty( $state['allow_external'] ) );
		$this->render_toggle( 'smcp-connect-oauth', __( 'Browser sign-in (OAuth)', 'smarto-smart-mcp' ), __( 'Needed for the Claude.ai and ChatGPT websites. Turned on for you when you choose it.', 'smarto-smart-mcp' ), ! empty( $state['oauth_enabled'] ) );
		$this->render_toggle( 'smcp-connect-oauth-shared', __( 'Another plugin on this site also uses browser sign-in', 'smarto-smart-mcp' ), __( 'Turn on only if another plugin offers its own browser sign-in for AI apps. Smart MCP then uses its own sign-in address and leaves the shared one to the other plugin. Remove and add Smart MCP again in Claude.ai or ChatGPT after changing this.', 'smarto-smart-mcp' ), ! empty( $state['oauth_shared'] ) );
		echo '</div>';
		echo '<p class="smcp-cx-save" id="smcp-connect-save-status" aria-live="polite"></p>';

		echo '<div class="smcp-cx-oauth-client">';
		echo '<p><strong>' . esc_html__( 'Fixed OAuth client', 'smarto-smart-mcp' ) . '</strong> ' . esc_html__( 'Only for apps that ask for a client ID and secret. Most apps register themselves.', 'smarto-smart-mcp' ) . '</p>';
		echo '<button type="button" class="smcp-btn smcp-btn-secondary" id="smcp-connect-gen-oauth">' . esc_html__( 'Create client ID and secret', 'smarto-smart-mcp' ) . '</button> <span id="smcp-connect-oauth-status" class="smcp-status"></span>';
		echo wp_kses_post(
			'<div id="smcp-connect-oauth-box" class="smcp-secret-box hidden"><p><strong>' . esc_html__( 'Client ID', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-connect-oauth-client"></code> ' . Page_Helpers::copy_button_html( 'smcp-connect-oauth-client' ) . '<p><strong>' . esc_html__( 'Client Secret', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-connect-oauth-secret"></code> ' . Page_Helpers::copy_button_html( 'smcp-connect-oauth-secret' ) . '<p class="description">' . esc_html__( 'Copy these now. The secret will not be shown again.', 'smarto-smart-mcp' ) . '</p></div>'
		);
		echo '</div>';

		// Earlier extension hooks. Their output is read by connect.js, not shown as is.
		echo '<div hidden id="smcp-cx-ext-legacy">';
		/**
		 * Fires after the built-in credential tabs on the Connect page.
		 * Extensions can add a `.smcp-credential-tab` button here.
		 */
		do_action( 'smartmcp_connect_credential_tabs' );
		/**
		 * Fires after the built-in authentication method cards on the
		 * Connect page. Extensions can add a `.smartmcp-method-card` here.
		 */
		do_action( 'smartmcp_connect_auth_cards' );
		echo '</div>';

		echo '</section>';
	}

	/**
	 * Step heading.
	 *
	 * @param int    $number Step number.
	 * @param string $title  Title.
	 */
	private function render_step_title( int $number, string $title ): void {
		echo '<h2 class="smcp-cx-step-title"><span class="smcp-cx-num" aria-hidden="true">' . esc_html( (string) $number ) . '</span><span class="smcp-cx-step-label">' . esc_html( $title ) . '</span><button type="button" class="smcp-cx-change" hidden>' . esc_html__( 'Change', 'smarto-smart-mcp' ) . '</button></h2>';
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
		echo '<div class="smcp-toggle-row">';
		echo '<div class="smcp-toggle-info"><label class="smcp-toggle-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><span class="smcp-toggle-sub">' . esc_html( $sub ) . '</span></div>';
		// A label, so clicking the switch itself toggles the checkbox.
		echo '<label class="smcp-switch">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" value="1" ' . checked( $checked, true, false ) . '>';
		echo '<span class="smcp-slider" aria-hidden="true"></span>';
		echo '</label>';
		echo '</div>';
	}

	/**
	 * Text used by connect.js.
	 *
	 * @return array<string, string>
	 */
	private function text(): array {
		return array(
			'copy'           => __( 'Copy', 'smarto-smart-mcp' ),
			'copied'         => __( 'Copied', 'smarto-smart-mcp' ),
			'copyMessage'    => __( 'Copy message', 'smarto-smart-mcp' ),
			/* translators: %s: AI provider name. */
			'providerHint'   => __( '%s runs inside WordPress with your API key, not as an app. Add the key under AI Providers, then use the Chat page.', 'smarto-smart-mcp' ),
			'providerCta'    => __( 'Add the key', 'smarto-smart-mcp' ),
			'providersUrl'   => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_PROVIDERS ),
			'powerOn'        => __( 'On. AI apps can connect.', 'smarto-smart-mcp' ),
			'powerOff'       => __( 'Off. No AI app can connect until you turn it back on.', 'smarto-smart-mcp' ),
			'confirmOff'     => __( 'Turn off the MCP server? Every connected AI app stops working until you turn it back on.', 'smarto-smart-mcp' ),
			'addresses'      => __( 'Addresses', 'smarto-smart-mcp' ),
			'serverAddress'  => __( 'MCP server address', 'smarto-smart-mcp' ),
			'discoveryAddress' => __( 'Discovery address', 'smarto-smart-mcp' ),
			'labelMessage'   => __( 'Message for your app', 'smarto-smart-mcp' ),
			'labelKey'       => __( 'Your new key', 'smarto-smart-mcp' ),
			'labelCommand'   => __( 'Terminal command', 'smarto-smart-mcp' ),
			'labelUrl'       => __( 'Server address', 'smarto-smart-mcp' ),
			'recommended'    => __( 'Recommended', 'smarto-smart-mcp' ),
			'otherWays'      => __( 'Other ways to connect', 'smarto-smart-mcp' ),
			'methodKey'      => __( 'API key', 'smarto-smart-mcp' ),
			'methodKeyDesc'  => __( 'A key made only for this app. No browser sign-in.', 'smarto-smart-mcp' ),
			'methodOauth'    => __( 'Browser sign-in (OAuth)', 'smarto-smart-mcp' ),
			'methodOauthDesc' => __( 'You approve the app in your browser. Needs a public https:// site.', 'smarto-smart-mcp' ),
			'whyKey'         => __( 'Works on every plan and on local sites, with no browser sign-in.', 'smarto-smart-mcp' ),
			'whyOauth'       => __( 'The website signs in through your browser. No key to copy.', 'smarto-smart-mcp' ),
			'keyName'        => __( 'Key name', 'smarto-smart-mcp' ),
			'createKey'      => __( 'Create key and fill in the steps', 'smarto-smart-mcp' ),
			'creating'       => __( 'Creating…', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'keyReady'       => __( 'Key created for %s and filled in below. It is shown only until you leave or reload this page, so copy it now if you want to keep it.', 'smarto-smart-mcp' ),
			'createNewKey'   => __( 'Create a new key', 'smarto-smart-mcp' ),
			'newKey'         => __( 'Need another key for this app?', 'smarto-smart-mcp' ),
			'newKeyHint'     => __( 'For example for a second computer, or if you lost the key above. Each key keeps working until you remove it.', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'hasKey'         => __( '%s already has a key.', 'smarto-smart-mcp' ),
			/* translators: 1: app name, 2: number of keys. */
			'hasKeys'        => __( '%1$s already has %2$d keys.', 'smarto-smart-mcp' ),
			'hasKeyHint'     => __( 'A key is shown only once, when it is created, so it cannot be shown again. If the app already works, there is nothing to do. Lost the key, or setting up another computer? Create a new key below, then remove the old one in Connected apps once the app uses the new key.', 'smarto-smart-mcp' ),
			'olderKeysNote'  => __( 'Older keys for this app still work. Once the app uses the new key, remove them in Connected apps.', 'smarto-smart-mcp' ),
			'openApps'       => __( 'Open Connected apps', 'smarto-smart-mcp' ),
			'tabApps'        => __( 'Connected apps', 'smarto-smart-mcp' ),
			/* translators: %d: number of connections. */
			'tabAppsCount'   => __( 'Connected apps (%d)', 'smarto-smart-mcp' ),
			/* translators: %d: number of connections. */
			'oneConnection'  => __( '%d connection', 'smarto-smart-mcp' ),
			/* translators: %d: number of connections. */
			'connections'    => __( '%d connections', 'smarto-smart-mcp' ),
			'addAnother'     => __( 'Add another', 'smarto-smart-mcp' ),
			'otherKeys'      => __( 'Other keys', 'smarto-smart-mcp' ),
			'kindKey'        => __( 'API key', 'smarto-smart-mcp' ),
			'kindOauth'      => __( 'Browser sign-in', 'smarto-smart-mcp' ),
			'browserApp'     => __( 'Browser sign-in apps', 'smarto-smart-mcp' ),
			/* translators: %s: user name. */
			'signedInAs'     => __( 'Approved by %s', 'smarto-smart-mcp' ),
			/* translators: %s: how long ago, such as "5 minutes ago". */
			'renewed'        => __( 'Sign-in renewed %s', 'smarto-smart-mcp' ),
			'disconnect'     => __( 'Disconnect', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'disconnectConfirm' => __( 'Disconnect this %s connection? The app has to sign in again before it can reach this site.', 'smarto-smart-mcp' ),
			'noApps'         => __( 'No apps are connected yet.', 'smarto-smart-mcp' ),
			'connectFirst'   => __( 'Connect an app', 'smarto-smart-mcp' ),
			'keyNeeded'      => __( 'Create a key above first. It fills in here by itself.', 'smarto-smart-mcp' ),
			'turnedOn'       => __( 'Access for AI apps was off, so it was turned on.', 'smarto-smart-mcp' ),
			'oauthOn'        => __( 'Browser sign-in is on.', 'smarto-smart-mcp' ),
			'oauthTurnedOn'  => __( 'Browser sign-in was off, so it was turned on.', 'smarto-smart-mcp' ),
			'easiest'        => __( 'Easiest: paste this message into the app', 'smarto-smart-mcp' ),
			'promptAfter'    => __( 'When the app says it is connected, start a new chat. Tools only load in new chats.', 'smarto-smart-mcp' ),
			'promptWhereClaude' => __( 'Open Claude Desktop, switch to the Code tab, paste this message and send it. Allow the command it asks to run. For regular Claude chats, use "Add as a Claude connector" below.', 'smarto-smart-mcp' ),
			'promptWhereCodex' => __( 'Open the Codex app, start a new chat, paste this message and send it. Allow the change it asks for.', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'promptWhere'    => __( 'Paste this message into the chat of %s and send it. Allow the change it asks for.', 'smarto-smart-mcp' ),
			/* translators: %s: MCP server config (JSON). */
			'prompt'         => __( "Connect this WordPress site to you as an MCP server so I can use its tools in new chats.\n\nAdd a remote HTTP MCP server named smart-mcp for my user account (all projects, not only this folder), using this config:\n\n%s\n\nThen check that it connects, and tell me if I need to restart you or open a new chat.", 'smarto-smart-mcp' ),
			'manual'         => __( 'Set it up yourself instead', 'smarto-smart-mcp' ),
			'manualClaude'   => __( 'Add as a Claude connector (for regular Claude chats)', 'smarto-smart-mcp' ),
			'steps'          => __( 'Steps', 'smarto-smart-mcp' ),
			'fileAt'         => __( 'File location', 'smarto-smart-mcp' ),
			'open'           => __( 'Open', 'smarto-smart-mcp' ),
			'checkIdle'      => __( 'Finish the setup in your app. This page notices when the app reaches your site.', 'smarto-smart-mcp' ),
			'checkStart'     => __( 'Start checking', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'checkWaiting'   => __( 'Waiting for %s to connect… Finish the steps above and start a new chat in the app.', 'smarto-smart-mcp' ),
			/* translators: 1: app name, 2: time. */
			'checkOk'        => __( 'Connected. %1$s reached your site at %2$s.', 'smarto-smart-mcp' ),
			'checkOkTools'   => __( 'It loaded the Smart MCP tools.', 'smarto-smart-mcp' ),
			'checkTry'       => __( 'Now try it in a new chat: "What can you do on my WordPress site?"', 'smarto-smart-mcp' ),
			'checkTimeout'   => __( 'Nothing arrived yet. Check these:', 'smarto-smart-mcp' ),
			'checkAgain'     => __( 'Keep waiting', 'smarto-smart-mcp' ),
			'tipNewChat'     => __( 'Start a new chat or session in the app; open chats do not see new tools.', 'smarto-smart-mcp' ),
			'tipRestart'     => __( 'Quit and reopen the app if you edited a config file.', 'smarto-smart-mcp' ),
			'tipKeyCopy'     => __( 'Make sure the whole key was pasted. If unsure, create a new key; old ones keep working until you remove them.', 'smarto-smart-mcp' ),
			'tipReady'       => __( 'Fix anything marked in red at the top of this page.', 'smarto-smart-mcp' ),
			'tipPublic'      => __( 'Websites and Claude connectors reach your site from the internet, so local or password-protected sites do not work with them.', 'smarto-smart-mcp' ),
			'tipSignIn'      => __( 'Finish the sign-in in your browser: log in to WordPress as an administrator and click Approve.', 'smarto-smart-mcp' ),
			'tipPlan'        => __( 'On the free Claude plan, only one custom connector is allowed.', 'smarto-smart-mcp' ),
			'tipNode'        => __( 'The config file method needs Node.js installed on your computer.', 'smarto-smart-mcp' ),
			'remove'         => __( 'Remove', 'smarto-smart-mcp' ),
			'rename'         => __( 'Rename', 'smarto-smart-mcp' ),
			'renameLabel'    => __( 'New name', 'smarto-smart-mcp' ),
			'save'           => __( 'Save', 'smarto-smart-mcp' ),
			'cancel'         => __( 'Cancel', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'removeConfirm'  => __( 'Remove "%s"? Apps using this key stop working until you give them a new key.', 'smarto-smart-mcp' ),
			/* translators: 1: key name, 2: how long ago, such as "5 minutes ago". */
			'removeConfirmUsed' => __( 'Remove "%1$s"? It was last used %2$s, so an app may still use it. That app stops working until you give it a new key.', 'smarto-smart-mcp' ),
			/* translators: %s: date. */
			'created'        => __( 'Created %s', 'smarto-smart-mcp' ),
			/* translators: %s: date. */
			'lastUsed'       => __( 'Last used %s', 'smarto-smart-mcp' ),
			/* translators: 1: date, 2: app name. */
			'lastUsedBy'     => __( 'Last used %1$s by %2$s', 'smarto-smart-mcp' ),
			'neverUsed'      => __( 'Not used yet', 'smarto-smart-mcp' ),
			/* translators: %d: number of requests. */
			'requestToday'   => __( '%d request today', 'smarto-smart-mcp' ),
			/* translators: %d: number of requests. */
			'requestsToday'  => __( '%d requests today', 'smarto-smart-mcp' ),
			'noRecent'       => __( 'No connections yet.', 'smarto-smart-mcp' ),
			'unknownApp'     => __( 'An app', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'via'            => __( 'with %s', 'smarto-smart-mcp' ),
			'justNow'        => __( 'just now', 'smarto-smart-mcp' ),
			/* translators: %d: number of minutes. */
			'minutesAgo'     => __( '%d min ago', 'smarto-smart-mcp' ),
			/* translators: %d: number of hours. */
			'hoursAgo'       => __( '%d h ago', 'smarto-smart-mcp' ),
			'fix'            => __( 'Turn on', 'smarto-smart-mcp' ),
			'fixActor'       => __( 'Choose account', 'smarto-smart-mcp' ),
			'openSettings'   => __( 'Open settings', 'smarto-smart-mcp' ),
			'reachTest'      => __( 'Test from the internet', 'smarto-smart-mcp' ),
			'reachTesting'   => __( 'Testing from the internet…', 'smarto-smart-mcp' ),
			'reachHelp'      => __( 'Our server sends your MCP address the same requests an AI app sends, without any key, and shows who answered. Only the address is sent.', 'smarto-smart-mcp' ),
			'reachDocs'      => __( 'How to fix it', 'smarto-smart-mcp' ),
			'tipReach'       => __( 'Nothing arrived from the app. Your host, CDN or firewall may block AI apps before they reach WordPress. Test from the internet to find out.', 'smarto-smart-mcp' ),
			'readyAll'       => __( 'Your site is ready for AI apps.', 'smarto-smart-mcp' ),
			'readySome'      => __( 'A few things to check before connecting:', 'smarto-smart-mcp' ),
			'saving'         => __( 'Saving…', 'smarto-smart-mcp' ),
			'saved'          => __( 'Saved.', 'smarto-smart-mcp' ),
			/* translators: %s: error message. */
			'error'          => __( 'Something went wrong: %s', 'smarto-smart-mcp' ),
		);
	}
}
