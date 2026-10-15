<?php
/**
 * OpenAI provider.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Ai\Providers;

use SmartMCP\Settings\Api_Key_Manager;

/**
 * OpenAI Chat Completions provider.
 */
class OpenAI_Provider extends Abstract_OpenAI_Compatible_Provider {

	/**
	 * Provider id.
	 */
	public function get_id(): string {
		return 'openai';
	}

	/**
	 * Chat completions endpoint.
	 */
	protected function chat_endpoint(): string {
		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Smart MCP is a multi-provider AI client; direct provider integration is its core feature.
		return 'https://api.openai.com/v1/chat/completions';
	}

	/**
	 * Models endpoint.
	 */
	protected function models_endpoint(): string {
		// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Smart MCP is a multi-provider AI client; direct provider integration is its core feature.
		return 'https://api.openai.com/v1/models';
	}

	/**
	 * API key.
	 */
	protected function api_key(): string {
		return Api_Key_Manager::get_instance()->get_key( 'openai' );
	}
}
