<?php
/**
 * Global settings admin page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Settings\Settings;

/**
 * Renders the global Settings subpage (permissions + MCP server).
 * All data operations go through the existing REST controller.
 */
class Settings_Page {

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = Settings::get_instance()->get_all();

		echo '<div class="wrap">';
		echo '<div class="smcp-ui smcp-settings-page" id="smartmcp-settings-page">';

		echo '<header class="smcp-page-header">';
		echo '<div class="smcp-page-title-group">';
		echo '<h1>' . esc_html__( 'Settings', 'smarto-smart-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Plugin permissions and global configuration.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '</header>';

		// Hidden state container the JS reads to hydrate the form.
		echo '<div id="smartmcp-settings-state" data-settings="' . esc_attr( wp_json_encode( $this->safe_settings( $settings ) ) ) . '"></div>';

		// Global AI card.
		$provider_labels = array(
			'openai'     => 'OpenAI',
			'anthropic'  => 'Anthropic (Claude)',
			'openrouter' => 'OpenRouter',
			'gemini'     => 'Google Gemini',
			'custom'     => 'Custom (OpenAI-compatible)',
		);

		$current_provider       = (string) ( $settings['provider'] ?? 'openai' );
		$current_provider_label = $provider_labels[ $current_provider ] ?? ucfirst( $current_provider );
		$current_model          = (string) ( $settings['default_model'] ?? '' );
		$providers_url          = esc_url( admin_url( 'admin.php?page=smart-mcp-providers' ) );

		echo '<section class="smcp-card">';
		$this->render_card_header( __( 'Global AI', 'smarto-smart-mcp' ), __( 'These values are managed on the AI Providers page.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-field">';
		echo '<label>' . esc_html__( 'Global provider', 'smarto-smart-mcp' ) . '</label>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $providers_url is escaped with esc_url().
		echo '<div class="smcp-field-value"><strong>' . esc_html( $current_provider_label ) . '</strong> <span class="description">' . esc_html__( 'Change provider on the', 'smarto-smart-mcp' ) . ' <a href="' . $providers_url . '">' . esc_html__( 'AI Providers page', 'smarto-smart-mcp' ) . '</a>.</span></div>';
		echo '</div>';

		echo '<div class="smcp-field">';
		echo '<label>' . esc_html__( 'Global default model', 'smarto-smart-mcp' ) . '</label>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $providers_url is escaped with esc_url().
		echo '<div class="smcp-field-value"><strong>' . esc_html( $current_model ?: '—' ) . '</strong> <span class="description">' . esc_html__( 'Configured on the', 'smarto-smart-mcp' ) . ' <a href="' . $providers_url . '">' . esc_html__( 'AI Providers page', 'smarto-smart-mcp' ) . '</a>.</span></div>';
		echo '</div>';

		echo '</section>';

		// Permissions card.
		$policy_options = array(
			'standard'     => __( 'Standard — auto-allow low/medium, require approval for high/critical', 'smarto-smart-mcp' ),
			'strict'       => __( 'Strict — require approval for medium, block high/critical', 'smarto-smart-mcp' ),
			'permissive'   => __( 'Permissive — auto-allow all', 'smarto-smart-mcp' ),
			'full_control' => __( 'Full control — auto-allow everything (admin only)', 'smarto-smart-mcp' ),
		);

		echo '<section class="smcp-card">';
		$this->render_card_header( __( 'Permissions', 'smarto-smart-mcp' ), __( 'Control how much approval Smart MCP needs before taking action.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-field">';
		echo '<label for="smcp-permission-policy">' . esc_html__( 'Permission policy', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="smcp-permission-policy" class="regular-text">';
		foreach ( $policy_options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $settings['permission_policy'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'The capability gate always applies — a user still needs the underlying WordPress capability for each tool.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'smcp-allow-critical', __( 'Critical tools', 'smarto-smart-mcp' ), __( 'Allow critical-risk actions.', 'smarto-smart-mcp' ), 1 === (int) $settings['allow_critical'] );
		echo '</div>';

		echo '</section>';

		echo '<div class="smcp-save-row">';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" id="smcp-save">' . esc_html__( 'Save settings', 'smarto-smart-mcp' ) . '</button>';
		echo '<span id="smcp-save-status" class="smcp-save-status"></span>';
		echo '</div>';

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Card heading.
	 *
	 * @param string $title       Card title.
	 * @param string $description Card description.
	 */
	private function render_card_header( string $title, string $description ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $title/$description are escaped with esc_html().
		echo '<div class="smcp-card-header">';
		echo '<div class="smcp-card-title-area">';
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
	 * @param string $sub     Optional sub-label.
	 * @param bool   $checked Initial checked state.
	 */
	private function render_toggle( string $id, string $label, string $sub, bool $checked ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $label/$sub are escaped with esc_html(); $id with esc_attr().
		echo '<div class="smcp-toggle-row">';
		echo '<div class="smcp-toggle-info">';
		echo '<span class="smcp-toggle-label">' . esc_html( $label ) . '</span>';
		if ( '' !== $sub ) {
			echo '<span class="smcp-toggle-sub">' . esc_html( $sub ) . '</span>';
		}
		echo '</div>';
		echo '<label class="smcp-switch">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" value="1" ' . checked( $checked, true, false ) . '>';
		echo '<span class="smcp-slider"></span>';
		echo '</label>';
		echo '</div>';
	}

	/**
	 * Settings safe to embed in the page (no secrets).
	 *
	 * @param array<string, mixed> $settings Full settings.
	 * @return array<string, mixed>
	 */
	private function safe_settings( array $settings ): array {
		$safe = $settings;
		unset( $safe['mcp_api_key'], $safe['mcp_oauth_client_id'], $safe['mcp_oauth_client_secret'] );

		return array(
			'provider'          => $settings['provider'] ?? 'openai',
			'default_model'     => $settings['default_model'] ?? '',
			'permission_policy' => $settings['permission_policy'] ?? 'standard',
			'allow_critical'    => (int) ( $settings['allow_critical'] ?? 0 ),
		);
	}
}
