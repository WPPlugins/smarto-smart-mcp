<?php
/**
 * Getting Started wizard.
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
 * A short wizard: what Smart MCP does, the AI for the Chat page, the
 * permission policy, and where else to use it. Every step saves as you go.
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
	 * Apps shown on the Apps step, with how each connects.
	 */
	private const APPS = array(
		'claude-desktop' => 'prompt',
		'chatgpt'        => 'oauth',
		'claude-ai'      => 'oauth',
		'codex'          => 'prompt',
		'claude-code'    => 'prompt',
		'cursor'         => 'prompt',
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

		$state = array(
			'provider'          => $provider,
			'model'             => '' !== $model ? $model : (string) $settings['default_model'],
			'custom_base_url'   => (string) $settings['custom_base_url'],
			'permission_policy' => (string) $settings['permission_policy'],
			'allow_critical'    => (int) $settings['allow_critical'],
			'apps_connected'    => count( Mcp_Keys::all() ),
			'has_critical'      => self::has_critical_tools(),
			'has_keys'          => $has_keys,
			'models'            => $models,
			'names'             => $providers,
			'key_urls'          => self::KEY_URLS,
			'i18n'              => array(
				'continue'    => __( 'Continue', 'smarto-smart-mcp' ),
				'finish'      => __( 'Finish setup', 'smarto-smart-mcp' ),
				'saving'      => __( 'Saving…', 'smarto-smart-mcp' ),
				'saveFailed'  => __( 'Could not save. Check your connection and try again.', 'smarto-smart-mcp' ),
				'testing'     => __( 'Testing…', 'smarto-smart-mcp' ),
				/* translators: %d: number of models. */
				'connected'   => __( 'Connected. %d models available.', 'smarto-smart-mcp' ),
				'needKey'     => __( 'Paste an API key first.', 'smarto-smart-mcp' ),
				'needKeyOrSkip' => __( 'Paste an API key for this provider, or choose "Skip this step".', 'smarto-smart-mcp' ),
				'change'      => __( 'Change', 'smarto-smart-mcp' ),
				'keySaved'    => __( 'A key is already saved for this provider. Paste a new one only to replace it.', 'smarto-smart-mcp' ),
				/* translators: %s: provider name. */
				'getKey'      => __( 'Get a key from %s', 'smarto-smart-mcp' ),
				'hasKey'      => __( 'Key saved', 'smarto-smart-mcp' ),
				'yes'         => __( 'On', 'smarto-smart-mcp' ),
				'no'          => __( 'Off', 'smarto-smart-mcp' ),
				'aiChat'      => __( 'AI for Chat and Telegram', 'smarto-smart-mcp' ),
				'policy'      => __( 'Permission policy', 'smarto-smart-mcp' ),
				'critical'    => __( 'Critical tools', 'smarto-smart-mcp' ),
				'clients'     => __( 'Connected AI apps', 'smarto-smart-mcp' ),
				'noneYet'     => __( 'None yet', 'smarto-smart-mcp' ),
				'notSet'      => __( 'Not set up', 'smarto-smart-mcp' ),
				'policyNames' => array(
					'full_control' => __( 'Full control', 'smarto-smart-mcp' ),
					'standard'     => __( 'Standard', 'smarto-smart-mcp' ),
					'strict'       => __( 'Strict', 'smarto-smart-mcp' ),
				),
			),
		);

		echo '<div class="wrap"><hr class="wp-header-end">';

		echo '<div id="smartmcp-onboarding-state" data-settings="' . esc_attr( (string) wp_json_encode( $state ) ) . '"></div>';
		echo '<div class="smartmcp-page smcp-onboarding" id="smartmcp-onboarding-root">';

		$this->render_progress();

		echo '<div class="smcp-onboarding-body">';
		$this->render_step_welcome();
		$this->render_step_ai( $providers );
		$this->render_step_permissions();
		$this->render_step_more();
		$this->render_step_done();
		$this->render_nav();
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Progress stepper.
	 */
	private function render_progress(): void {
		$steps = array(
			__( 'Welcome', 'smarto-smart-mcp' ),
			__( 'AI', 'smarto-smart-mcp' ),
			__( 'Permissions', 'smarto-smart-mcp' ),
			__( 'Apps', 'smarto-smart-mcp' ),
			__( 'Done', 'smarto-smart-mcp' ),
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
	 * Step 1: what Smart MCP does and where it works.
	 */
	private function render_step_welcome(): void {
		echo '<section class="smcp-onboarding-step is-active" data-step="1" role="tabpanel">';
		echo '<div class="smcp-onboarding-hero">';
		echo '<h2>' . esc_html__( 'Let AI work on your site, safely', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p>' . esc_html__( 'Ask in plain language to write posts, edit pages, design with Elementor, Divi or the block editor, manage media, comments and store content, and change the settings of your other plugins. You decide what runs without asking, and every action is recorded in the Audit Log.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		$places = array(
			array( __( 'Chat page', 'smarto-smart-mcp' ), __( 'Chat with your site right here in WordPress, using your own AI provider key.', 'smarto-smart-mcp' ) ),
			array( __( 'Claude, ChatGPT and other apps', 'smarto-smart-mcp' ), __( 'Connect the AI apps you already use. They bring their own AI.', 'smarto-smart-mcp' ) ),
			array( __( 'Telegram', 'smarto-smart-mcp' ), __( 'Talk to your site from your phone through your own private bot.', 'smarto-smart-mcp' ) ),
		);
		echo '<ul class="smcp-ob-places">';
		foreach ( $places as $place ) {
			echo '<li><strong>' . esc_html( $place[0] ) . '</strong><span>' . esc_html( $place[1] ) . '</span></li>';
		}
		echo '</ul>';
		echo '</section>';
	}

	/**
	 * Step 2: AI provider, key and model for the Chat page and Telegram.
	 *
	 * @param array<string, string> $providers Provider id => label.
	 */
	private function render_step_ai( array $providers ): void {
		echo '<section class="smcp-onboarding-step" data-step="2" role="tabpanel" hidden>';
		$this->heading( __( 'Choose the AI for the Chat page', 'smarto-smart-mcp' ), __( 'The Chat page and your Telegram bot use this AI. Only connecting Claude or ChatGPT? You can skip this step, they bring their own AI.', 'smarto-smart-mcp' ) );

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
		echo '</section>';
	}

	/**
	 * Step 3: permission policy and critical tools.
	 */
	private function render_step_permissions(): void {
		$policies = array(
			'full_control' => array( __( 'Full control', 'smarto-smart-mcp' ), __( 'Everything runs without asking. Best for personal sites.', 'smarto-smart-mcp' ), 'run', 'run' ),
			'standard'     => array( __( 'Standard', 'smarto-smart-mcp' ), __( 'Everyday changes run; risky actions ask you first.', 'smarto-smart-mcp' ), 'run', 'ask' ),
			'strict'       => array( __( 'Strict', 'smarto-smart-mcp' ), __( 'Every change asks you first; risky actions are blocked.', 'smarto-smart-mcp' ), 'ask', 'block' ),
		);
		$verbs    = array(
			'run'   => __( 'runs', 'smarto-smart-mcp' ),
			'ask'   => __( 'asks you', 'smarto-smart-mcp' ),
			'block' => __( 'blocked', 'smarto-smart-mcp' ),
		);

		echo '<section class="smcp-onboarding-step" data-step="3" role="tabpanel" hidden>';
		$this->heading( __( 'How much should the AI ask first?', 'smarto-smart-mcp' ), __( 'Reading is always allowed. When an action needs your OK, you get Approve and Deny buttons right in the Chat page or in Telegram.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-choice-grid" role="radiogroup" aria-label="' . esc_attr__( 'Permission policy', 'smarto-smart-mcp' ) . '">';
		foreach ( $policies as $value => $p ) {
			echo '<button type="button" class="smcp-choice-card smcp-policy-card" data-policy="' . esc_attr( $value ) . '" role="radio" aria-checked="false">';
			echo '<span class="smcp-choice-title">' . esc_html( $p[0] ) . '</span>';
			echo '<span class="smcp-choice-desc">' . esc_html( $p[1] ) . '</span>';
			echo '<span class="smcp-ob-rules">';
			echo '<span class="smcp-ob-rule is-' . esc_attr( $p[2] ) . '">' . esc_html__( 'Changes:', 'smarto-smart-mcp' ) . ' ' . esc_html( $verbs[ $p[2] ] ) . '</span>';
			echo '<span class="smcp-ob-rule is-' . esc_attr( $p[3] ) . '">' . esc_html__( 'Risky:', 'smarto-smart-mcp' ) . ' ' . esc_html( $verbs[ $p[3] ] ) . '</span>';
			echo '</span>';
			echo '<span class="smcp-choice-check" aria-hidden="true"></span>';
			echo '</button>';
		}
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'smcp-onboarding-allow-critical', __( 'Critical tools', 'smarto-smart-mcp' ), __( 'The most powerful tools, added by extensions such as Smart MCP Pro. Leave off unless you need them.', 'smarto-smart-mcp' ) );
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Step 4: other places to use Smart MCP.
	 */
	private function render_step_more(): void {
		echo '<section class="smcp-onboarding-step" data-step="4" role="tabpanel" hidden>';
		$this->heading( __( 'Use it from your AI apps (optional)', 'smarto-smart-mcp' ), __( 'Only for apps that bring their own AI, like Claude Desktop or ChatGPT. The AI you chose in step 2 already works on the Chat page and needs nothing here. Pick an app and the Connect page opens with it ready.', 'smarto-smart-mcp' ) );

		$hints  = array(
			'prompt' => __( 'Paste one message into the app', 'smarto-smart-mcp' ),
			'oauth'  => __( 'Sign in through the browser', 'smarto-smart-mcp' ),
		);
		$labels = array();
		foreach ( ( new Client_Registry() )->all() as $id => $client ) {
			$labels[ $id ] = (string) $client->get_label();
		}

		echo '<div class="smcp-ob-appgrid">';
		foreach ( self::APPS as $id => $how ) {
			if ( ! isset( $labels[ $id ] ) ) {
				continue;
			}
			$initial = strtoupper( substr( (string) preg_replace( '/[^a-z]/i', '', $labels[ $id ] ), 0, 1 ) );
			echo '<a class="smcp-ob-appcard" href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT . '&client=' . $id ) ) . '">';
			echo '<span class="smcp-ob-appcard-icon" aria-hidden="true">' . esc_html( $initial ) . '</span>';
			echo '<span class="smcp-ob-appcard-text"><strong>' . esc_html( $labels[ $id ] ) . '</strong><span>' . esc_html( $hints[ $how ] ) . '</span></span>';
			echo '</a>';
		}
		echo '</div>';
		echo '<p class="smcp-ob-more-apps"><a href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT ) ) . '">' . esc_html__( 'Other apps: VS Code, GitHub Copilot, Antigravity, Windsurf and more', 'smarto-smart-mcp' ) . '</a></p>';

		echo '<div class="smcp-ob-apps">';

		echo '<div class="smcp-ob-app">';
		echo '<div class="smcp-ob-app-text"><strong>' . esc_html__( 'Telegram bot', 'smarto-smart-mcp' ) . '</strong>';
		echo '<span>' . esc_html__( 'Create a bot, paste its token and link your chat. Only your chat can use it.', 'smarto-smart-mcp' ) . '</span></div>';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=smart-mcp-telegram' ) ) . '">' . esc_html__( 'Set up Telegram', 'smarto-smart-mcp' ) . '</a>';
		echo '</div>';

		echo '</div>';
		echo '</section>';
	}

	/**
	 * Step 5: summary and next steps.
	 */
	private function render_step_done(): void {
		echo '<section class="smcp-onboarding-step" data-step="5" role="tabpanel" hidden>';
		$this->heading( __( 'You are all set', 'smarto-smart-mcp' ), __( 'Here is how Smart MCP is set up. Change anything later under AI Providers, Settings, Connect and Telegram Bot.', 'smarto-smart-mcp' ) );
		echo '<ul class="smcp-onboarding-summary" id="smcp-onboarding-summary"></ul>';
		echo '<div class="smcp-onboarding-success hidden" id="smcp-onboarding-success">';
		echo '<span class="smcp-onboarding-check" aria-hidden="true"></span>';
		echo '<h3>' . esc_html__( 'Setup complete', 'smarto-smart-mcp' ) . '</h3>';
		echo '<p>' . esc_html__( 'Try one of these. It opens the Chat page with the request typed in, ready to send.', 'smarto-smart-mcp' ) . '</p>';
		$asks = array(
			__( 'Give me a quick overview of my site: pages, posts, plugins and anything that needs attention.', 'smarto-smart-mcp' ),
			__( 'Draft a short blog post about our opening hours and save it as a draft.', 'smarto-smart-mcp' ),
			__( 'Which plugins and themes have updates waiting?', 'smarto-smart-mcp' ),
			__( 'Check my latest posts for missing featured images and alt text.', 'smarto-smart-mcp' ),
		);
		echo '<ul class="smcp-ob-asks">';
		foreach ( $asks as $ask ) {
			echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CHAT . '&ask=' . rawurlencode( $ask ) ) ) . '">' . esc_html( $ask ) . '</a></li>';
		}
		echo '</ul>';
		echo '<div class="smcp-ob-next">';
		echo '<a class="button button-primary button-hero" href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CHAT ) ) . '">' . esc_html__( 'Open the Chat page', 'smarto-smart-mcp' ) . '</a>';
		echo '<a class="button button-hero" href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT ) ) . '">' . esc_html__( 'Connect an AI app', 'smarto-smart-mcp' ) . '</a>';
		echo '</div>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Whether any registered tool is critical, so the toggle means something.
	 */
	private static function has_critical_tools(): bool {
		foreach ( \SmartMCP\Tools\Tool_Registry::get_instance()->all() as $tool ) {
			if ( \SmartMCP\Tools\Tool_Interface::RISK_CRITICAL === $tool->get_risk_level() ) {
				return true;
			}
		}
		return false;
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
	 * Switch-style toggle row.
	 *
	 * @param string $id    Checkbox id.
	 * @param string $label Toggle label.
	 * @param string $sub   Optional sub-label.
	 */
	private function render_toggle( string $id, string $label, string $sub = '' ): void {
		echo '<div class="smcp-toggle-row">';
		echo '<div class="smcp-toggle-info">';
		echo '<label class="smcp-toggle-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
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
	 * Navigation footer.
	 */
	private function render_nav(): void {
		echo '<footer class="smcp-onboarding-nav">';
		echo '<div>';
		echo '<button type="button" class="button" id="smcp-onboarding-back" hidden>' . esc_html__( 'Back', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="button-link" id="smcp-onboarding-skip" hidden>' . esc_html__( 'Skip this step', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '<span class="smcp-save-status" id="smcp-onboarding-save-status" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="button button-primary button-hero" id="smcp-onboarding-continue">' . esc_html__( 'Continue', 'smarto-smart-mcp' ) . '</button>';
		echo '</footer>';
	}
}
