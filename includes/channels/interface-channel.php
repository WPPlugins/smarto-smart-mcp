<?php
/**
 * Channel interface.
 *
 * Every messaging channel (Telegram, WhatsApp, Slack, etc.) implements
 * this contract so the AI dispatch, permission, and audit pipeline
 * works identically across all platforms.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Channels;

use WP_User;

/**
 * Contract for a messaging channel that can receive messages and
 * send replies through the Smart MCP AI engine.
 */
interface Channel_Interface {

	/**
	 * Unique channel id (e.g. 'telegram', 'whatsapp').
	 */
	public function get_id(): string;

	/**
	 * Human-readable channel name.
	 */
	public function get_name(): string;

	/**
	 * Whether this channel is enabled and configured.
	 */
	public function is_enabled(): bool;

	/**
	 * Handle an incoming webhook update from the messaging platform.
	 *
	 * @param array<string, mixed> $update Raw payload from the platform.
	 * @return array<string, mixed> Response.
	 */
	public function handle_update( array $update ): array;

	/**
	 * Send a text message back through the channel.
	 *
	 * @param string $recipient_id Platform-specific recipient identifier.
	 * @param string $text         Message text.
	 */
	public function send_message( string $recipient_id, string $text ): void;

	/**
	 * Send a typing indicator or equivalent "thinking" signal.
	 *
	 * @param string $recipient_id Platform-specific recipient identifier.
	 */
	public function send_typing( string $recipient_id ): void;

	/**
	 * Get the channel's provider override (empty string = use global).
	 */
	public function get_provider_override(): string;

	/**
	 * Get the channel's model override (empty string = use global default).
	 */
	public function get_model_override(): string;

	/**
	 * Get the channel's permission policy override.
	 * Empty string = use global setting.
	 * One of: '', 'permissive', 'full_control', 'standard', 'strict'.
	 */
	public function get_permission_policy_override(): string;

	/**
	 * Whether the channel allows critical tools.
	 * null = use global setting, true = allow, false = block.
	 */
	public function get_allow_critical_override(): ?bool;

	/**
	 * Test the connection: validate credentials and reach the platform API.
	 *
	 * @return array<string, mixed> { success: bool, message: string }.
	 */
	public function test_connection(): array;
}