<?php
/**
 * MCP server: JSON-RPC 2.0 dispatch.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\Audit\Audit_Logger;
use SmartMCP\Permissions\Approval_Manager;
use SmartMCP\Permissions\Connection_Access;
use SmartMCP\Permissions\Permission_Checker;
use SmartMCP\Permissions\Tool_Policy;
use SmartMCP\Services\Change_Tracker;
use SmartMCP\Services\Elementor_Classes;
use SmartMCP\Services\Elementor_Discovery;
use SmartMCP\Services\Elementor_Props;
use SmartMCP\Services\Progress_Tracker;
use SmartMCP\Services\Site_Profile;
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

		Tool_Registry::get_instance()->set_channel( 'external' );
		Change_Tracker::set_session( 'mcp-' . $user->ID . '-' . gmdate( 'Ymd' ) );

		// Notifications have no id and no response.
		if ( 0 === strpos( $method, 'notifications/' ) ) {
			return array();
		}

		$result = match ( $method ) {
			'initialize'       => $this->initialize( $user ),
			'ping'             => array(),
			'tools/list'       => $this->tools_list(),
			'tools/call'       => $this->tools_call( $params, $user ),
			'resources/list'   => $this->resources_list( $user ),
			'resources/read'   => $this->resources_read( $params, $user ),
			'resources/templates/list' => array( 'resourceTemplates' => array() ),
			'prompts/list'     => array( 'prompts' => array() ),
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
	 * What the connection being served may do, and the reason when it is less than
	 * everything. Full means every tool the administrator account may use; content
	 * means content tools only.
	 *
	 * @param WP_User $user Acting user.
	 * @return array{access: string, reason: string}
	 */
	public static function access_report( WP_User $user ): array {
		$full   = $user->has_cap( 'manage_options' ) && has_filter( 'smartmcp_mcp_external_user_id' );
		$reason = '';
		if ( ! $full ) {
			$reason = 'content_only';
			if ( ! defined( 'SMART_MCP_PRO_VERSION' ) ) {
				$reason = self::addon_installed() ? 'pro_inactive' : 'pro_missing';
			}
		} else {
			$connection = Connection_Access::current();
			if ( '' !== $connection && 'full' !== Connection_Access::get( $connection )['level'] ) {
				$full   = false;
				$reason = 'connection_limited';
			}
		}

		/**
		 * Filters the access report sent to connected apps.
		 *
		 * @param array{access: string, reason: string} $report Access (full or content) and a short reason code.
		 * @param WP_User                               $user   Acting user.
		 */
		$report = apply_filters(
			'smartmcp_mcp_access_report',
			array(
				'access' => $full ? 'full' : 'content',
				'reason' => $reason,
			),
			$user
		);
		$report = is_array( $report ) ? $report : array();
		// A filter may explain or narrow the access, never widen it.
		$full = $full && 'full' === ( $report['access'] ?? '' );

		return array(
			'access' => $full ? 'full' : 'content',
			'reason' => $full ? '' : substr( sanitize_key( (string) ( $report['reason'] ?? '' ) ), 0, 30 ),
		);
	}

	/**
	 * Whether the Pro add-on is installed on this site but not active.
	 */
	private static function addon_installed(): bool {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $plugin ) {
			if ( 'Smart MCP Pro' === ( $plugin['Name'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Handle the initialize request — server info + capabilities.
	 *
	 * @param WP_User $user Acting user.
	 * @return array<string, mixed>
	 */
	private function initialize( WP_User $user ): array {
		$report = self::access_report( $user );

		return array(
			'protocolVersion' => self::PROTOCOL_VERSION,
			'capabilities'    => array(
				'tools'     => array(
					'listChanged' => false,
				),
				'resources' => array(
					'listChanged' => false,
					'subscribe'   => false,
				),
				'prompts'   => array(
					'listChanged' => false,
				),
			),
			'serverInfo'      => array(
				'name'    => 'smart-mcp',
				'version' => SMART_MCP_VERSION,
			),
			'_meta'           => array(
				'smart-mcp/access'        => $report['access'],
				'smart-mcp/access-reason' => $report['reason'],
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
	 * Read-only context documents.
	 *
	 * @return array<string, array{name: string, description: string, read: callable}>
	 */
	private function resources(): array {
		$resources = array(
			'smartmcp://site/profile' => array(
				'name'        => __( 'Site profile', 'smarto-smart-mcp' ),
				'description' => __( 'Site identity, the builder pages use, brand colors and fonts, main menu and the owner\'s instructions. Read before building or writing.', 'smarto-smart-mcp' ),
				'read'        => array( Site_Profile::class, 'build' ),
			),
		);

		if ( did_action( 'elementor/loaded' ) ) {
			$resources['smartmcp://elementor/design-system'] = array(
				'name'        => __( 'Elementor design system', 'smarto-smart-mcp' ),
				'description' => __( 'Kit colors and fonts, design tokens and global classes with their styles.', 'smarto-smart-mcp' ),
				'read'        => static fn(): array => Site_Profile::design() + array( 'classes' => Elementor_Classes::all() ),
			);
			$resources['smartmcp://elementor/widgets']       = array(
				'name'        => __( 'Elementor widgets', 'smarto-smart-mcp' ),
				'description' => __( 'Widgets available on this site, classic and Elementor 4.', 'smarto-smart-mcp' ),
				'read'        => array( Elementor_Discovery::class, 'all_widgets' ),
			);
			if ( Elementor_Props::available() ) {
				$resources['smartmcp://elementor/style-properties'] = array(
					'name'        => __( 'Elementor 4 style properties', 'smarto-smart-mcp' ),
					'description' => __( 'Style properties elementor_design and elementor_global accept, and the kind of value each takes.', 'smarto-smart-mcp' ),
					'read'        => array( Elementor_Props::class, 'describe_style_schema' ),
				);
			}
		}

		return $resources;
	}

	/**
	 * MCP resources/list.
	 *
	 * @param WP_User $user User.
	 * @return array<string, mixed>
	 */
	private function resources_list( WP_User $user ): array {
		if ( ! user_can( $user, 'edit_posts' ) ) {
			return array( 'resources' => array() );
		}
		$list = array();
		foreach ( $this->resources() as $uri => $resource ) {
			$list[] = array(
				'uri'         => $uri,
				'name'        => $resource['name'],
				'description' => $resource['description'],
				'mimeType'    => 'application/json',
			);
		}
		return array( 'resources' => $list );
	}

	/**
	 * MCP resources/read.
	 *
	 * @param array<string, mixed> $params Parameters (uri).
	 * @param WP_User              $user   User.
	 * @return array<string, mixed>
	 */
	private function resources_read( array $params, WP_User $user ): array {
		$uri       = isset( $params['uri'] ) ? (string) $params['uri'] : '';
		$resources = $this->resources();

		if ( ! user_can( $user, 'edit_posts' ) || ! isset( $resources[ $uri ] ) ) {
			return array(
				'error' => array(
					'code'    => -32002,
					'message' => 'Resource not found: ' . $uri,
				),
			);
		}

		return array(
			'contents' => array(
				array(
					'uri'      => $uri,
					'mimeType' => 'application/json',
					'text'     => (string) wp_json_encode( call_user_func( $resources[ $uri ]['read'] ) ),
				),
			),
		);
	}

	/**
	 * Whether the connection serving this request is why a tool is unavailable:
	 * the Tools page did not switch it off, but the connection's access does
	 * not allow it.
	 *
	 * @param \SmartMCP\Tools\Tool_Interface $tool    Tool.
	 * @param string                          $channel Channel.
	 */
	private static function connection_blocks( \SmartMCP\Tools\Tool_Interface $tool, string $channel ): bool {
		$connection = Connection_Access::current();
		return 'external' === $channel
			&& '' !== $connection
			&& ( $tool->is_internal() || ! Tool_Policy::is_off( $channel, $tool->get_name() ) )
			&& ! Connection_Access::allows( $connection, $tool );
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

		if ( ! $registry->is_available( $tool ) ) {
			$this->audit( $user, $name, $args, null, 'blocked' );

			return array(
				'error' => array(
					'code'    => -32000,
					'message' => self::connection_blocks( $tool, $registry->get_channel() )
						? Permission_Checker::connection_blocked_message()
						: __( 'This tool is turned off for AI apps on this site. An administrator can turn it on in Smart MCP > Tools, or for Smart MCP Pro features in Smart MCP > Connections.', 'smarto-smart-mcp' ),
				),
			);
		}

		if ( ! Mcp_Auth::external_tool_allowed( $tool, $user ) ) {
			$this->audit( $user, $name, $args, null, 'blocked' );

			return array(
				'error' => array(
					'code'    => -32000,
					'message' => self::content_only_hint(),
					'data'    => array( 'reason' => 'permission' ),
				),
			);
		}

		$checker  = new Permission_Checker();
		$decision = $checker->check( $tool, $args, $user );

		if ( Permission_Checker::BLOCK === $decision['status'] ) {
			$this->audit( $user, $name, $args, null, 'blocked' );

			$error = array(
				'code'    => -32000,
				'message' => $decision['reason'] ?? 'Blocked by permission policy.',
			);
			if ( ! user_can( $user, $tool->get_required_permission() ) ) {
				$error['message'] = self::capability_hint( $user, $tool->get_required_permission() );
				$error['data']    = array( 'reason' => $user->exists() ? 'permission' : 'no_account' );
			}

			return array( 'error' => $error );
		}

		/**
		 * Filters whether a tool call that needs approval may run without it.
		 *
		 * For requests an administrator has already confirmed elsewhere. Return
		 * true only after checking the request yourself.
		 *
		 * @param bool                           $skip Whether to skip the approval. Default false.
		 * @param \SmartMCP\Tools\Tool_Interface $tool Tool.
		 * @param array<string, mixed>           $args Tool arguments.
		 * @param \WP_User                       $user Acting user.
		 */
		if ( Permission_Checker::REQUIRES_APPROVAL === $decision['status'] && true === apply_filters( 'smartmcp_mcp_skip_approval', false, $tool, $args, $user ) ) {
			$decision['status'] = Permission_Checker::ALLOW;
		}

		if ( Permission_Checker::REQUIRES_APPROVAL === $decision['status'] ) {
			$approved = Approval_Manager::take_result( (int) $user->ID, $name, $args );
			if ( null !== $approved ) {
				$approved['approved_earlier'] = __( 'An administrator approved this request and it already ran. This is its result; it did not run again.', 'smarto-smart-mcp' );
				return array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => wp_json_encode( $approved ),
						),
					),
					'isError' => empty( $approved['success'] ),
				);
			}

			$approvals   = new Approval_Manager();
			$approval_id = $approvals->find_pending( (int) $user->ID, $name, $args );
			if ( ! $approval_id ) {
				$approval_id = $approvals->create( (int) $user->ID, $name, $args );
			}

			return array(
				'error' => array(
					'code'    => -32001,
					'message' => __( 'This action needs approval from an administrator. Tell the user to approve it in Smart MCP > Settings > Waiting for approval. Once approved it runs automatically, once. To get the result after the user approves, call the tool again with exactly the same arguments; it will not run twice.', 'smarto-smart-mcp' ),
					'data'    => array( 'approval_id' => $approval_id ),
				),
			);
		}

		$tracker = new Progress_Tracker();
		$tracker->step( '▶️', sprintf( /* translators: %s: Tool name. */ __( 'Starting %s', 'smarto-smart-mcp' ), $name ) );

		$result = \SmartMCP\Tools\Tool_Runner::run( $tool, $args, $user );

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

	/**
	 * Why an administrator account cannot use a tool from an external client.
	 */
	public static function content_only_hint(): string {
		return __( 'This tool is not available to AI clients. When AI clients use an administrator account they are limited to content: posts, pages, Elementor and block design, media, comments and store content. Plugins, themes, users, settings and site code are managed in wp-admin.', 'smarto-smart-mcp' );
	}

	/**
	 * Explain a missing capability in words an AI client can pass on: which
	 * account it acts as, what is missing, and where an admin can fix it.
	 *
	 * @param \WP_User $user       Acting user.
	 * @param string   $capability Missing capability.
	 */
	public static function capability_hint( \WP_User $user, string $capability ): string {
		$roles = implode( ', ', array_map( 'ucfirst', (array) $user->roles ) );
		if ( ! $user->exists() ) {
			return __( 'No WordPress account is available for AI clients. An administrator can choose or create one under Smart MCP > Connections > Permissions > What can AI apps do on this site?', 'smarto-smart-mcp' );
		}
		return sprintf(
			/* translators: 1: user display name, 2: role names, 3: capability name. */
			__( 'Permission denied. AI clients act as the WordPress user "%1$s" (%2$s), who does not have the "%3$s" capability needed for this tool. This tool needs more than the access AI apps have on this site, so calling it again or trying another tool will not help. An administrator can change the access under Smart MCP > Connections > Permissions > What can AI apps do on this site? Full access is part of Smart MCP Pro.', 'smarto-smart-mcp' ),
			$user->display_name,
			'' !== $roles ? $roles : __( 'no role', 'smarto-smart-mcp' ),
			$capability
		);
	}
}
