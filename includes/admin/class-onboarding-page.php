<?php
/**
 * Onboarding admin page — animated setup wizard.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Settings\Settings;

/**
 * Renders the onboarding wizard. Choices are auto-saved to the existing
 * settings REST endpoints as the user progresses, so no manual setup is
 * required after finishing.
 */
class Onboarding_Page {

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = Settings::get_instance()->get_all();
		$providers = Provider_Factory::available_providers();

		$state = array(
			'provider'                   => (string) $settings['provider'],
			'default_model'              => (string) $settings['default_model'],
			'permission_policy'          => (string) $settings['permission_policy'],
			'allow_critical'             => (int) $settings['allow_critical'],
			'custom_base_url'            => (string) $settings['custom_base_url'],
			'mcp_enabled'                => (int) $settings['mcp_enabled'],
			'allow_external_mcp'         => (int) $settings['allow_external_mcp'],
			'mcp_oauth_enabled'          => (int) $settings['mcp_oauth_enabled'],
			'has_mcp_key'                => ! empty( $settings['mcp_api_key'] ),
			'has_oauth'                  => ! empty( $settings['mcp_oauth_client_id'] ),
			'has_telegram_bot'           => ! empty( $settings['telegram_bot_token'] ),
			'telegram_enabled'           => (int) $settings['telegram_enabled'],
			'telegram_chat_id'           => (string) $settings['telegram_chat_id'],
			'telegram_provider'          => (string) $settings['telegram_provider'],
			'telegram_model'             => (string) $settings['telegram_model'],
			'telegram_permission_policy' => (string) $settings['telegram_permission_policy'],
			'telegram_allow_critical'    => (int) $settings['telegram_allow_critical'],
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_header() escapes all dynamic values internally.
		Page_Helpers::render_header(
			__( 'Getting Started', 'smarto-smart-mcp' ),
			__( 'Configure Smart MCP in a few quick steps. Your choices are saved automatically.', 'smarto-smart-mcp' )
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- print_clipboard_script() outputs a static script with esc_js() on all dynamic strings.
		Page_Helpers::print_clipboard_script();

		echo '<div id="smartmcp-onboarding-state" data-settings="' . esc_attr( wp_json_encode( $state ) ) . '"></div>';

		echo '<div class="smartmcp-page smcp-onboarding" id="smartmcp-onboarding-root">';

		$this->render_progress();

		echo '<div class="smcp-onboarding-body">';

		$this->render_step_welcome();
		$this->render_step_provider( $providers );
		$this->render_step_safety();
		$this->render_step_external();
		$this->render_step_telegram( $providers );
		$this->render_step_review();

		$this->render_nav();

		echo '</div>';
		echo '</div>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- print_clipboard_script() outputs a static script with esc_js() on all dynamic strings.
		Page_Helpers::print_clipboard_script();
	}

	/**
	 * Progress stepper.
	 */
	private function render_progress(): void {
		$steps = array(
			__( 'Welcome', 'smarto-smart-mcp' ),
			__( 'AI Provider', 'smarto-smart-mcp' ),
			__( 'Safety', 'smarto-smart-mcp' ),
			__( 'External Access', 'smarto-smart-mcp' ),
			__( 'Telegram', 'smarto-smart-mcp' ),
			__( 'Review', 'smarto-smart-mcp' ),
		);

		echo '<nav class="smcp-onboarding-progress" aria-label="' . esc_attr__( 'Setup progress', 'smarto-smart-mcp' ) . '">';
		echo '<ol class="smcp-onboarding-steps">';

		foreach ( $steps as $index => $label ) {
			$number = $index + 1;
			echo '<li class="smcp-onboarding-step-item" data-step-item="' . esc_attr( (string) $number ) . '">';
			echo '<button type="button" class="smcp-onboarding-step-dot" data-goto="' . esc_attr( (string) $number ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html( (string) $number ) . '</button>';
			echo '<span class="smcp-onboarding-step-label">' . esc_html( $label ) . '</span>';
			echo '</li>';
		}

		echo '</ol>';
		echo '</nav>';
	}

	/**
	 * Step 1 — welcome.
	 */
	private function render_step_welcome(): void {
		echo '<section class="smcp-onboarding-step is-active" data-step="1" role="tabpanel">';
		echo '<div class="smcp-onboarding-hero">';
		echo '<h2>' . esc_html__( 'Your WordPress site, managed by AI', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Smart MCP gives your favorite AI clients a secure, permission-based way to manage content, plugins, themes, WooCommerce, Elementor, and more.', 'smarto-smart-mcp' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'This wizard will ask a few questions and save everything as you go. You can change any of it later in Settings.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Step 2 — AI provider and model.
	 *
	 * @param array<string, string> $providers Provider id => label.
	 */
	private function render_step_provider( array $providers ): void {
		echo '<section class="smcp-onboarding-step" data-step="2" role="tabpanel" hidden>';
		echo '<div class="smcp-onboarding-step-heading">';
		echo '<h2>' . esc_html__( 'Choose your AI provider', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Select the model provider Smart MCP will use for chat and agent tasks.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-choice-grid" role="radiogroup" aria-label="' . esc_attr__( 'AI provider', 'smarto-smart-mcp' ) . '">';
		foreach ( $providers as $id => $label ) {
			echo '<button type="button" class="smcp-choice-card" data-provider="' . esc_attr( $id ) . '" role="radio" aria-checked="false">';
			echo '<span class="smcp-choice-title">' . esc_html( $label ) . '</span>';
			echo '<span class="smcp-choice-check" aria-hidden="true"></span>';
			echo '</button>';
		}
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label for="smcp-onboarding-api-key">' . esc_html__( 'API key', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="password" id="smcp-onboarding-api-key" class="regular-text" autocomplete="off" placeholder="sk-…" />';
		echo '<p class="description">' . esc_html__( 'Stored encrypted and never shown again.', 'smarto-smart-mcp' ) . '</p>';
		echo '<button type="button" class="button" id="smcp-onboarding-test">' . esc_html__( 'Test connection', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';

		echo '<div class="smcp-onboarding-field" id="smcp-onboarding-custom-url-field" hidden>';
		echo '<label for="smcp-onboarding-custom-url">' . esc_html__( 'Base URL', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="url" id="smcp-onboarding-custom-url" class="regular-text" placeholder="https://api.example.com/v1" />';
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label>' . esc_html__( 'Model', 'smarto-smart-mcp' ) . '</label>';
		echo '<div class="smcp-model-picker" data-picker="provider-model">';
		echo '<button type="button" class="button smcp-model-picker-toggle" id="smcp-onboarding-model-toggle">' . esc_html__( 'Loading models…', 'smarto-smart-mcp' ) . '</button>';
		echo '<div class="smcp-model-picker-dropdown" hidden>';
		echo '<div class="smcp-model-picker-search"><input type="search" placeholder="' . esc_attr__( 'Search models', 'smarto-smart-mcp' ) . '" /></div>';
		echo '<div class="smcp-model-picker-list"></div>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		echo '<p class="smcp-status" id="smcp-onboarding-provider-status"></p>';
		echo '</section>';
	}

	/**
	 * Step 3 — safety and permissions.
	 */
	private function render_step_safety(): void {
		$policies = array(
			'permissive'   => array(
				'title'       => __( 'Permissive', 'smarto-smart-mcp' ),
				'description' => __( 'Auto-allow most actions. Best for personal sites.', 'smarto-smart-mcp' ),
				'risk'        => 3,
			),
			'standard'     => array(
				'title'       => __( 'Standard', 'smarto-smart-mcp' ),
				'description' => __( 'Approve risky actions. A balanced default.', 'smarto-smart-mcp' ),
				'risk'        => 2,
			),
			'strict'       => array(
				'title'       => __( 'Strict', 'smarto-smart-mcp' ),
				'description' => __( 'Approve most write actions. Best for teams.', 'smarto-smart-mcp' ),
				'risk'        => 1,
			),
			'full_control' => array(
				'title'       => __( 'Full Control', 'smarto-smart-mcp' ),
				'description' => __( 'Auto-allow everything, including critical actions.', 'smarto-smart-mcp' ),
				'risk'        => 4,
			),
		);

		echo '<section class="smcp-onboarding-step" data-step="3" role="tabpanel" hidden>';
		echo '<div class="smcp-onboarding-step-heading">';
		echo '<h2>' . esc_html__( 'Set your safety posture', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Choose how much approval is needed before Smart MCP takes action on your site.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-choice-grid" role="radiogroup" aria-label="' . esc_attr__( 'Permission policy', 'smarto-smart-mcp' ) . '">';
		foreach ( $policies as $value => $policy ) {
			echo '<button type="button" class="smcp-choice-card smcp-policy-card" data-policy="' . esc_attr( $value ) . '" role="radio" aria-checked="false">';
			echo '<span class="smcp-choice-title">' . esc_html( $policy['title'] ) . '</span>';
			echo '<span class="smcp-choice-desc">' . esc_html( $policy['description'] ) . '</span>';
			echo '<span class="smcp-risk-meter" aria-hidden="true"><span class="smcp-risk-fill" data-risk="' . esc_attr( (string) $policy['risk'] ) . '"></span></span>';
			echo '<span class="smcp-choice-check" aria-hidden="true"></span>';
			echo '</button>';
		}
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'smcp-onboarding-allow-critical', __( 'Allow critical actions', 'smarto-smart-mcp' ), __( 'Allow critical-risk actions.', 'smarto-smart-mcp' ) );
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Step 4 — external access.
	 */
	private function render_step_external(): void {
		echo '<section class="smcp-onboarding-step" data-step="4" role="tabpanel" hidden>';
		echo '<div class="smcp-onboarding-step-heading">';
		echo '<h2>' . esc_html__( 'Connect external AI clients', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Let desktop and CLI clients (Claude, Cursor, VS Code, and more) reach your site over MCP.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'smcp-onboarding-mcp-enabled', __( 'Enable the MCP server', 'smarto-smart-mcp' ) );
		$this->render_toggle( 'smcp-onboarding-external', __( 'Allow external MCP clients', 'smarto-smart-mcp' ) );
		echo '</div>';

		echo '<div class="smcp-credential-tabs" role="tablist" aria-label="' . esc_attr__( 'Authentication method', 'smarto-smart-mcp' ) . '">';
		echo '<button type="button" class="smcp-credential-tab is-active" data-auth="key" role="tab" aria-selected="true">' . esc_html__( 'API Key', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="smcp-credential-tab" data-auth="oauth" role="tab" aria-selected="false">' . esc_html__( 'OAuth', 'smarto-smart-mcp' ) . '</button>';

		/**
		 * Fires after the built-in credential tabs in the onboarding wizard.
		 */
		do_action( 'smartmcp_onboarding_credential_tabs' );
		echo '</div>';

		echo '<div class="smcp-credential-panel">';
		echo '<div class="smcp-credential-pane" data-pane="key">';
		echo '<button type="button" class="button button-primary" id="smcp-onboarding-gen-key">' . esc_html__( 'Generate MCP API key', 'smarto-smart-mcp' ) . '</button>';
		echo wp_kses_post(
			'<div class="smcp-secret-box hidden" id="smcp-onboarding-key-box"><p><strong>' . esc_html__( 'API Key', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-onboarding-key-value"></code> ' . Page_Helpers::copy_button_html( 'smcp-onboarding-key-value' ) . '<p class="description">' . esc_html__( 'Shown once — copy it now.', 'smarto-smart-mcp' ) . '</p></div>'
		);
		echo '</div>';
		echo '<div class="smcp-credential-pane" data-pane="oauth" hidden>';
		echo '<button type="button" class="button button-primary" id="smcp-onboarding-gen-oauth">' . esc_html__( 'Generate OAuth client', 'smarto-smart-mcp' ) . '</button>';
		echo wp_kses_post(
			'<div class="smcp-secret-box hidden" id="smcp-onboarding-oauth-box"><p><strong>' . esc_html__( 'Client ID', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-onboarding-oauth-client"></code> ' . Page_Helpers::copy_button_html( 'smcp-onboarding-oauth-client' ) . '<p><strong>' . esc_html__( 'Client Secret', 'smarto-smart-mcp' ) . '</strong></p><code id="smcp-onboarding-oauth-secret"></code> ' . Page_Helpers::copy_button_html( 'smcp-onboarding-oauth-secret' ) . '<p class="description">' . esc_html__( 'Copy now — the secret will not be shown again.', 'smarto-smart-mcp' ) . '</p></div>'
		);
		echo '</div>';

		/**
		 * Fires after the built-in credential panes in the onboarding wizard.
		 */
		do_action( 'smartmcp_onboarding_credential_panes' );
		echo '</div>';

		echo '<p class="smcp-status" id="smcp-onboarding-external-status"></p>';
		echo '</section>';
	}

	/**
	 * Step 5 — Telegram (optional).
	 *
	 * @param array<string, string> $providers Provider id => label.
	 */
	private function render_step_telegram( array $providers ): void {
		echo '<section class="smcp-onboarding-step" data-step="5" role="tabpanel" hidden>';
		echo '<div class="smcp-onboarding-step-heading">';
		echo '<h2>' . esc_html__( 'Telegram bot (optional)', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Chat with Smart MCP from Telegram. You can skip this for now.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'smcp-onboarding-telegram-enabled', __( 'Enable Telegram', 'smarto-smart-mcp' ) );
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label for="smcp-onboarding-telegram-token">' . esc_html__( 'Bot token', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="password" id="smcp-onboarding-telegram-token" class="regular-text" autocomplete="off" placeholder="123456:ABC…" />';
		echo '<p class="description" id="smcp-onboarding-telegram-token-hint"></p>';
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label for="smcp-onboarding-telegram-chat">' . esc_html__( 'Chat ID', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="text" id="smcp-onboarding-telegram-chat" class="regular-text" />';
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label for="smcp-onboarding-telegram-provider">' . esc_html__( 'Provider override', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="smcp-onboarding-telegram-provider">';
		echo '<option value="">' . esc_html__( 'Use global provider', 'smarto-smart-mcp' ) . '</option>';
		foreach ( $providers as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label for="smcp-onboarding-telegram-model">' . esc_html__( 'Model override', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="text" id="smcp-onboarding-telegram-model" class="regular-text" placeholder="' . esc_attr__( 'Leave blank for default', 'smarto-smart-mcp' ) . '" />';
		echo '</div>';

		echo '</section>';
	}

	/**
	 * Step 6 — review.
	 */
	private function render_step_review(): void {
		echo '<section class="smcp-onboarding-step" data-step="6" role="tabpanel" hidden>';
		echo '<div class="smcp-onboarding-step-heading">';
		echo '<h2>' . esc_html__( 'You are all set', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Review your choices, then finish setup.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '<ul class="smcp-onboarding-summary" id="smcp-onboarding-summary"></ul>';
		echo '<div class="smcp-onboarding-success hidden" id="smcp-onboarding-success">';
		echo '<span class="smcp-onboarding-check" aria-hidden="true"></span>';
		echo '<h3>' . esc_html__( 'Setup complete', 'smarto-smart-mcp' ) . '</h3>';
		echo '<p>' . esc_html__( 'Smart MCP is ready. Jump into the Chat workspace to start working.', 'smarto-smart-mcp' ) . '</p>';
		echo '<a class="button button-primary button-hero" href="' . esc_url( admin_url( 'admin.php?page=smart-mcp' ) ) . '">' . esc_html__( 'Go to Chat', 'smarto-smart-mcp' ) . '</a>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Switch-style toggle row.
	 *
	 * @param string $id    Checkbox id.
	 * @param string $label Toggle label.
	 * @param string $sub   Optional sub-label.
	 */
	private function render_toggle( string $id, string $label, string $sub = '' ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $label/$sub are escaped with esc_html(); $id with esc_attr().
		echo '<div class="smcp-toggle-row">';
		echo '<div class="smcp-toggle-info">';
		echo '<span class="smcp-toggle-label">' . esc_html( $label ) . '</span>';
		if ( '' !== $sub ) {
			echo '<span class="smcp-toggle-sub">' . esc_html( $sub ) . '</span>';
		}
		echo '</div>';
		echo '<label class="smcp-switch">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" value="1">';
		echo '<span class="smcp-slider"></span>';
		echo '</label>';
		echo '</div>';
	}

	/**
	 * Global navigation footer.
	 */
	private function render_nav(): void {
		echo '<footer class="smcp-onboarding-nav">';
		echo '<div>';
		echo '<button type="button" class="button" id="smcp-onboarding-back" hidden>' . esc_html__( 'Back', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="button-link" id="smcp-onboarding-skip">' . esc_html__( 'Skip for now', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '<button type="button" class="button button-primary button-hero" id="smcp-onboarding-continue">' . esc_html__( 'Continue', 'smarto-smart-mcp' ) . '</button>';
		echo '<span class="smcp-save-status" id="smcp-onboarding-save-status"></span>';
		echo '</footer>';
	}
}
