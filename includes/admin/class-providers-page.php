<?php
/**
 * AI Providers admin page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Services\Model_Cache;
use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;

/**
 * Renders the AI Providers subpage: global provider + default model, then a
 * clean per-provider section with API key, default model and a Test button.
 */
class Providers_Page {

	/**
	 * Provider definitions used by the page.
	 *
	 * @return array<string, array{name: string, model_key: string, has_base_url: bool, base_url_key: string}>
	 */
	private function providers(): array {
		$providers = Provider_Factory::available_providers();

		$map = array(
			'openai'     => array( 'name' => __( 'OpenAI', 'smarto-smart-mcp' ), 'model_key' => 'openai_model', 'has_base_url' => false, 'base_url_key' => '' ),
			'anthropic'  => array( 'name' => __( 'Anthropic (Claude)', 'smarto-smart-mcp' ), 'model_key' => 'anthropic_model', 'has_base_url' => false, 'base_url_key' => '' ),
			'openrouter' => array( 'name' => __( 'OpenRouter', 'smarto-smart-mcp' ), 'model_key' => 'openrouter_model', 'has_base_url' => false, 'base_url_key' => '' ),
			'gemini'     => array( 'name' => __( 'Google Gemini', 'smarto-smart-mcp' ), 'model_key' => 'gemini_model', 'has_base_url' => false, 'base_url_key' => '' ),
			'custom'     => array( 'name' => __( 'Custom (OpenAI-compatible)', 'smarto-smart-mcp' ), 'model_key' => 'custom_model', 'has_base_url' => true, 'base_url_key' => 'custom_base_url' ),
		);

		$out = array();
		foreach ( array_keys( $providers ) as $id ) {
			if ( isset( $map[ $id ] ) ) {
				$out[ $id ] = $map[ $id ];
			}
		}

		return $out;
	}

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = Settings::get_instance()->get_all();
		$keys     = Api_Key_Manager::get_instance();

		$provider_state = array();
		foreach ( $this->providers() as $id => $def ) {
			$plain_key = $keys->get_key( $id );
			$masked    = '';
			if ( '' !== $plain_key ) {
				$masked = substr( $plain_key, 0, 8 ) . '…' . substr( $plain_key, -4 );
			}
			$provider_state[ $id ] = array(
				'name'       => $def['name'],
				'model'      => (string) ( $settings[ $def['model_key'] ] ?? '' ),
				'has_key'    => $keys->has_key( $id ),
				'masked_key' => $masked,
				'base_url'   => $def['has_base_url'] ? (string) ( $settings[ $def['base_url_key'] ] ?? '' ) : '',
				'models'     => Model_Cache::get_models( $id ),
			);
		}

		echo '<div class="wrap">';
		echo '<div class="smcp-ui smcp-providers-page" id="smartmcp-providers-page">';

		echo '<header class="smcp-page-header">';
		echo '<div class="smcp-page-title-group">';
		echo '<h1>' . esc_html__( 'AI Providers', 'smarto-smart-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Choose the global AI provider for the chat, then configure each provider\'s API key and default model.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '</header>';

		echo '<div id="smartmcp-providers-state" data-providers="' . esc_attr( wp_json_encode( $provider_state ) ) . '" data-active="' . esc_attr( (string) ( $settings['provider'] ?? 'openai' ) ) . '" data-global-model="' . esc_attr( (string) ( $settings['default_model'] ?? '' ) ) . '"></div>';

		// Global settings card.
		echo '<section class="smcp-card">';
		$this->render_card_header( __( 'Global settings', 'smarto-smart-mcp' ), __( 'Used by the Chat and by channels set to "Use global provider".', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-field">';
		echo '<label for="smcp-global-provider">' . esc_html__( 'Global provider', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="smcp-global-provider" class="regular-text">';
		foreach ( $this->providers() as $id => $def ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( (string) ( $settings['provider'] ?? 'openai' ), $id, false ) . '>' . esc_html( $def['name'] ) . '</option>';
		}
		echo '</select>';
		echo '</div>';

		echo '<div class="smcp-field">';
		echo '<label>' . esc_html__( 'Global default model', 'smarto-smart-mcp' ) . '</label>';
		$this->render_model_picker( 'global', (string) ( $settings['provider'] ?? 'openai' ), (string) ( $settings['default_model'] ?? '' ) );
		echo '<p class="description">' . esc_html__( 'The global default model. Click to search and select from cached models, or type directly.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '</section>';

		// Per-provider cards.
		foreach ( $this->providers() as $id => $def ) {
			$model     = (string) ( $settings[ $def['model_key'] ] ?? '' );
			$has_key   = $keys->has_key( $id );
			$plain_key = $keys->get_key( $id );
			$masked    = '';
			if ( '' !== $plain_key ) {
				$masked = substr( $plain_key, 0, 8 ) . '…' . substr( $plain_key, -4 );
			}
			$base_url = $def['has_base_url'] ? (string) ( $settings[ $def['base_url_key'] ] ?? '' ) : '';

			echo '<section class="smcp-card">';
			$this->render_card_header( $def['name'], __( 'API key, base URL and default model for this provider.', 'smarto-smart-mcp' ) );

			echo '<div class="smcp-field">';
			echo '<label>' . esc_html__( 'API key', 'smarto-smart-mcp' ) . '</label>';
			echo '<div class="smcp-api-key-wrap" data-provider="' . esc_attr( $id ) . '">';
			echo '<div class="smcp-key-display" data-key-display="' . esc_attr( $id ) . '" style="' . ( $has_key ? '' : 'display:none;' ) . '">';
			echo '<code class="smcp-key-masked">' . esc_html( $masked ) . '</code> ';
			echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-key-replace" data-provider="' . esc_attr( $id ) . '">' . esc_html__( 'Replace key', 'smarto-smart-mcp' ) . '</button>';
			echo ' <span class="smcp-key-badge" data-key-badge="' . esc_attr( $id ) . '">✓ ' . esc_html__( 'key saved (encrypted)', 'smarto-smart-mcp' ) . '</span>';
			echo '</div>';
			echo '<div class="smcp-key-input-wrap" data-key-input="' . esc_attr( $id ) . '" style="' . ( $has_key ? 'display:none;' : '' ) . '">';
			echo '<input type="password" class="regular-text smcp-api-key" data-provider="' . esc_attr( $id ) . '" placeholder="' . esc_attr__( 'Enter API key…', 'smarto-smart-mcp' ) . '" autocomplete="off">';
			echo ' <button type="button" class="smcp-btn smcp-btn-secondary smcp-key-cancel" data-provider="' . esc_attr( $id ) . '" style="' . ( $has_key ? '' : 'display:none;' ) . '">' . esc_html__( 'Cancel', 'smarto-smart-mcp' ) . '</button>';
			echo '</div>';
			echo '</div>';
			echo '<p class="description">' . esc_html__( 'Stored encrypted with sodium. Only a masked preview is shown after saving.', 'smarto-smart-mcp' ) . '</p>';
			echo '</div>';

			if ( $def['has_base_url'] ) {
				echo '<div class="smcp-field">';
				echo '<label>' . esc_html__( 'Base URL', 'smarto-smart-mcp' ) . '</label>';
				echo '<input type="url" class="regular-text smcp-base-url" data-provider="' . esc_attr( $id ) . '" value="' . esc_attr( $base_url ) . '" placeholder="https://…">';
				echo '<p class="description">' . esc_html__( 'OpenAI-compatible base URL.', 'smarto-smart-mcp' ) . '</p>';
				echo '</div>';
			}

			echo '<div class="smcp-field">';
			echo '<label>' . esc_html__( 'Default model', 'smarto-smart-mcp' ) . '</label>';
			$this->render_model_picker( 'provider', $id, $model );
			echo '<p class="description">' . esc_html__( 'Click "Fetch models" to populate the searchable list, or type the model name directly.', 'smarto-smart-mcp' ) . '</p>';
			echo '</div>';

			echo '<div class="smcp-save-row">';
			echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-fetch-models" data-provider="' . esc_attr( $id ) . '">' . esc_html__( 'Fetch models', 'smarto-smart-mcp' ) . '</button>';
			echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-test-conn" data-provider="' . esc_attr( $id ) . '">' . esc_html__( 'Test', 'smarto-smart-mcp' ) . '</button>';
			echo '<div class="smcp-provider-msg" data-msg="' . esc_attr( $id ) . '"></div>';
			echo '</div>';

			echo '</section>';
		}

		echo '<div class="smcp-save-row">';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" id="smcp-providers-save">' . esc_html__( 'Save providers', 'smarto-smart-mcp' ) . '</button>';
		echo '<span id="smcp-providers-status" class="smcp-save-status"></span>';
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
	 * Render a searchable model picker, preserving the data contract for JS.
	 *
	 * @param string $target      'global' or 'provider'.
	 * @param string $provider_id Provider id (used for per-provider pickers).
	 * @param string $model       Current model value.
	 */
	private function render_model_picker( string $target, string $provider_id, string $model ): void {
		$is_global = 'global' === $target;

		if ( $is_global ) {
			$picker_attr = 'data-target="global"';
			$hidden_attr = 'id="smcp-global-model"';
		} else {
			$picker_attr = 'data-provider="' . esc_attr( $provider_id ) . '"';
			$hidden_attr = 'class="smcp-model" data-provider="' . esc_attr( $provider_id ) . '"';
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $picker_attr/$hidden_attr are built from a trusted provider id constant with esc_attr() applied.
		echo '<div class="smcp-model-picker" ' . $picker_attr . '>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $hidden_attr is built from a trusted provider id constant with esc_attr() applied.
		echo '<input type="hidden" ' . $hidden_attr . ' value="' . esc_attr( $model ) . '">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $picker_attr is built from a trusted provider id constant with esc_attr() applied.
		echo '<div class="smcp-model-picker-trigger"><button type="button" class="smcp-btn smcp-btn-secondary smcp-model-picker-btn" ' . $picker_attr . '>' . esc_html( $model ?: __( 'Select model…', 'smarto-smart-mcp' ) ) . '</button></div>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $picker_attr is built from a trusted provider id constant with esc_attr() applied.
		echo '<div class="smcp-model-picker-dropdown" ' . $picker_attr . ' style="display:none;">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $picker_attr is built from a trusted provider id constant with esc_attr() applied.
		echo '<div class="smcp-model-picker-search"><input type="text" class="smcp-model-picker-filter" ' . $picker_attr . ' placeholder="' . esc_attr__( 'Search models…', 'smarto-smart-mcp' ) . '"></div>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $picker_attr is built from a trusted provider id constant with esc_attr() applied.
		echo '<div class="smcp-model-picker-list" ' . $picker_attr . '></div>';
		echo '</div>';
		echo '</div>';
	}
}
