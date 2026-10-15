<?php
/**
 * Custom OpenAI-compatible provider.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Ai\Providers;

use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;

/**
 * Any OpenAI-compatible endpoint (vLLM, LM Studio, Groq, Together, etc).
 * Base URL is user-configurable.
 */
class Custom_Provider extends Abstract_OpenAI_Compatible_Provider {

	/**
	 * Provider id.
	 */
	public function get_id(): string {
		return 'custom';
	}

	/**
	 * Chat completions endpoint from the configured base URL.
	 */
	protected function chat_endpoint(): string {
		return untrailingslashit( (string) Settings::get_instance()->get( 'custom_base_url', '' ) ) . '/chat/completions';
	}

	/**
	 * Models endpoint from the configured base URL.
	 */
	protected function models_endpoint(): string {
		$base = untrailingslashit( (string) Settings::get_instance()->get( 'custom_base_url', '' ) );

		return '' !== $base ? $base . '/models' : '';
	}

	/**
	 * API key.
	 */
	protected function api_key(): string {
		return Api_Key_Manager::get_instance()->get_key( 'custom' );
	}
}
