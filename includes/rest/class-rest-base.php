<?php
/**
 * Shared base for REST controllers.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Common helpers for REST controllers: permission checks, nonces, args.
 */
abstract class Rest_Base {

	/**
	 * REST namespace.
	 */
	protected const NAMESPACE = 'smart-mcp/v1';

	/**
	 * Register routes. Implemented by subclasses.
	 */
	abstract public function register_routes(): void;

	/**
	 * Get the REST namespace.
	 */
	protected function rest_namespace(): string {
		return self::NAMESPACE;
	}

	/**
	 * Register a single route with defaults.
	 *
	 * @param string               $route  Route path.
	 * @param array<string, mixed> $args   Route arguments.
	 */
	protected function register_route( string $route, array $args ): void {
		register_rest_route(
			$this->rest_namespace(),
			$route,
			$args
		);
	}

	/**
	 * Default permission check: must be logged in and manage options.
	 *
	 * @return true|WP_Error
	 */
	public function permission_callback(): bool|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'smartmcp_forbidden',
				__( 'You do not have permission to access this.', 'smarto-smart-mcp' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return true;
	}

	/**
	 * Helper to read a JSON request body.
	 * Falls back to reading raw input when get_json_params() fails
	 * (some external clients send JSON without proper Content-Type).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return array<string, mixed>
	 */
	protected function json_body( WP_REST_Request $request ): array {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) ) {
			$body = $this->raw_json_body();
		}

		return is_array( $body ) ? $body : array();
	}

	/**
	 * Read and sanitize a raw JSON request body.
	 *
	 * Some external MCP/OAuth clients send JSON without a proper
	 * Content-Type header, so get_json_params() returns nothing. In that
	 * case we read the raw body and sanitize every string value so no
	 * unsanitized input reaches the handlers.
	 *
	 * @return array<string, mixed> Sanitized body, or empty array.
	 */
	protected function raw_json_body(): array {
		$raw = file_get_contents( 'php://input' );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			return array();
		}

		return $this->sanitize_json( $decoded );
	}

	/**
	 * Recursively sanitize string values in a decoded JSON structure.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return mixed Sanitized value.
	 */
	private function sanitize_json( mixed $value ): mixed {
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}

		if ( is_array( $value ) ) {
			$result = array();
			foreach ( $value as $key => $item ) {
				$result[ $key ] = $this->sanitize_json( $item );
			}

			return $result;
		}

		return $value;
	}
}
