<?php
/**
 * REST controller for the audit log.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Audit\Audit_Logger;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Query the audit log and export it as CSV.
 */
class Rest_Audit_Controller extends Rest_Base {

	/**
	 * Audit logger instance.
	 *
	 * @var Audit_Logger
	 */
	private Audit_Logger $logger;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->logger = new Audit_Logger();
	}

	/**
	 * Register the audit routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/audit',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_log' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/audit/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_csv' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/audit/tools',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'tool_names' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
	}

	/**
	 * GET /audit — paginated log entries.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_log( WP_REST_Request $request ): WP_REST_Response {
		$filters = array(
			'tool'   => (string) $request->get_param( 'tool' ),
			'status' => (string) $request->get_param( 'status' ),
			'limit'  => (int) $request->get_param( 'limit' ),
			'offset' => (int) $request->get_param( 'offset' ),
		);

		$rows = $this->logger->query( array_filter( $filters ) );

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = array(
				'id'         => (int) $row->id,
				'user_id'    => (int) $row->user_id,
				'user_name'  => get_the_author_meta( 'display_name', (int) $row->user_id ),
				'provider'   => $row->provider,
				'model'      => $row->model,
				'tool'       => $row->tool,
				'parameters' => json_decode( (string) $row->parameters, true ),
				'result'     => json_decode( (string) $row->result, true ),
				'status'     => $row->status,
				'created_at' => $row->created_at,
			);
		}

		return new WP_REST_Response(
			array(
				'items'      => $items,
				'total'      => count( $items ),
				'tool_names' => $this->logger->tool_names(),
			),
			200
		);
	}

	/**
	 * GET /audit/export — download all matching rows as CSV.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function export_csv( WP_REST_Request $request ): WP_REST_Response {
		$filters = array(
			'tool'   => (string) $request->get_param( 'tool' ),
			'status' => (string) $request->get_param( 'status' ),
		);

		$filters['limit'] = 5000;

		$rows = $this->logger->query( array_filter( $filters ) );

		$lines   = array();
		$lines[] = $this->csv_line(
			array( 'ID', 'User', 'Provider', 'Model', 'Tool', 'Parameters', 'Result', 'Status', 'Created' )
		);

		foreach ( $rows as $row ) {
			$lines[] = $this->csv_line(
				array(
					(int) $row->id,
					get_the_author_meta( 'display_name', (int) $row->user_id ),
					(string) $row->provider,
					(string) $row->model,
					(string) $row->tool,
					(string) $row->parameters,
					(string) $row->result,
					(string) $row->status,
					(string) $row->created_at,
				)
			);
		}

		$csv = implode( "\r\n", $lines );

		return new WP_REST_Response(
			array(
				'success'  => true,
				'filename' => 'smart-mcp-audit-' . gmdate( 'Y-m-d' ) . '.csv',
				'csv'      => $csv,
			),
			200
		);
	}

	/**
	 * Build a single CSV row line from field values.
	 *
	 * @param array<int, mixed> $fields Field values.
	 * @return string
	 */
	private function csv_line( array $fields ): string {
		return implode( ',', array_map( array( $this, 'csv_field' ), $fields ) );
	}

	/**
	 * Escape a single CSV field value (RFC 4180).
	 *
	 * @param mixed $value Field value.
	 * @return string
	 */
	private function csv_field( $value ): string {
		$value = (string) $value;

		if ( preg_match( '/[",\r\n]/', $value ) ) {
			$value = '"' . str_replace( '"', '""', $value ) . '"';
		}

		return $value;
	}

	/**
	 * GET /audit/tools — distinct tool names in the log.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function tool_names( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			array( 'tools' => $this->logger->tool_names() ),
			200
		);
	}
}
