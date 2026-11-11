<?php
/**
 * Anthropic provider.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Ai\Providers;

use Generator;
use SmartMCP\Ai\Provider_Error;
use SmartMCP\Ai\Provider_Interface;
use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;

/**
 * Anthropic Messages API provider with SSE streaming.
 */
class Anthropic_Provider implements Provider_Interface {

	/**
	 * Messages endpoint.
	 */
	// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Smart MCP is a multi-provider AI client; direct provider integration is its core feature.
	private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * Provider id.
	 */
	public function get_id(): string {
		return 'anthropic';
	}

	/**
	 * Stream a chat completion.
	 *
	 * @param array<int, array<string, mixed>> $messages Messages.
	 * @param array<int, array<string, mixed>> $tools    Tool definitions.
	 * @param array<string, mixed>             $options  Options (model).
	 * @return Generator<int, array<string, mixed>, mixed, void>
	 */
	public function stream_chat( array $messages, array $tools = array(), array $options = array() ): Generator {
		$model = isset( $options['model'] ) && '' !== $options['model']
			? (string) $options['model']
			: (string) Settings::get_instance()->get( 'anthropic_model', Settings::RECOMMENDED_ANTHROPIC_MODEL );

		$key = Api_Key_Manager::get_instance()->get_key( 'anthropic' );

		if ( '' === $key ) {
			yield array(
				'type'    => Provider_Interface::EVENT_ERROR,
				'message' => __( 'No Anthropic API key configured. Add one in Smart MCP settings.', 'smarto-smart-mcp' ),
			);

			return;
		}

		$normalized = $this->normalize_messages( $messages );
		$system     = $this->extract_system( $messages );

		$body = array(
			'model'      => $model,
			'max_tokens' => 4096,
			'messages'   => $normalized,
			'stream'     => true,
		);

		if ( '' !== $system ) {
			$body['system'] = $system;
		}

		if ( ! empty( $tools ) ) {
			$body['tools'] = $this->normalize_tools( $tools );
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'headers' => array(
					'x-api-key'         => $key,
					'anthropic-version' => '2023-06-01',
					'Content-Type'      => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
				'timeout' => (int) apply_filters( 'smartmcp_provider_timeout', 120, $this->get_id() ),
			)
		);

		if ( is_wp_error( $response ) ) {
			yield array(
				'type'    => Provider_Interface::EVENT_ERROR,
				'message' => Provider_Error::message( $response ),
			);

			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			yield array(
				'type'    => Provider_Interface::EVENT_ERROR,
				'message' => $this->error_message( $response ),
			);

			return;
		}

		yield from $this->parse_stream( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * List models (Anthropic has no public list endpoint).
	 *
	 * @return array<int, string>
	 */
	public function list_models(): array {
		return array();
	}

	/**
	 * Extract a system prompt from the message list (Anthropic format).
	 *
	 * @param array<int, array<string, mixed>> $messages Messages.
	 * @return string
	 */
	private function extract_system( array $messages ): string {
		foreach ( $messages as $message ) {
			if ( 'system' === ( $message['role'] ?? '' ) ) {
				return (string) ( $message['content'] ?? '' );
			}
		}

		return '';
	}

	/**
	 * Normalize messages to Anthropic format (system role → system param).
	 *
	 * @param array<int, array<string, mixed>> $messages Messages.
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize_messages( array $messages ): array {
		$normalized = array();

		foreach ( $messages as $message ) {
			$role = $message['role'] ?? 'user';

			if ( 'system' === $role || 'tool' === $role ) {
				continue;
			}

			$normalized[] = array(
				'role'    => 'user' === $role ? 'user' : 'assistant',
				'content' => (string) ( $message['content'] ?? '' ),
			);
		}

		return $normalized;
	}

	/**
	 * Normalize OpenAI-style tool definitions to Anthropic format.
	 *
	 * @param array<int, array<string, mixed>> $tools Tool definitions.
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize_tools( array $tools ): array {
		$normalized = array();

		foreach ( $tools as $tool ) {
			$fn = $tool['function'] ?? $tool;

			$normalized[] = array(
				'name'         => (string) ( $fn['name'] ?? '' ),
				'description'  => (string) ( $fn['description'] ?? '' ),
				'input_schema' => $fn['parameters'] ?? array(
					'type'       => 'object',
					'properties' => array(),
				),
			);
		}

		return $normalized;
	}

	/**
	 * Parse an Anthropic SSE stream.
	 *
	 * @param string $body Raw response body.
	 * @return Generator<int, array<string, mixed>, mixed, void>
	 */
	private function parse_stream( string $body ): Generator {
		$lines = preg_split( '/\r\n|\r|\n/', $body );

		if ( false === $lines ) {
			return;
		}

		$message       = '';
		$tool_calls    = array();
		$current_index = -1;

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			if ( 0 === strpos( $line, 'data:' ) ) {
				$data = trim( substr( $line, 5 ) );

				$json = json_decode( $data, true );
				if ( ! is_array( $json ) ) {
					continue;
				}

				$type = $json['type'] ?? '';

				if ( 'content_block_delta' === $type ) {
					$delta = $json['delta'] ?? array();

					if ( isset( $delta['type'] ) && 'text_delta' === $delta['type'] ) {
						$message .= $delta['text'] ?? '';
						yield array(
							'type'    => Provider_Interface::EVENT_DELTA,
							'content' => $delta['text'] ?? '',
						);
					}

					if ( isset( $delta['type'] ) && 'input_json_delta' === $delta['type'] ) {
						if ( $current_index >= 0 && isset( $tool_calls[ $current_index ] ) ) {
							$tool_calls[ $current_index ]['function']['arguments'] .= $delta['partial_json'] ?? '';
						}
					}
				}

				if ( 'content_block_start' === $type ) {
					$content = $json['content_block'] ?? array();

					if ( isset( $content['type'] ) && 'tool_use' === $content['type'] ) {
						$current_index                = (int) ( $json['index'] ?? count( $tool_calls ) );
						$tool_calls[ $current_index ] = array(
							'id'       => (string) ( $content['id'] ?? '' ),
							'type'     => 'function',
							'function' => array(
								'name'      => (string) ( $content['name'] ?? '' ),
								'arguments' => '',
							),
						);
					}
				}

				if ( 'message_stop' === $type ) {
					break;
				}
			}
		}

		foreach ( $tool_calls as $call ) {
			if ( '' === $call['id'] || '' === $call['function']['name'] ) {
				continue;
			}

			$args = json_decode( $call['function']['arguments'], true );
			yield array(
				'type'      => Provider_Interface::EVENT_TOOL_CALL,
				'tool_call' => array(
					'id'        => $call['id'],
					'name'      => $call['function']['name'],
					'arguments' => is_array( $args ) ? $args : array(),
				),
			);
		}

		yield array(
			'type'    => Provider_Interface::EVENT_DONE,
			'message' => $message,
		);
	}

	/**
	 * Build an error message from an upstream response.
	 *
	 * @param array<string, mixed> $response wp_remote_post response.
	 */
	private function error_message( array $response ): string {
		$body  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$error = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : '';

		if ( is_string( $error ) && '' !== $error ) {
			return $error;
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'Anthropic returned status %d.', 'smarto-smart-mcp' ),
			(int) wp_remote_retrieve_response_code( $response )
		);
	}
}
