<?php
/**
 * Abstract OpenAI-compatible provider.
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
 * Base for providers that speak the OpenAI Chat Completions protocol
 * (OpenAI, OpenRouter, custom endpoints, and some others).
 * Shared SSE parsing, error mapping, and model listing live here.
 */
abstract class Abstract_OpenAI_Compatible_Provider implements Provider_Interface {

	/**
	 * Why the last list_models() call returned nothing, for the connection test.
	 *
	 * @var string
	 */
	protected string $last_error = '';

	/**
	 * Why the last list_models() call returned nothing ('' when it worked).
	 */
	public function last_error(): string {
		return $this->last_error;
	}

	/**
	 * Explain a failed connection in words a site owner can act on. The
	 * request comes from the web server, so home and local addresses and
	 * unusual ports are the usual causes.
	 *
	 * @param string $url    URL that was called.
	 * @param string $reason Error from the HTTP library.
	 */
	public static function connection_error( string $url, string $reason ): string {
		$host    = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
		$port    = (int) wp_parse_url( $url, PHP_URL_PORT );
		$message = sprintf(
			/* translators: 1: host and port, 2: error from the server. */
			__( 'Your website could not connect to %1$s (%2$s).', 'smarto-smart-mcp' ),
			$host . ( $port ? ':' . $port : '' ),
			$reason
		);

		$ip      = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : '';
		$private = in_array( $host, array( 'localhost', '::1' ), true ) || str_ends_with( $host, '.local' )
			|| ( $ip && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );
		if ( $private ) {
			return $message . ' ' . __( 'This address only works inside your own network. The request comes from your website\'s server, so it needs an address that works from the internet, for example a tunnel such as Cloudflare Tunnel or ngrok.', 'smarto-smart-mcp' );
		}
		if ( $port && ! in_array( $port, array( 80, 443 ), true ) ) {
			return $message . ' ' . sprintf(
				/* translators: %d: port number. */
				__( 'Many hosts block outgoing connections to ports other than 80 and 443, such as %d. Use an https address on port 443, for example from a tunnel such as Cloudflare Tunnel or ngrok, or ask your host to allow this port.', 'smarto-smart-mcp' ),
				$port
			);
		}
		return $message;
	}

	/**
	 * Chat completions endpoint (full URL).
	 */
	abstract protected function chat_endpoint(): string;

	/**
	 * Models list endpoint (full URL). Empty string when unsupported.
	 */
	abstract protected function models_endpoint(): string;

	/**
	 * Get the API key for this provider.
	 */
	abstract protected function api_key(): string;

	/**
	 * Stream a chat completion.
	 *
	 * @param array<int, array<string, mixed>> $messages Messages.
	 * @param array<int, array<string, mixed>> $tools    Tool definitions.
	 * @param array<string, mixed>             $options  Options (model).
	 * @return Generator<int, array<string, mixed>, mixed, void>
	 */
	public function stream_chat( array $messages, array $tools = array(), array $options = array() ): Generator {
		$model = isset( $options['model'] ) && '' !== $options['model'] ? (string) $options['model'] : $this->default_model();
		$key   = $this->api_key();

		if ( '' === $key ) {
			yield array(
				'type'    => Provider_Interface::EVENT_ERROR,
				'message' => sprintf(
					/* translators: %s: provider name */
					__( 'No API key configured for %s. Add one in Smart MCP settings.', 'smarto-smart-mcp' ),
					$this->get_id()
				),
			);

			return;
		}

		$body = array(
			'model'    => $model,
			'messages' => $messages,
			'stream'   => true,
		);

		if ( ! empty( $tools ) ) {
			$body['tools']       = $tools;
			$body['tool_choice'] = 'auto';
		}

		$headers = array( 'Content-Type' => 'application/json' );

		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}

		$response = wp_remote_post(
			$this->chat_endpoint(),
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
				'timeout' => (int) apply_filters( 'smartmcp_provider_timeout', 120, $this->get_id() ),
			)
		);

		if ( is_wp_error( $response ) ) {
			yield array(
				'type'    => Provider_Interface::EVENT_ERROR,
				// A self-hosted server: say why the site cannot reach it instead of the generic text.
				'message' => 'custom' === $this->get_id() && false === stripos( $response->get_error_message(), 'time' )
					? self::connection_error( $this->chat_endpoint(), $response->get_error_message() )
					: Provider_Error::message( $response ),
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

		$body_text = wp_remote_retrieve_body( $response );

		// Non-streaming fallback when the host strips chunked responses.
		if ( 0 === strpos( $body_text, '{' ) ) {
			yield from $this->parse_non_streaming( $body_text );

			return;
		}

		yield from $this->parse_stream( $body_text );
	}

	/**
	 * List available models.
	 *
	 * @return array<int, string>
	 */
	public function list_models(): array {
		$endpoint         = $this->models_endpoint();
		$this->last_error = '';

		if ( '' === $endpoint ) {
			$this->last_error = __( 'Enter the base URL first.', 'smarto-smart-mcp' );
			return array();
		}

		$key = $this->api_key();

		if ( '' === $key ) {
			$this->last_error = __( 'Enter an API key first.', 'smarto-smart-mcp' );
			return array();
		}

		$response = wp_remote_get(
			$endpoint,
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $key ),
				'timeout' => 20,
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->last_error = self::connection_error( $endpoint, $response->get_error_message() );
			return array();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$this->last_error = in_array( $code, array( 401, 403 ), true )
				/* translators: %d: HTTP status code. */
				? sprintf( __( 'The provider was reached but refused the API key (HTTP %d). Check the key.', 'smarto-smart-mcp' ), $code )
				: ( 404 === $code
					/* translators: %s: URL. */
					? sprintf( __( 'The server was reached, but nothing answers at %s (HTTP 404). Check the base URL; for most servers it ends in /v1.', 'smarto-smart-mcp' ), $endpoint )
					/* translators: %d: HTTP status code. */
					: sprintf( __( 'The provider was reached but answered with an error (HTTP %d).', 'smarto-smart-mcp' ), $code ) );
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) ) {
			$this->last_error = __( 'The server answered, but not like an OpenAI-compatible API. Check the base URL.', 'smarto-smart-mcp' );
			return array();
		}

		$models = array();

		// OpenAI-style: data[].id
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			foreach ( $data['data'] as $item ) {
				if ( is_array( $item ) && isset( $item['id'] ) ) {
					$models[] = (string) $item['id'];
				}
			}
		}

		$models = array_values( array_unique( array_filter( $models ) ) );
		if ( ! $models ) {
			$this->last_error = __( 'The server answered but listed no models. Load a model in your AI server first.', 'smarto-smart-mcp' );
		}
		return $models;
	}

	/**
	 * Parse an SSE stream body.
	 *
	 * @param string $body Raw response body.
	 * @return Generator<int, array<string, mixed>, mixed, void>
	 */
	private function parse_stream( string $body ): Generator {
		$lines = preg_split( '/\r\n|\r|\n/', $body );

		if ( false === $lines ) {
			return;
		}

		$tool_calls = array();
		$message    = '';

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			if ( 0 === strpos( $line, 'data:' ) ) {
				$data = trim( substr( $line, 5 ) );

				if ( '[DONE]' === $data ) {
					break;
				}

				$json = json_decode( $data, true );
				if ( ! is_array( $json ) ) {
					continue;
				}

				$choices = $json['choices'][0] ?? array();
				if ( ! is_array( $choices ) ) {
					continue;
				}

				$delta = $choices['delta'] ?? array();

				// Text content.
				if ( isset( $delta['content'] ) && is_string( $delta['content'] ) && '' !== $delta['content'] ) {
					$message .= $delta['content'];
					yield array(
						'type'    => Provider_Interface::EVENT_DELTA,
						'content' => $delta['content'],
					);
				}

				// Streaming tool calls (fragments across chunks).
				if ( isset( $delta['tool_calls'] ) && is_array( $delta['tool_calls'] ) ) {
					foreach ( $delta['tool_calls'] as $fragment ) {
						$index = isset( $fragment['index'] ) ? (int) $fragment['index'] : count( $tool_calls );

						if ( ! isset( $tool_calls[ $index ] ) ) {
							$tool_calls[ $index ] = array(
								'id'       => '',
								'type'     => 'function',
								'function' => array(
									'name'      => '',
									'arguments' => '',
								),
							);
						}

						if ( isset( $fragment['id'] ) ) {
							$tool_calls[ $index ]['id'] = $fragment['id'];
						}

						if ( isset( $fragment['function']['name'] ) ) {
							$tool_calls[ $index ]['function']['name'] = $fragment['function']['name'];
						}

						if ( isset( $fragment['function']['arguments'] ) ) {
							$tool_calls[ $index ]['function']['arguments'] .= $fragment['function']['arguments'];
						}
					}
				}

				$finish = $choices['finish_reason'] ?? null;
				if ( null !== $finish ) {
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
				}
			}
		}

		yield array(
			'type'    => Provider_Interface::EVENT_DONE,
			'message' => $message,
		);
	}

	/**
	 * Parse a non-streaming JSON response (fallback).
	 *
	 * @param string $body Raw response body.
	 * @return Generator<int, array<string, mixed>, mixed, void>
	 */
	private function parse_non_streaming( string $body ): Generator {
		$json = json_decode( $body, true );

		if ( ! is_array( $json ) ) {
			yield array(
				'type'    => Provider_Interface::EVENT_ERROR,
				'message' => __( 'Invalid response from the AI provider.', 'smarto-smart-mcp' ),
			);

			return;
		}

		$choice  = $json['choices'][0] ?? array();
		$message = $choice['message'] ?? array();

		if ( isset( $message['content'] ) && is_string( $message['content'] ) ) {
			yield array(
				'type'    => Provider_Interface::EVENT_DELTA,
				'content' => $message['content'],
			);
		}

		if ( isset( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ) {
			foreach ( $message['tool_calls'] as $call ) {
				$name = $call['function']['name'] ?? '';
				$args = json_decode( $call['function']['arguments'] ?? '{}', true );

				yield array(
					'type'      => Provider_Interface::EVENT_TOOL_CALL,
					'tool_call' => array(
						'id'        => $call['id'] ?? '',
						'name'      => $name,
						'arguments' => is_array( $args ) ? $args : array(),
					),
				);
			}
		}

		yield array(
			'type'    => Provider_Interface::EVENT_DONE,
			'message' => $message['content'] ?? '',
		);
	}

	/**
	 * Build a human-readable error message from an upstream response.
	 *
	 * @param array<string, mixed> $response wp_remote_post response.
	 */
	protected function error_message( array $response ): string {
		$body  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$error = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : '';

		if ( is_string( $error ) && '' !== $error ) {
			return $error;
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'AI provider returned status %d.', 'smarto-smart-mcp' ),
			(int) wp_remote_retrieve_response_code( $response )
		);
	}

	/**
	 * Default model from settings for this provider.
	 */
	protected function default_model(): string {
		$key   = $this->get_id() . '_model';
		$model = (string) Settings::get_instance()->get( $key, '' );

		return '' !== $model ? $model : (string) Settings::get_instance()->get( 'default_model', Settings::RECOMMENDED_OPENAI_MODEL );
	}
}
