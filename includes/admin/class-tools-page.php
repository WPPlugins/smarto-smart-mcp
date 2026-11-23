<?php
/**
 * Tools page: choose which tools the AI can use and which ask first.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page shell. The list, counts and saving are drawn by tools.js from the REST API.
 */
final class Tools_Page {

	/**
	 * Preset cards: value => label and description.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function presets(): array {
		return array(
			'strict'       => array(
				'label'       => __( 'Strict', 'smarto-smart-mcp' ),
				'description' => __( 'Asks before every change and blocks risky actions.', 'smarto-smart-mcp' ),
			),
			'standard'     => array(
				'label'       => __( 'Standard', 'smarto-smart-mcp' ),
				'description' => __( 'Everyday changes run; risky actions wait for your approval.', 'smarto-smart-mcp' ),
			),
			'full_control' => array(
				'label'       => __( 'Full control', 'smarto-smart-mcp' ),
				'description' => __( 'Everything runs without asking. Critical tools still need their own switch below.', 'smarto-smart-mcp' ),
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

		echo '<div class="wrap smcp-app smcp-tools"><hr class="wp-header-end">';
		echo '<div id="smcp-tools-app" class="smcp-tools-app" data-channel="' . esc_attr( self::current_channel() ) . '">';
		$this->summary_card();
		$this->channel_card();
		$this->preset_card();
		$this->critical_card();
		$this->extensions_card();
		$this->list_card();
		$this->hold_card();
		$this->reload_note();
		$this->save_bar();
		echo '</div></div>';
	}

	/**
	 * Channel keys the page can show.
	 *
	 * @return string[]
	 */
	private static function channel_keys(): array {
		return array( 'external', 'chat', 'telegram' );
	}

	/**
	 * The channel picked in the address (?channel=), AI apps by default.
	 *
	 * @return string
	 */
	public static function current_channel(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view choice, nothing is saved.
		$channel = isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '';
		return in_array( $channel, self::channel_keys(), true ) ? $channel : 'external';
	}

	/**
	 * Counts and the reset button.
	 */
	private function summary_card(): void {
		echo '<section class="smcp-dash-card smcp-tools-summary-card">';
		echo '<div id="smcp-tools-summary" class="smcp-tools-summary" aria-live="polite"></div>';
		echo '<button type="button" class="smcp-dash-btn is-ghost is-sm" id="smcp-tools-reset">' . esc_html__( 'Reset to default', 'smarto-smart-mcp' ) . '</button>';
		echo '</section>';
	}

	/**
	 * Where the settings apply.
	 */
	private function channel_card(): void {
		$channels = array(
			'external' => __( 'AI apps', 'smarto-smart-mcp' ),
			'chat'     => __( 'Chat page', 'smarto-smart-mcp' ),
			'telegram' => __( 'Telegram', 'smarto-smart-mcp' ),
		);

		echo '<section class="smcp-dash-card smcp-tools-channel-card">';
		echo '<div class="smcp-tools-label" id="smcp-tools-channel-label">' . esc_html__( 'Applies to', 'smarto-smart-mcp' ) . '</div>';
		echo '<nav class="smcp-tools-seg" id="smcp-tools-channel" aria-labelledby="smcp-tools-channel-label">';
		$current = self::current_channel();
		foreach ( $channels as $key => $label ) {
			$url = add_query_arg(
				array(
					'page'    => Smart_MCP_Admin::SLUG_TOOLS,
					'channel' => $key,
				),
				admin_url( 'admin.php' )
			);
			echo '<a class="smcp-tools-seg-btn" href="' . esc_url( $url ) . '" data-channel="' . esc_attr( $key ) . '"' . ( $current === $key ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</div>';
		echo '<span class="smcp-dash-muted" id="smcp-tools-channel-note" aria-live="polite"></span>';
		echo '</section>';
	}

	/**
	 * Permission preset cards.
	 */
	private function preset_card(): void {
		echo '<section class="smcp-dash-card">';
		echo '<h2>' . esc_html__( 'Permissions', 'smarto-smart-mcp' ) . '</h2>';
		echo '<span class="smcp-dash-muted">' . esc_html__( 'Reading and other low-risk actions always run. Choose what happens to changes and risky actions.', 'smarto-smart-mcp' ) . '</span>';
		echo '<div class="smcp-tools-presets" id="smcp-tools-presets" role="radiogroup" aria-label="' . esc_attr__( 'Permission policy', 'smarto-smart-mcp' ) . '">';
		foreach ( $this->presets() as $value => $p ) {
			$this->preset_option( $value, $p['label'], $p['description'], 'full_control' === $value );
		}
		// Saved as '' (the Telegram default): follows the main policy, which the "In force now" line names.
		$this->preset_option( '', __( 'Same as AI apps and Chat page', 'smarto-smart-mcp' ), '', false, true );
		echo '</div>';
		echo '<span class="smcp-dash-muted smcp-tools-effective" id="smcp-tools-effective" aria-live="polite"></span>';
		echo '</section>';
	}

	/**
	 * One preset radio card.
	 *
	 * @param string $value       Preset value.
	 * @param string $label       Name.
	 * @param string $description Short description.
	 * @param bool   $recommended Show the Recommended badge.
	 * @param bool   $telegram    Only shown on the Telegram view.
	 */
	private function preset_option( string $value, string $label, string $description, bool $recommended, bool $telegram = false ): void {
		echo '<label class="smcp-tools-preset"' . ( $telegram ? ' data-telegram-only hidden' : '' ) . '>';
		echo '<input type="radio" name="smcp-tools-preset" value="' . esc_attr( $value ) . '">';
		echo '<span class="smcp-tools-preset-body"><span class="smcp-tools-preset-head"><strong>' . esc_html( $label ) . '</strong>';
		if ( $recommended ) {
			echo '<span class="smcp-dash-badge is-ok">' . esc_html__( 'Recommended', 'smarto-smart-mcp' ) . '</span>';
		}
		echo '</span>';
		if ( '' !== $description ) {
			echo '<span class="smcp-dash-muted">' . esc_html( $description ) . '</span>';
		}
		echo '</span></label>';
	}

	/**
	 * Critical tools switch.
	 */
	private function critical_card(): void {
		echo '<section class="smcp-dash-card smcp-tools-critical-card">';
		echo '<span class="smcp-dash-tile is-sm is-warn dashicons dashicons-warning" aria-hidden="true"></span>';
		echo '<div class="smcp-tools-critical-text">';
		echo '<label for="smcp-tools-critical"><strong>' . esc_html__( 'Critical tools', 'smarto-smart-mcp' ) . '</strong></label>';
		echo '<span class="smcp-dash-muted" id="smcp-tools-critical-desc">' . esc_html__( 'The most powerful tools, added by extensions such as Smart MCP Pro (for example running PHP code). When off they are blocked on the Chat page and for AI clients. The Telegram bot has its own switch.', 'smarto-smart-mcp' ) . '</span>';
		echo '</div>';
		echo '<label class="smcp-dash-switch">';
		echo '<input type="checkbox" id="smcp-tools-critical" value="1">';
		echo '<span class="smcp-dash-switch-track"></span>';
		echo '</label>';
		echo '</section>';
	}

	/**
	 * Feature switches that add-ons own, such as the Smart MCP Pro groups. Filled
	 * by tools.js; stays hidden when no add-on offers any.
	 */
	private function extensions_card(): void {
		echo '<section class="smcp-dash-card smcp-tools-ext-card" id="smcp-tools-extensions" hidden>';
		echo '<h2>' . esc_html__( 'Pro features', 'smarto-smart-mcp' ) . '</h2>';
		echo '<span class="smcp-dash-muted" id="smcp-tools-ext-note">' . esc_html__( 'Switch whole groups of Smart MCP Pro tools on or off. A group that is off is left out of the tool list. These switches save at once.', 'smarto-smart-mcp' ) . '</span>';
		echo '<div id="smcp-tools-ext-list" class="smcp-tools-ext-list"></div>';
		echo '</section>';
	}

	/**
	 * Filters and the tool list.
	 */
	private function list_card(): void {
		$states = array(
			''     => __( 'Any status', 'smarto-smart-mcp' ),
			'on'   => __( 'On', 'smarto-smart-mcp' ),
			'off'  => __( 'Off', 'smarto-smart-mcp' ),
			'ask'  => __( 'Asks first', 'smarto-smart-mcp' ),
			'held' => __( 'Waiting for review', 'smarto-smart-mcp' ),
		);

		echo '<section class="smcp-tools-listwrap">';
		echo '<div class="smcp-tools-filters">';
		echo '<label class="screen-reader-text" for="smcp-tools-filter-state">' . esc_html__( 'Filter by status', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="smcp-tools-filter-state" class="smcp-tools-select">';
		foreach ( $states as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<label class="screen-reader-text" for="smcp-tools-search">' . esc_html__( 'Search tools', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="search" id="smcp-tools-search" class="smcp-tools-search" placeholder="' . esc_attr__( 'Search tools', 'smarto-smart-mcp' ) . '" autocomplete="off">';
		echo '<span class="smcp-dash-muted" id="smcp-tools-results" role="status" aria-live="polite"></span>';
		echo '</div>';
		echo '<div id="smcp-tools-list" class="smcp-tools-list"><p class="smcp-dash-muted">' . esc_html__( 'Loading tools...', 'smarto-smart-mcp' ) . '</p></div>';
		echo '</section>';
	}

	/**
	 * What to do with tools that an update adds.
	 */
	private function hold_card(): void {
		$modes = array(
			'none'  => __( 'Turn new tools on right away (default)', 'smarto-smart-mcp' ),
			'risky' => __( 'Keep new Risky and Critical tools off until I review them', 'smarto-smart-mcp' ),
			'all'   => __( 'Keep every new tool off until I review it', 'smarto-smart-mcp' ),
		);

		echo '<section class="smcp-dash-card">';
		echo '<h2>' . esc_html__( 'When an update adds tools', 'smarto-smart-mcp' ) . '</h2>';
		echo '<div class="smcp-tools-hold" id="smcp-tools-hold" role="radiogroup" aria-label="' . esc_attr__( 'When an update adds tools', 'smarto-smart-mcp' ) . '">';
		foreach ( $modes as $value => $label ) {
			echo '<label class="smcp-tools-hold-opt"><input type="radio" name="smcp-tools-hold" value="' . esc_attr( $value ) . '"' . ( 'none' === $value ? ' checked' : '' ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</div></section>';
	}

	/**
	 * Note to reconnect AI apps, shown by the script after a save.
	 */
	private function reload_note(): void {
		echo '<div class="smcp-tools-note" id="smcp-tools-reload-note" role="status" hidden>';
		echo '<p><strong>' . esc_html__( 'Reconnect your AI apps to load the new tools', 'smarto-smart-mcp' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Smart MCP was updated or its tool settings changed after an AI app loaded its tool list, and apps keep the list they loaded first. In each app, reconnect Smart MCP (in Claude Desktop, quit and reopen it), then start a new chat. This note goes away once the app loads the new list.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Sticky bar with Save and Discard.
	 */
	private function save_bar(): void {
		echo '<div class="smcp-tools-savebar" id="smcp-tools-savebar" hidden>';
		echo '<div class="smcp-tools-savebar-text"><span id="smcp-tools-status" role="status"></span>';
		echo '<span class="smcp-dash-muted">' . esc_html__( 'Changes apply to every AI app on its next call.', 'smarto-smart-mcp' ) . '</span></div>';
		echo '<div class="smcp-tools-savebar-actions">';
		echo '<button type="button" class="smcp-dash-btn is-ghost" id="smcp-tools-discard">' . esc_html__( 'Discard', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="smcp-dash-btn is-primary" id="smcp-tools-save">' . esc_html__( 'Save changes', 'smarto-smart-mcp' ) . '</button>';
		echo '</div></div>';
	}
}
