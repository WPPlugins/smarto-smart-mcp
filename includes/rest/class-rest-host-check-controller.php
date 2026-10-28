<?php
/**
 * REST controller for the hosting check.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Services\Host_Check;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET /host-check: server checks. GET /host-check/stream: a 30 second live
 * reply test. POST /host-check/result: save what the browser measured.
 */
class Rest_Host_Check_Controller extends Rest_Base {

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/host-check',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'checks' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/host-check/stream',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'stream' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/host-check/result',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'result' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
	}

	/**
	 * Current checks.
	 */
	public function checks(): WP_REST_Response {
		$checks = Host_Check::checks();
		return new WP_REST_Response(
			array(
				'summary' => Host_Check::summary( $checks ),
				'checks'  => $checks,
			)
		);
	}

	/**
	 * Send a tick every 3 seconds for 30 seconds, like a long chat reply.
	 */
	public function stream(): WP_REST_Response {
		Host_Check::raise_time_limit( 90 );
		add_filter( 'rest_pre_serve_request', '__return_true' );

		if ( ! headers_sent() ) {
			header( 'Content-Type: text/event-stream; charset=' . get_option( 'blog_charset' ) );
			header( 'Cache-Control: no-cache' );
			header( 'X-Accel-Buffering: no' );
		}
		while ( ob_get_level() > 0 ) {
			ob_end_flush();
		}
		for ( $second = 0; $second <= 30; $second += 3 ) {
			echo 'event: tick' . "\n" . 'data: ' . wp_json_encode( array( 'second' => $second ) ) . "\n\n";
			flush();
			if ( $second < 30 ) {
				sleep( 3 );
			}
		}
		echo 'event: done' . "\n" . 'data: {}' . "\n\n";
		flush();

		$response = new WP_REST_Response( null, 200 );
		$response->header( 'Content-Type', 'text/event-stream; charset=' . get_option( 'blog_charset' ) );
		return $response;
	}

	/**
	 * Save the browser's measurement.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function result( WP_REST_Request $request ): WP_REST_Response {
		Host_Check::save_test( $this->json_body( $request ) );
		return $this->checks();
	}
}
