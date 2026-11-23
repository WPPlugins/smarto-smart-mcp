<?php
/**
 * REST controller for plugin settings.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Admin\Setup_State;
use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Mcp\Mcp_Auth;
use SmartMCP\OAuth\OAuth_Manager;
use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Handles GET/POST for settings plus a provider test-connection endpoint.
 */
class Rest_Settings_Controller extends Rest_Base {

	/**
	 * Register the settings routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/settings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_settings' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/settings',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_settings' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/settings/test-connection',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test_connection' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/settings/generate-mcp-key',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'generate_mcp_key' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/settings/generate-oauth-client',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'generate_oauth_client' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/settings/models',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_models' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/settings/complete-onboarding',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'complete_onboarding' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/setup/first-call',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'first_call' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/setup/dismiss-first-call',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss_first_call' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
	}

	/**
	 * GET /settings/models — list models for the current provider (cached).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function list_models( WP_REST_Request $request ): WP_REST_Response {
		$provider_id = $request->get_param( 'provider' );
		$provider_id = is_string( $provider_id ) ? sanitize_key( $provider_id ) : (string) Settings::get_instance()->get( 'provider', 'openai' );

		$refresh = ! empty( $request->get_param( 'refresh' ) );

		$models = \SmartMCP\Services\Model_Cache::get_models( $provider_id, $refresh );

		return new WP_REST_Response(
			array(
				'provider' => $provider_id,
				'models'   => $models,
			),
			200
		);
	}

	/**
	 * POST /settings/complete-onboarding — mark setup as complete, or as left
	 * for later when the body has skipped = true.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function complete_onboarding( WP_REST_Request $request ): WP_REST_Response {
		$body = $this->json_body( $request );
		if ( ! empty( $body['skipped'] ) ) {
			Setup_State::mark_skipped();
		} else {
			Setup_State::mark_done();
		}

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	/**
	 * GET /setup/first-call — whether an AI app used a key or signed in after
	 * the given time (default: now). Read only.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function first_call( WP_REST_Request $request ): WP_REST_Response {
		$since = absint( $request->get_param( 'since' ) );

		return new WP_REST_Response( Setup_State::first_call( $since > 0 ? $since : time() ), 200 );
	}

	/**
	 * POST /setup/dismiss-first-call — hide a Dashboard first-call card.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function dismiss_first_call( WP_REST_Request $request ): WP_REST_Response {
		$body = $this->json_body( $request );
		$id   = isset( $body['id'] ) ? sanitize_text_field( (string) $body['id'] ) : '';
		if ( '' !== $id ) {
			Setup_State::dismiss_first_call( $id );
		}

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	/**
	 * POST /settings/generate-mcp-key — create a fresh external MCP key.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function generate_mcp_key( WP_REST_Request $request ): WP_REST_Response {
		$body  = $this->json_body( $request );
		$plain = ( new Mcp_Auth() )->generate_key(
			isset( $body['name'] ) ? sanitize_text_field( (string) $body['name'] ) : '',
			isset( $body['app'] ) ? sanitize_key( (string) $body['app'] ) : ''
		);

		return new WP_REST_Response(
			array(
				'success' => true,
				'api_key' => $plain,
			),
			200
		);
	}

	/**
	 * POST /settings/generate-oauth-client — create OAuth client
	 * credentials for the MCP OAuth server.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function generate_oauth_client( WP_REST_Request $request ): WP_REST_Response {
		$credentials = ( new OAuth_Manager() )->generate_client_credentials();

		return new WP_REST_Response(
			array(
				'success'       => true,
				'client_id'     => $credentials['client_id'],
				'client_secret' => $credentials['client_secret'],
			),
			200
		);
	}

	/**
	 * GET /settings — return settings, never the plaintext API key.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_settings( WP_REST_Request $request ): WP_REST_Response {
		$settings = Settings::get_instance()->get_all();
		$keys     = Api_Key_Manager::get_instance();

		// Per-provider key status (never the keys themselves).
		$providers  = Provider_Factory::available_providers();
		$key_status = array();

		foreach ( array_keys( $providers ) as $provider_id ) {
			$key_status[ $provider_id ] = $keys->has_key( $provider_id );
		}

		$settings['providers']  = $providers;
		$settings['key_status'] = $key_status;

		// Cached model lists per provider, so admin pages can render model
		// dropdowns without a live API call on every page load.
		$settings['models'] = array();
		foreach ( array_keys( $providers ) as $provider_id ) {
			$settings['models'][ $provider_id ] = \SmartMCP\Services\Model_Cache::get_models( $provider_id );
		}

		// Never expose the MCP bearer token; only whether one exists.
		$settings['has_mcp_key'] = \SmartMCP\Mcp\Mcp_Keys::exists();
		unset( $settings['mcp_api_key'] );

		// Never expose the OAuth client secret; only whether a client id exists.
		$settings['has_mcp_oauth_client_id'] = '' !== (string) ( $settings['mcp_oauth_client_id'] ?? '' );
		unset( $settings['mcp_oauth_client_secret'] );
		unset( $settings['mcp_oauth_client_id'] );

		// Never expose the Telegram bot token.
		$bot_token                        = (string) ( $settings['telegram_bot_token'] ?? '' );
		$settings['has_telegram_bot']     = '' !== $bot_token;
		$settings['telegram_webhook_url'] = '' !== $bot_token ? rest_url( 'smart-mcp/v1/telegram/webhook' ) : '';
		unset( $settings['telegram_bot_token'], $settings['telegram_webhook_secret'] );
		// telegram_provider and telegram_model are safe to expose (not secrets).

		return new WP_REST_Response( $settings, 200 );
	}

	/**
	 * POST /settings — update settings and optionally save an API key.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$body = $this->json_body( $request );

		// Check a new Pixabay key with Pixabay before saving it.
		if ( isset( $body['api_keys']['pixabay'] ) && '' !== $body['api_keys']['pixabay'] ) {
			$problem = $this->pixabay_key_problem( sanitize_text_field( (string) $body['api_keys']['pixabay'] ) );
			if ( '' !== $problem ) {
				return new WP_REST_Response( array( 'message' => $problem ), 400 );
			}
		}

		if ( isset( $body['mcp_ip_allowlist'] ) && is_string( $body['mcp_ip_allowlist'] ) ) {
			$invalid = \SmartMCP\Mcp\Mcp_Rate_Limit::parse_allowlist( $body['mcp_ip_allowlist'] )['invalid'];
			if ( $invalid ) {
				return new WP_REST_Response(
					array(
						/* translators: %s: the entries that are not addresses. */
						'message' => sprintf( __( 'These are not IP addresses or ranges: %s', 'smarto-smart-mcp' ), implode( ', ', array_slice( $invalid, 0, 5 ) ) ),
					),
					400
				);
			}
		}

		Settings::get_instance()->update_from_array( $body );

		if ( ! empty( $body['mcp_oauth_enabled'] ) ) {
			( new OAuth_Manager() )->ensure_client();
		}

		$key_manager = Api_Key_Manager::get_instance();

		// Save a provider API key if provided (write-only).
		if ( isset( $body['api_key'] ) && '' !== $body['api_key'] ) {
			$provider = isset( $body['provider'] ) ? sanitize_key( (string) $body['provider'] ) : 'openai';
			$key_manager->save_key( $provider, (string) $body['api_key'] );
		}

		// Per-provider keys: { api_keys: { provider: "key" } }.
		if ( isset( $body['api_keys'] ) && is_array( $body['api_keys'] ) ) {
			foreach ( $body['api_keys'] as $provider => $key ) {
				$provider = sanitize_key( (string) $provider );

				if ( '' === $key ) {
					continue;
				}

				$key_manager->save_key( $provider, sanitize_text_field( (string) $key ) );
			}
		}

		// Remove keys for these providers: { remove_api_keys: [ "openai" ] }.
		if ( isset( $body['remove_api_keys'] ) && is_array( $body['remove_api_keys'] ) ) {
			foreach ( $body['remove_api_keys'] as $provider ) {
				$key_manager->delete_key( sanitize_key( (string) $provider ) );
			}
		}

		// Delete a key when explicitly requested.
		if ( isset( $body['remove_api_key'] ) && ! empty( $body['remove_api_key'] ) ) {
			$provider = isset( $body['provider'] ) ? sanitize_key( (string) $body['provider'] ) : 'openai';
			$key_manager->delete_key( $provider );
		}

		return new WP_REST_Response(
			array(
				'success'  => true,
				'settings' => $this->get_settings( $request )->get_data(),
			),
			200
		);
	}

	/**
	 * Why Pixabay refuses a key, or '' when it works.
	 *
	 * @param string $key Pixabay API key.
	 */
	private function pixabay_key_problem( string $key ): string {
		$response = wp_remote_get(
			add_query_arg(
				array(
					'key'      => rawurlencode( $key ),
					'q'        => 'flower',
					'per_page' => 3,
				),
				'https://pixabay.com/api/'
			),
			array( 'timeout' => 15 )
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: Error message. */
			return sprintf( __( 'Could not reach Pixabay to check the key: %s', 'smarto-smart-mcp' ), $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code ) {
			return '';
		}
		if ( 429 === $code ) {
			return __( 'Pixabay is limiting requests right now. Wait a minute and save again.', 'smarto-smart-mcp' );
		}
		return __( 'Pixabay did not accept this key. Copy it again from the Pixabay API page and paste the whole key.', 'smarto-smart-mcp' );
	}

	/**
	 * POST /settings/test-connection — verify the provider API key works.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function test_connection( WP_REST_Request $request ): WP_REST_Response {
		$body = $this->json_body( $request );

		$provider_id = isset( $body['provider'] ) ? sanitize_key( (string) $body['provider'] ) : 'openai';

		// Test a typed key without keeping it: the saved key is put back afterwards.
		$keys     = Api_Key_Manager::get_instance();
		$previous = null;
		if ( isset( $body['api_key'] ) && '' !== $body['api_key'] ) {
			$previous = $keys->get_key( $provider_id );
			$keys->save_key( $provider_id, sanitize_text_field( (string) $body['api_key'] ) );
		}
		$restore = static function () use ( $keys, $provider_id, $previous ): void {
			if ( null === $previous ) {
				return;
			}
			if ( '' === $previous ) {
				$keys->delete_key( $provider_id );
			} else {
				$keys->save_key( $provider_id, $previous );
			}
		};

		// Base URL for the custom provider can also be tested before saving.
		if ( 'custom' === $provider_id && ! empty( $body['base_url'] ) ) {
			$saved_base = (string) Settings::get_instance()->get( 'custom_base_url', '' );
			Settings::get_instance()->set( 'custom_base_url', esc_url_raw( (string) $body['base_url'] ) );
		}

		$provider = Provider_Factory::create( $provider_id );
		$models   = is_wp_error( $provider ) ? array() : $provider->list_models();

		$restore();
		if ( isset( $saved_base ) ) {
			Settings::get_instance()->set( 'custom_base_url', $saved_base );
		}

		if ( is_wp_error( $provider ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => $provider->get_error_message(),
				),
				200
			);
		}

		if ( empty( $models ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => method_exists( $provider, 'last_error' ) && '' !== $provider->last_error() ? $provider->last_error() : __( 'Could not reach the provider. Check the API key.', 'smarto-smart-mcp' ),
					'models'  => array(),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Connection successful.', 'smarto-smart-mcp' ),
				'models'  => $models,
			),
			200
		);
	}
}
