<?php
/**
 * Telegram channel — receives messages via webhook, sends replies.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Channels;

use SmartMCP\Permissions\Approval_Manager;
use SmartMCP\Settings\Settings;
use WP_User;

/**
 * Telegram bot implementation using the shared channel pipeline.
 */
class Telegram_Channel extends Abstract_Channel {

	/**
	 * API base URL.
	 */
	private const API_BASE = 'https://api.telegram.org/bot';

	/**
	 * Option holding the last chat that messaged the bot before it was linked.
	 */
	public const PENDING_CHAT_OPTION = 'smartmcp_telegram_pending_chat';

	/**
	 * Telegram message length limit.
	 *
	 * @var int
	 */
	protected int $max_response_length = 3900;

	/**
	 * Channel id.
	 */
	public function get_id(): string {
		return 'telegram';
	}

	/**
	 * Channel name.
	 */
	public function get_name(): string {
		return __( 'Telegram', 'smarto-smart-mcp' );
	}

	/**
	 * Whether the Telegram bot is configured and enabled.
	 */
	public function is_enabled(): bool {
		$settings = Settings::get_instance();

		return 1 === (int) $settings->get( 'telegram_enabled', 0 )
			&& '' !== (string) $settings->get( 'telegram_bot_token', '' );
	}

	/**
	 * Get the bot token.
	 */
	private function token(): string {
		return (string) Settings::get_instance()->get( 'telegram_bot_token', '' );
	}

	/**
	 * Get the allowed chat ID.
	 */
	private function allowed_chat_id(): string {
		return (string) Settings::get_instance()->get( 'telegram_chat_id', '' );
	}

	/**
	 * Provider override for Telegram.
	 */
	public function get_provider_override(): string {
		return (string) Settings::get_instance()->get( 'telegram_provider', '' );
	}

	/**
	 * Model override for Telegram.
	 */
	public function get_model_override(): string {
		return (string) Settings::get_instance()->get( 'telegram_model', '' );
	}

	/**
	 * Permission policy override for Telegram.
	 */
	public function get_permission_policy_override(): string {
		return (string) Settings::get_instance()->get( 'telegram_permission_policy', '' );
	}

	/**
	 * Allow critical override for Telegram.
	 */
	public function get_allow_critical_override(): ?bool {
		$val = Settings::get_instance()->get( 'telegram_allow_critical', null );
		if ( null === $val ) {
			return null;
		}
		return ! empty( $val );
	}

	/**
	 * Handle an incoming webhook update.
	 *
	 * @param array<string, mixed> $update Raw payload from Telegram.
	 * @return array<string, mixed>
	 */
	public function handle_update( array $update ): array {
		if ( isset( $update['callback_query'] ) && is_array( $update['callback_query'] ) ) {
			return $this->handle_callback( $update['callback_query'] );
		}

		$message = $update['message'] ?? $update['edited_message'] ?? null;
		if ( ! is_array( $message ) || empty( $message['text'] ) ) {
			return array(
				'ok'      => true,
				'handled' => false,
			);
		}

		$chat_id = (string) ( $message['chat']['id'] ?? '' );
		$text    = sanitize_textarea_field( (string) $message['text'] );

		// Only the linked chat may use the bot. Until one is linked, nobody can,
		// and the chat that wrote is offered for linking on the Telegram Bot page.
		$allowed = $this->allowed_chat_id();
		if ( '' === $allowed ) {
			$from = isset( $message['from'] ) && is_array( $message['from'] ) ? $message['from'] : array();
			update_option(
				self::PENDING_CHAT_OPTION,
				array(
					'id'       => $chat_id,
					'name'     => sanitize_text_field( trim( ( $from['first_name'] ?? '' ) . ' ' . ( $from['last_name'] ?? '' ) ) ),
					'username' => sanitize_text_field( (string) ( $from['username'] ?? '' ) ),
					'time'     => time(),
				),
				false
			);
			$this->send_message(
				$chat_id,
				esc_html__( 'This bot is not linked to your site yet. In WordPress, open Smart MCP > Telegram Bot and click "Link this chat". Then send your message again.', 'smarto-smart-mcp' )
			);
			return array(
				'ok'      => true,
				'handled' => false,
			);
		}
		if ( $chat_id !== $allowed ) {
			$this->send_message( $chat_id, esc_html__( 'This bot is private.', 'smarto-smart-mcp' ) );
			return array(
				'ok'      => true,
				'handled' => false,
			);
		}

		if ( str_starts_with( $text, '/' ) && $this->handle_command( $chat_id, $text ) ) {
			return array(
				'ok'      => true,
				'handled' => true,
			);
		}

		// Map to a WP user.
		$wp_user = $this->resolve_wp_user();
		if ( ! $wp_user ) {
			$this->send_message( $chat_id, __( 'No user with content permissions (for example an Editor) was found on this site.', 'smarto-smart-mcp' ) );
			return array(
				'ok'      => true,
				'handled' => false,
			);
		}

		$this->dispatch( $chat_id, $text, $wp_user );

		return array(
			'ok'      => true,
			'handled' => true,
		);
	}

	/**
	 * Hand a message to the AI and send the reply.
	 *
	 * Extensions can take over with the `smartmcp_telegram_dispatch` filter,
	 * for example to run long jobs in the background. Return true from the
	 * filter when the message was handled.
	 *
	 * @param string  $chat_id Telegram chat ID.
	 * @param string  $text    Message for the AI.
	 * @param WP_User $wp_user User the AI acts as.
	 */
	private function dispatch( string $chat_id, string $text, WP_User $wp_user ): void {
		if ( apply_filters( 'smartmcp_telegram_dispatch', false, $this, $chat_id, $text, $wp_user ) ) {
			return;
		}

		// Process through AI with conversation continuity. The chat shows
		// "typing..." the whole time (see Abstract_Channel::keep_typing()).
		$result = $this->process_message( $text, $wp_user, $this->get_active_conversation( $chat_id ), $chat_id );

		// Persist the conversation id for follow-up messages.
		if ( ! empty( $result['conversation_id'] ) ) {
			$this->set_active_conversation( $chat_id, (int) $result['conversation_id'] );
		}

		// Send the response.
		$this->send_message( $chat_id, $result['response'] );
	}

	/**
	 * Bot commands. Reset commands delete the chat's conversation so the next
	 * message starts fresh. Unknown commands go to the AI as normal text.
	 *
	 * @param string $chat_id Telegram chat ID.
	 * @param string $text    Message text starting with "/".
	 * @return bool Whether the command was handled.
	 */
	private function handle_command( string $chat_id, string $text ): bool {
		$command = strtolower( (string) strtok( substr( $text, 1 ), " @\n" ) );

		if ( 'help' === $command ) {
			$this->send_message( $chat_id, self::help_text() );
			return true;
		}

		if ( ! in_array( $command, array( 'start', 'new', 'clear', 'clean', 'reset', 'stop' ), true ) ) {
			return false;
		}

		$this->clear_conversation( $chat_id );
		if ( 'start' === $command ) {
			$this->register_commands();
		}

		$reply = match ( $command ) {
			'start' => __( 'Hi! I am the AI assistant for your website. Ask me to write a post, update a page, check comments or look something up.', 'smarto-smart-mcp' ) . "\n\n" . self::help_text(),
			'stop'  => __( 'Conversation ended and cleared. Send a message any time to start a new one.', 'smarto-smart-mcp' ),
			default => __( 'Done. I cleared our previous conversation, so your next message starts fresh.', 'smarto-smart-mcp' ),
		};
		$this->send_message( $chat_id, $reply );
		return true;
	}

	/**
	 * Show the commands in Telegram's command menu.
	 */
	private function register_commands(): void {
		$this->api(
			'setMyCommands',
			array(
				'commands' => array(
					array(
						'command'     => 'new',
						'description' => __( 'Start a fresh conversation', 'smarto-smart-mcp' ),
					),
					array(
						'command'     => 'clear',
						'description' => __( 'Clear the conversation', 'smarto-smart-mcp' ),
					),
					array(
						'command'     => 'stop',
						'description' => __( 'End and clear the conversation', 'smarto-smart-mcp' ),
					),
					array(
						'command'     => 'help',
						'description' => __( 'Show the commands', 'smarto-smart-mcp' ),
					),
				),
			)
		);
	}

	/**
	 * The list of commands.
	 */
	private static function help_text(): string {
		return implode(
			"\n",
			array(
				__( 'I remember this conversation until you clear it. Commands:', 'smarto-smart-mcp' ),
				__( '/new - start a fresh conversation', 'smarto-smart-mcp' ),
				__( '/clear - clear the conversation', 'smarto-smart-mcp' ),
				__( '/stop - end and clear the conversation', 'smarto-smart-mcp' ),
				__( '/help - show these commands', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Delete the chat's conversation and forget it.
	 *
	 * @param string $chat_id Telegram chat ID.
	 */
	public function clear_conversation( string $chat_id ): void {
		$conversation_id = $this->get_active_conversation( $chat_id );
		if ( $conversation_id > 0 ) {
			( new \SmartMCP\Conversations\Conversation_Repository() )->delete_conversation( $conversation_id );
		}
		delete_option( 'smartmcp_telegram_conversation_' . $chat_id );
	}

	/**
	 * Get the active conversation ID for a Telegram chat.
	 *
	 * @param string $chat_id Telegram chat ID.
	 * @return int 0 if none.
	 */
	public function get_active_conversation( string $chat_id ): int {
		return (int) get_option( 'smartmcp_telegram_conversation_' . $chat_id, 0 );
	}

	/**
	 * Set the active conversation ID for a Telegram chat.
	 *
	 * @param string $chat_id Telegram chat ID.
	 * @param int    $conversation_id Conversation ID.
	 */
	public function set_active_conversation( string $chat_id, int $conversation_id ): void {
		update_option( 'smartmcp_telegram_conversation_' . $chat_id, $conversation_id, false );
	}

	/**
	 * Send a message to a Telegram chat.
	 *
	 * @param string $chat_id  Chat ID.
	 * @param string $text     Message text.
	 * @param bool   $blocking Whether to wait for a response. Non-blocking is fire-and-forget.
	 */
	public function send_message( string $chat_id, string $text, bool $blocking = true ): void {
		$this->send( $chat_id, $text, $blocking );
	}

	/**
	 * Send a plain text message and return its id, so it can be edited later
	 * (for example a status line that shows progress).
	 *
	 * @param string $chat_id Chat ID.
	 * @param string $text    Plain text.
	 * @return int Message id, or 0 when sending failed.
	 */
	public function post_message( string $chat_id, string $text ): int {
		$token = $this->token();
		if ( '' === $token || '' === $chat_id ) {
			return 0;
		}

		$response = wp_remote_post(
			self::API_BASE . $token . '/sendMessage',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'chat_id' => $chat_id,
						'text'    => $text,
					)
				),
				'timeout' => 15,
			)
		);
		if ( is_wp_error( $response ) ) {
			return 0;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		return (int) ( $data['result']['message_id'] ?? 0 );
	}

	/**
	 * Replace the text of a message sent with post_message().
	 *
	 * @param string $chat_id    Chat ID.
	 * @param int    $message_id Message id.
	 * @param string $text       Plain text.
	 */
	public function edit_message( string $chat_id, int $message_id, string $text ): void {
		if ( $message_id <= 0 ) {
			return;
		}
		$this->api(
			'editMessageText',
			array(
				'chat_id'    => $chat_id,
				'message_id' => $message_id,
				'text'       => $text,
			)
		);
	}

	/**
	 * Send a message, optionally with buttons.
	 *
	 * @param string               $chat_id      Chat ID.
	 * @param string               $text         Message text (HTML).
	 * @param bool                 $blocking     Wait for Telegram's answer.
	 * @param array<string, mixed> $reply_markup Optional buttons.
	 * @return bool Whether Telegram accepted it (true when not blocking).
	 */
	private function send( string $chat_id, string $text, bool $blocking = true, array $reply_markup = array() ): bool {
		$token = $this->token();
		if ( '' === $token || '' === $chat_id ) {
			return false;
		}

		$body = array(
			'chat_id'                  => $chat_id,
			'text'                     => $text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => true,
		);
		if ( $reply_markup ) {
			$body['reply_markup'] = $reply_markup;
		}

		$response = wp_remote_post(
			self::API_BASE . $token . '/sendMessage',
			array(
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( $body ),
				'timeout'  => $blocking ? 30 : 5,
				'blocking' => $blocking,
			)
		);

		return ! $blocking || ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) );
	}

	/**
	 * Call a Telegram Bot API method.
	 *
	 * @param string               $method Method name.
	 * @param array<string, mixed> $body   Parameters.
	 */
	private function api( string $method, array $body ): void {
		$token = $this->token();
		if ( '' === $token ) {
			return;
		}
		wp_remote_post(
			self::API_BASE . $token . '/' . $method,
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
				'timeout' => 15,
			)
		);
	}

	/**
	 * Ask for approval in Telegram with Approve and Deny buttons.
	 *
	 * @param string               $recipient_id Chat ID.
	 * @param int                  $approval_id  Approval id.
	 * @param string               $tool         Tool name.
	 * @param array<string, mixed> $args         Tool arguments.
	 */
	protected function on_approval_requested( string $recipient_id, int $approval_id, string $tool, array $args ): bool {
		$details = (string) wp_json_encode( $args, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( strlen( $details ) > 700 ) {
			$details = substr( $details, 0, 700 ) . '...';
		}
		$text = '<b>' . esc_html__( 'Approval needed', 'smarto-smart-mcp' ) . "</b>\n"
			. sprintf(
				/* translators: %s: tool name. */
				esc_html__( 'The AI wants to run %s.', 'smarto-smart-mcp' ),
				'<code>' . esc_html( $tool ) . '</code>'
			)
			. ( '[]' !== $details && '{}' !== $details ? "\n<pre>" . esc_html( $details ) . '</pre>' : '' );

		return $this->send(
			$recipient_id,
			$text,
			true,
			array(
				'inline_keyboard' => array(
					array(
						array(
							'text'          => __( 'Approve', 'smarto-smart-mcp' ),
							'callback_data' => 'smcp:a:' . $approval_id,
						),
						array(
							'text'          => __( 'Deny', 'smarto-smart-mcp' ),
							'callback_data' => 'smcp:d:' . $approval_id,
						),
					),
				),
			)
		);
	}

	/**
	 * A tap on Approve or Deny: decide, run, update the message, then let the
	 * AI continue the conversation with the outcome.
	 *
	 * @param array<string, mixed> $callback Telegram callback_query.
	 * @return array<string, mixed>
	 */
	private function handle_callback( array $callback ): array {
		$callback_id = (string) ( $callback['id'] ?? '' );
		$chat_id     = (string) ( $callback['message']['chat']['id'] ?? '' );
		$message_id  = (int) ( $callback['message']['message_id'] ?? 0 );
		$data        = (string) ( $callback['data'] ?? '' );
		$allowed     = $this->allowed_chat_id();

		if ( '' === $allowed || $chat_id !== $allowed || ! preg_match( '/^smcp:([ad]):(\d+)$/', $data, $m ) ) {
			$this->api( 'answerCallbackQuery', array( 'callback_query_id' => $callback_id ) );
			return array(
				'ok'      => true,
				'handled' => false,
			);
		}

		$wp_user     = $this->resolve_wp_user();
		$approvals   = new Approval_Manager();
		$approval_id = (int) $m[2];
		$approval    = $approvals->get( $approval_id );

		// Only requests the bot itself made can be decided from the bot.
		if ( ! $wp_user || ! $approval || (int) $approval->user_id !== (int) $wp_user->ID ) {
			$this->api(
				'answerCallbackQuery',
				array(
					'callback_query_id' => $callback_id,
					'text'              => __( 'This request is not available.', 'smarto-smart-mcp' ),
				)
			);
			return array(
				'ok'      => true,
				'handled' => false,
			);
		}

		$outcome = $approvals->resolve( $approval_id, 'a' === $m[1] ? 'approved' : 'rejected', $wp_user );
		$labels  = array(
			'approved'  => __( 'Approved. It ran.', 'smarto-smart-mcp' ),
			'rejected'  => __( 'Denied. It did not run.', 'smarto-smart-mcp' ),
			'failed'    => __( 'Approved, but it failed.', 'smarto-smart-mcp' ),
			'blocked'   => __( 'Approved, but it was blocked.', 'smarto-smart-mcp' ),
			'expired'   => __( 'This request has expired. Ask again.', 'smarto-smart-mcp' ),
			'not_found' => __( 'This request was already decided.', 'smarto-smart-mcp' ),
			'invalid'   => __( 'This request is not available.', 'smarto-smart-mcp' ),
		);
		$label   = $labels[ $outcome['state'] ] ?? $labels['invalid'];

		$this->api(
			'answerCallbackQuery',
			array(
				'callback_query_id' => $callback_id,
				'text'              => $label,
			)
		);
		// Replace the buttons with the outcome so they cannot be tapped again.
		if ( $message_id ) {
			$this->api(
				'editMessageText',
				array(
					'chat_id'    => $chat_id,
					'message_id' => $message_id,
					'parse_mode' => 'HTML',
					'text'       => '<b>' . esc_html( $label ) . '</b> <code>' . esc_html( (string) ( $outcome['tool'] ?? $approval->tool ) ) . '</code>',
				)
			);
		}

		if ( in_array( $outcome['state'], array( 'expired', 'not_found', 'invalid' ), true ) ) {
			return array(
				'ok'      => true,
				'handled' => true,
			);
		}

		// Let the AI pick up where it left off.
		$this->dispatch( $chat_id, Approval_Manager::note_for_ai( $outcome ), $wp_user );

		return array(
			'ok'      => true,
			'handled' => true,
		);
	}

	/**
	 * Send a typing indicator.
	 *
	 * @param string $chat_id Chat ID.
	 */
	public function send_typing( string $chat_id ): void {
		$token = $this->token();
		if ( '' === $token || '' === $chat_id ) {
			return;
		}

		wp_remote_post(
			self::API_BASE . $token . '/sendChatAction',
			array(
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'chat_id' => $chat_id,
						'action'  => 'typing',
					)
				),
				'timeout'  => 5,
				'blocking' => false,
			)
		);
	}

	/**
	 * Test the Telegram connection.
	 *
	 * @return array<string, mixed> { success: bool, message: string }.
	 */
	public function test_connection(): array {
		$token = $this->token();
		if ( '' === $token ) {
			return array(
				'success' => false,
				'message' => __( 'No bot token configured.', 'smarto-smart-mcp' ),
			);
		}

		$response = wp_remote_get(
			self::API_BASE . $token . '/getMe',
			array( 'timeout' => 10 )
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $body['ok'] ) && ! empty( $body['result'] ) ) {
			$bot_name = $body['result']['username'] ?? $body['result']['first_name'] ?? '';
			// Remembered so the settings page can link to the bot without asking Telegram again.
			update_option( 'smartmcp_telegram_bot_username', sanitize_text_field( (string) ( $body['result']['username'] ?? '' ) ), false );

			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: Telegram bot username. */
					__( 'Connected as @%s', 'smarto-smart-mcp' ),
					$bot_name
				),
			);
		}

		return array(
			'success' => false,
			'message' => $body['description'] ?? __( 'Could not connect to Telegram.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Get the webhook URL for this site.
	 */
	public function webhook_url(): string {
		return rest_url( 'smart-mcp/v1/telegram/webhook' );
	}

	/**
	 * The secret Telegram sends with each update.
	 *
	 * @param bool $create Create one when missing.
	 */
	public static function webhook_secret( bool $create = false ): string {
		$settings = Settings::get_instance();
		$secret   = (string) $settings->get( 'telegram_webhook_secret', '' );
		if ( '' === $secret && $create ) {
			$secret = wp_generate_password( 48, false, false );
			$settings->set( 'telegram_webhook_secret', $secret );
		}
		return $secret;
	}

	/**
	 * Register the webhook with Telegram.
	 *
	 * @return array<string, mixed> { success: bool, message: string }.
	 */
	public function register_webhook(): array {
		$token = $this->token();
		if ( '' === $token ) {
			return array(
				'success' => false,
				'message' => __( 'No bot token configured.', 'smarto-smart-mcp' ),
			);
		}

		$response = wp_remote_post(
			self::API_BASE . $token . '/setWebhook',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'url'             => $this->webhook_url(),
						// Telegram sends this back on every update, so forged requests are refused.
						'secret_token'    => self::webhook_secret( true ),
						'allowed_updates' => array( 'message', 'edited_message', 'callback_query' ),
					)
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $body['ok'] ) ) {
			$this->register_commands();
			return array(
				'success' => true,
				'message' => __( 'Webhook registered successfully.', 'smarto-smart-mcp' ),
			);
		}

		return array(
			'success' => false,
			'message' => $body['description'] ?? __( 'Unknown error registering webhook.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Remove the webhook from Telegram.
	 *
	 * @return array<string, mixed> { success: bool, message: string }.
	 */
	public function unregister_webhook(): array {
		$token = $this->token();
		if ( '' === $token ) {
			return array(
				'success' => false,
				'message' => __( 'No bot token configured.', 'smarto-smart-mcp' ),
			);
		}

		$response = wp_remote_post(
			self::API_BASE . $token . '/deleteWebhook',
			array( 'timeout' => 15 )
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $body['ok'] ) ) {
			return array(
				'success' => true,
				'message' => __( 'Webhook removed.', 'smarto-smart-mcp' ),
			);
		}

		return array(
			'success' => false,
			'message' => $body['description'] ?? __( 'Unknown error removing webhook.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Get webhook info from Telegram.
	 *
	 * @return array<string, mixed> { success: bool, webhook: array|null, message: string }.
	 */
	public function get_webhook_info(): array {
		$token = $this->token();
		if ( '' === $token ) {
			return array(
				'success' => false,
				'webhook' => null,
				'message' => __( 'No bot token configured.', 'smarto-smart-mcp' ),
			);
		}

		$response = wp_remote_get(
			self::API_BASE . $token . '/getWebhookInfo',
			array( 'timeout' => 10 )
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'webhook' => null,
				'message' => $response->get_error_message(),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $body['ok'] ) && ! empty( $body['result'] ) ) {
			return array(
				'success' => true,
				'webhook' => $body['result'],
				'message' => '',
			);
		}

		return array(
			'success' => false,
			'webhook' => null,
			'message' => $body['description'] ?? __( 'Could not get webhook info.', 'smarto-smart-mcp' ),
		);
	}
}
