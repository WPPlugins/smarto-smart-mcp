<?php
/**
 * MCP server: JSON-RPC 2.0 dispatch.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\Audit\Audit_Logger;
use SmartMCP\Permissions\Approval_Manager;
use SmartMCP\Permissions\Permission_Checker;
use SmartMCP\Services\Progress_Tracker;
use SmartMCP\Tools\Tool_Registry;
use WP_User;

/**
 * Implements the Model Context Protocol server surface: initialize,
 * ping, tools/list and tools/call, sharing the same permission and
 * audit pipeline as the chat workspace.
 */
class Mcp_Server {

	/**
	 * Protocol version we speak — MCP standard version.
	 */
	private const PROTOCOL_VERSION = '2024-11-05';

	/**
	 * Expose the protocol version for probes/discovery.
	 */
	public function protocol_version(): string {
		return self::PROTOCOL_VERSION;
	}

	/**
	 * Handle a JSON-RPC request.
	 *
	 * @param array<string, mixed> $request Parsed JSON-RPC request.
	 * @param WP_User              $user    Authenticated user.
	 * @return array<string, mixed> Response.
	 */
	public function handle( array $request, WP_User $user ): array {
		$method = isset( $request['method'] ) ? (string) $request['method'] : '';
		$params = isset( $request['params'] ) && is_array( $request['params'] ) ? $request['params'] : array();
		$id     = $request['id'] ?? null;

		// Notifications have no id and no response.
		if ( 0 === strpos( $method, 'notifications/' ) ) {
			return array();
		}

		$result = match ( $method ) {
			'initialize'       => $this->initialize(),
			'ping'             => array(),
			'tools/list'       => $this->tools_list(),
			'tools/call'       => $this->tools_call( $params, $user ),
			default            => null,
		};

		if ( null === $result ) {
			return array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => -32601,
					'message' => 'Method not found',
				),
			);
		}

		// A response already carries an error (tools/call failed).
		if ( isset( $result['error'] ) && ! isset( $result['jsonrpc'] ) ) {
			return array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => $result['error'],
			);
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * Handle the initialize request — server info + capabilities.
	 *
	 * @return array<string, mixed>
	 */
	private function initialize(): array {
		return array(
			'protocolVersion' => self::PROTOCOL_VERSION,
			'capabilities'    => array(
				'tools'   => array(
					'listChanged' => false,
				),
				'resources' => array(
					'listChanged' => false,
					'subscribe'   => false,
				),
				'prompts' => array(
					'listChanged' => false,
				),
			),
			'serverInfo'      => array(
				'name'    => 'smart-mcp',
				'version' => SMART_MCP_VERSION,
			),
		);
	}

	/**
	 * List registered tools as MCP definitions.
	 * Internal tools are excluded.
	 *
	 * @return array<string, mixed>
	 */
	private function tools_list(): array {
		return array(
			'tools' => Tool_Registry::get_instance()->to_mcp_definitions(),
		);
	}

	/**
	 * Call a tool through the permission + audit pipeline.
	 *
	 * @param array<string, mixed> $params Parameters (name, arguments).
	 * @param WP_User              $user   Authenticated user.
	 * @return array<string, mixed>
	 */
	private function tools_call( array $params, WP_User $user ): array {
		$name = isset( $params['name'] ) ? sanitize_key( (string) $params['name'] ) : '';
		$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

		$registry = Tool_Registry::get_instance();
		$tool     = $registry->get( $name );

		if ( ! $tool ) {
			return array(
				'error' => array(
					'code'    => -32602,
					'message' => 'Unknown tool: ' . $name,
				),
			);
		}

		$checker  = new Permission_Checker();
		$decision = $checker->check( $tool, $args, $user );

		if ( Permission_Checker::BLOCK === $decision['status'] ) {
			$this->audit( $user, $name, $args, null, 'blocked' );

			return array(
				'error' => array(
					'code'    => -32000,
					'message' => $decision['reason'] ?? 'Blocked by permission policy.',
				),
			);
		}

		if ( Permission_Checker::REQUIRES_APPROVAL === $decision['status'] ) {
			$approvals   = new Approval_Manager();
			$approval_id = $approvals->create( (int) $user->ID, $name, $args );

			return array(
				'error' => array(
					'code'    => -32001,
					'message' => 'Approval required.',
					'data'    => array( 'approval_id' => $approval_id ),
				),
			);
		}

		$tracker = new Progress_Tracker();
		$tracker->step( '▶️', sprintf( /* translators: %s: Tool name. */ __( 'Starting %s', 'smarto-smart-mcp' ), $name ) );

		$result = $tool->execute( $args, $user );

		$tracker->step(
			empty( $result['success'] ) ? '❌' : '✅',
			empty( $result['success'] ) ? sprintf( /* translators: %s: Tool name. */ __( '%s failed', 'smarto-smart-mcp' ), $name ) : sprintf( /* translators: %s: Tool name. */ __( '%s completed', 'smarto-smart-mcp' ), $name ),
			empty( $result['success'] ) ? Progress_Tracker::STATUS_ERROR : Progress_Tracker::STATUS_DONE
		);

		// Attach the recorded steps so MCP clients can surface progress.
		if ( $tracker->has_steps() ) {
			$result['progress'] = $tracker->steps();
		}

		$this->audit( $user, $name, $args, $result, $result['success'] ?? false ? 'success' : 'error' );

		$content = array(
			array(
				'type' => 'text',
				'text' => wp_json_encode( $result ),
			),
		);

		return array(
			'content' => $content,
			'isError' => empty( $result['success'] ),
		);
	}

	/**
	 * Record a tool call in the audit log.
	 *
	 * @param WP_User                   $user   User.
	 * @param string                    $name   Tool name.
	 * @param array<string, mixed>      $args   Arguments.
	 * @param array<string, mixed>|null $result Result.
	 * @param string                    $status Status.
	 */
	private function audit( WP_User $user, string $name, array $args, ?array $result, string $status ): void {
		$logger = new Audit_Logger();

		$logger->log(
			array(
				'user_id'    => (int) $user->ID,
				'provider'   => 'mcp',
				'tool'       => $name,
				'parameters' => $args,
				'result'     => $result,
				'status'     => $status,
			)
		);
	}
}
