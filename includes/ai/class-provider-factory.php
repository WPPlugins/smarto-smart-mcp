<?php
/**
 * Provider factory.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Ai;

use SmartMCP\Ai\Providers\Anthropic_Provider;
use SmartMCP\Ai\Providers\Custom_Provider;
use SmartMCP\Ai\Providers\Gemini_Provider;
use SmartMCP\Ai\Providers\OpenAI_Provider;
use SmartMCP\Ai\Providers\OpenRouter_Provider;
use SmartMCP\Settings\Settings;
use WP_Error;

/**
 * Resolves provider instances by id. New providers register here.
 */
class Provider_Factory {

	/**
	 * All supported provider ids.
	 *
	 * @return array<string, string> id => label.
	 */
	public static function available_providers(): array {
		return array(
			'openai'     => __( 'OpenAI', 'smarto-smart-mcp' ),
			'anthropic'  => __( 'Anthropic (Claude)', 'smarto-smart-mcp' ),
			'openrouter' => __( 'OpenRouter', 'smarto-smart-mcp' ),
			'gemini'     => __( 'Google Gemini', 'smarto-smart-mcp' ),
			'custom'     => __( 'Custom (OpenAI-compatible)', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Create a provider instance by id.
	 *
	 * @param string $provider_id Provider id.
	 * @param string $model       Default model.
	 * @return Provider_Interface|WP_Error
	 */
	public static function create( string $provider_id, string $model = '' ): Provider_Interface|WP_Error {
		if ( '' === $model ) {
			$model = (string) Settings::get_instance()->get( 'default_model', Settings::RECOMMENDED_OPENAI_MODEL );
		}

		return match ( $provider_id ) {
			'openai'    => new OpenAI_Provider(),
			'anthropic' => new Anthropic_Provider(),
			'openrouter' => new OpenRouter_Provider(),
			'gemini'    => new Gemini_Provider(),
			'custom'    => new Custom_Provider(),
			default     => new WP_Error(
				'smartmcp_unknown_provider',
				__( 'Unknown AI provider.', 'smarto-smart-mcp' )
			),
		};
	}
}
