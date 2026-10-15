<?php
/**
 * Telegram channel — receives messages via webhook, sends replies.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Channels;

use SmartMCP\Settings\Settings;

/**
 * Telegram bot implementation using the shared channel pipeline.
 */
class Telegram_Channel extends Abstract_Channel {

	/**
	 * API base URL.
	 */
	private const API_BASE = 'https://api.telegram.org/bot';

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
		$message = $update['message'] ?? $update['edited_message'] ?? null;
		if ( ! is_array( $message ) || empty( $message['text'] ) ) {
			return array( 'ok' => true, 'handled' => false );
		}

		$chat_id = (string) ( $message['chat']['id'] ?? '' );
		$text    = sanitize_textarea_field( (string) $message['text'] );

		// Chat ID restriction.
		$allowed = $this->allowed_chat_id();
		if ( '' !== $allowed && $chat_id !== $allowed ) {
			$this->send_message( $chat_id, __( 'Unauthorized chat.', 'smarto-smart-mcp' ) );
			return array( 'ok' => true, 'handled' => false );
		}

		// Map to a WP user.
		$wp_user = $this->resolve_wp_user();
		if ( ! $wp_user ) {
			$this->send_message( $chat_id, __( 'No user with content permissions (for example an Editor) was found on this site.', 'smarto-smart-mcp' ) );
			return array( 'ok' => true, 'handled' => false );
		}

		// Send typing indicator.
		$this->send_typing( $chat_id );

		// Restore the active conversation for this chat, if any.
		$conversation_id = $this->get_active_conversation( $chat_id );

		// Process through AI with conversation continuity. The "Got it!" acknowledgment
		// is sent by on_task_started() only when the AI actually starts a task.
		$result = $this->process_message( $text, $wp_user, $conversation_id, $chat_id );

		// Persist the conversation id for follow-up messages.
		if ( ! empty( $result['conversation_id'] ) ) {
			$this->set_active_conversation( $chat_id, (int) $result['conversation_id'] );
		}

		// Send the response.
		$this->send_message( $chat_id, $result['response'] );

		return array(
			'ok'      => true,
			'handled' => true,
		);
	}

	/**
	 * Get the active conversation ID for a Telegram chat.
	 *
	 * @param string $chat_id Telegram chat ID.
	 * @return int 0 if none.
	 */
	private function get_active_conversation( string $chat_id ): int {
		return (int) get_option( 'smartmcp_telegram_conversation_' . $chat_id, 0 );
	}

	/**
	 * Set the active conversation ID for a Telegram chat.
	 *
	 * @param string $chat_id Telegram chat ID.
	 * @param int    $conversation_id Conversation ID.
	 */
	private function set_active_conversation( string $chat_id, int $conversation_id ): void {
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
		$token = $this->token();
		if ( '' === $token || '' === $chat_id ) {
			return;
		}

		wp_remote_post(
			self::API_BASE . $token . '/sendMessage',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'chat_id'                  => $chat_id,
						'text'                     => $text,
						'parse_mode'               => 'HTML',
						'disable_web_page_preview' => true,
					)
				),
				'timeout'  => $blocking ? 30 : 5,
				'blocking' => $blocking,
			)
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
	 * Send an instant acknowledgment when the AI begins a task.
	 *
	 * @param string $recipient_id Telegram chat ID.
	 */
	protected function on_task_started( string $recipient_id ): void {
		// Non-blocking fire-and-forget to avoid delaying the actual AI processing.
		$this->send_message( $recipient_id, __( 'Working on it...', 'smarto-smart-mcp' ), false );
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
					array( 'url' => $this->webhook_url() )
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