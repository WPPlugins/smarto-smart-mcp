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

		$body = $this->json_body( $request );
		$channel->handle_update( $body );

		// Always return 200 OK so Telegram doesn't retry.
		return new WP_REST_Response( array( 'ok' => true ), 200 );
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