<?php
/**
 * Provider interface.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Ai;

use Generator;

/**
 * Contract for AI providers. Implementations stream chat completions
 * and yield typed events consumed by both the chat REST endpoint and
 * the MCP server. Providers may also expose a list of available models
 * for the model dropdown.
 */
interface Provider_Interface {

	/**
	 * Event type for incremental text deltas.
	 */
	public const EVENT_DELTA = 'delta';

	/**
	 * Event type for a completed tool-call fragment.
	 */
	public const EVENT_TOOL_CALL = 'tool_call';

	/**
	 * Event type for a completed turn (with final message).
	 */
	public const EVENT_DONE = 'done';

	/**
	 * Event type for errors.
	 */
	public const EVENT_ERROR = 'error';

	/**
	 * Stream a chat completion.
	 *
	 * @param array<int, array<string, mixed>> $messages Conversation messages.
	 * @param array<int, array<string, mixed>> $tools    Tool definitions.
	 * @param array<string, mixed>             $options  Provider options (model, etc).
	 * @return Generator<int, array<string, mixed>, mixed, void>
	 */
	public function stream_chat( array $messages, array $tools = array(), array $options = array() ): Generator;

	/**
	 * Provider id, e.g. 'openai'.
	 */
	public function get_id(): string;

	/**
	 * List available models for the model dropdown.
	 *
	 * @return array<int, string> Model ids. Empty array when listing is unsupported.
	 */
	public function list_models(): array;
}
