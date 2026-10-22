<?php
/**
 * Telegram bot settings admin page.
 *
 * A guided page: connect the bot, link your chat, choose how the bot works,
 * and check the connection.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Channels\Telegram_Channel;
use SmartMCP\Services\Model_Cache;
use SmartMCP\Settings\Settings;

/**
 * Renders the Telegram page and handles its form posts.
 */
class Telegram_Settings {

	/**
	 * Page slug.
	 */
	private const PAGE = 'smart-mcp-telegram';

	/**
	 * admin-post action for every form on the page.
	 */
	private const ACTION = 'smartmcp_telegram';

	/**
	 * A chat that wrote to the bot is offered for linking for this long.
	 */
	private const PENDING_TTL = 30 * MINUTE_IN_SECONDS;

	/**
	 * Register hooks (runs on admin_init).
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		$this->maybe_secure_webhook();
	}

	/**
	 * Bots set up before the webhook secret existed get one: the webhook is
	 * registered again once, in the background of an admin page load.
	 */
	private function maybe_secure_webhook(): void {
		$settings = Settings::get_instance();
		if ( ! current_user_can( 'manage_options' ) || '' !== Telegram_Channel::webhook_secret() || '' === (string) $settings->get( 'telegram_bot_token', '' ) || ! (int) $settings->get( 'telegram_enabled', 0 ) ) {
			return;
		}
		if ( get_transient( 'smartmcp_telegram_secure_attempt' ) ) {
			return;
		}
		set_transient( 'smartmcp_telegram_secure_attempt', 1, HOUR_IN_SECONDS );
		( new Telegram_Channel() )->register_webhook();
	}

	/**
	 * Whether a value looks like a Telegram bot token (123456789:ABC...).
	 *
	 * @param string $token Token.
	 */
	private static function valid_token( string $token ): bool {
		return 1 === preg_match( '/^\d{5,}:[A-Za-z0-9_-]{20,}$/', $token );
	}

	/**
	 * Whether a value looks like a Telegram chat ID (a number).
	 *
	 * @param string $chat_id Chat ID.
	 */
	private static function valid_chat( string $chat_id ): bool {
		return 1 === preg_match( '/^-?\d{3,}$/', $chat_id );
	}

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'smarto-smart-mcp' ) );
		}

		$settings    = Settings::get_instance();
		$enabled     = 1 === (int) $settings->get( 'telegram_enabled', 0 );
		$token       = (string) $settings->get( 'telegram_bot_token', '' );
		$chat_id     = (string) $settings->get( 'telegram_chat_id', '' );
		$username    = (string) get_option( 'smartmcp_telegram_bot_username', '' );
		$token_ok    = self::valid_token( $token );
		$chat_ok     = self::valid_chat( $chat_id );
		$verified    = $token_ok && '' !== $username;

		$webhook = null;
		$hook_ok = false;
		if ( $token_ok ) {
			$info    = ( new Telegram_Channel() )->get_webhook_info();
			$webhook = $info['success'] ? (array) $info['webhook'] : array( 'error' => $info['message'] );
			$hook_ok = ! empty( $webhook['url'] ) && '' !== Telegram_Channel::webhook_secret();
		}

		// Each step only counts once the one before it is done.
		$steps         = array();
		$steps['bot']  = $verified && $enabled;
		$steps['hook'] = $steps['bot'] && $hook_ok;
		$steps['chat'] = $steps['hook'] && $chat_ok;
		$ready         = $steps['chat'];

		echo '<div class="wrap">';
		echo '<div class="smcp-telegram-page smcp-tg" id="smartmcp-telegram-page">';

		echo '<header class="smcp-telegram-header">';
		echo '<div class="smcp-telegram-title-group">';
		echo '<h1>' . esc_html__( 'Telegram Bot', 'smarto-smart-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Chat with your site from Telegram. Only the chat you link can use the bot.', 'smarto-smart-mcp' ) . '</p>';
		// Extensions that run long jobs in the background report it here.
		if ( ! apply_filters( 'smartmcp_telegram_runs_in_background', false ) ) {
			echo '<p class="description">' . esc_html__( 'Best for everyday tasks, one thing at a time. Very large jobs can hit the time limit for requests from your site. For long jobs, connect Claude, ChatGPT or another AI app on the Smart MCP > Connect page.', 'smarto-smart-mcp' ) . '</p>';
			if ( ! Pro_Promo::is_pro_active() ) {
				echo '<p class="description">' . wp_kses(
					sprintf(
						/* translators: %s: link to the Smart MCP Pro page. */
						__( 'Running long Telegram jobs in the background, step by step, is part of %s.', 'smarto-smart-mcp' ),
						'<a href="' . esc_url( Pro_Promo::page_url() ) . '">' . esc_html__( 'Smart MCP Pro', 'smarto-smart-mcp' ) . '</a>'
					),
					array( 'a' => array( 'href' => array() ) )
				) . '</p>';
			}
		}
		echo '</div>';
		echo '<div class="smcp-status-badge ' . ( $ready ? 'is-active' : 'is-off' ) . '"><span class="smcp-status-dot"></span><span>' . esc_html( $ready ? __( 'Bot ready', 'smarto-smart-mcp' ) : __( 'Setup needed', 'smarto-smart-mcp' ) ) . '</span></div>';
		echo '</header>';

		$this->render_progress( $steps );
		$this->render_bot_card( $enabled, $token, $token_ok, $verified, $username );
		$this->render_connection_card( $token_ok, $webhook, $hook_ok );
		$this->render_chat_card( $steps['bot'], $chat_id, $chat_ok, $username );
		$this->render_behavior_card( $settings );

		/**
		 * Extra sections at the end of the Telegram Bot page.
		 */
		do_action( 'smartmcp_telegram_page_sections' );

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Three-step progress strip.
	 *
	 * @param array<string, bool> $steps Step => done.
	 */
	private function render_progress( array $steps ): void {
		$labels = array(
			'bot'  => __( 'Connect your bot', 'smarto-smart-mcp' ),
			'hook' => __( 'Connect the webhook', 'smarto-smart-mcp' ),
			'chat' => __( 'Link your chat', 'smarto-smart-mcp' ),
		);
		echo '<ol class="smcp-tg-progress">';
		$i = 1;
		foreach ( $labels as $key => $label ) {
			echo '<li class="' . ( $steps[ $key ] ? 'is-done' : '' ) . '"><span class="smcp-tg-progress-num" aria-hidden="true">' . ( $steps[ $key ] ? '&#10003;' : esc_html( (string) $i ) ) . '</span>' . esc_html( $label ) . '<span class="screen-reader-text">' . esc_html( $steps[ $key ] ? __( '(done)', 'smarto-smart-mcp' ) : __( '(to do)', 'smarto-smart-mcp' ) ) . '</span></li>';
			++$i;
		}
		echo '</ol>';
	}

	/**
	 * Opening tag of a form posting to this page's handler.
	 *
	 * @param string $action Action.
	 */
	private function form_open( string $action ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( self::ACTION );
	}

	/**
	 * Card heading.
	 *
	 * @param int    $number      Step number.
	 * @param string $title       Title.
	 * @param string $description Description.
	 * @param bool   $done        Whether the step is done.
	 */
	private function heading( int $number, string $title, string $description, bool $done = false ): void {
		echo '<div class="smcp-step-header">';
		echo '<div class="smcp-step-number' . ( $done ? ' is-done' : '' ) . '">' . ( $done ? '&#10003;' : esc_html( (string) $number ) ) . '</div>';
		echo '<div class="smcp-step-title-area"><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $description ) . '</p></div>';
		echo '</div>';
	}

	/**
	 * Step 1: bot token and on/off.
	 *
	 * @param bool   $enabled  Bot on.
	 * @param string $token    Saved token.
	 * @param bool   $token_ok Saved token has the right format.
	 * @param bool   $verified Telegram accepted the token.
	 * @param string $username Bot username.
	 */
	private function render_bot_card( bool $enabled, string $token, bool $token_ok, bool $verified, string $username ): void {
		$allowed = array(
			'a'    => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'code' => array(),
		);

		echo '<section class="smcp-telegram-step-card">';
		$this->heading( 1, __( 'Connect your bot', 'smarto-smart-mcp' ), __( 'Create a Telegram bot and paste its token here.', 'smarto-smart-mcp' ), $verified && $enabled );

		echo '<details class="smcp-tg-guide"' . ( $verified ? '' : ' open' ) . '><summary>' . esc_html__( 'How to create a bot and get its token', 'smarto-smart-mcp' ) . '</summary>';
		echo '<ol class="smcp-tg-howto">';
		echo '<li>' . wp_kses( sprintf( /* translators: %s: link to BotFather. */ __( 'In Telegram, open %s (the official bot for creating bots).', 'smarto-smart-mcp' ), '<a href="https://t.me/BotFather" target="_blank" rel="noopener noreferrer">@BotFather</a>' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( 'Send <code>/newbot</code>, then choose a name and a username ending in "bot", for example <code>mysite_helper_bot</code>.', 'smarto-smart-mcp' ), $allowed ) . '</li>';
		echo '<li>' . wp_kses( __( 'BotFather replies with a token that looks like <code>123456789:AAH...</code>. Copy it and paste it below.', 'smarto-smart-mcp' ), $allowed ) . '</li>';
		echo '</ol></details>';

		if ( '' !== $token && ! $token_ok ) {
			echo '<div class="smcp-tg-alert">' . esc_html__( 'The saved token is not a Telegram bot token. It may have been filled in by your browser. Paste the token from BotFather below.', 'smarto-smart-mcp' ) . '</div>';
		} elseif ( $token_ok && ! $verified ) {
			echo '<div class="smcp-tg-alert">' . esc_html__( 'The token has not been checked with Telegram yet. Click Save to check it.', 'smarto-smart-mcp' ) . '</div>';
		}

		$this->form_open( 'save_bot' );
		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_bot_token">' . esc_html__( 'Bot token', 'smarto-smart-mcp' ) . '</label>';
		if ( $token_ok ) {
			echo '<div class="smcp-tg-token-saved">';
			echo '<code>' . esc_html( substr( $token, 0, 6 ) . '…' . substr( $token, -4 ) ) . '</code>';
			if ( '' !== $username ) {
				echo '<a class="smcp-tg-bot-link" href="' . esc_url( 'https://t.me/' . $username ) . '" target="_blank" rel="noopener noreferrer">@' . esc_html( $username ) . ' <span aria-hidden="true">&#8599;</span></a>';
			}
			echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-btn-sm" data-tg-replace>' . esc_html__( 'Replace token', 'smarto-smart-mcp' ) . '</button>';
			echo '</div>';
		}
		// The saved token is never printed back. new-password stops browsers filling in the WordPress password.
		echo '<div class="smcp-tg-token-new"' . ( $token_ok ? ' hidden' : '' ) . '>';
		echo '<input type="password" id="telegram_bot_token" name="smcp_telegram_bot_token" class="regular-text" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" spellcheck="false" placeholder="123456789:AAH...">';
		echo '<p class="description">' . esc_html__( 'Stored on this site and never shown again in full.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->toggle( 'telegram_enabled', __( 'Bot is on', 'smarto-smart-mcp' ), __( 'When off, the bot ignores every message.', 'smarto-smart-mcp' ), $enabled || ! $token_ok );
		echo '</div>';

		echo '<div class="smcp-telegram-save-row">';
		echo '<button type="submit" class="smcp-btn smcp-btn-primary">' . esc_html( $token_ok ? __( 'Save', 'smarto-smart-mcp' ) : __( 'Save and connect', 'smarto-smart-mcp' ) ) . '</button>';
		echo '<span class="smcp-tg-hint">' . esc_html__( 'Saving checks the token with Telegram and connects the webhook for you.', 'smarto-smart-mcp' ) . '</span>';
		echo '</div>';
		echo '</form>';

		if ( '' !== $token ) {
			echo '<div class="smcp-tg-danger">';
			echo '<span>' . esc_html__( 'Remove the bot from this site: deletes the token, disconnects the webhook and unlinks your chat.', 'smarto-smart-mcp' ) . '</span>';
			$this->form_open( 'remove_bot' );
			echo '<button type="submit" class="smcp-btn smcp-btn-text smcp-btn-sm smcp-tg-danger-btn" onclick="return window.confirm(' . esc_attr( (string) wp_json_encode( __( 'Remove the bot from this site?', 'smarto-smart-mcp' ) ) ) . ');">' . esc_html__( 'Remove bot', 'smarto-smart-mcp' ) . '</button>';
			echo '</form>';
			echo '</div>';
		}
		echo '</section>';
	}

	/**
	 * Step 3: link the user's chat.
	 *
	 * @param bool   $bot_ready Bot connected and on.
	 * @param string $chat_id   Saved chat ID.
	 * @param bool   $chat_ok   Saved chat ID is a number.
	 * @param string $username  Bot username.
	 */
	private function render_chat_card( bool $bot_ready, string $chat_id, bool $chat_ok, string $username ): void {
		$allowed = array(
			'a'    => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'code' => array(),
		);

		echo '<section class="smcp-telegram-step-card" id="smcp-tg-chat">';
		$this->heading( 3, __( 'Link your chat', 'smarto-smart-mcp' ), __( 'Only the linked chat can use the bot. Everyone else gets "This bot is private".', 'smarto-smart-mcp' ), $bot_ready && $chat_ok );

		if ( $chat_ok ) {
			$linked = (array) get_option( 'smartmcp_telegram_linked_chat', array() );
			$who    = ! empty( $linked['name'] ) ? $linked['name'] . ( ! empty( $linked['username'] ) ? ' (@' . $linked['username'] . ')' : '' ) : '';
			echo '<div class="smcp-tg-linked">';
			echo '<span class="smcp-tg-linked-dot" aria-hidden="true"></span>';
			/* translators: 1: chat name, 2: chat ID. */
			echo '<span>' . esc_html( '' !== $who ? sprintf( __( 'Linked to %1$s, chat ID %2$s', 'smarto-smart-mcp' ), $who, $chat_id ) : sprintf( /* translators: %s: chat ID. */ __( 'Linked to chat ID %s', 'smarto-smart-mcp' ), $chat_id ) ) . '</span>';
			$this->form_open( 'unlink_chat' );
			echo '<button type="submit" class="smcp-btn smcp-btn-secondary smcp-btn-sm" onclick="return window.confirm(' . esc_attr( (string) wp_json_encode( __( 'Unlink this chat? The bot will stop answering it.', 'smarto-smart-mcp' ) ) ) . ');">' . esc_html__( 'Unlink', 'smarto-smart-mcp' ) . '</button>';
			echo '</form>';
			echo '</div>';
			echo '</section>';
			return;
		}

		if ( '' !== $chat_id ) {
			/* translators: %s: the saved value. */
			echo '<div class="smcp-tg-alert">' . esc_html( sprintf( __( 'The saved chat ID "%s" is not a Telegram chat ID (those are numbers). It may have been filled in by your browser. Link your chat again below.', 'smarto-smart-mcp' ), $chat_id ) ) . '</div>';
		}

		if ( ! $bot_ready ) {
			echo '<p class="smcp-tg-muted">' . esc_html__( 'Connect your bot in step 1 first. Then send it a message and link your chat here.', 'smarto-smart-mcp' ) . '</p>';
			echo '</section>';
			return;
		}

		$pending = (array) get_option( Telegram_Channel::PENDING_CHAT_OPTION, array() );
		$fresh   = ! empty( $pending['id'] ) && ( time() - (int) ( $pending['time'] ?? 0 ) ) < self::PENDING_TTL;

		echo '<h3 class="smcp-tg-sub">' . esc_html__( 'Easiest: link automatically', 'smarto-smart-mcp' ) . '</h3>';
		echo '<ol class="smcp-tg-howto">';
		echo '<li>';
		if ( '' !== $username ) {
			echo wp_kses( sprintf( /* translators: %s: bot link. */ __( 'Open %s in Telegram and send it any message, like "hi".', 'smarto-smart-mcp' ), '<a href="' . esc_url( 'https://t.me/' . $username ) . '" target="_blank" rel="noopener noreferrer">@' . esc_html( $username ) . '</a>' ), $allowed );
		} else {
			echo esc_html__( 'Open your bot in Telegram and send it any message, like "hi".', 'smarto-smart-mcp' );
		}
		echo '</li>';
		echo '<li>' . esc_html__( 'Your chat appears below within a few seconds. Click "Link this chat".', 'smarto-smart-mcp' ) . '</li>';
		echo '</ol>';

		if ( $fresh ) {
			$who = trim( (string) ( $pending['name'] ?? '' ) );
			echo '<div class="smcp-tg-pending">';
			echo '<div><strong>' . esc_html( '' !== $who ? $who : __( 'A Telegram chat', 'smarto-smart-mcp' ) ) . '</strong>';
			echo '<span>' . esc_html( ( ! empty( $pending['username'] ) ? '@' . $pending['username'] . ' · ' : '' ) . sprintf( /* translators: 1: chat ID, 2: time difference. */ __( 'chat ID %1$s · wrote %2$s ago', 'smarto-smart-mcp' ), $pending['id'], human_time_diff( (int) $pending['time'] ) ) ) . '</span></div>';
			$this->form_open( 'link_chat' );
			echo '<button type="submit" class="smcp-btn smcp-btn-primary">' . esc_html__( 'Link this chat', 'smarto-smart-mcp' ) . '</button>';
			echo '</form>';
			echo '</div>';
			echo '<p class="smcp-tg-muted">' . esc_html__( 'Not you? Do not link it. Send your own message and wait for it to appear.', 'smarto-smart-mcp' ) . '</p>';
		} else {
			echo '<div class="smcp-tg-waiting"><span class="smcp-tg-spinner" aria-hidden="true"></span>' . esc_html__( 'Waiting for your message… This page checks every few seconds.', 'smarto-smart-mcp' ) . '</div>';
			echo '<div data-tg-poll></div>';
		}

		echo '<h3 class="smcp-tg-sub">' . esc_html__( 'Or enter your chat ID', 'smarto-smart-mcp' ) . '</h3>';
		echo '<p class="smcp-tg-muted">' . wp_kses( sprintf( /* translators: %s: link to a Telegram bot that shows your ID. */ __( 'To find it, send any message to %s in Telegram; it replies with your numeric ID.', 'smarto-smart-mcp' ), '<a href="https://t.me/userinfobot" target="_blank" rel="noopener noreferrer">@userinfobot</a>' ), $allowed ) . '</p>';
		$this->form_open( 'set_chat_id' );
		echo '<div class="smcp-telegram-field smcp-tg-inline">';
		echo '<label class="screen-reader-text" for="telegram_chat_id">' . esc_html__( 'Allowed chat ID', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="text" id="telegram_chat_id" name="smcp_telegram_chat_id" class="regular-text" inputmode="numeric" pattern="-?[0-9]+" autocomplete="off" data-lpignore="true" placeholder="123456789">';
		echo '<button type="submit" class="smcp-btn smcp-btn-secondary">' . esc_html__( 'Link chat ID', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '</form>';
		echo '</section>';
	}

	/**
	 * Step 3: AI and permissions.
	 *
	 * @param Settings $settings Settings.
	 */
	private function render_behavior_card( Settings $settings ): void {
		$providers  = Provider_Factory::available_providers();
		$global_p   = (string) $settings->get( 'provider', 'openai' );
		$global_m   = (string) $settings->get( $global_p . '_model', '' );
		$global_m   = '' !== $global_m ? $global_m : (string) $settings->get( 'default_model', '' );
		$provider   = (string) $settings->get( 'telegram_provider', '' );
		$model      = (string) $settings->get( 'telegram_model', '' );
		$policy     = (string) $settings->get( 'telegram_permission_policy', '' );
		$critical   = 1 === (int) $settings->get( 'telegram_allow_critical', 0 );
		$labels     = array(
			'full_control' => __( 'Full control', 'smarto-smart-mcp' ),
			'standard'     => __( 'Standard', 'smarto-smart-mcp' ),
			'strict'       => __( 'Strict', 'smarto-smart-mcp' ),
		);
		$global_pol = (string) $settings->get( 'permission_policy', 'full_control' );

		$models = array();
		foreach ( array_keys( $providers ) as $id ) {
			$models[ $id ] = Model_Cache::cached_ids( $id );
		}

		echo '<section class="smcp-telegram-step-card">';
		$this->heading( 4, __( 'How the bot works', 'smarto-smart-mcp' ), __( 'By default the bot uses the same AI and permissions as the Chat page.', 'smarto-smart-mcp' ) );
		$this->form_open( 'save_behavior' );

		echo '<div class="smcp-tg-grid">';
		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_provider">' . esc_html__( 'AI provider', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="telegram_provider" name="telegram_provider" data-models="' . esc_attr( (string) wp_json_encode( $models ) ) . '" data-global="' . esc_attr( $global_p ) . '">';
		/* translators: %s: provider and model. */
		echo '<option value="">' . esc_html( sprintf( __( 'Same as Chat page (%s)', 'smarto-smart-mcp' ), ( $providers[ $global_p ] ?? $global_p ) . ( '' !== $global_m ? ', ' . $global_m : '' ) ) ) . '</option>';
		foreach ( $providers as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $provider, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</div>';

		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_model">' . esc_html__( 'Model', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="text" id="telegram_model" name="telegram_model" class="regular-text" list="smcp-tg-models" autocomplete="off" spellcheck="false" value="' . esc_attr( $model ) . '" placeholder="' . esc_attr__( 'Same as the provider\'s model', 'smarto-smart-mcp' ) . '">';
		echo '<datalist id="smcp-tg-models"></datalist>';
		echo '</div>';
		echo '</div>';

		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_permission_policy">' . esc_html__( 'Permission policy', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="telegram_permission_policy" name="telegram_permission_policy">';
		/* translators: %s: policy name. */
		echo '<option value="">' . esc_html( sprintf( __( 'Same as Settings (%s)', 'smarto-smart-mcp' ), $labels[ $global_pol ] ?? $global_pol ) ) . '</option>';
		echo '<option value="full_control" ' . selected( $policy, 'full_control', false ) . '>' . esc_html__( 'Full control: everything runs without asking', 'smarto-smart-mcp' ) . '</option>';
		echo '<option value="standard" ' . selected( $policy, 'standard', false ) . '>' . esc_html__( 'Standard: risky actions ask first', 'smarto-smart-mcp' ) . '</option>';
		echo '<option value="strict" ' . selected( $policy, 'strict', false ) . '>' . esc_html__( 'Strict: changes ask first, risky actions are blocked', 'smarto-smart-mcp' ) . '</option>';
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'When an action needs your OK, the bot sends Approve and Deny buttons right in Telegram and carries on once you tap one.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->toggle( 'telegram_allow_critical', __( 'Critical tools', 'smarto-smart-mcp' ), __( 'The most powerful tools from extensions such as Smart MCP Pro. Separate from the switch in Settings.', 'smarto-smart-mcp' ), $critical );
		echo '</div>';

		echo '<div class="smcp-telegram-save-row"><button type="submit" class="smcp-btn smcp-btn-primary">' . esc_html__( 'Save', 'smarto-smart-mcp' ) . '</button></div>';
		echo '</form>';
		echo '</section>';
	}

	/**
	 * Step 2: the webhook Telegram uses to deliver messages.
	 *
	 * @param bool                      $token_ok Valid token saved.
	 * @param array<string, mixed>|null $webhook  Webhook info.
	 * @param bool                      $hook_ok  Webhook set up with a secret.
	 */
	private function render_connection_card( bool $token_ok, ?array $webhook, bool $hook_ok ): void {
		echo '<section class="smcp-telegram-step-card">';
		$this->heading( 2, __( 'Connect the webhook', 'smarto-smart-mcp' ), __( 'The webhook is how Telegram delivers your messages to this site. Saving the token in step 1 connects it automatically.', 'smarto-smart-mcp' ), $hook_ok );

		if ( ! $token_ok ) {
			echo '<p class="smcp-tg-muted">' . esc_html__( 'Connect your bot in step 1 first.', 'smarto-smart-mcp' ) . '</p>';
			echo '</section>';
			return;
		}

		$error = (string) ( $webhook['error'] ?? $webhook['last_error_message'] ?? '' );
		if ( $hook_ok ) {
			echo '<div class="smcp-telegram-status is-connected"><span class="smcp-status-dot"></span><span>' . esc_html__( 'Connected. Telegram delivers messages to this site securely.', 'smarto-smart-mcp' ) . '</span></div>';
		} elseif ( ! empty( $webhook['url'] ) ) {
			echo '<div class="smcp-telegram-status is-warning"><span class="smcp-status-dot"></span><span>' . esc_html__( 'Connected without the security check. Click "Connect webhook" to secure it.', 'smarto-smart-mcp' ) . '</span></div>';
		} else {
			echo '<div class="smcp-telegram-status is-warning"><span class="smcp-status-dot"></span><span>' . esc_html__( 'Not connected. Telegram is not delivering messages to this site.', 'smarto-smart-mcp' ) . '</span></div>';
		}
		if ( '' !== $error ) {
			/* translators: %s: error from Telegram. */
			echo '<p class="smcp-tg-error">' . esc_html( sprintf( __( 'Last error reported by Telegram: %s', 'smarto-smart-mcp' ), $error ) ) . '</p>';
		}
		if ( ! empty( $webhook['pending_update_count'] ) ) {
			/* translators: %d: number of messages. */
			echo '<p class="smcp-tg-muted">' . esc_html( sprintf( _n( '%d message is waiting to be delivered.', '%d messages are waiting to be delivered.', (int) $webhook['pending_update_count'], 'smarto-smart-mcp' ), (int) $webhook['pending_update_count'] ) ) . '</p>';
		}

		echo '<div class="smcp-telegram-actions">';
		$this->form_open( 'register' );
		echo '<button type="submit" class="smcp-btn ' . ( $hook_ok ? 'smcp-btn-secondary' : 'smcp-btn-primary' ) . ' smcp-btn-sm">' . esc_html( $hook_ok ? __( 'Reconnect webhook', 'smarto-smart-mcp' ) : __( 'Connect webhook', 'smarto-smart-mcp' ) ) . '</button></form>';
		if ( ! empty( $webhook['url'] ) ) {
			$this->form_open( 'unregister' );
			echo '<button type="submit" class="smcp-btn smcp-btn-secondary smcp-btn-sm" onclick="return window.confirm(' . esc_attr( (string) wp_json_encode( __( 'Disconnect the webhook? The bot will stop receiving messages until you connect it again.', 'smarto-smart-mcp' ) ) ) . ');">' . esc_html__( 'Disconnect webhook', 'smarto-smart-mcp' ) . '</button></form>';
		}
		$this->form_open( 'test' );
		echo '<button type="submit" class="smcp-btn smcp-btn-text smcp-btn-sm">' . esc_html__( 'Test bot', 'smarto-smart-mcp' ) . '</button></form>';
		echo '</div>';

		echo '<div class="smcp-url-row"><div class="smcp-url-meta"><span class="smcp-url-label">' . esc_html__( 'Webhook URL', 'smarto-smart-mcp' ) . '</span><span class="smcp-url-text">' . esc_html( rest_url( 'smart-mcp/v1/telegram/webhook' ) ) . '</span></div></div>';
		echo '</section>';
	}

	/**
	 * Switch row.
	 *
	 * @param string $name    Field name and id.
	 * @param string $label   Label.
	 * @param string $sub     Help text.
	 * @param bool   $checked Checked.
	 */
	private function toggle( string $name, string $label, string $sub, bool $checked ): void {
		echo '<div class="smcp-toggle-row"><div class="smcp-toggle-info">';
		echo '<label class="smcp-toggle-label" for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
		echo '<span class="smcp-toggle-sub">' . esc_html( $sub ) . '</span></div>';
		echo '<label class="smcp-switch"><input type="checkbox" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '><span class="smcp-slider"></span></label>';
		echo '</div>';
	}

	/**
	 * Handle every form on the page.
	 */
	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'smarto-smart-mcp' ) );
		}
		check_admin_referer( self::ACTION );

		$settings = Settings::get_instance();
		$channel  = new Telegram_Channel();
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

		switch ( $do ) {
			case 'save_bot':
				$token = isset( $_POST['smcp_telegram_bot_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['smcp_telegram_bot_token'] ) ) ) : '';
				if ( '' !== $token ) {
					if ( ! self::valid_token( $token ) ) {
						$this->back( 'bad-token' );
					}
					$changed = $token !== (string) $settings->get( 'telegram_bot_token', '' );
					$settings->set( 'telegram_bot_token', $token );
					if ( $changed ) {
						// A new bot starts unlinked: the old chat belongs to the old bot.
						$settings->set( 'telegram_chat_id', '' );
						delete_option( Telegram_Channel::PENDING_CHAT_OPTION );
						delete_option( 'smartmcp_telegram_bot_username' );
					}
				}
				$settings->set( 'telegram_enabled', empty( $_POST['telegram_enabled'] ) ? 0 : 1 );

				if ( ! self::valid_token( (string) $settings->get( 'telegram_bot_token', '' ) ) ) {
					$this->back( 'need-token' );
				}
				$test = $channel->test_connection();
				if ( ! $test['success'] ) {
					$this->back( 'token-failed', $test['message'] );
				}
				$hook = $channel->register_webhook();
				$this->back( $hook['success'] ? 'connected' : 'hook-failed', $hook['success'] ? $test['message'] : $hook['message'] );
				break;

			case 'link_chat':
				$pending = (array) get_option( Telegram_Channel::PENDING_CHAT_OPTION, array() );
				if ( empty( $pending['id'] ) || ( time() - (int) ( $pending['time'] ?? 0 ) ) >= self::PENDING_TTL ) {
					$this->back( 'no-pending' );
				}
				$settings->set( 'telegram_chat_id', (string) $pending['id'] );
				update_option( 'smartmcp_telegram_linked_chat', $pending, false );
				delete_option( Telegram_Channel::PENDING_CHAT_OPTION );
				$channel->send_message( (string) $pending['id'], esc_html__( 'Linked! You can now chat with your site here.', 'smarto-smart-mcp' ) );
				$this->back( 'linked' );
				break;

			case 'set_chat_id':
				$chat_id = isset( $_POST['smcp_telegram_chat_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['smcp_telegram_chat_id'] ) ) ) : '';
				if ( ! self::valid_chat( $chat_id ) ) {
					$this->back( 'bad-chat' );
				}
				$settings->set( 'telegram_chat_id', $chat_id );
				delete_option( 'smartmcp_telegram_linked_chat' );
				$this->back( 'linked' );
				break;

			case 'remove_bot':
				$channel->unregister_webhook();
				foreach ( array( 'telegram_bot_token', 'telegram_chat_id', 'telegram_webhook_secret' ) as $key ) {
					$settings->set( $key, '' );
				}
				$settings->set( 'telegram_enabled', 0 );
				delete_option( 'smartmcp_telegram_bot_username' );
				delete_option( 'smartmcp_telegram_linked_chat' );
				delete_option( Telegram_Channel::PENDING_CHAT_OPTION );
				$this->back( 'removed' );
				break;

			case 'unlink_chat':
				$settings->set( 'telegram_chat_id', '' );
				delete_option( 'smartmcp_telegram_linked_chat' );
				$this->back( 'unlinked' );
				break;

			case 'save_behavior':
				$policy = isset( $_POST['telegram_permission_policy'] ) ? sanitize_key( wp_unslash( $_POST['telegram_permission_policy'] ) ) : '';
				$settings->set( 'telegram_provider', isset( $_POST['telegram_provider'] ) ? sanitize_key( wp_unslash( $_POST['telegram_provider'] ) ) : '' );
				$settings->set( 'telegram_model', isset( $_POST['telegram_model'] ) ? sanitize_text_field( wp_unslash( $_POST['telegram_model'] ) ) : '' );
				$settings->set( 'telegram_permission_policy', in_array( $policy, array( '', 'full_control', 'standard', 'strict' ), true ) ? $policy : '' );
				$settings->set( 'telegram_allow_critical', empty( $_POST['telegram_allow_critical'] ) ? 0 : 1 );
				$this->back( 'saved' );
				break;

			case 'test':
				$test = $channel->test_connection();
				$this->back( $test['success'] ? 'test-ok' : 'token-failed', $test['message'] );
				break;

			case 'register':
				$hook = $channel->register_webhook();
				$this->back( $hook['success'] ? 'hook-ok' : 'hook-failed', $hook['message'] );
				break;

			case 'unregister':
				$hook = $channel->unregister_webhook();
				$this->back( $hook['success'] ? 'hook-removed' : 'hook-failed', $hook['message'] );
				break;
		}

		$this->back( '' );
	}

	/**
	 * Back to the page with a status.
	 *
	 * @param string $status Status key.
	 * @param string $detail Extra detail.
	 */
	private function back( string $status, string $detail = '' ): void {
		if ( '' !== $detail ) {
			set_transient( 'smartmcp_telegram_msg_' . get_current_user_id(), $detail, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::PAGE,
					'tg'   => $status,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Notices after a form post.
	 */
	public function admin_notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'smart-mcp_page_' . self::PAGE !== $screen->id ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only status after a redirect.
		$status = isset( $_GET['tg'] ) ? sanitize_key( wp_unslash( $_GET['tg'] ) ) : '';
		$detail = (string) get_transient( 'smartmcp_telegram_msg_' . get_current_user_id() );
		delete_transient( 'smartmcp_telegram_msg_' . get_current_user_id() );

		$notices = array(
			'connected'    => array( 'success', __( 'Bot connected and webhook set up. Now link your chat in step 3.', 'smarto-smart-mcp' ) ),
			'linked'       => array( 'success', __( 'Chat linked. Send your bot a message to try it.', 'smarto-smart-mcp' ) ),
			'unlinked'     => array( 'success', __( 'Chat unlinked. The bot no longer answers it.', 'smarto-smart-mcp' ) ),
			'removed'      => array( 'success', __( 'The bot was removed from this site.', 'smarto-smart-mcp' ) ),
			'saved'        => array( 'success', __( 'Saved.', 'smarto-smart-mcp' ) ),
			'test-ok'      => array( 'success', __( 'The bot answered.', 'smarto-smart-mcp' ) ),
			'hook-ok'      => array( 'success', __( 'Webhook connected. Telegram delivers messages here.', 'smarto-smart-mcp' ) ),
			'hook-removed' => array( 'success', __( 'Webhook disconnected. The bot will not receive messages until you connect it again.', 'smarto-smart-mcp' ) ),
			'hook-failed'  => array( 'error', __( 'The webhook could not be connected.', 'smarto-smart-mcp' ) ),
			'token-failed' => array( 'error', __( 'Telegram did not accept the bot token.', 'smarto-smart-mcp' ) ),
			'bad-token'    => array( 'error', __( 'That does not look like a bot token. It looks like 123456789:ABC-def…', 'smarto-smart-mcp' ) ),
			'need-token'   => array( 'error', __( 'Paste your bot token first.', 'smarto-smart-mcp' ) ),
			'no-pending'   => array( 'error', __( 'No recent message found. Send your bot a message and try again.', 'smarto-smart-mcp' ) ),
			'bad-chat'     => array( 'error', __( 'A chat ID is a number, like 123456789.', 'smarto-smart-mcp' ) ),
		);
		if ( ! isset( $notices[ $status ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notices[ $status ][0] ),
			esc_html( $notices[ $status ][1] . ( '' !== $detail ? ' (' . $detail . ')' : '' ) )
		);
	}
}
