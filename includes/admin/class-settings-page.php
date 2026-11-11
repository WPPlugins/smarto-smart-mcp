<?php
/**
 * Global settings admin page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Settings\Settings;

/**
 * Renders the Settings page: where each setting applies, the permission
 * policy, critical tools, and actions waiting for approval. All data
 * operations go through the existing REST controllers.
 */
class Settings_Page {

	/**
	 * Permission policies: id => label, description, what medium and high risk actions do.
	 *
	 * @return array<string, array{label: string, description: string, medium: string, high: string, recommended?: bool}>
	 */
	private function policies(): array {
		return array(
			'strict'       => array(
				'label'       => __( 'Strict', 'smarto-smart-mcp' ),
				'description' => __( 'Asks before every change and blocks risky actions.', 'smarto-smart-mcp' ),
				'medium'      => 'ask',
				'high'        => 'block',
			),
			'standard'     => array(
				'label'       => __( 'Standard', 'smarto-smart-mcp' ),
				'description' => __( 'Everyday changes run; risky actions wait for your approval.', 'smarto-smart-mcp' ),
				'medium'      => 'run',
				'high'        => 'ask',
				'recommended' => true,
			),
			'full_control' => array(
				'label'       => __( 'Full control', 'smarto-smart-mcp' ),
				'description' => __( 'Everything runs without asking. Critical tools still need their own switch below.', 'smarto-smart-mcp' ),
				'medium'      => 'run',
				'high'        => 'run',
			),
		);
	}

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = Settings::get_instance()->get_all();
		$policies = $this->policies();
		$policy   = (string) ( $settings['permission_policy'] ?? 'standard' );
		$policy   = isset( $policies[ $policy ] ) ? $policy : 'standard';
		$critical = 1 === (int) ( $settings['allow_critical'] ?? 0 );

		$i18n = array(
			'saving'      => __( 'Saving…', 'smarto-smart-mcp' ),
			'saved'       => __( 'Saved.', 'smarto-smart-mcp' ),
			'saveFailed'  => __( 'Could not save. Try again.', 'smarto-smart-mcp' ),
			'keyEmpty'    => __( 'Paste a Pixabay API key first.', 'smarto-smart-mcp' ),
			'keyChecking' => __( 'Checking the key with Pixabay…', 'smarto-smart-mcp' ),
			'keySaved'    => __( 'Key saved. Image search uses Pixabay.', 'smarto-smart-mcp' ),
			'keyRemoved'  => __( 'Key removed. Image search uses Openverse.', 'smarto-smart-mcp' ),
			'keyConfirm'  => __( 'Remove the Pixabay key? Image search will use Openverse.', 'smarto-smart-mcp' ),
			'show'        => __( 'Show', 'smarto-smart-mcp' ),
			'hide'        => __( 'Hide', 'smarto-smart-mcp' ),
			'unsaved'     => __( 'You have unsaved changes.', 'smarto-smart-mcp' ),
			'loading'     => __( 'Loading…', 'smarto-smart-mcp' ),
			'none'        => __( 'Nothing is waiting for approval.', 'smarto-smart-mcp' ),
			'approve'     => __( 'Approve and run', 'smarto-smart-mcp' ),
			'deny'        => __( 'Deny', 'smarto-smart-mcp' ),
			/* translators: 1: user name, 2: time. */
			'requestedBy' => __( 'Requested as %1$s, %2$s', 'smarto-smart-mcp' ),
			'details'     => __( 'Details', 'smarto-smart-mcp' ),
			'approved'    => __( 'Approved. The action ran.', 'smarto-smart-mcp' ),
			/* translators: %s: error message. */
			'approvedErr' => __( 'Approved, but the action failed: %s', 'smarto-smart-mcp' ),
			'denied'      => __( 'Denied.', 'smarto-smart-mcp' ),
			'expired'     => __( 'Expired', 'smarto-smart-mcp' ),
			'loadFailed'  => __( 'Could not load approvals.', 'smarto-smart-mcp' ),
		);

		echo '<div class="wrap">';
		echo '<div class="smcp-ui smcp-settings-page" id="smartmcp-settings-page">';

		echo '<hr class="wp-header-end">';

		echo '<div id="smartmcp-settings-state" data-settings="' . esc_attr( wp_json_encode( $this->safe_settings( $settings ) ) ) . '" data-i18n="' . esc_attr( wp_json_encode( $i18n ) ) . '"></div>';

		$this->render_scope( $settings, $policies );

		// Approvals only matter when something waits or a policy can ask; when
		// something waits it goes first so it is seen.
		$pending        = self::pending_count();
		$show_approvals = $pending > 0 || 'full_control' !== $policy;
		if ( $pending > 0 ) {
			$this->render_approvals();
		}

		// ---------- Permissions.
		echo '<section class="smcp-card" id="smcp-permissions">';
		$this->render_card_header( __( 'Permissions', 'smarto-smart-mcp' ), __( 'Reading and other low-risk actions always run. Choose what happens to changes and risky actions.', 'smarto-smart-mcp' ) );

		echo '<fieldset class="smcp-policy-grid">';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Permission policy', 'smarto-smart-mcp' ) . '</legend>';
		$verbs = array(
			'run'   => __( 'runs', 'smarto-smart-mcp' ),
			'ask'   => __( 'asks you', 'smarto-smart-mcp' ),
			'block' => __( 'blocked', 'smarto-smart-mcp' ),
		);
		foreach ( $policies as $id => $p ) {
			echo '<label class="smcp-policy' . ( $id === $policy ? ' is-selected' : '' ) . '">';
			echo '<input type="radio" name="smcp-permission-policy" value="' . esc_attr( $id ) . '" ' . checked( $policy, $id, false ) . '>';
			echo '<span class="smcp-policy-head"><strong>' . esc_html( $p['label'] ) . '</strong>';
			if ( ! empty( $p['recommended'] ) ) {
				echo '<span class="smcp-policy-badge">' . esc_html__( 'Recommended', 'smarto-smart-mcp' ) . '</span>';
			}
			echo '</span>';
			echo '<span class="smcp-policy-desc">' . esc_html( $p['description'] ) . '</span>';
			echo '<span class="smcp-policy-rules">';
			echo '<span class="smcp-policy-rule is-' . esc_attr( $p['medium'] ) . '">' . esc_html__( 'Changes:', 'smarto-smart-mcp' ) . ' ' . esc_html( $verbs[ $p['medium'] ] ) . '</span>';
			echo '<span class="smcp-policy-rule is-' . esc_attr( $p['high'] ) . '">' . esc_html__( 'Risky:', 'smarto-smart-mcp' ) . ' ' . esc_html( $verbs[ $p['high'] ] ) . '</span>';
			echo '</span>';
			echo '</label>';
		}
		echo '</fieldset>';

		echo '<div class="smcp-toggle-group">';
		echo '<div class="smcp-toggle-row">';
		echo '<div class="smcp-toggle-info">';
		echo '<label class="smcp-toggle-label" for="smcp-allow-critical">' . esc_html__( 'Critical tools', 'smarto-smart-mcp' ) . '</label>';
		echo '<span class="smcp-toggle-sub">' . esc_html__( 'The most powerful tools, added by extensions such as Smart MCP Pro (for example running PHP code). When off they are blocked on the Chat page and for AI clients. The Telegram bot has its own switch.', 'smarto-smart-mcp' ) . '</span>';
		echo '</div>';
		echo '<label class="smcp-switch">';
		echo '<input type="checkbox" id="smcp-allow-critical" value="1" ' . checked( $critical, true, false ) . '>';
		echo '<span class="smcp-slider"></span>';
		echo '</label>';
		echo '</div>';
		echo '</div>';

		echo '<p class="smcp-settings-note">' . esc_html__( 'These choices never go beyond WordPress permissions: the account the AI works as still needs the capability for every action.', 'smarto-smart-mcp' ) . '</p>';

		echo '<div class="smcp-prov-savebar smcp-settings-savebar" id="smcp-settings-savebar">';
		echo '<span id="smcp-save-status" class="smcp-prov-savebar-msg" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" id="smcp-save">' . esc_html__( 'Save settings', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '</section>';

		if ( $show_approvals && 0 === $pending ) {
			$this->render_approvals();
		}

		$this->render_link_rules();
		$this->render_image_search();

		/**
		 * Fires after the settings, for add-ons that offer settings for the
		 * Chat page and Telegram.
		 */
		do_action( 'smartmcp_settings_page_sections' );

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Which post types may get internal and external links from the AI.
	 */
	private function render_link_rules(): void {
		echo '<section class="smcp-card" id="smcp-link-rules">';
		$this->render_card_header( __( 'Links in content', 'smarto-smart-mcp' ), __( 'When the AI writes or edits content, it adds internal links to related posts and pages like an SEO writer: a few per post, based on its length, on natural anchor text. Choose where links are allowed. Links a type does not allow are removed from what the AI writes.', 'smarto-smart-mcp' ) );
		echo '<table class="widefat striped smcp-link-rules"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Content type', 'smarto-smart-mcp' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Internal links', 'smarto-smart-mcp' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'External links', 'smarto-smart-mcp' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( \SmartMCP\Services\Link_Policy::post_types() as $type => $label ) {
			$rule = \SmartMCP\Services\Link_Policy::rule( $type );
			echo '<tr data-link-type="' . esc_attr( $type ) . '">';
			echo '<td><strong>' . esc_html( $label ) . '</strong> <code>' . esc_html( $type ) . '</code></td>';
			foreach ( array( 'internal', 'external' ) as $kind ) {
				echo '<td><label class="smcp-switch"><input type="checkbox" data-link-kind="' . esc_attr( $kind ) . '" value="1" ' . checked( $rule[ $kind ], true, false ) . ' aria-label="' . esc_attr( $label . ': ' . ( 'internal' === $kind ? __( 'Internal links', 'smarto-smart-mcp' ) : __( 'External links', 'smarto-smart-mcp' ) ) ) . '"><span class="smcp-slider"></span></label></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<p class="smcp-settings-note">' . esc_html__( 'By default posts and pages allow both, and products and other custom content types allow internal links only. The AI only adds external links to real sources it is sure of, and never more than a few.', 'smarto-smart-mcp' ) . '</p>';
		echo '<div class="smcp-prov-savebar">';
		echo '<span id="smcp-links-status" class="smcp-prov-savebar-msg" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" id="smcp-links-save">' . esc_html__( 'Save link rules', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Optional Pixabay API key for the image search.
	 */
	private function render_image_search(): void {
		$key     = \SmartMCP\Settings\Api_Key_Manager::get_instance()->get_key( 'pixabay' );
		$has_key = '' !== $key;

		echo '<section class="smcp-card" id="smcp-image-search">';
		$this->render_card_header( __( 'Image search', 'smarto-smart-mcp' ), __( 'When you ask for an image without a link, the AI finds a free photo. It uses Openverse (WordPress.org) by default. Add a free Pixabay API key to search Pixabay instead and to upload images from Pixabay page links.', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-field">';
		echo '<label for="smcp-pixabay-key">' . esc_html__( 'Pixabay API key (optional)', 'smarto-smart-mcp' ) . '</label>';

		echo '<div class="smcp-prov-key-saved" id="smcp-pixabay-saved"' . ( $has_key ? '' : ' hidden' ) . '>';
		echo '<code>' . esc_html( $has_key ? substr( $key, 0, 6 ) . '…' . substr( $key, -4 ) : '' ) . '</code>';
		echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-btn-sm" id="smcp-pixabay-replace">' . esc_html__( 'Replace', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="smcp-btn smcp-btn-danger-text smcp-btn-sm" id="smcp-pixabay-remove">' . esc_html__( 'Remove', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';

		echo '<div class="smcp-prov-key-new" id="smcp-pixabay-new"' . ( $has_key ? ' hidden' : '' ) . '>';
		echo '<input type="password" id="smcp-pixabay-key" name="smcp_pixabay_key" class="smcp-prov-input" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" spellcheck="false" placeholder="' . esc_attr__( 'Paste your Pixabay API key', 'smarto-smart-mcp' ) . '">';
		echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-btn-sm" id="smcp-pixabay-toggle">' . esc_html__( 'Show', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="smcp-btn smcp-btn-primary smcp-btn-sm" id="smcp-pixabay-save">' . esc_html__( 'Save key', 'smarto-smart-mcp' ) . '</button>';
		if ( $has_key ) {
			echo '<button type="button" class="smcp-btn smcp-btn-text smcp-btn-sm" id="smcp-pixabay-cancel">' . esc_html__( 'Cancel', 'smarto-smart-mcp' ) . '</button>';
		}
		echo '</div>';

		echo '<p class="description">';
		printf(
			/* translators: %s: Link to the Pixabay API page. */
			esc_html__( 'Get a free key from %s. The key is checked with Pixabay before it is saved, and stored encrypted on this site.', 'smarto-smart-mcp' ),
			'<a href="https://pixabay.com/api/docs/#api_search_images" target="_blank" rel="noopener noreferrer">Pixabay <span aria-hidden="true">&#8599;</span></a>'
		);
		echo '</p>';
		echo '<p id="smcp-pixabay-status" class="smcp-prov-msg' . ( $has_key ? ' is-ok' : '' ) . '" role="status" aria-live="polite">' . esc_html( $has_key ? __( 'Image search uses Pixabay.', 'smarto-smart-mcp' ) : __( 'Image search uses Openverse.', 'smarto-smart-mcp' ) ) . '</p>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Requests from AI clients that wait for an administrator.
	 */
	private function render_approvals(): void {
		echo '<section class="smcp-card" id="smcp-approvals">';
		$this->render_card_header( __( 'Waiting for approval', 'smarto-smart-mcp' ), __( 'Claude, ChatGPT and other AI clients cannot show the Approve button of your site, so their requests wait here. The Chat page and the Telegram bot ask you right where you chat. Approving runs the action right away.', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-approvals-list" id="smcp-approvals-list" aria-live="polite"></div>';
		echo '</section>';
	}

	/**
	 * Number of approval requests still waiting and not expired.
	 */
	public static function pending_count(): int {
		static $count = null;
		if ( null === $count ) {
			$manager = new \SmartMCP\Permissions\Approval_Manager();
			$count   = 0;
			foreach ( $manager->list(
				array(
					'status' => 'pending',
					'limit'  => 50,
				)
			) as $approval ) {
				if ( ! $manager->is_expired( (int) $approval->id ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * "Where these settings apply": the values in force per channel.
	 *
	 * @param array<string, mixed>                $settings Settings.
	 * @param array<string, array<string, mixed>> $policies Policies.
	 */
	private function render_scope( array $settings, array $policies ): void {
		$names     = array(
			'openai'     => 'OpenAI',
			'anthropic'  => 'Anthropic (Claude)',
			'openrouter' => 'OpenRouter',
			'gemini'     => 'Google Gemini',
			'custom'     => __( 'Custom provider', 'smarto-smart-mcp' ),
		);
		$available = Provider_Factory::available_providers();

		$provider = (string) ( $settings['provider'] ?? 'openai' );
		$model    = (string) ( $settings[ $provider . '_model' ] ?? '' );
		$model    = '' !== $model ? $model : (string) ( $settings['default_model'] ?? '' );
		$ai_chat  = ( $names[ $provider ] ?? $provider ) . ( '' !== $model ? ', ' . $model : '' );

		$tg_provider = (string) ( $settings['telegram_provider'] ?? '' );
		$tg_model    = (string) ( $settings['telegram_model'] ?? '' );
		$ai_tg       = '' === $tg_provider && '' === $tg_model
			? __( 'Same as Chat page', 'smarto-smart-mcp' )
			: ( '' !== $tg_provider && isset( $available[ $tg_provider ] ) ? $names[ $tg_provider ] ?? $tg_provider : ( $names[ $provider ] ?? $provider ) ) . ( '' !== $tg_model ? ', ' . $tg_model : '' );

		$policy    = (string) ( $settings['permission_policy'] ?? 'standard' );
		$policy_l  = $policies[ $policy ]['label'] ?? $policy;
		$tg_policy = (string) ( $settings['telegram_permission_policy'] ?? '' );
		$tg_pol_l  = '' === $tg_policy ? __( 'Same as Chat page', 'smarto-smart-mcp' ) : ( $policies[ $tg_policy ]['label'] ?? $tg_policy ) . ' ' . __( '(its own)', 'smarto-smart-mcp' );

		$critical    = 1 === (int) ( $settings['allow_critical'] ?? 0 );
		$tg_critical = 1 === (int) ( $settings['telegram_allow_critical'] ?? 0 );
		$on_off      = static function ( bool $on ): string {
			return $on ? __( 'On', 'smarto-smart-mcp' ) : __( 'Off', 'smarto-smart-mcp' );
		};

		$providers_url = admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_PROVIDERS );
		$telegram_url  = admin_url( 'admin.php?page=smart-mcp-telegram' );
		$connect_url   = admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT );

		echo '<section class="smcp-card">';
		$this->render_card_header( __( 'Where these settings apply', 'smarto-smart-mcp' ), __( 'Smart MCP works in three places. This is what each one uses right now.', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-scope-table-wrap">';
		echo '<table class="smcp-scope-table">';
		echo '<thead><tr><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Setting', 'smarto-smart-mcp' ) . '</span></th>';
		echo '<th scope="col">' . esc_html__( 'Chat page', 'smarto-smart-mcp' ) . '</th>';
		echo '<th scope="col"><a href="' . esc_url( $telegram_url ) . '">' . esc_html__( 'Telegram bot', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<th scope="col"><a href="' . esc_url( $connect_url ) . '">' . esc_html__( 'AI clients (Connect)', 'smarto-smart-mcp' ) . '</a></th></tr></thead>';
		echo '<tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'AI provider and model', 'smarto-smart-mcp' ) . ' <a class="smcp-scope-edit" href="' . esc_url( $providers_url ) . '">' . esc_html__( 'Change', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<td>' . esc_html( $ai_chat ) . '</td>';
		echo '<td>' . esc_html( $ai_tg ) . '</td>';
		echo '<td class="is-muted">' . esc_html__( 'Their own AI (Claude, ChatGPT…)', 'smarto-smart-mcp' ) . '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Permission policy', 'smarto-smart-mcp' ) . ' <a class="smcp-scope-edit" href="#smcp-permissions">' . esc_html__( 'Change', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<td data-scope-policy>' . esc_html( $policy_l ) . '</td>';
		echo '<td' . ( '' === $tg_policy ? ' data-scope-policy-follow' : '' ) . '>' . esc_html( $tg_pol_l ) . '</td>';
		echo '<td data-scope-policy>' . esc_html( $policy_l ) . '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Critical tools', 'smarto-smart-mcp' ) . ' <a class="smcp-scope-edit" href="#smcp-permissions">' . esc_html__( 'Change', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<td data-scope-critical>' . esc_html( $on_off( $critical ) ) . '</td>';
		echo '<td>' . esc_html( $on_off( $tg_critical ) ) . ' ' . esc_html__( '(its own)', 'smarto-smart-mcp' ) . '</td>';
		echo '<td data-scope-critical>' . esc_html( $on_off( $critical ) ) . '</td></tr>';

		echo '</tbody></table>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Card heading.
	 *
	 * @param string $title       Card title.
	 * @param string $description Card description.
	 */
	private function render_card_header( string $title, string $description ): void {
		echo '<div class="smcp-card-header">';
		echo '<div class="smcp-card-title-area">';
		echo '<h2>' . esc_html( $title ) . '</h2>';
		echo '<p>' . esc_html( $description ) . '</p>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Settings safe to embed in the page (no secrets).
	 *
	 * @param array<string, mixed> $settings Full settings.
	 * @return array<string, mixed>
	 */
	private function safe_settings( array $settings ): array {
		$labels = array();
		foreach ( $this->policies() as $id => $p ) {
			$labels[ $id ] = $p['label'];
		}
		return array(
			'permission_policy' => $settings['permission_policy'] ?? 'standard',
			'allow_critical'    => (int) ( $settings['allow_critical'] ?? 0 ),
			'policy_labels'     => $labels,
			'on'                => __( 'On', 'smarto-smart-mcp' ),
			'off'               => __( 'Off', 'smarto-smart-mcp' ),
		);
	}
}
