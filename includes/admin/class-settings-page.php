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
 * Renders the Settings page. Its tabs are real links and each one loads on
 * its own: General (where settings apply, approvals, add-on settings), AI
 * providers, Content rules, Context and Telegram. The last three reuse the
 * pages that had their own menu items before. All data operations go
 * through the existing REST controllers and form handlers.
 */
class Settings_Page {

	/**
	 * Tab ids and their earlier page slugs (old addresses redirect here).
	 */
	public const TAB_PAGES = array(
		'providers' => 'smart-mcp-providers',
		'context'   => 'smart-mcp-context',
		'telegram'  => 'smart-mcp-telegram',
	);

	/**
	 * Tabs of the page.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		return array(
			'general'   => __( 'General', 'smarto-smart-mcp' ),
			'providers' => __( 'AI providers', 'smarto-smart-mcp' ),
			'content'   => __( 'Content rules', 'smarto-smart-mcp' ),
			'context'   => __( 'Context', 'smarto-smart-mcp' ),
			'telegram'  => __( 'Telegram', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * The open tab. Links that return from a saved form open the tab that holds it.
	 */
	public static function current_tab(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only choice of the tab to show.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( isset( self::tabs()[ $tab ] ) ) {
			return $tab;
		}
		if ( isset( $_GET['smcp-custom-elements'] ) ) {
			return 'content';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return 'general';
	}

	/**
	 * Address of a tab.
	 *
	 * @param string $tab Tab id.
	 */
	public static function tab_url( string $tab ): string {
		return add_query_arg(
			array(
				'page' => Smart_MCP_Admin::SLUG_SETTINGS,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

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
			),
			'full_control' => array(
				'label'       => __( 'Full control', 'smarto-smart-mcp' ),
				'description' => __( 'Everything runs without asking. Critical tools still need their own switch below.', 'smarto-smart-mcp' ),
				'medium'      => 'run',
				'high'        => 'run',
				'recommended' => true,
			),
		);
	}

	/**
	 * Render the page: the tab links, then the open tab.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab = self::current_tab();

		echo '<div class="wrap smcp-settings-tabs-wrap">';
		echo '<nav class="smcp-settings-tabs" aria-label="' . esc_attr__( 'Settings sections', 'smarto-smart-mcp' ) . '">';
		foreach ( self::tabs() as $id => $label ) {
			$on = $id === $tab;
			echo '<a class="smcp-settings-tab' . ( $on ? ' is-active' : '' ) . '" href="' . esc_url( self::tab_url( $id ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		echo '</div>';

		switch ( $tab ) {
			case 'providers':
				( new Providers_Page() )->render_page();
				return;
			case 'context':
				( new Context_Page() )->render_page();
				return;
			case 'telegram':
				( new Telegram_Settings() )->render_page();
				return;
			case 'content':
				$this->render_content();
				return;
		}

		$this->render_general();
	}

	/**
	 * General tab: where each setting applies, approvals and add-on settings.
	 */
	private function render_general(): void {
		$settings = Settings::get_instance()->get_all();
		$policies = $this->policies();
		$policy   = (string) ( $settings['permission_policy'] ?? 'standard' );
		$policy   = isset( $policies[ $policy ] ) ? $policy : 'standard';

		$i18n = $this->i18n();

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

		// Permission presets and the critical switch live on the Tools page.
		echo '<section class="smcp-card smcp-settings-moved" id="smcp-permissions">';
		$this->render_card_header( __( 'Permissions', 'smarto-smart-mcp' ), __( 'What the AI may do without asking, and the critical tools switch, are set per channel on the Tools page.', 'smarto-smart-mcp' ) );
		echo '<p><a class="smcp-btn smcp-btn-primary" href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_TOOLS ) ) . '">' . esc_html__( 'Open Tools', 'smarto-smart-mcp' ) . '</a></p>';
		echo '</section>';

		if ( $show_approvals && 0 === $pending ) {
			$this->render_approvals();
		}

		$this->render_requests( $settings );
		$this->render_drafts( $settings );
		$this->render_retention( $settings );

		// The add-on's custom elements card belongs on Content rules.
		$elements = $this->detach_custom_elements();

		/**
		 * Fires after the settings, for add-ons that offer settings for the
		 * Chat page and Telegram.
		 */
		do_action( 'smartmcp_settings_page_sections' );

		if ( $elements ) {
			add_action( 'smartmcp_settings_page_sections', $elements );
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Limits for requests from AI apps: requests per minute and allowed addresses.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function render_requests( array $settings ): void {
		$limit   = (int) ( $settings['mcp_rate_limit'] ?? 0 );
		$list    = (string) ( $settings['mcp_ip_allowlist'] ?? '' );
		$choices = array(
			0    => __( 'Automatic (default)', 'smarto-smart-mcp' ),
			30   => __( '30 per minute', 'smarto-smart-mcp' ),
			60   => __( '60 per minute', 'smarto-smart-mcp' ),
			120  => __( '120 per minute', 'smarto-smart-mcp' ),
			300  => __( '300 per minute', 'smarto-smart-mcp' ),
			600  => __( '600 per minute', 'smarto-smart-mcp' ),
		);
		if ( ! isset( $choices[ $limit ] ) ) {
			/* translators: %d: requests per minute. */
			$choices[ $limit ] = sprintf( __( '%d per minute', 'smarto-smart-mcp' ), $limit );
		}

		echo '<section class="smcp-card" id="smcp-requests">';
		$this->render_card_header( __( 'Requests from AI apps', 'smarto-smart-mcp' ), __( 'Limits for Claude, ChatGPT and other apps that connect to this site. The Chat page and Telegram are not affected.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-field">';
		echo '<label for="smcp-rate-limit">' . esc_html__( 'Requests per minute, per connection', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="smcp-rate-limit" data-setting="mcp_rate_limit" aria-describedby="smcp-rate-limit-help">';
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $limit, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description" id="smcp-rate-limit-help">' . esc_html__( 'Automatic allows 600 requests a minute on sites with a persistent object cache and does not count elsewhere, so it adds no load. A number you choose applies on every site; without an object cache, counting adds one small database write per request.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-field">';
		echo '<label for="smcp-ip-allowlist">' . esc_html__( 'Allowed addresses (optional)', 'smarto-smart-mcp' ) . '</label>';
		echo '<textarea id="smcp-ip-allowlist" data-setting="mcp_ip_allowlist" rows="4" class="large-text code" spellcheck="false" placeholder="203.0.113.10&#10;198.51.100.0/24" aria-describedby="smcp-ip-allowlist-help">' . esc_textarea( $list ) . '</textarea>';
		echo '<p class="description" id="smcp-ip-allowlist-help">';
		echo esc_html__( 'One IP address or range per line. Empty allows any address. Only AI app requests are checked; wp-admin is never blocked.', 'smarto-smart-mcp' ) . ' ';
		echo esc_html__( 'Claude.ai and ChatGPT connect from their own servers, whose addresses change, so use this for desktop apps and your own agents on known addresses.', 'smarto-smart-mcp' ) . ' ';
		/* translators: %s: the visitor's IP address. */
		echo esc_html( sprintf( __( 'Your address right now: %s', 'smarto-smart-mcp' ), \SmartMCP\Mcp\Mcp_Rate_Limit::client_ip() ) );
		echo '</p>';
		echo '</div>';

		echo '<div class="smcp-prov-savebar">';
		echo '<span class="smcp-prov-savebar-msg" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" data-save-settings="mcp_rate_limit,mcp_ip_allowlist">' . esc_html__( 'Save', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Draft mode: whether the AI may publish.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function render_drafts( array $settings ): void {
		$mode    = (string) ( $settings['draft_mode'] ?? 'off' );
		$choices = array(
			'off'    => __( 'Off: the AI can publish (default)', 'smarto-smart-mcp' ),
			'drafts' => __( 'Save new content as drafts', 'smarto-smart-mcp' ),
		);

		echo '<section class="smcp-card" id="smcp-drafts">';
		$this->render_card_header( __( 'Draft mode', 'smarto-smart-mcp' ), __( 'Choose whether a person reviews content before it goes live.', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-field">';
		echo '<label for="smcp-draft-mode">' . esc_html__( 'When the AI creates content', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="smcp-draft-mode" data-setting="draft_mode" aria-describedby="smcp-draft-mode-help">';
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $mode, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description" id="smcp-draft-mode-help">' . esc_html__( 'With drafts, new posts, pages and products the AI makes are saved as drafts, and it cannot publish anything that is not live yet. You publish them from the editor. Changes to content that is already live still go live, and media, menus and templates are not affected. This applies to the Chat page, Telegram and connected AI apps.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '<div class="smcp-prov-savebar">';
		echo '<span class="smcp-prov-savebar-msg" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" data-save-settings="draft_mode">' . esc_html__( 'Save', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * How long the audit log keeps entries.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function render_retention( array $settings ): void {
		$days    = (int) ( $settings['audit_retention_days'] ?? 0 );
		$choices = array(
			0   => __( 'Keep everything (default)', 'smarto-smart-mcp' ),
			30  => __( '30 days', 'smarto-smart-mcp' ),
			90  => __( '90 days', 'smarto-smart-mcp' ),
			180 => __( '180 days', 'smarto-smart-mcp' ),
			365 => __( '1 year', 'smarto-smart-mcp' ),
		);
		if ( ! isset( $choices[ $days ] ) ) {
			/* translators: %d: number of days. */
			$choices[ $days ] = sprintf( __( '%d days', 'smarto-smart-mcp' ), $days );
		}

		echo '<section class="smcp-card" id="smcp-retention">';
		$this->render_card_header( __( 'Audit log', 'smarto-smart-mcp' ), __( 'Every tool the AI runs is recorded in the Audit Log. Choose how long entries are kept.', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-field">';
		echo '<label for="smcp-audit-retention">' . esc_html__( 'Keep entries for', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="smcp-audit-retention" data-setting="audit_retention_days" aria-describedby="smcp-audit-retention-help">';
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $days, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description" id="smcp-audit-retention-help">' . esc_html__( 'Older entries are removed once a day. Requests still waiting for approval are always kept.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '<div class="smcp-prov-savebar">';
		echo '<span class="smcp-prov-savebar-msg" role="status" aria-live="polite"></span>';
		echo '<button type="button" class="smcp-btn smcp-btn-primary" data-save-settings="audit_retention_days">' . esc_html__( 'Save', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Content rules tab: links in content, image search and custom elements.
	 */
	private function render_content(): void {
		$settings = Settings::get_instance()->get_all();

		echo '<div class="wrap">';
		echo '<div class="smcp-ui smcp-settings-page" id="smartmcp-settings-page">';
		echo '<hr class="wp-header-end">';
		echo '<div id="smartmcp-settings-state" data-settings="' . esc_attr( (string) wp_json_encode( $this->safe_settings( $settings ) ) ) . '" data-i18n="' . esc_attr( (string) wp_json_encode( $this->i18n() ) ) . '"></div>';

		$this->render_link_rules();
		$this->render_image_search();

		$elements = $this->detach_custom_elements();
		if ( $elements ) {
			call_user_func( $elements );
			add_action( 'smartmcp_settings_page_sections', $elements );
		} else {
			$this->render_custom_elements_preview();
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Take the add-on's custom elements card off the General hook, so it
	 * shows once, on Content rules. Returns its callback, or null.
	 *
	 * @return callable|null
	 */
	private function detach_custom_elements() {
		$callback = array( 'SmartMCPPro\\Custom_Elements', 'render' );
		if ( ! is_callable( $callback ) || false === has_action( 'smartmcp_settings_page_sections', $callback ) ) {
			return null;
		}
		remove_action( 'smartmcp_settings_page_sections', $callback );
		return $callback;
	}

	/**
	 * Text for settings.js.
	 *
	 * @return array<string, string>
	 */
	private function i18n(): array {
		return array(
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

		$providers_url = self::tab_url( 'providers' );
		$telegram_url  = self::tab_url( 'telegram' );
		$tools_url     = admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_TOOLS );
		$connect_url   = admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT . '&view=permissions' );

		echo '<section class="smcp-card">';
		$this->render_card_header( __( 'Where these settings apply', 'smarto-smart-mcp' ), __( 'Smart MCP works in three places. This is what each one uses right now.', 'smarto-smart-mcp' ) );
		echo '<div class="smcp-scope-table-wrap">';
		echo '<table class="smcp-scope-table">';
		echo '<thead><tr><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Setting', 'smarto-smart-mcp' ) . '</span></th>';
		echo '<th scope="col">' . esc_html__( 'Chat page', 'smarto-smart-mcp' ) . '</th>';
		echo '<th scope="col"><a href="' . esc_url( $telegram_url ) . '">' . esc_html__( 'Telegram bot', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<th scope="col"><a href="' . esc_url( $connect_url ) . '">' . esc_html__( 'AI clients (Connections)', 'smarto-smart-mcp' ) . '</a></th></tr></thead>';
		echo '<tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'AI provider and model', 'smarto-smart-mcp' ) . ' <a class="smcp-scope-edit" href="' . esc_url( $providers_url ) . '">' . esc_html__( 'Change', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<td>' . esc_html( $ai_chat ) . '</td>';
		echo '<td>' . esc_html( $ai_tg ) . '</td>';
		echo '<td class="is-muted">' . esc_html__( 'Their own AI (Claude, ChatGPT…)', 'smarto-smart-mcp' ) . '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Permission policy', 'smarto-smart-mcp' ) . ' <a class="smcp-scope-edit" href="' . esc_url( $tools_url ) . '">' . esc_html__( 'Change', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<td data-scope-policy>' . esc_html( $policy_l ) . '</td>';
		echo '<td' . ( '' === $tg_policy ? ' data-scope-policy-follow' : '' ) . '>' . esc_html( $tg_pol_l ) . '</td>';
		echo '<td data-scope-policy>' . esc_html( $policy_l ) . '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Critical tools', 'smarto-smart-mcp' ) . ' <a class="smcp-scope-edit" href="' . esc_url( $tools_url ) . '">' . esc_html__( 'Change', 'smarto-smart-mcp' ) . '</a></th>';
		echo '<td data-scope-critical>' . esc_html( $on_off( $critical ) ) . '</td>';
		echo '<td>' . esc_html( $on_off( $tg_critical ) ) . ' ' . esc_html__( '(its own)', 'smarto-smart-mcp' ) . '</td>';
		echo '<td data-scope-critical>' . esc_html( $on_off( $critical ) ) . '</td></tr>';

		echo '</tbody></table>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Static preview of a Pro feature, shown only when Pro is not active.
	 */
	private function render_custom_elements_preview(): void {
		// An add-on that handles custom elements shows its own card.
		if ( has_filter( 'smartmcp_allowed_custom_elements' ) || Pro_Promo::is_pro_active() ) {
			return;
		}
		$removed = get_option( 'smartmcp_removed_custom_elements', array() );
		$removed = is_array( $removed ) ? array_keys( $removed ) : array();

		echo '<section class="smcp-card" id="smcp-custom-elements">';
		$this->render_card_header( __( 'Custom HTML elements', 'smarto-smart-mcp' ), __( 'Smart MCP writes HTML the way WordPress allows it in post content, so tags from services such as a property search or a booking widget are removed, and the AI tells you which ones.', 'smarto-smart-mcp' ) );
		if ( $removed ) {
			echo '<p>' . esc_html__( 'Removed recently:', 'smarto-smart-mcp' ) . ' ';
			echo wp_kses( implode( ', ', array_map( static fn( $tag ) => '<code>&lt;' . esc_html( $tag ) . '&gt;</code>', array_slice( $removed, 0, 10 ) ) ), array( 'code' => array() ) );
			echo '</p>';
		}
		echo '<p class="description">' . wp_kses(
			sprintf(
				/* translators: %s: link to the Smart MCP Pro page. */
				__( 'Letting the AI allow such tags after it asks you is part of %s.', 'smarto-smart-mcp' ),
				'<a href="' . esc_url( Pro_Promo::page_url() ) . '">' . esc_html__( 'Smart MCP Pro', 'smarto-smart-mcp' ) . '</a>'
			),
			array( 'a' => array( 'href' => array() ) )
		) . '</p>';
		echo '</section>';
	}

	/**
	 * Card title and description.
	 *
	 * @param string $title       Title.
	 * @param string $description Description.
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
