<?php
/**
 * REST controller for Telegram bot webhook.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Channels\Channel_Registry;
use SmartMCP\Channels\Telegram_Channel;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Handles incoming Telegram webhook updates and settings endpoints.
 */
class Rest_Telegram_Controller extends Rest_Base {

	/**
	 * Register the Telegram routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/telegram/webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'webhook' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/telegram/pending',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pending' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/telegram/register-webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'register_webhook' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/telegram/unregister-webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'unregister_webhook' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
	}

	/**
	 * POST /telegram/webhook — incoming update from Telegram.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function webhook( WP_REST_Request $request ): WP_REST_Response {
		$channel = Channel_Registry::get_instance()->get( 'telegram' );

		if ( ! $channel || ! $channel->is_enabled() ) {
			return new WP_REST_Response( array( 'ok' => false ), 200 );
		}

		// Telegram sends the secret set with the webhook; anything else is not Telegram.
		$secret = Telegram_Channel::webhook_secret();
		if ( '' !== $secret && ! hash_equals( $secret, (string) $request->get_header( 'x_telegram_bot_api_secret_token' ) ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 401 );
		}

		$body = $this->json_body( $request );
		$channel->handle_update( $body );

		// Always return 200 OK so Telegram doesn't retry.
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * GET /telegram/pending: whether a chat wrote to the bot recently, so the
	 * Telegram page can offer it for linking without a manual reload.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function pending( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$pending = (array) get_option( Telegram_Channel::PENDING_CHAT_OPTION, array() );
		$fresh   = ! empty( $pending['id'] ) && ( time() - (int) ( $pending['time'] ?? 0 ) ) < 30 * MINUTE_IN_SECONDS;

		return new WP_REST_Response( array( 'pending' => $fresh ), 200 );
	}

	/**
	 * POST /telegram/register-webhook — register the webhook URL with
	 * Telegram's API (admin-only).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function register_webhook( WP_REST_Request $request ): WP_REST_Response {
		$channel = new Telegram_Channel();
		$result  = $channel->register_webhook();

		return new WP_REST_Response( $result, $result['success'] ? 200 : 400 );
	}

	/**
	 * POST /telegram/unregister-webhook — remove the webhook from
	 * Telegram's API (admin-only).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function unregister_webhook( WP_REST_Request $request ): WP_REST_Response {
		$channel = new Telegram_Channel();
		$result  = $channel->unregister_webhook();

		return new WP_REST_Response( $result, $result['success'] ? 200 : 400 );
	}
}
