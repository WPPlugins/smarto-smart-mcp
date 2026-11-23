<?php
/**
 * Audit logging.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Audit;

/**
 * Records AI turns and tool calls for accountability and export.
 */
class Audit_Logger {

	/**
	 * Table name (with prefix).
	 *
	 * @var string
	 */
	private string $table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'smartmcp_audit_log';
	}

	/**
	 * Log an event.
	 *
	 * @param array<string, mixed> $data Event data.
	 * @return int|false Log id.
	 */
	public function log( array $data ): int|false {
		global $wpdb;

		$row = array(
			'user_id'    => isset( $data['user_id'] ) ? (int) $data['user_id'] : get_current_user_id(),
			'provider'   => isset( $data['provider'] ) ? sanitize_text_field( (string) $data['provider'] ) : null,
			'model'      => isset( $data['model'] ) ? sanitize_text_field( (string) $data['model'] ) : null,
			'prompt'     => isset( $data['prompt'] ) ? (string) $data['prompt'] : null,
			'tool'       => isset( $data['tool'] ) ? sanitize_text_field( (string) $data['tool'] ) : null,
			'parameters' => isset( $data['parameters'] ) ? wp_json_encode( $data['parameters'] ) : null,
			'result'     => isset( $data['result'] ) ? wp_json_encode( $data['result'] ) : null,
			'status'     => isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : 'success',
			'created_at' => current_time( 'mysql' ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table; no WP object layer exists for it.
		$result = $wpdb->insert( $this->table, $row );

		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Placeholder values for the WHERE clause used by query() and count().
	 * Each filter switches itself off when empty ("%s = '' OR ..."), so the
	 * SQL is a fixed string and every value is a placeholder.
	 *
	 * @param array<string, mixed> $filters tool, status, user_id, type (chat|tool).
	 * @return array<int, mixed>
	 */
	private function where_values( array $filters ): array {
		$tool   = isset( $filters['tool'] ) ? sanitize_text_field( (string) $filters['tool'] ) : '';
		$status = isset( $filters['status'] ) ? sanitize_key( (string) $filters['status'] ) : '';
		$user   = isset( $filters['user_id'] ) ? (int) $filters['user_id'] : 0;
		$type   = isset( $filters['type'] ) && in_array( $filters['type'], array( 'chat', 'tool' ), true ) ? (string) $filters['type'] : '';

		return array( $tool, $tool, $status, $status, $user, $user, $type, $type, $type );
	}

	/**
	 * Query the log with filters.
	 *
	 * @param array<string, mixed> $filters tool, status, user_id, type, limit, offset.
	 * @return array<int, object>
	 */
	public function query( array $filters = array() ): array {
		global $wpdb;

		$limit  = isset( $filters['limit'] ) ? min( 200, max( 1, (int) $filters['limit'] ) ) : 50;
		$offset = max( 0, (int) ( $filters['offset'] ?? 0 ) );
		$values = array_merge( array( $this->table ), $this->where_values( $filters ), array( $limit, $offset ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom plugin table with no WordPress API; the SQL is a fixed string and all values are placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR tool = %s ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR user_id = %d ) AND ( %s = '' OR ( %s = 'chat' AND ( tool IS NULL OR tool = '' ) ) OR ( %s = 'tool' AND tool IS NOT NULL AND tool <> '' ) ) ORDER BY id DESC LIMIT %d OFFSET %d", $values ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of entries matching the filters.
	 *
	 * @param array<string, mixed> $filters tool, status, user_id, type.
	 */
	public function count( array $filters = array() ): int {
		global $wpdb;

		$values = array_merge( array( $this->table ), $this->where_values( $filters ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom plugin table with no WordPress API; the SQL is a fixed string and all values are placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR tool = %s ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR user_id = %d ) AND ( %s = '' OR ( %s = 'chat' AND ( tool IS NULL OR tool = '' ) ) OR ( %s = 'tool' AND tool IS NOT NULL AND tool <> '' ) )", $values ) );
	}

	/**
	 * Tool calls and failed tool calls between two local times. Pending approvals are not counted.
	 *
	 * @param string $from Start, site local time (Y-m-d H:i:s).
	 * @param string $to   End, site local time.
	 * @return array{calls: int, failures: int}
	 */
	public function window_stats( string $from, string $to ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; cached by the caller.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS calls, SUM( status <> 'success' ) AS failures FROM %i WHERE tool IS NOT NULL AND tool <> '' AND status <> 'pending' AND created_at >= %s AND created_at < %s", $this->table, $from, $to ) );

		return array(
			'calls'    => (int) ( $row->calls ?? 0 ),
			'failures' => (int) ( $row->failures ?? 0 ),
		);
	}

	/**
	 * Delete every entry. Used by the explicit "Clear log" action only.
	 *
	 * @return int Number of deleted entries.
	 */
	public function clear(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table with no WordPress API.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $this->table ) );

		return (int) $deleted;
	}

	/**
	 * Delete chosen entries.
	 *
	 * @param int[] $ids Entry ids.
	 * @return int Number of deleted entries.
	 */
	public function delete_ids( array $ids ): int {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$deleted = 0;
		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom plugin table; $placeholders is only %d markers, every id is a placeholder.
			$deleted += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($placeholders)", array_merge( array( $this->table ), $chunk ) ) );
		}
		return $deleted;
	}

	/**
	 * Delete the entries from the last few days: 1 is today, 3 is today and
	 * the two days before, and so on (site time, from midnight).
	 *
	 * @param int $days Number of days.
	 * @return int Number of deleted entries.
	 */
	public function delete_recent( int $days ): int {
		global $wpdb;

		$days  = max( 1, $days );
		$since = gmdate( 'Y-m-d 00:00:00', (int) current_time( 'timestamp' ) - ( $days - 1 ) * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- created_at is stored in site time.

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table with no WordPress API.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at >= %s', $this->table, $since ) );
	}

	/**
	 * Delete entries older than a number of days (site time), in batches so a
	 * large log does not hold the database. Waiting approvals are kept.
	 *
	 * @param int $days Days to keep.
	 * @return int Number of deleted entries.
	 */
	public function prune( int $days ): int {
		global $wpdb;

		if ( $days <= 0 ) {
			return 0;
		}
		$before  = gmdate( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - $days * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- created_at is stored in site time.
		$deleted = 0;
		for ( $i = 0; $i < 20; $i++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table with no WordPress API.
			$rows     = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s AND status <> 'pending' LIMIT 2000", $this->table, $before ) );
			$deleted += $rows;
			if ( $rows < 2000 ) {
				break;
			}
		}
		return $deleted;
	}

	/**
	 * Distinct tool names present in the log (for filters).
	 *
	 * @return array<int, string>
	 */
	public function tool_names(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table with no WordPress API; the result changes with every logged call, so it is not cached.
		$rows = $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT tool FROM %i WHERE tool IS NOT NULL AND tool <> '' ORDER BY tool ASC", $this->table )
		);

		return is_array( $rows ) ? array_map( 'strval', $rows ) : array();
	}
}
