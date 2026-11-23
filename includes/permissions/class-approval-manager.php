<?php
/**
 * Approval workflow.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Permissions;

use SmartMCP\Settings\Settings;
use WP_User;

/**
 * Stores pending tool-call approvals and records decisions.
 */
class Approval_Manager {

	/**
	 * Table name (with prefix).
	 */
	private string $table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'smartmcp_approvals';
	}

	/**
	 * Create a pending approval for a tool call.
	 *
	 * @param int                  $user_id    Requesting user.
	 * @param string               $tool_name  Tool name.
	 * @param array<string, mixed> $parameters Tool arguments.
	 * @return int|false Approval id.
	 */
	public function create( int $user_id, string $tool_name, array $parameters ): int|false {
		global $wpdb;

		$expiry_hours = (int) Settings::get_instance()->get( 'approval_expiry_hours', 24 );
		$now          = current_time( 'mysql' );
		$expires      = gmdate( 'Y-m-d H:i:s', time() + ( $expiry_hours * HOUR_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table; no WP object layer exists for it.
		$result = $wpdb->insert(
			$this->table,
			array(
				'user_id'      => $user_id,
				'tool'         => sanitize_text_field( $tool_name ),
				'parameters'   => wp_json_encode( $parameters ),
				'status'       => 'pending',
				'requested_at' => $now,
				'expires_at'   => $expires,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Get a pending approval by id.
	 *
	 * @param int $approval_id Approval id.
	 * @return object|null
	 */
	public function get( int $approval_id ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table with no WordPress API; approvals change state often, so they are read fresh.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table, $approval_id )
		);

		return is_object( $row ) ? $row : null;
	}

	/**
	 * Decide an approval (approve or reject).
	 *
	 * @param int    $approval_id Approval id.
	 * @param string $decision    'approved' or 'rejected'.
	 * @param int    $decided_by  Deciding user id.
	 * @return bool
	 */
	public function decide( int $approval_id, string $decision, int $decided_by ): bool {
		global $wpdb;

		if ( ! in_array( $decision, array( 'approved', 'rejected' ), true ) ) {
			return false;
		}

		// Only a pending approval can be decided, and only once: a second
		// click (or a double tap in Telegram) changes nothing.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; no WP object layer exists for it.
		$updated = $wpdb->update(
			$this->table,
			array(
				'status'     => $decision,
				'decided_by' => $decided_by,
				'decided_at' => current_time( 'mysql' ),
			),
			array(
				'id'     => $approval_id,
				'status' => 'pending',
			),
			array( '%s', '%d', '%s' ),
			array( '%d', '%s' )
		);

		return 1 === $updated;
	}

	/**
	 * Whether a pending approval has expired.
	 *
	 * @param int $approval_id Approval id.
	 */
	public function is_expired( int $approval_id ): bool {
		$approval = $this->get( $approval_id );

		if ( ! $approval ) {
			return true;
		}

		if ( 'pending' !== $approval->status ) {
			return false;
		}

		if ( empty( $approval->expires_at ) ) {
			return false;
		}

		return strtotime( (string) $approval->expires_at ) < time();
	}

	/**
	 * List approvals with optional filters.
	 *
	 * @param array<string, mixed> $filters  status, user_id, limit.
	 * @return array<int, object>
	 */
	public function list( array $filters = array() ): array {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_text_field( (string) $filters['status'] );
		}

		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$params[] = (int) $filters['user_id'];
		}

		$limit = isset( $filters['limit'] ) ? min( 100, max( 1, (int) $filters['limit'] ) ) : 50;

		$sql = "SELECT * FROM {$this->table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT ' . $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table; values are prepared, table name is a fixed internal constant.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Decode the parameters column.
	 *
	 * @param object $approval Approval row.
	 * @return array<string, mixed>
	 */
	public function parameters( object $approval ): array {
		$decoded = json_decode( (string) $approval->parameters, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Decide an approval and, when approved, run the tool as the account that
	 * asked. Shared by the Settings page, the Chat page and Telegram.
	 *
	 * The approval answers the policy's question, so the policy is not asked
	 * again; the capability and critical-tools checks still apply.
	 *
	 * @param int     $approval_id Approval id.
	 * @param string  $decision    approved or rejected.
	 * @param WP_User $decider     Who decided.
	 * @return array<string, mixed> state: approved, rejected, failed, blocked, expired, not_found or invalid.
	 */
	public function resolve( int $approval_id, string $decision, WP_User $decider ): array {
		if ( ! in_array( $decision, array( 'approved', 'rejected' ), true ) ) {
			return array( 'state' => 'invalid' );
		}

		$approval = $this->get( $approval_id );
		if ( ! $approval || 'pending' !== $approval->status ) {
			return array( 'state' => 'not_found' );
		}
		if ( $this->is_expired( $approval_id ) ) {
			return array( 'state' => 'expired' );
		}
		if ( ! $this->decide( $approval_id, $decision, (int) $decider->ID ) ) {
			return array( 'state' => 'not_found' );
		}

		$out = array(
			'state'      => $decision,
			'tool'       => (string) $approval->tool,
			'parameters' => $this->parameters( $approval ),
		);
		if ( 'rejected' === $decision ) {
			return $out;
		}

		$tool = \SmartMCP\Tools\Tool_Registry::get_instance()->get( sanitize_key( (string) $approval->tool ) );
		if ( ! $tool ) {
			$out['state']   = 'failed';
			$out['message'] = __( 'This tool is no longer available.', 'smarto-smart-mcp' );
			return $out;
		}

		$requester = get_userdata( (int) $approval->user_id );
		$actor     = $requester ? $requester : $decider;
		$check     = ( new Permission_Checker() )->check( $tool, $out['parameters'], $actor, 'full_control', null, true );
		if ( Permission_Checker::ALLOW !== $check['status'] ) {
			$out['state']   = 'blocked';
			$out['message'] = $check['reason'] ?? __( 'Blocked by permission policy.', 'smarto-smart-mcp' );
			return $out;
		}

		$result = \SmartMCP\Tools\Tool_Runner::run( $tool, $out['parameters'], $actor );
		( new \SmartMCP\Audit\Audit_Logger() )->log(
			array(
				'user_id'    => (int) $actor->ID,
				'provider'   => 'approval',
				'tool'       => (string) $approval->tool,
				'parameters' => $out['parameters'],
				'result'     => $result,
				'status'     => ! empty( $result['success'] ) ? 'success' : 'error',
			)
		);
		$out['result'] = $result;
		if ( empty( $result['success'] ) ) {
			$out['state']   = 'failed';
			$out['message'] = (string) ( $result['error'] ?? $result['message'] ?? '' );
		}
		self::store_result( (int) $approval->user_id, (string) $approval->tool, $out['parameters'], $result );
		return $out;
	}

	/**
	 * Key for one request: same account, tool and arguments.
	 *
	 * @param int                  $user_id   Requesting user.
	 * @param string               $tool_name Tool name.
	 * @param array<string, mixed> $args      Tool arguments.
	 */
	private static function fingerprint( int $user_id, string $tool_name, array $args ): string {
		// Round-trip through JSON so the arguments match what the approvals table stored.
		$normalized = json_decode( (string) wp_json_encode( $args ), true );
		return 'smartmcp_approved_' . md5( $user_id . '|' . $tool_name . '|' . wp_json_encode( $normalized ) );
	}

	/**
	 * Keep an approved call's result for an hour, so an AI app that repeats
	 * the same call gets it (once) instead of a new approval request.
	 *
	 * @param int                  $user_id   Requesting user.
	 * @param string               $tool_name Tool name.
	 * @param array<string, mixed> $args      Tool arguments.
	 * @param array<string, mixed> $result    Tool result.
	 */
	private static function store_result( int $user_id, string $tool_name, array $args, array $result ): void {
		set_transient( self::fingerprint( $user_id, $tool_name, $args ), $result, HOUR_IN_SECONDS );
	}

	/**
	 * The stored result of an approved call with the same arguments, removed
	 * once read, or null.
	 *
	 * @param int                  $user_id   Requesting user.
	 * @param string               $tool_name Tool name.
	 * @param array<string, mixed> $args      Tool arguments.
	 * @return array<string, mixed>|null
	 */
	public static function take_result( int $user_id, string $tool_name, array $args ): ?array {
		$key    = self::fingerprint( $user_id, $tool_name, $args );
		$result = get_transient( $key );
		if ( ! is_array( $result ) ) {
			return null;
		}
		delete_transient( $key );
		return $result;
	}

	/**
	 * A pending, unexpired approval for the same account, tool and arguments.
	 *
	 * @param int                  $user_id   Requesting user.
	 * @param string               $tool_name Tool name.
	 * @param array<string, mixed> $args      Tool arguments.
	 */
	public function find_pending( int $user_id, string $tool_name, array $args ): int {
		$want = self::fingerprint( $user_id, $tool_name, $args );
		foreach ( $this->list( array( 'status' => 'pending', 'user_id' => $user_id, 'limit' => 50 ) ) as $row ) {
			if ( (string) $row->tool === $tool_name
				&& self::fingerprint( $user_id, $tool_name, $this->parameters( $row ) ) === $want
				&& ! $this->is_expired( (int) $row->id ) ) {
				return (int) $row->id;
			}
		}
		return 0;
	}

	/**
	 * A short note telling the AI what happened, so the conversation can go on.
	 *
	 * @param array<string, mixed> $outcome Result of resolve().
	 */
	public static function note_for_ai( array $outcome ): string {
		$tool = (string) ( $outcome['tool'] ?? '' );
		switch ( $outcome['state'] ?? '' ) {
			case 'approved':
				$result = (string) wp_json_encode( $outcome['result'] ?? array() );
				if ( strlen( $result ) > 1500 ) {
					$result = substr( $result, 0, 1500 ) . '...';
				}
				/* translators: 1: tool name, 2: JSON result. */
				return sprintf( __( 'I approved %1$s and it ran. Result: %2$s. Please continue.', 'smarto-smart-mcp' ), $tool, $result );
			case 'rejected':
				/* translators: %s: tool name. */
				return sprintf( __( 'I denied running %s. Do not run it; tell me what you would do instead, if anything.', 'smarto-smart-mcp' ), $tool );
			default:
				/* translators: 1: tool name, 2: error message. */
				return sprintf( __( 'I approved %1$s, but it failed: %2$s. Please continue.', 'smarto-smart-mcp' ), $tool, (string) ( $outcome['message'] ?? '' ) );
		}
	}
}
