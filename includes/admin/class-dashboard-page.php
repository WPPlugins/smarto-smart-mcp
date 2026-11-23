<?php
/**
 * Dashboard: the Smart MCP home screen.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Services\Draft_Mode;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status, numbers and next steps in one place.
 */
final class Dashboard_Page {

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$data = Dashboard_Data::get();

		echo '<div class="wrap smcp-app smcp-dash"><hr class="wp-header-end">';
		echo '<div class="smcp-dash-grid"><div class="smcp-dash-main">';
		$this->hero( $data );
		$this->approvals_card( $data );
		$this->next_up_card();
		$this->stats( $data );
		echo '<div class="smcp-dash-actions-grid">';
		$this->tools_card( $data );
		$this->chat_card( $data );
		echo '</div>';
		$this->site_check_card();
		echo '</div><aside class="smcp-dash-side" aria-label="' . esc_attr__( 'Quick links', 'smarto-smart-mcp' ) . '">';
		$this->url_card();
		$this->help_card();
		$this->pro_card();
		echo '</aside></div></div>';
	}

	/**
	 * Connection status, connected apps and the switch for all AI access.
	 *
	 * @param array<string, mixed> $data Dashboard data.
	 */
	private function hero( array $data ): void {
		$names   = array_values( array_unique( array_filter( array_map( 'strval', array_column( (array) $data['apps'], 'name' ) ) ) ) );
		$count   = count( (array) $data['apps'] );
		$on      = (bool) $data['mcp_on'];
		$connect = admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT );

		echo '<section class="smcp-dash-hero ' . ( $on ? 'is-on' : 'is-off' ) . '" id="smcp-dash-hero">';
		echo '<div class="smcp-dash-hero-top"><div class="smcp-dash-hero-text">';
		echo '<span class="smcp-dash-eyebrow"><span class="smcp-dash-pulse" aria-hidden="true"></span><span id="smcp-dash-hero-state">' . esc_html( $on ? __( 'AI access on', 'smarto-smart-mcp' ) : __( 'AI access paused', 'smarto-smart-mcp' ) ) . '</span></span>';
		if ( $count > 0 ) {
			/* translators: %s: number of connected AI apps. */
			echo '<h2>' . esc_html( sprintf( _n( '%s app connected', '%s apps connected', $count, 'smarto-smart-mcp' ), number_format_i18n( $count ) ) ) . '</h2>';
			echo '<p>' . esc_html__( 'These AI apps can work on your site with the permissions you set.', 'smarto-smart-mcp' ) . '</p>';
			echo '<ul class="smcp-dash-chips" aria-label="' . esc_attr__( 'Connected apps', 'smarto-smart-mcp' ) . '">';
			foreach ( array_slice( $names, 0, 4 ) as $name ) {
				echo '<li>' . esc_html( $name ) . '</li>';
			}
			if ( count( $names ) > 4 ) {
				/* translators: %s: number of more apps. */
				echo '<li class="is-more">' . esc_html( sprintf( __( '+%s more', 'smarto-smart-mcp' ), number_format_i18n( count( $names ) - 4 ) ) ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<h2>' . esc_html__( 'Connect your first AI app', 'smarto-smart-mcp' ) . '</h2>';
			echo '<p>' . esc_html__( 'Use Claude, ChatGPT, Cursor or another AI app on this site. It takes about two minutes.', 'smarto-smart-mcp' ) . '</p>';
		}
		echo '</div>';
		echo '<a class="smcp-dash-btn is-primary" href="' . esc_url( $connect ) . '">' . esc_html( $count > 0 ? __( 'Manage connections', 'smarto-smart-mcp' ) : __( 'Connect an AI app', 'smarto-smart-mcp' ) ) . '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>';
		echo '</div>';

		echo '<div class="smcp-dash-power">';
		echo '<div class="smcp-dash-power-text"><label for="smcp-dash-power">' . esc_html__( 'AI access', 'smarto-smart-mcp' ) . '</label>';
		echo '<span>' . esc_html__( 'Turn off to stop every AI app at once. Your connections are kept.', 'smarto-smart-mcp' ) . '</span>';
		echo '<span class="smcp-dash-msg" id="smcp-dash-power-msg" role="status" aria-live="polite"></span></div>';
		echo '<label class="smcp-dash-switch"><input type="checkbox" id="smcp-dash-power" value="1" ' . checked( $on, true, false ) . '><span class="smcp-dash-switch-track" aria-hidden="true"></span></label>';
		echo '</div>';
		echo '</section>';
	}

	/**
	 * Stat tiles and the week line.
	 *
	 * @param array<string, mixed> $data Dashboard data.
	 */
	private function stats( array $data ): void {
		$success = null === $data['success'] ? '-' : $data['success'] . '%';
		$tiles   = array(
			array( 'dashicons-chart-bar', __( 'Tool calls, 24h', 'smarto-smart-mcp' ), number_format_i18n( (int) $data['calls'] ), $this->trend( (int) $data['calls'], (int) $data['calls_prev'], '', false ) ),
			array( 'dashicons-yes-alt', __( 'Success rate, 24h', 'smarto-smart-mcp' ), $success, null === $data['success'] || null === $data['success_prev'] ? array() : $this->trend( (int) $data['success'], (int) $data['success_prev'], '%', true ) ),
			array( 'dashicons-admin-tools', __( 'Tools on for AI apps', 'smarto-smart-mcp' ), number_format_i18n( (int) $data['tools']['on'] ), array() ),
		);
		echo '<div class="smcp-dash-stats">';
		foreach ( $tiles as $tile ) {
			echo '<div class="smcp-dash-stat">';
			echo '<span class="smcp-dash-tile dashicons ' . esc_attr( $tile[0] ) . '" aria-hidden="true"></span>';
			echo '<div class="smcp-dash-stat-body"><span class="smcp-dash-stat-label">' . esc_html( $tile[1] ) . '</span><strong class="smcp-dash-stat-value">' . esc_html( $tile[2] ) . '</strong>';
			if ( $tile[3] ) {
				echo '<span class="smcp-dash-trend is-' . esc_attr( $tile[3]['tone'] ) . '">' . esc_html( $tile[3]['text'] ) . '</span>';
			}
			echo '</div></div>';
		}
		echo '</div>';

		$changes = $data['changes'];
		echo '<div class="smcp-dash-week"><span class="smcp-dash-tile is-soft dashicons dashicons-backup" aria-hidden="true"></span><p>';
		if ( $changes['items'] > 0 ) {
			/* translators: 1: number of items, 2: number of conversations. */
			echo esc_html( sprintf( __( 'This week the AI changed %1$s items in %2$s conversations.', 'smarto-smart-mcp' ), number_format_i18n( $changes['items'] ), number_format_i18n( $changes['sessions'] ) ) );
			echo '</p><a class="smcp-dash-link" href="' . esc_url( admin_url( 'admin.php?page=' . Audit_Log_Page::SLUG ) ) . '">' . esc_html__( 'Review changes', 'smarto-smart-mcp' ) . '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>';
		} else {
			echo esc_html__( 'The AI has not changed anything this week.', 'smarto-smart-mcp' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Change against the day before, with a tone for its color.
	 *
	 * @param int    $now     Current value.
	 * @param int    $before  Previous value.
	 * @param string $unit    Unit suffix.
	 * @param bool   $up_good Whether a higher number is good news.
	 * @return array{text: string, tone: string}
	 */
	private function trend( int $now, int $before, string $unit, bool $up_good ): array {
		$diff = $now - $before;
		if ( 0 === $diff ) {
			return array(
				'text' => __( 'Same as the day before', 'smarto-smart-mcp' ),
				'tone' => 'flat',
			);
		}
		$tone = 'flat';
		if ( $up_good ) {
			$tone = $diff > 0 ? 'up' : 'down';
		}
		return array(
			/* translators: %s: change against the previous day, for example "+12" or "-3%". */
			'text' => sprintf( __( '%s vs the day before', 'smarto-smart-mcp' ), ( $diff > 0 ? '+' : '' ) . number_format_i18n( $diff ) . $unit ),
			'tone' => $tone,
		);
	}

	/**
	 * Things that are not approvals but still wait for the owner: finishing
	 * setup, a new app's first call, and drafts the AI made in draft mode.
	 * Not shown when there is nothing.
	 */
	private function next_up_card(): void {
		$rows = array();

		if ( ! Setup_State::is_done() ) {
			$rows[] = array(
				'title' => __( 'Finish setting up', 'smarto-smart-mcp' ),
				'note'  => __( 'Connect an AI app or choose the AI for the Chat page. It takes a few minutes.', 'smarto-smart-mcp' ),
				'link'  => array( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_SETUP ), __( 'Open Set up', 'smarto-smart-mcp' ) ),
			);
		}

		$first = Setup_State::recent_first_call();
		if ( $first ) {
			$app    = '' !== $first['app'] ? $first['app'] : __( 'A new app', 'smarto-smart-mcp' );
			$rows[] = array(
				/* translators: 1: app name, 2: how long ago, for example "3 minutes". */
				'title'   => sprintf( __( 'First call from %1$s, %2$s ago', 'smarto-smart-mcp' ), $app, human_time_diff( $first['time'] ) ),
				'note'    => __( 'It works. You can choose what this connection may do from Connections.', 'smarto-smart-mcp' ),
				'link'    => array( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT ), __( 'Open Connections', 'smarto-smart-mcp' ) ),
				'dismiss' => $first['id'],
			);
		}

		if ( Draft_Mode::enabled() ) {
			$drafts = Draft_Mode::waiting();
			if ( $drafts['total'] > 0 ) {
				$names  = array_map(
					static fn( array $item ): string => '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['title'] ) . '</a>',
					$drafts['items']
				);
				$rows[] = array(
					/* translators: %s: number of drafts. */
					'title' => sprintf( _n( '%s draft waiting for review', '%s drafts waiting for review', $drafts['total'], 'smarto-smart-mcp' ), number_format_i18n( $drafts['total'] ) ),
					'html'  => implode( ', ', $names ) . ( $drafts['total'] > count( $names ) ? ' …' : '' ),
				);
			}
		}

		if ( ! $rows ) {
			return;
		}

		echo '<section class="smcp-dash-card smcp-dash-nextup" id="smcp-dash-nextup">';
		echo '<div class="smcp-dash-card-head"><span class="smcp-dash-tile dashicons dashicons-flag" aria-hidden="true"></span><div>';
		echo '<h2>' . esc_html__( 'Next up', 'smarto-smart-mcp' ) . '</h2>';
		echo '</div></div>';
		foreach ( $rows as $row ) {
			echo '<div class="smcp-dash-nextup-row"><div>';
			echo '<strong>' . esc_html( $row['title'] ) . '</strong>';
			if ( isset( $row['html'] ) ) {
				echo '<p class="smcp-dash-muted">' . wp_kses( $row['html'], array( 'a' => array( 'href' => array() ) ) ) . '</p>';
			} elseif ( isset( $row['note'] ) ) {
				echo '<p class="smcp-dash-muted">' . esc_html( $row['note'] ) . '</p>';
			}
			echo '</div><div class="smcp-dash-actions">';
			if ( isset( $row['link'] ) ) {
				echo '<a class="smcp-btn smcp-btn-secondary smcp-btn-sm" href="' . esc_url( $row['link'][0] ) . '">' . esc_html( $row['link'][1] ) . '</a>';
			}
			if ( isset( $row['dismiss'] ) ) {
				echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-btn-sm" data-dismiss-first-call="' . esc_attr( $row['dismiss'] ) . '">' . esc_html__( 'Dismiss', 'smarto-smart-mcp' ) . '</button>';
			}
			echo '</div></div>';
		}
		echo '</section>';
	}

	/**
	 * Approvals waiting, filled by dashboard.js. Hidden when nothing waits.
	 *
	 * @param array<string, mixed> $data Dashboard data.
	 */
	private function approvals_card( array $data ): void {
		echo '<section class="smcp-dash-card smcp-dash-attention" id="smcp-dash-approvals-card"' . ( $data['pending'] > 0 ? '' : ' hidden' ) . '>';
		echo '<div class="smcp-dash-card-head"><span class="smcp-dash-tile is-warn dashicons dashicons-clock" aria-hidden="true"></span><div>';
		echo '<h2>' . esc_html__( 'Waiting for you', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="smcp-dash-muted">' . esc_html__( 'AI apps asked to do these. Nothing happens until you approve.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div></div>';
		echo '<div id="smcp-dash-approvals" aria-live="polite"></div>';
		echo '</section>';
	}

	/**
	 * Tools summary.
	 *
	 * @param array<string, mixed> $data Dashboard data.
	 */
	private function tools_card( array $data ): void {
		$t      = $data['tools'];
		$groups = array(
			array( 'read', __( 'Read', 'smarto-smart-mcp' ), $t['low'] ),
			array( 'change', __( 'Changes', 'smarto-smart-mcp' ), $t['medium'] ),
			array( 'risky', __( 'Risky', 'smarto-smart-mcp' ), $t['high'] ),
			array( 'critical', __( 'Critical', 'smarto-smart-mcp' ), $t['critical'] ),
		);
		$held   = \SmartMCP\Permissions\Tool_Policy::held_count();
		echo '<a class="smcp-dash-card smcp-dash-action" href="' . esc_url( admin_url( 'admin.php?page=smart-mcp-tools' ) ) . '">';
		echo '<span class="smcp-dash-tile dashicons dashicons-admin-tools" aria-hidden="true"></span>';
		echo '<h3>' . esc_html__( 'Tools and permissions', 'smarto-smart-mcp' ) . '</h3>';
		/* translators: 1: tools on, 2: tools that run without asking. */
		echo '<p>' . esc_html( sprintf( __( '%1$s tools are on for AI apps. %2$s of them run without asking you.', 'smarto-smart-mcp' ), number_format_i18n( $t['on'] ), number_format_i18n( $t['ask_free'] ) ) ) . '</p>';
		echo '<ul class="smcp-dash-risk">';
		foreach ( $groups as $group ) {
			if ( 'critical' === $group[0] && $group[2] < 1 ) {
				continue;
			}
			echo '<li class="is-' . esc_attr( $group[0] ) . '"><strong>' . esc_html( number_format_i18n( (int) $group[2] ) ) . '</strong> ' . esc_html( $group[1] ) . '</li>';
		}
		echo '</ul>';
		if ( $held > 0 ) {
			/* translators: %s: number of new tools waiting for review. */
			echo '<span class="smcp-dash-badge is-warn">' . esc_html( sprintf( _n( '%s new tool waiting for review', '%s new tools waiting for review', $held, 'smarto-smart-mcp' ), number_format_i18n( $held ) ) ) . '</span>';
		}
		echo '<span class="smcp-dash-link">' . esc_html__( 'Open Tools', 'smarto-smart-mcp' ) . '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></span>';
		echo '</a>';
	}

	/**
	 * Chat inside WordPress.
	 *
	 * @param array<string, mixed> $data Dashboard data.
	 */
	private function chat_card( array $data ): void {
		$ready = (bool) $data['provider']['ready'];
		$url   = ( $ready ? admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CHAT ) : Settings_Page::tab_url( 'providers' ) );
		echo '<a class="smcp-dash-card smcp-dash-action" href="' . esc_url( $url ) . '">';
		echo '<span class="smcp-dash-tile dashicons dashicons-format-chat" aria-hidden="true"></span>';
		echo '<h3>' . esc_html__( 'Chat in WordPress', 'smarto-smart-mcp' ) . '</h3>';
		echo '<p>' . esc_html(
			$ready
				/* translators: %s: AI provider name. */
				? sprintf( __( 'Ask the AI to do things on your site right here. It uses %s.', 'smarto-smart-mcp' ), $data['provider']['label'] )
				: __( 'Add an AI provider key to chat with your site here and from Telegram.', 'smarto-smart-mcp' )
		) . '</p>';
		echo '<span class="smcp-dash-badge ' . ( $ready ? 'is-ok' : 'is-warn' ) . '">' . esc_html( $ready ? __( 'Ready', 'smarto-smart-mcp' ) : __( 'Needs an AI provider', 'smarto-smart-mcp' ) ) . '</span>';
		echo '<span class="smcp-dash-link">' . esc_html( $ready ? __( 'Open Chat', 'smarto-smart-mcp' ) : __( 'Add an AI provider', 'smarto-smart-mcp' ) ) . '<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></span>';
		echo '</a>';
	}

	/**
	 * Site check, filled by dashboard.js from connect/checks.
	 */
	private function site_check_card(): void {
		echo '<section class="smcp-dash-card smcp-dash-check">';
		echo '<div class="smcp-dash-card-head"><span class="smcp-dash-tile dashicons dashicons-shield" aria-hidden="true"></span><div>';
		echo '<h2>' . esc_html__( 'Site check', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="smcp-dash-muted">' . esc_html__( 'What AI apps need to reach this site.', 'smarto-smart-mcp' ) . '</p></div>';
		echo '<span class="smcp-dash-badge is-loading" id="smcp-dash-checks-summary" aria-live="polite">' . esc_html__( 'Checking your site...', 'smarto-smart-mcp' ) . '</span>';
		echo '<button type="button" class="smcp-dash-btn is-ghost is-sm" id="smcp-dash-rerun"><span class="dashicons dashicons-update" aria-hidden="true"></span>' . esc_html__( 'Check again', 'smarto-smart-mcp' ) . '</button></div>';
		echo '<details class="smcp-dash-details"><summary>' . esc_html__( 'Show every check', 'smarto-smart-mcp' ) . '</summary><ul class="smcp-dash-checks" id="smcp-dash-checks"></ul></details>';
		echo '<div class="smcp-dash-support"><span class="smcp-dash-support-label">' . esc_html__( 'Need help?', 'smarto-smart-mcp' ) . '</span>';
		echo '<button type="button" class="smcp-dash-btn is-ghost is-sm" id="smcp-dash-copy-sysinfo"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span>' . esc_html__( 'Copy system info', 'smarto-smart-mcp' ) . '</button>';
		echo '<button type="button" class="smcp-dash-btn is-ghost is-sm" id="smcp-dash-copy-prompt"><span class="dashicons dashicons-format-status" aria-hidden="true"></span>' . esc_html__( 'Copy a troubleshooting prompt', 'smarto-smart-mcp' ) . '</button>';
		echo '<span class="smcp-dash-msg" id="smcp-dash-copy-msg" role="status" aria-live="polite"></span>';
		echo '</div>';
		echo '<textarea id="smcp-dash-sysinfo" class="screen-reader-text" readonly tabindex="-1" aria-hidden="true">' . esc_textarea( self::system_info() ) . '</textarea>';
		echo '</section>';
	}

	/**
	 * Plain text facts for support. No keys, tokens or personal data.
	 */
	public static function system_info(): string {
		global $wp_version;
		$settings = \SmartMCP\Settings\Settings::get_instance();
		$theme    = wp_get_theme();
		$lines    = array(
			'Smart MCP: ' . SMART_MCP_VERSION . ( Pro_Promo::is_pro_active() ? ' (Pro active)' : '' ),
			'WordPress: ' . $wp_version . ( is_multisite() ? ' (multisite)' : '' ),
			'PHP: ' . PHP_VERSION,
			'Server: ' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown' ),
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Permalinks: ' . ( '' !== (string) get_option( 'permalink_structure' ) ? 'pretty' : 'plain' ),
			'HTTPS: ' . ( is_ssl() ? 'yes' : 'no' ),
			'MCP server: ' . ( 1 === (int) $settings->get( 'mcp_enabled', 1 ) ? 'on' : 'off' ),
			'Access for AI apps: ' . ( 1 === (int) $settings->get( 'allow_external_mcp', 0 ) ? 'on' : 'off' ),
			'Browser sign-in: ' . ( 1 === (int) $settings->get( 'mcp_oauth_enabled', 0 ) ? 'on' : 'off' ),
			'Permission policy: ' . (string) $settings->get( 'permission_policy', 'full_control' ),
			'Active plugins: ' . count( (array) get_option( 'active_plugins', array() ) ),
		);
		return implode( "\n", $lines );
	}

	/**
	 * MCP URL with copy.
	 */
	private function url_card(): void {
		$url = rest_url( 'smart-mcp/v1/mcp' );
		echo '<section class="smcp-dash-card"><h2 class="smcp-dash-side-title">' . esc_html__( 'MCP URL', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="smcp-dash-muted">' . esc_html__( 'Paste this address in your AI app.', 'smarto-smart-mcp' ) . '</p>';
		echo '<div class="smcp-dash-url"><code id="smcp-dash-mcp-url" title="' . esc_attr( $url ) . '">' . esc_html( $url ) . '</code>';
		echo '<button type="button" class="smcp-dash-icon-btn" id="smcp-dash-copy-url" aria-label="' . esc_attr__( 'Copy MCP URL', 'smarto-smart-mcp' ) . '"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button></div>';
		echo '<span class="smcp-dash-msg" id="smcp-dash-url-msg" role="status" aria-live="polite"></span>';
		echo '</section>';
	}

	/**
	 * Help links.
	 */
	private function help_card(): void {
		$links = array(
			array( 'dashicons-book', __( 'Documentation', 'smarto-smart-mcp' ), 'https://wpsmarto.com/smart-mcp/docs' ),
			array( 'dashicons-sos', __( 'Support', 'smarto-smart-mcp' ), 'https://wpsmarto.com/contact' ),
			array( 'dashicons-lightbulb', __( 'Request a feature', 'smarto-smart-mcp' ), Pro_Promo::IDEAS_URL ),
			array( 'dashicons-star-filled', __( 'Rate Smart MCP', 'smarto-smart-mcp' ), 'https://wordpress.org/support/plugin/smarto-smart-mcp/reviews/#new-post' ),
		);
		echo '<section class="smcp-dash-card"><h2 class="smcp-dash-side-title">' . esc_html__( 'Help', 'smarto-smart-mcp' ) . '</h2><ul class="smcp-dash-links">';
		foreach ( $links as $link ) {
			echo '<li><a href="' . esc_url( $link[2] ) . '" target="_blank" rel="noopener noreferrer"><span class="smcp-dash-tile is-sm dashicons ' . esc_attr( $link[0] ) . '" aria-hidden="true"></span><span class="smcp-dash-links-text">' . esc_html( $link[1] ) . '</span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'smarto-smart-mcp' ) . '</span><span class="dashicons dashicons-external" aria-hidden="true"></span></a></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Static Pro preview, only while Pro is not active.
	 */
	private function pro_card(): void {
		if ( Pro_Promo::is_pro_active() ) {
			return;
		}
		echo '<section class="smcp-dash-card smcp-dash-pro"><span class="smcp-dash-pro-tag">' . esc_html__( 'Pro', 'smarto-smart-mcp' ) . '</span>';
		echo '<h2 class="smcp-dash-side-title">' . esc_html__( 'Smart MCP Pro', 'smarto-smart-mcp' ) . '</h2>';
		echo '<p class="smcp-dash-muted">' . esc_html__( 'Part of Smart MCP Pro: plugin and theme updates, security scans, users and site settings, Divi 5 design and bulk writing, with the same approvals.', 'smarto-smart-mcp' ) . '</p>';
		echo '<a class="smcp-dash-btn is-primary is-sm" href="' . esc_url( Pro_Promo::page_url() ) . '">' . esc_html__( 'See what Pro adds', 'smarto-smart-mcp' ) . '</a>';
		echo '</section>';
	}
}
