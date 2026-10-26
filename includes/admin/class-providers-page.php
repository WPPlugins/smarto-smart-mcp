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
 * Renders the AI Providers page: which AI the Chat page and Telegram use,
 * and the API key and model of each provider.
 */
class Providers_Page {

	/**
	 * Provider definitions used by the page.
	 *
	 * @return array<string, array{name: string, model_key: string, has_base_url: bool, key_url: string, hint: string}>
	 */
	private function providers(): array {
		$map = array(
			'openai'     => array(
				'name'         => __( 'OpenAI', 'smarto-smart-mcp' ),
				'model_key'    => 'openai_model',
				'has_base_url' => false,
				'key_url'      => 'https://platform.openai.com/api-keys',
				'hint'         => __( 'GPT models from OpenAI.', 'smarto-smart-mcp' ),
			),
			'anthropic'  => array(
				'name'         => __( 'Anthropic (Claude)', 'smarto-smart-mcp' ),
				'model_key'    => 'anthropic_model',
				'has_base_url' => false,
				'key_url'      => 'https://console.anthropic.com/settings/keys',
				'hint'         => __( 'Claude models from Anthropic.', 'smarto-smart-mcp' ),
			),
			'openrouter' => array(
				'name'         => __( 'OpenRouter', 'smarto-smart-mcp' ),
				'model_key'    => 'openrouter_model',
				'has_base_url' => false,
				'key_url'      => 'https://openrouter.ai/keys', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Link to the provider's API key page, not an API call.
				'hint'         => __( 'One key for hundreds of models from many companies.', 'smarto-smart-mcp' ),
			),
			'gemini'     => array(
				'name'         => __( 'Google Gemini', 'smarto-smart-mcp' ),
				'model_key'    => 'gemini_model',
				'has_base_url' => false,
				'key_url'      => 'https://aistudio.google.com/apikey',
				'hint'         => __( 'Gemini models from Google.', 'smarto-smart-mcp' ),
			),
			'custom'     => array(
				'name'         => __( 'Custom (OpenAI-compatible)', 'smarto-smart-mcp' ),
				'model_key'    => 'custom_model',
				'has_base_url' => true,
				'key_url'      => '',
				'hint'         => __( 'Any server with an OpenAI-compatible API, such as a local or self-hosted model.', 'smarto-smart-mcp' ),
			),
		);

		$out = array();
		foreach ( array_keys( Provider_Factory::available_providers() ) as $id ) {
			if ( isset( $map[ $id ] ) ) {
				$out[ $id ] = $map[ $id ];
			}
		}

		return $out;
	}

	/**
	 * Masked preview of a key.
	 *
	 * @param string $key Plain key.
	 */
	private function mask( string $key ): string {
		return '' === $key ? '' : substr( $key, 0, 6 ) . '…' . substr( $key, -4 );
	}

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = Settings::get_instance()->get_all();
		$keys      = Api_Key_Manager::get_instance();
		$providers = $this->providers();
		$active    = (string) ( $settings['provider'] ?? 'openai' );
		if ( ! isset( $providers[ $active ] ) ) {
			$active = (string) array_key_first( $providers );
		}

		$state = array();
		foreach ( $providers as $id => $def ) {
			$state[ $id ] = array(
				'name'     => $def['name'],
				'model'    => (string) ( $settings[ $def['model_key'] ] ?? '' ),
				'has_key'  => $keys->has_key( $id ),
				'base_url' => $def['has_base_url'] ? (string) ( $settings['custom_base_url'] ?? '' ) : '',
				// Cached list only: the page never waits on provider APIs; the script refreshes in the background.
				'models'   => Model_Cache::cached_ids( $id ),
			);
		}
		// The active provider's model: its own model, else the old global default.
		if ( '' === $state[ $active ]['model'] ) {
			$state[ $active ]['model'] = (string) ( $settings['default_model'] ?? '' );
		}

		$telegram_provider = (string) ( $settings['telegram_provider'] ?? '' );
		$telegram_model    = (string) ( $settings['telegram_model'] ?? '' );

		$i18n = array(
			/* translators: 1: provider name, 2: model name. */
			'ready'         => __( 'Ready. The Chat page and Telegram use %1$s with %2$s.', 'smarto-smart-mcp' ),
			/* translators: %s: provider name. */
			'readyNoModel'  => __( 'Choose a model for %s.', 'smarto-smart-mcp' ),
			/* translators: %s: provider name. */
			'needsKey'      => __( 'Add an API key for %s below before the Chat page and Telegram can use it.', 'smarto-smart-mcp' ),
			'needsBaseUrl'  => __( 'Add the base URL for the custom provider below.', 'smarto-smart-mcp' ),
			'inUse'         => __( 'In use', 'smarto-smart-mcp' ),
			'keySaved'      => __( 'Key saved', 'smarto-smart-mcp' ),
			'notSetUp'      => __( 'Not set up', 'smarto-smart-mcp' ),
			'removeMarked'  => __( 'Key will be removed when you save.', 'smarto-smart-mcp' ),
			'testing'       => __( 'Testing…', 'smarto-smart-mcp' ),
			/* translators: %d: number of models. */
			'connected'     => __( 'Connected. %d models available.', 'smarto-smart-mcp' ),
			'refreshing'    => __( 'Refreshing models…', 'smarto-smart-mcp' ),
			/* translators: %d: number of models. */
			'refreshed'     => __( '%d models loaded.', 'smarto-smart-mcp' ),
			'noModels'      => __( 'No models returned. Check the API key.', 'smarto-smart-mcp' ),
			'needKeyFirst'  => __( 'Enter or save an API key first.', 'smarto-smart-mcp' ),
			'unsaved'       => __( 'You have unsaved changes.', 'smarto-smart-mcp' ),
			'saving'        => __( 'Saving…', 'smarto-smart-mcp' ),
			'saved'         => __( 'Saved.', 'smarto-smart-mcp' ),
			'saveFailed'    => __( 'Could not save. Try again.', 'smarto-smart-mcp' ),
			'show'          => __( 'Show', 'smarto-smart-mcp' ),
			'hide'          => __( 'Hide', 'smarto-smart-mcp' ),
			/* translators: %s: provider name. */
			'confirmRemove' => __( 'Remove the saved API key for %s?', 'smarto-smart-mcp' ),
		);

		echo '<div class="wrap">';
		echo '<div class="smcp-ui smcp-providers-page" id="smartmcp-providers-page">';

		echo '<header class="smcp-page-header">';
		echo '<div class="smcp-page-title-group">';
		echo '<h1>' . esc_html__( 'AI Providers', 'smarto-smart-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Choose the AI that powers the Chat page and your Telegram bot, and manage your API keys.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '</header>';

		echo '<div id="smartmcp-providers-state" data-providers="' . esc_attr( wp_json_encode( $state ) ) . '" data-active="' . esc_attr( $active ) . '" data-i18n="' . esc_attr( wp_json_encode( $i18n ) ) . '"></div>';

		// ---------- Active AI.
		echo '<section class="smcp-card smcp-prov-active">';
		echo '<div class="smcp-card-header"><div class="smcp-card-title-area">';
		echo '<h2>' . esc_html__( 'AI for the Chat page and Telegram', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Pick a provider and a model. You can still switch models for a single conversation on the Chat page.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div></div>';

		echo '<div class="smcp-prov-scope">';
		echo '<span class="smcp-prov-scope-item is-yes">' . esc_html__( 'Chat page', 'smarto-smart-mcp' ) . '</span>';
		if ( '' === $telegram_provider ) {
			echo '<span class="smcp-prov-scope-item is-yes">' . esc_html__( 'Telegram bot', 'smarto-smart-mcp' ) . '</span>';
		} else {
			echo '<span class="smcp-prov-scope-item is-other">' . esc_html(
				sprintf(
					/* translators: %s: provider and model. */
					__( 'Telegram bot uses its own: %s', 'smarto-smart-mcp' ),
					( $providers[ $telegram_provider ]['name'] ?? $telegram_provider ) . ( '' !== $telegram_model ? ', ' . $telegram_model : '' )
				)
			) . '</span>';
		}
		echo '<span class="smcp-prov-scope-item is-no">' . esc_html__( 'Not AI clients on the Connect page (they use their own AI)', 'smarto-smart-mcp' ) . '</span>';
		echo '</div>';

		echo '<fieldset class="smcp-prov-tiles">';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Provider', 'smarto-smart-mcp' ) . '</legend>';
		foreach ( $providers as $id => $def ) {
			echo '<label class="smcp-prov-tile" data-tile="' . esc_attr( $id ) . '">';
			echo '<input type="radio" name="smcp-active-provider" value="' . esc_attr( $id ) . '" ' . checked( $active, $id, false ) . '>';
			echo '<span class="smcp-prov-tile-name">' . esc_html( $def['name'] ) . '</span>';
			echo '<span class="smcp-prov-tile-status" data-tile-status="' . esc_attr( $id ) . '"></span>';
			echo '</label>';
		}
		echo '</fieldset>';

		echo '<div class="smcp-field smcp-prov-model-field">';
		echo '<label for="smcp-active-model">' . esc_html__( 'Model', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="text" id="smcp-active-model" class="smcp-prov-input" list="smcp-models-active" autocomplete="off" spellcheck="false" placeholder="' . esc_attr__( 'Type to search, or enter a model name', 'smarto-smart-mcp' ) . '">';
		echo '<datalist id="smcp-models-active"></datalist>';
		echo '</div>';

		echo '<div class="smcp-prov-ready" id="smcp-prov-ready" role="status" aria-live="polite"></div>';
		echo '</section>';

		// ---------- Providers.
		echo '<section class="smcp-card smcp-prov-list-card">';
		echo '<div class="smcp-card-header"><div class="smcp-card-title-area">';
		echo '<h2>' . esc_html__( 'API keys', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Add a key for each provider you want to use. Keys are stored encrypted and never shown again in full.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div></div>';

		echo '<div class="smcp-prov-list">';
		foreach ( $providers as $id => $def ) {
			$has_key = $state[ $id ]['has_key'];
			$open    = $id === $active && ! $has_key;
			echo '<div class="smcp-prov-item' . ( $open ? ' is-open' : '' ) . '" data-item="' . esc_attr( $id ) . '">';

			echo '<button type="button" class="smcp-prov-item-head" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="smcp-prov-body-' . esc_attr( $id ) . '">';
			echo '<span class="smcp-prov-avatar" aria-hidden="true">' . esc_html( strtoupper( substr( $def['name'], 0, 1 ) ) ) . '</span>';
			echo '<span class="smcp-prov-item-title"><strong>' . esc_html( $def['name'] ) . '</strong><span>' . esc_html( $def['hint'] ) . '</span></span>';
			echo '<span class="smcp-prov-pill" data-pill="' . esc_attr( $id ) . '"></span>';
			echo '<span class="smcp-prov-chevron" aria-hidden="true"></span>';
			echo '</button>';

			echo '<div class="smcp-prov-item-body" id="smcp-prov-body-' . esc_attr( $id ) . '">';

			// API key.
			echo '<div class="smcp-field">';
			echo '<label for="smcp-key-' . esc_attr( $id ) . '">' . esc_html__( 'API key', 'smarto-smart-mcp' ) . '</label>';
			echo '<div class="smcp-prov-key-saved" data-key-saved="' . esc_attr( $id ) . '"' . ( $has_key ? '' : ' hidden' ) . '>';
			echo '<code>' . esc_html( $this->mask( $keys->get_key( $id ) ) ) . '</code>';
			echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-btn-sm" data-key-replace="' . esc_attr( $id ) . '">' . esc_html__( 'Replace', 'smarto-smart-mcp' ) . '</button>';
			echo '<button type="button" class="smcp-btn smcp-btn-danger-text smcp-btn-sm" data-key-remove="' . esc_attr( $id ) . '">' . esc_html__( 'Remove', 'smarto-smart-mcp' ) . '</button>';
			echo '</div>';
			echo '<div class="smcp-prov-key-new" data-key-new="' . esc_attr( $id ) . '"' . ( $has_key ? ' hidden' : '' ) . '>';
			// Not a login password: new-password and a unique name stop browsers filling in the WordPress password.
			echo '<input type="password" id="smcp-key-' . esc_attr( $id ) . '" name="smcp_provider_key_' . esc_attr( $id ) . '" class="smcp-prov-input smcp-prov-key" data-provider="' . esc_attr( $id ) . '" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" spellcheck="false" placeholder="' . esc_attr__( 'Paste your API key', 'smarto-smart-mcp' ) . '">';
			echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-btn-sm" data-key-toggle="' . esc_attr( $id ) . '">' . esc_html__( 'Show', 'smarto-smart-mcp' ) . '</button>';
			if ( $has_key ) {
				echo '<button type="button" class="smcp-btn smcp-btn-text smcp-btn-sm" data-key-cancel="' . esc_attr( $id ) . '">' . esc_html__( 'Cancel', 'smarto-smart-mcp' ) . '</button>';
			}
			echo '</div>';
			echo '<p class="description">';
			if ( '' !== $def['key_url'] ) {
				printf(
					/* translators: %s: provider name. */
					esc_html__( 'Get a key from %s', 'smarto-smart-mcp' ),
					'<a href="' . esc_url( $def['key_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $def['name'] ) . ' <span aria-hidden="true">&#8599;</span></a>'
				);
				echo '. ';
			}
			echo esc_html__( 'Stored encrypted on this site.', 'smarto-smart-mcp' ) . '</p>';
			echo '</div>';

			if ( $def['has_base_url'] ) {
				echo '<div class="smcp-field">';
				echo '<label for="smcp-base-url-' . esc_attr( $id ) . '">' . esc_html__( 'Base URL', 'smarto-smart-mcp' ) . '</label>';
				echo '<input type="url" id="smcp-base-url-' . esc_attr( $id ) . '" class="smcp-prov-input smcp-prov-base-url" data-provider="' . esc_attr( $id ) . '" value="' . esc_attr( $state[ $id ]['base_url'] ) . '" placeholder="https://example.com/v1">';
				echo '<p class="description">' . esc_html__( 'The address of an OpenAI-compatible API, usually ending in /v1.', 'smarto-smart-mcp' ) . '</p>';
				echo '</div>';
			}

			echo '<div class="smcp-field">';
			echo '<label for="smcp-model-' . esc_attr( $id ) . '">' . esc_html__( 'Model', 'smarto-smart-mcp' ) . '</label>';
			echo '<input type="text" id="smcp-model-' . esc_attr( $id ) . '" class="smcp-prov-input smcp-prov-model" data-provider="' . esc_attr( $id ) . '" list="smcp-models-' . esc_attr( $id ) . '" autocomplete="off" spellcheck="false" placeholder="' . esc_attr__( 'Type to search, or enter a model name', 'smarto-smart-mcp' ) . '">';
			echo '<datalist id="smcp-models-' . esc_attr( $id ) . '"></datalist>';
			echo '<p class="description">' . esc_html__( 'Used when this provider is the one in use.', 'smarto-smart-mcp' ) . '</p>';
			echo '</div>';

			echo '<div class="smcp-prov-actions">';
			echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-btn-sm" data-test="' . esc_attr( $id ) . '">' . esc_html__( 'Test connection', 'smarto-smart-mcp' ) . '</button>';
			echo '<button type="button" class="smcp-btn smcp-btn-text smcp-btn-sm" data-refresh="' . esc_attr( $id ) . '">' . esc_html__( 'Refresh model list', 'smarto-smart-mcp' ) . '</button>';
			echo '<span class="smcp-prov-msg" data-msg="' . esc_attr( $id ) . '" role="status" aria-live="polite"></span>';
			echo '</div>';

			echo '</div>';
			echo '</div>';
		}
		echo '</div>';
		echo '</section>';

		// ---------- Save bar.
		echo '<div class="smcp-prov-savebar" id="smcp-prov-savebar">';
		echo '<span class="smcp-prov-savebar-msg" id="smcp-providers-status" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" id="smcp-providers-save">' . esc_html__( 'Save changes', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';

		echo '</div>';
		echo '</div>';
	}
}
