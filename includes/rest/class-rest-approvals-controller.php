<?php
/**
 * REST controller for approvals.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Audit\Audit_Logger;
use SmartMCP\Permissions\Approval_Manager;
use SmartMCP\Permissions\Permission_Checker;
use SmartMCP\Tools\Tool_Registry;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * List pending approvals and approve/reject them.
 */
class Rest_Approvals_Controller extends Rest_Base {

	/**
	 * Approval manager instance.
	 *
	 * @var Approval_Manager
	 */
	private Approval_Manager $manager;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->manager = new Approval_Manager();
	}

	/**
	 * Register the approval routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/approvals',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_approvals' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/approvals/(?P<id>\d+)/decide',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'decide' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array(
					'id' => array(
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * GET /approvals — list approvals.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function list_approvals( WP_REST_Request $request ): WP_REST_Response {
		$status = $request->get_param( 'status' );
		$rows   = $this->manager->list(
			array(
				'status' => is_string( $status ) ? $status : '',
			)
		);

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = array(
				'id'         => (int) $row->id,
				'user_id'    => (int) $row->user_id,
				'user_name'  => get_the_author_meta( 'display_name', (int) $row->user_id ),
				'tool'       => $row->tool,
				'parameters' => $this->manager->parameters( $row ),
				'status'     => $row->status,
				'requested'  => $row->requested_at,
				'expires'    => $row->expires_at,
				'expired'    => $this->manager->is_expired( (int) $row->id ),
			);
		}

		return new WP_REST_Response( array( 'approvals' => $items ), 200 );
	}

	/**
	 * POST /approvals/{id}/decide — approve or reject.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function decide( WP_REST_Request $request ): WP_REST_Response {
		$approval_id = (int) $request->get_param( 'id' );
		$body        = $this->json_body( $request );
		$decision    = isset( $body['decision'] ) ? sanitize_key( (string) $body['decision'] ) : '';

		if ( ! in_array( $decision, array( 'approved', 'rejected' ), true ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Invalid decision.', 'smarto-smart-mcp' ),
				),
				400
			);
		}

		$outcome = $this->manager->resolve( $approval_id, $decision, wp_get_current_user() );

		if ( 'not_found' === $outcome['state'] ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Approval not found or already decided.', 'smarto-smart-mcp' ),
				),
				404
			);
		}
		if ( 'expired' === $outcome['state'] ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'This approval has expired.', 'smarto-smart-mcp' ),
				),
				410
			);
		}

		$response = array(
			'success'  => true,
			'status'   => $decision,
			'approval' => array(
				'id'         => $approval_id,
				'tool'       => $outcome['tool'],
				'parameters' => $outcome['parameters'],
			),
		);
		if ( isset( $outcome['result'] ) ) {
			$response['result'] = $outcome['result'];
		}
		if ( 'blocked' === $outcome['state'] ) {
			$response['blocked'] = true;
		}
		if ( isset( $outcome['message'] ) ) {
			$response['message'] = $outcome['message'];
		}

		return new WP_REST_Response( $response, 200 );
	}
}
