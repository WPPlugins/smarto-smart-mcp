<?php
/**
 * REST routes for connection requests.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Mcp\Mcp_Link;
use SmartMCP\Mcp\Mcp_Rate_Limit;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two public routes for apps that ask for an API key (see Mcp_Link): where to
 * send the administrator, and the trade of an approved code for the key. The
 * trade needs the one-time code and the secret behind its challenge.
 */
class Rest_Link_Controller extends Rest_Base {

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/link',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'info' ),
				'permission_callback' => '__return_true',
			)
		);
		$this->register_route(
			'/link/token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'token' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Where an app sends the administrator, and where it gets its key.
	 */
	public function info(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'link'        => 1,
				'approve_url' => Mcp_Link::approve_url(),
				'token_url'   => rest_url( self::NAMESPACE . '/link/token' ),
				'mcp_url'     => rest_url( self::NAMESPACE . '/mcp' ),
				'site_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
	}

	/**
	 * Trade an approved code for an API key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function token( WP_REST_Request $request ) {
		$wait = Mcp_Rate_Limit::blocked_for();
		if ( $wait > 0 ) {
			return new WP_Error( 'smartmcp_link_wait', __( 'Too many attempts. Try again in a few minutes.', 'smarto-smart-mcp' ), array( 'status' => 429 ) );
		}

		$body   = $this->json_body( $request );
		$result = Mcp_Link::redeem(
			isset( $body['code'] ) && is_string( $body['code'] ) ? $body['code'] : '',
			isset( $body['verifier'] ) && is_string( $body['verifier'] ) ? $body['verifier'] : ''
		);

		if ( is_wp_error( $result ) ) {
			if ( 'smartmcp_link_code' === $result->get_error_code() ) {
				Mcp_Rate_Limit::record_failure();
			}
			return $result;
		}

		$response = new WP_REST_Response(
			array(
				'key'     => $result['key'],
				'name'    => $result['name'],
				'mcp_url' => rest_url( self::NAMESPACE . '/mcp' ),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
