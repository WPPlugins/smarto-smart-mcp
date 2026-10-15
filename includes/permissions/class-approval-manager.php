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

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; no WP object layer exists for it.
		$updated = $wpdb->update(
			$this->table,
			array(
				'status'     => $decision,
				'decided_by' => $decided_by,
				'decided_at' => current_time( 'mysql' ),
			),
			array( 'id' => $approval_id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		return false !== $updated;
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
}
