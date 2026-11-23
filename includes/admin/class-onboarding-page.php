<?php
/**
 * Set up wizard.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Admin\Connect\Client_Registry;
use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Mcp\Mcp_Keys;
use SmartMCP\Services\Model_Cache;
use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;

/**
 * A short first-run wizard: how you will use Smart MCP, adding the site to
 * an AI app, and a live check that the app made its first call. Permissions
 * are not part of it; they live on the Tools page.
 */
class Onboarding_Page {

	/**
	 * Where to get an API key, per provider.
	 */
	private const KEY_URLS = array(
		'openai'     => 'https://platform.openai.com/api-keys',
		'anthropic'  => 'https://console.anthropic.com/settings/keys',
		'openrouter' => 'https://openrouter.ai/keys', // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Link to the provider's API key page, not an API call.
		'gemini'     => 'https://aistudio.google.com/api-keys',
	);

	/**
	 * Apps shown first on the app step, with how each connects.
	 */
	private const POPULAR_APPS = array(
		'claude-ai'      => 'oauth',
		'chatgpt'        => 'oauth',
		'claude-desktop' => 'prompt',
		'claude-code'    => 'prompt',
		'cursor'         => 'prompt',
		'vscode'         => 'prompt',
		'codex'          => 'prompt',
		'github-copilot' => 'prompt',
	);

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings  = Settings::get_instance()->get_all();
		$providers = Provider_Factory::available_providers();
		$keys      = Api_Key_Manager::get_instance();
		$provider  = (string) $settings['provider'];
		$model     = (string) ( $settings[ $provider . '_model' ] ?? '' );

		$has_keys = array();
		$models   = array();
		foreach ( array_keys( $providers ) as $id ) {
			$has_keys[ $id ] = $keys->has_key( $id );
			$models[ $id ]   = Model_Cache::cached_ids( $id );
		}

		$apps = $this->apps();

		$state = array(
			'provider'        => $provider,
			'model'           => '' !== $model ? $model : (string) $settings['default_model'],
			'custom_base_url' => (string) $settings['custom_base_url'],
			'apps_connected'  => count( Mcp_Keys::all() ),
			'has_keys'        => $has_keys,
			'models'          => $models,
			'names'           => $providers,
			'key_urls'        => self::KEY_URLS,
			'started'         => time(),
			'urls'            => array(
				'dashboard' => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_DASHBOARD ),
				'chat'      => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CHAT ),
			),
			'i18n'            => array(
				'continue'      => __( 'Continue', 'smarto-smart-mcp' ),
				'saving'        => __( 'Saving…', 'smarto-smart-mcp' ),
				'saveFailed'    => __( 'Could not save. Check your connection and try again.', 'smarto-smart-mcp' ),
				'testing'       => __( 'Testing…', 'smarto-smart-mcp' ),
				/* translators: %d: number of models. */
				'connected'     => __( 'Connected. %d models available.', 'smarto-smart-mcp' ),
				'needKey'       => __( 'Paste an API key first.', 'smarto-smart-mcp' ),
				'needKeyOrApp'  => __( 'Paste an API key for this provider, or choose "Connect an AI app" only.', 'smarto-smart-mcp' ),
				'keySaved'      => __( 'A key is already saved for this provider. Paste a new one only to replace it.', 'smarto-smart-mcp' ),
				/* translators: %s: provider name. */
				'getKey'        => __( 'Get a key from %s', 'smarto-smart-mcp' ),
				'hasKey'        => __( 'Key saved', 'smarto-smart-mcp' ),
				'waiting'       => __( 'Waiting for your AI app to say hello…', 'smarto-smart-mcp' ),
				'waitingHint'   => __( 'Open your AI app and ask it something about your site, like "What is on my site?".', 'smarto-smart-mcp' ),
				/* translators: %s: app name. */
				'appConnected'  => __( '%s is connected', 'smarto-smart-mcp' ),
				'anApp'         => __( 'Your AI app', 'smarto-smart-mcp' ),
				'connectedNote' => __( 'It reached your site. Everything is ready.', 'smarto-smart-mcp' ),
				'timedOut'      => __( 'Nothing yet. Make sure you finished adding the site in your app, then check again.', 'smarto-smart-mcp' ),
				'toDashboard'   => __( 'Go to the Dashboard', 'smarto-smart-mcp' ),
				'finishLater'   => __( 'Finish later', 'smarto-smart-mcp' ),
				'toChat'        => __( 'Open the Chat page', 'smarto-smart-mcp' ),
				'copy'          => __( 'Copy', 'smarto-smart-mcp' ),
				'copied'        => __( 'Copied', 'smarto-smart-mcp' ),
				'showAll'       => __( 'Show all apps', 'smarto-smart-mcp' ),
				'showFewer'     => __( 'Show fewer apps', 'smarto-smart-mcp' ),
			),
		);

		echo '<div class="wrap"><hr class="wp-header-end">';

		echo '<div id="smartmcp-onboarding-state" data-settings="' . esc_attr( (string) wp_json_encode( $state ) ) . '"></div>';
		echo '<div class="smartmcp-page smcp-onboarding" id="smartmcp-onboarding-root">';

		$this->render_progress();

		echo '<div class="smcp-onboarding-body">';
		$this->render_step_choose( $providers );
		$this->render_step_apps( $apps );
		$this->render_step_check();
		$this->render_nav();
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Every client for the app step: the popular ones first, then the rest.
	 *
	 * @return array<int, array{id: string, label: string, hint: string, url: string, popular: bool}>
	 */
	private function apps(): array {
		$labels = array();
		$oauth  = array();
		foreach ( ( new Client_Registry() )->all() as $id => $client ) {
			$labels[ $id ] = (string) $client->get_label();
			$oauth[ $id ]  = $client->supports( 'oauth' );
		}

		$hints = array(
			'prompt' => __( 'Paste one message into the app', 'smarto-smart-mcp' ),
			'oauth'  => __( 'Sign in through the browser', 'smarto-smart-mcp' ),
			'config' => __( 'Add a short setup to the app', 'smarto-smart-mcp' ),
		);

		$out = array();
		foreach ( self::POPULAR_APPS as $id => $how ) {
			if ( isset( $labels[ $id ] ) ) {
				$out[] = $this->app_row( $id, $labels[ $id ], $hints[ $how ], true );
			}
		}
		foreach ( $labels as $id => $label ) {
			if ( ! isset( self::POPULAR_APPS[ $id ] ) ) {
				$out[] = $this->app_row( $id, $label, $oauth[ $id ] ? $hints['oauth'] : $hints['config'], false );
			}
		}
		return $out;
	}

	/**
	 * One app card: opens that app's guide on the Connections page.
	 *
	 * @param string $id      Client id.
	 * @param string $label   App name.
	 * @param string $hint    One line on how it connects.
	 * @param bool   $popular Shown without "Show all".
	 * @return array{id: string, label: string, hint: string, url: string, popular: bool}
	 */
	private function app_row( string $id, string $label, string $hint, bool $popular ): array {
		return array(
			'id'      => $id,
			'label'   => $label,
			'hint'    => $hint,
			'url'     => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT . '&client=' . rawurlencode( $id ) ),
			'popular' => $popular,
		);
	}

	/**
	 * Progress stepper.
	 */
	private function render_progress(): void {
		$steps = array(
			__( 'Choose', 'smarto-smart-mcp' ),
			__( 'Add to your app', 'smarto-smart-mcp' ),
			__( 'Check', 'smarto-smart-mcp' ),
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
	 * Step heading.
	 *
	 * @param string $title       Title.
	 * @param string $description Description.
	 */
	private function heading( string $title, string $description ): void {
		echo '<div class="smcp-onboarding-step-heading">';
		echo '<h2>' . esc_html( $title ) . '</h2>';
		echo '<p class="description">' . esc_html( $description ) . '</p>';
		echo '</div>';
	}

	/**
	 * Step 1: how you will use Smart MCP, and the AI for Chat when needed.
	 *
	 * @param array<string, string> $providers Provider id => label.
	 */
	private function render_step_choose( array $providers ): void {
		echo '<section class="smcp-onboarding-step is-active" data-step="1" role="tabpanel">';
		$this->heading( __( 'How do you want to use Smart MCP?', 'smarto-smart-mcp' ), __( 'You can change this any time. Pick what you want to start with.', 'smarto-smart-mcp' ) );

		$modes = array(
			'app'  => array( __( 'Connect an AI app', 'smarto-smart-mcp' ), __( 'Use Claude, ChatGPT, Cursor and other apps you already have. They bring their own AI.', 'smarto-smart-mcp' ) ),
			'chat' => array( __( 'Chat inside WordPress', 'smarto-smart-mcp' ), __( 'Talk to your site on the Chat page. Needs an API key from an AI provider.', 'smarto-smart-mcp' ) ),
			'both' => array( __( 'Both', 'smarto-smart-mcp' ), __( 'Connect an app and use the Chat page.', 'smarto-smart-mcp' ) ),
		);

		echo '<div class="smcp-choice-grid" role="radiogroup" aria-label="' . esc_attr__( 'How you will use Smart MCP', 'smarto-smart-mcp' ) . '">';
		foreach ( $modes as $value => $mode ) {
			echo '<button type="button" class="smcp-choice-card" data-mode="' . esc_attr( $value ) . '" role="radio" aria-checked="false">';
			echo '<span class="smcp-choice-title">' . esc_html( $mode[0] ) . '</span>';
			echo '<span class="smcp-choice-desc">' . esc_html( $mode[1] ) . '</span>';
			echo '<span class="smcp-choice-check" aria-hidden="true"></span>';
			echo '</button>';
		}
		echo '</div>';

		echo '<div class="smcp-ob-chatpanel" id="smcp-setup-chat-panel" hidden>';
		echo '<h3>' . esc_html__( 'Choose the AI for the Chat page', 'smarto-smart-mcp' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'The Chat page and your Telegram bot use this AI.', 'smarto-smart-mcp' ) . '</p>';

		echo '<div class="smcp-choice-grid" role="radiogroup" aria-label="' . esc_attr__( 'AI provider', 'smarto-smart-mcp' ) . '">';
		foreach ( $providers as $id => $label ) {
			echo '<button type="button" class="smcp-choice-card" data-provider="' . esc_attr( $id ) . '" role="radio" aria-checked="false">';
			echo '<span class="smcp-choice-icon" aria-hidden="true" data-provider-icon="' . esc_attr( $id ) . '">' . esc_html( self::monogram( $label ) ) . '</span>';
			echo '<span class="smcp-choice-title">' . esc_html( $label ) . '</span>';
			echo '<span class="smcp-choice-desc" data-key-state="' . esc_attr( $id ) . '"></span>';
			echo '<span class="smcp-choice-check" aria-hidden="true"></span>';
			echo '</button>';
		}
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label for="smcp-onboarding-api-key">' . esc_html__( 'API key', 'smarto-smart-mcp' ) . '</label>';
		echo '<div class="smcp-ob-inline">';
		// new-password and a unique name stop browsers filling in the WordPress password.
		echo '<input type="password" id="smcp-onboarding-api-key" name="smcp_onboarding_provider_key" class="regular-text" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" spellcheck="false" placeholder="' . esc_attr__( 'Paste your API key', 'smarto-smart-mcp' ) . '">';
		echo '<button type="button" class="button" id="smcp-onboarding-test">' . esc_html__( 'Test', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '<p class="description" id="smcp-onboarding-key-help"></p>';
		echo '</div>';

		echo '<div class="smcp-onboarding-field" id="smcp-onboarding-custom-url-field" hidden>';
		echo '<label for="smcp-onboarding-custom-url">' . esc_html__( 'Base URL', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="url" id="smcp-onboarding-custom-url" class="regular-text" placeholder="https://example.com/v1">';
		echo '</div>';

		echo '<div class="smcp-onboarding-field">';
		echo '<label for="smcp-onboarding-model">' . esc_html__( 'Model', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="text" id="smcp-onboarding-model" class="regular-text" list="smcp-onboarding-models" autocomplete="off" spellcheck="false" placeholder="' . esc_attr__( 'Type to search, or enter a model name', 'smarto-smart-mcp' ) . '">';
		echo '<datalist id="smcp-onboarding-models"></datalist>';
		echo '</div>';

		echo '<p class="smcp-status" id="smcp-onboarding-provider-status" role="status" aria-live="polite"></p>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Step 2: pick the app; its guide opens on the Connections page in a new tab.
	 *
	 * @param array<int, array{id: string, label: string, hint: string, url: string, popular: bool}> $apps Apps.
	 */
	private function render_step_apps( array $apps ): void {
		echo '<section class="smcp-onboarding-step" data-step="2" role="tabpanel" hidden>';
		$this->heading( __( 'Add this site to your app', 'smarto-smart-mcp' ), __( 'Pick your app. Its steps open in a new tab, with a link or a message ready to copy. Come back here when you are done.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-ob-appgrid" id="smcp-setup-apps">';
		foreach ( $apps as $app ) {
			$initial = strtoupper( substr( (string) preg_replace( '/[^a-z]/i', '', $app['label'] ), 0, 1 ) );
			echo '<a class="smcp-ob-appcard' . ( $app['popular'] ? '' : ' is-extra' ) . '" href="' . esc_url( $app['url'] ) . '" target="_blank" rel="noopener"' . ( $app['popular'] ? '' : ' hidden' ) . '>';
			echo '<span class="smcp-ob-appcard-icon" aria-hidden="true">' . esc_html( $initial ) . '</span>';
			echo '<span class="smcp-ob-appcard-text"><strong>' . esc_html( $app['label'] ) . '</strong><span>' . esc_html( $app['hint'] ) . '</span></span>';
			echo '</a>';
		}
		echo '</div>';
		echo '<p class="smcp-ob-more-apps"><button type="button" class="button-link" id="smcp-setup-toggle-apps" aria-expanded="false">' . esc_html__( 'Show all apps', 'smarto-smart-mcp' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Opened your app\'s steps and added the site? Choose Continue and we will wait for its first message.', 'smarto-smart-mcp' ) . '</p>';
		echo '</section>';
	}

	/**
	 * Step 3: wait for the first call, then show prompts to try.
	 */
	private function render_step_check(): void {
		echo '<section class="smcp-onboarding-step" data-step="3" role="tabpanel" hidden>';
		$this->heading( __( 'Check that it works', 'smarto-smart-mcp' ), __( 'Smart MCP is ready. Here is a quick check, and a few things to try.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-ob-wait" id="smcp-setup-wait" hidden>';
		echo '<div class="smcp-ob-wait-status" role="status" aria-live="polite">';
		echo '<span class="smcp-ob-pulse" id="smcp-setup-pulse" aria-hidden="true"></span>';
		echo '<div><strong id="smcp-setup-wait-title"></strong><span id="smcp-setup-wait-note"></span></div>';
		echo '</div>';
		echo '<button type="button" class="button" id="smcp-setup-recheck" hidden>' . esc_html__( 'Check again', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';

		echo '<div class="smcp-ob-try" id="smcp-setup-try" hidden>';
		echo '<h3>' . esc_html__( 'Try these first', 'smarto-smart-mcp' ) . '</h3>';
		$asks = array(
			__( 'Give me a quick overview of my site: pages, posts, plugins and anything that needs attention.', 'smarto-smart-mcp' ),
			__( 'Draft a short blog post about our opening hours and save it as a draft.', 'smarto-smart-mcp' ),
			__( 'Which plugins and themes have updates waiting?', 'smarto-smart-mcp' ),
			__( 'Check my latest posts for missing featured images and alt text.', 'smarto-smart-mcp' ),
		);
		echo '<ul class="smcp-ob-prompts">';
		foreach ( $asks as $ask ) {
			echo '<li><span>' . esc_html( $ask ) . '</span>';
			echo '<button type="button" class="button smcp-ob-copy" data-copy="' . esc_attr( $ask ) . '">' . esc_html__( 'Copy', 'smarto-smart-mcp' ) . '</button>';
			echo '<a class="smcp-ob-chat-link" hidden href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CHAT . '&ask=' . rawurlencode( $ask ) ) ) . '">' . esc_html__( 'Ask in Chat', 'smarto-smart-mcp' ) . '</a></li>';
		}
		echo '</ul>';
		echo '</div>';

		echo '<p class="smcp-ob-more">';
		echo esc_html__( 'Also:', 'smarto-smart-mcp' ) . ' ';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_TOOLS ) ) . '">' . esc_html__( 'Choose what the AI may do', 'smarto-smart-mcp' ) . '</a>';
		echo ' &middot; <a href="' . esc_url( Settings_Page::tab_url( 'telegram' ) ) . '">' . esc_html__( 'Set up Telegram', 'smarto-smart-mcp' ) . '</a>';
		echo '</p>';
		echo '</section>';
	}

	/**
	 * One or two letters for a provider badge.
	 *
	 * @param string $label Provider name.
	 */
	private static function monogram( string $label ): string {
		$words = preg_split( '/[\s(]+/', trim( $label ) );
		$words = is_array( $words ) ? array_values( array_filter( $words ) ) : array();
		$first = mb_substr( $words[0] ?? '?', 0, 1 );
		return mb_strtoupper( 'OpenRouter' === ( $words[0] ?? '' ) ? 'OR' : $first );
	}

	/**
	 * Navigation footer.
	 */
	private function render_nav(): void {
		echo '<footer class="smcp-onboarding-nav">';
		echo '<div>';
		echo '<button type="button" class="button" id="smcp-onboarding-back" hidden>' . esc_html__( 'Back', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="button-link" id="smcp-onboarding-skip">' . esc_html__( 'Skip for now', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '<span class="smcp-save-status" id="smcp-onboarding-save-status" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="button button-primary button-hero" id="smcp-onboarding-continue">' . esc_html__( 'Continue', 'smarto-smart-mcp' ) . '</button>';
		echo '</footer>';
	}
}
