<?php
/**
 * Google Gemini provider.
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
 * Google Gemini (generativelanguage.googleapis.com) provider.
 * Streaming via the SSE-formatted generateContent endpoint.
 */
class Gemini_Provider implements Provider_Interface {

	/**
	 * Provider id.
	 */
	public function get_id(): string {
		return 'gemini';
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
			: (string) Settings::get_instance()->get( 'gemini_model', Settings::RECOMMENDED_GEMINI_MODEL );

		$key = Api_Key_Manager::get_instance()->get_key( 'gemini' );

		if ( '' === $key ) {
			yield array(
				'type'    => Provider_Interface::EVENT_ERROR,
				'message' => __( 'No Google Gemini API key configured. Add one in Smart MCP settings.', 'smarto-smart-mcp' ),
			);

			return;
		}

		$endpoint = sprintf(
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Smart MCP is a multi-provider AI client; direct provider integration is its core feature.
			'https://generativelanguage.googleapis.com/v1beta/models/%s:streamGenerateContent?alt=sse&key=%s',
			rawurlencode( $model ),
			rawurlencode( $key )
		);

		$body = array(
			'contents' => $this->build_contents( $messages ),
		);

		// Gemini uses a top-level systemInstruction for the system prompt.
		$system = $this->extract_system( $messages );
		if ( '' !== $system ) {
			$body['systemInstruction'] = array(
				'parts' => array( array( 'text' => $system ) ),
			);
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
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
	 * List models via the API.
	 *
	 * @return array<int, string>
	 */
	public function list_models(): array {
		$key = Api_Key_Manager::get_instance()->get_key( 'gemini' );

		if ( '' === $key ) {
			return array();
		}

		$response = wp_remote_get(
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Smart MCP is a multi-provider AI client; direct provider integration is its core feature.
			'https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode( $key ),
			array( 'timeout' => 20 )
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) || ! isset( $data['models'] ) ) {
			return array();
		}

		$models = array();

		foreach ( $data['models'] as $item ) {
			if ( is_array( $item ) && isset( $item['name'] ) ) {
				// name looks like "models/gemini-2.0-flash".
				$models[] = basename( (string) $item['name'] );
			}
		}

		return array_values( array_unique( array_filter( $models ) ) );
	}

	/**
	 * Extract a system prompt from the message list.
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
	 * Build Gemini contents from OpenAI-style messages.
	 *
	 * @param array<int, array<string, mixed>> $messages Messages.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_contents( array $messages ): array {
		$contents = array();

		foreach ( $messages as $message ) {
			$role = $message['role'] ?? 'user';

			if ( 'system' === $role || 'tool' === $role ) {
				continue;
			}

			$gemini_role = 'assistant' === $role ? 'model' : 'user';

			$contents[] = array(
				'role'  => $gemini_role,
				'parts' => array(
					array( 'text' => (string) ( $message['content'] ?? '' ) ),
				),
			);
		}

		return $contents;
	}

	/**
	 * Parse the Gemini SSE stream.
	 *
	 * @param string $body Raw response body.
	 * @return Generator<int, array<string, mixed>, mixed, void>
	 */
	private function parse_stream( string $body ): Generator {
		$lines = preg_split( '/\r\n|\r|\n/', $body );

		if ( false === $lines ) {
			return;
		}

		$message = '';

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( 0 !== strpos( $line, 'data:' ) ) {
				continue;
			}

			$data = trim( substr( $line, 5 ) );

			if ( '' === $data || '[DONE]' === $data ) {
				continue;
			}

			$json = json_decode( $data, true );
			if ( ! is_array( $json ) ) {
				continue;
			}

			$candidates = $json['candidates'] ?? array();

			foreach ( $candidates as $candidate ) {
				$parts = $candidate['content']['parts'] ?? array();

				foreach ( $parts as $part ) {
					if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
						$message .= $part['text'];
						yield array(
							'type'    => Provider_Interface::EVENT_DELTA,
							'content' => $part['text'],
						);
					}
				}
			}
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
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( is_array( $body ) && isset( $body['error']['message'] ) ) {
			return (string) $body['error']['message'];
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'Google Gemini returned status %d.', 'smarto-smart-mcp' ),
			(int) wp_remote_retrieve_response_code( $response )
		);
	}
}
