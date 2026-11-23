<?php
/**
 * Access level of each API key or browser sign-in connection.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Permissions;

use SmartMCP\Tools\Tool_Interface;
use SmartMCP\Tools\Tool_Registry;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores one access record per connection. A connection with no record has Full
 * access, as before. Access only narrows what the Tools page, the feature
 * switches and the WordPress capabilities of the AI account already allow.
 */
final class Connection_Access {

	public const OPTION = 'smartmcp_connection_access';
	public const LEVELS = array( 'full', 'read', 'editor', 'custom' );

	/**
	 * Request cache of the option.
	 *
	 * @var array<string, array{level: string, areas: array<string, array{read: bool, write: bool}>}>|null
	 */
	private static ?array $state = null;

	/**
	 * Connection of the MCP request being served; empty when none.
	 *
	 * @var string
	 */
	private static string $current = '';

	/**
	 * Normalized records, keyed by connection.
	 *
	 * @return array<string, array{level: string, areas: array<string, array{read: bool, write: bool}>}>
	 */
	private static function records(): array {
		if ( null !== self::$state ) {
			return self::$state;
		}
		$raw  = get_option( self::OPTION, array() );
		$raw  = is_array( $raw ) ? $raw : array();
		$rows = array();
		foreach ( $raw as $connection => $row ) {
			$connection = (string) $connection;
			if ( '' === $connection || ! is_array( $row ) ) {
				continue;
			}
			$rows[ $connection ] = self::normalize( $row );
		}
		self::$state = $rows;
		return self::$state;
	}

	/**
	 * Normalize one stored row. Unknown or malformed rows become Full access.
	 *
	 * @param array<mixed> $row Stored row.
	 * @return array{level: string, areas: array<string, array{read: bool, write: bool}>}
	 */
	private static function normalize( array $row ): array {
		$level = isset( $row['level'] ) && is_string( $row['level'] ) ? $row['level'] : '';
		if ( ! in_array( $level, self::LEVELS, true ) ) {
			return array(
				'level' => 'full',
				'areas' => array(),
			);
		}
		return array(
			'level' => $level,
			'areas' => self::clean_areas( isset( $row['areas'] ) && is_array( $row['areas'] ) ? $row['areas'] : array() ),
		);
	}

	/**
	 * Clean an areas map: sanitized keys, boolean read and write.
	 *
	 * @param array<mixed> $areas Raw areas.
	 * @return array<string, array{read: bool, write: bool}>
	 */
	private static function clean_areas( array $areas ): array {
		$clean = array();
		foreach ( $areas as $key => $flags ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! is_array( $flags ) ) {
				continue;
			}
			// FILTER_VALIDATE_BOOLEAN, so the string "false" or "0" from a form or JSON stays false.
			$clean[ $key ] = array(
				'read'  => isset( $flags['read'] ) && filter_var( $flags['read'], FILTER_VALIDATE_BOOLEAN ),
				'write' => isset( $flags['write'] ) && filter_var( $flags['write'], FILTER_VALIDATE_BOOLEAN ),
			);
		}
		return $clean;
	}

	/**
	 * Save the records and drop the request cache.
	 *
	 * @param array<string, mixed> $rows Records.
	 */
	private static function write( array $rows ): bool {
		self::$state = null;
		if ( ! $rows ) {
			delete_option( self::OPTION );
		} else {
			update_option( self::OPTION, $rows, true );
		}
		return true;
	}

	/**
	 * Access of a connection. No record means Full access.
	 *
	 * @param string $connection Connection id, such as key:<id> or an OAuth client and user id.
	 * @return array{level: string, areas: array<string, array{read: bool, write: bool}>}
	 */
	public static function get( string $connection ): array {
		return self::records()[ $connection ] ?? array(
			'level' => 'full',
			'areas' => array(),
		);
	}

	/**
	 * Save the access of a connection. Full access with no areas deletes the
	 * record, so the default applies.
	 *
	 * @param string               $connection Connection id.
	 * @param string               $level      One of LEVELS.
	 * @param array<string, mixed> $areas      Area key => read and write flags (custom level).
	 */
	public static function set( string $connection, string $level, array $areas = array() ): bool {
		if ( '' === $connection || ! in_array( $level, self::LEVELS, true ) ) {
			return false;
		}
		$areas = self::clean_areas( $areas );
		if ( 'full' === $level && ! $areas ) {
			return self::remove( $connection );
		}
		$rows                = self::fresh();
		$rows[ $connection ] = array(
			'level' => $level,
			'areas' => $areas,
		);
		return self::write( $rows );
	}

	/**
	 * Delete the record of a connection.
	 *
	 * @param string $connection Connection id.
	 */
	public static function remove( string $connection ): bool {
		$rows = self::fresh();
		if ( ! isset( $rows[ $connection ] ) ) {
			return true;
		}
		unset( $rows[ $connection ] );
		return self::write( $rows );
	}

	/**
	 * Delete every record whose connection id starts with a prefix, such as all
	 * records of a deleted key or of a disconnected client and user.
	 *
	 * The prefix must be a full connection id or end with ':' (for example
	 * 'oauth:<client_id>:'). A prefix that does not end with ':' is treated as a
	 * full id and only that exact record is removed, so 'key:ab' never also
	 * removes 'key:abc'. To remove the record of one client and user, pass the
	 * full id 'oauth:<client_id>:<user_id>'.
	 *
	 * @param string $prefix Connection id prefix: a full id, or ending with ':'.
	 */
	public static function remove_prefix( string $prefix ): void {
		if ( '' === $prefix ) {
			return;
		}
		if ( ':' !== substr( $prefix, -1 ) ) {
			self::remove( $prefix );
			return;
		}
		$rows    = self::fresh();
		$changed = false;
		foreach ( array_keys( $rows ) as $connection ) {
			if ( 0 === strpos( (string) $connection, $prefix ) ) {
				unset( $rows[ $connection ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			self::write( $rows );
		}
	}

	/**
	 * The records as saved right now, so a change made earlier in this request is kept.
	 *
	 * @return array<string, array{level: string, areas: array<string, array{read: bool, write: bool}>}>
	 */
	private static function fresh(): array {
		self::$state = null;
		return self::records();
	}

	/**
	 * Whether a connection may use a tool.
	 *
	 * @param string         $connection Connection id; empty means no connection, everything allowed.
	 * @param Tool_Interface $tool       Tool.
	 */
	public static function allows( string $connection, Tool_Interface $tool ): bool {
		if ( '' === $connection ) {
			return true;
		}
		$access = self::get( $connection );
		$low    = Tool_Interface::RISK_LOW === $tool->get_risk_level();
		switch ( $access['level'] ) {
			case 'read':
				return $low;
			case 'editor':
				$role = get_role( 'editor' );
				if ( ! $role ) {
					return false;
				}
				$needed = $tool->get_required_permission();
				return '' === $needed || $role->has_cap( $needed );
			case 'custom':
				$area  = Tool_Policy::area( $tool->get_name() )['key'];
				$flags = $access['areas'][ $area ] ?? array();
				if ( ! empty( $flags['write'] ) ) {
					return true;
				}
				return $low && ! empty( $flags['read'] );
			default:
				return true;
		}
	}

	/**
	 * Set the connection of the MCP request being served.
	 *
	 * @param string $connection Connection id; empty for none.
	 */
	public static function set_current( string $connection ): void {
		self::$current = $connection;
	}

	/**
	 * Connection of the MCP request being served; empty when none.
	 */
	public static function current(): string {
		return self::$current;
	}

	/**
	 * The areas a custom access can switch, with how many tools only read and
	 * how many can change things. Shared by the Connections page and the OAuth
	 * approval screen.
	 *
	 * @return array<int, array{key: string, label: string, read: int, write: int}>
	 */
	public static function area_list(): array {
		$areas = array();
		foreach ( Tool_Registry::get_instance()->all() as $name => $tool ) {
			if ( $tool->is_internal() ) {
				continue;
			}
			$area = Tool_Policy::area( (string) $name );
			if ( ! isset( $areas[ $area['key'] ] ) ) {
				$areas[ $area['key'] ] = array(
					'key'   => $area['key'],
					'label' => $area['label'],
					'read'  => 0,
					'write' => 0,
				);
			}
			// Same rule as allows(): low risk tools read, the rest write.
			if ( Tool_Interface::RISK_LOW === $tool->get_risk_level() ) {
				++$areas[ $area['key'] ]['read'];
			} else {
				++$areas[ $area['key'] ]['write'];
			}
		}
		return array_values( $areas );
	}

	/**
	 * Name of an access level.
	 *
	 * @param string $level One of LEVELS.
	 */
	public static function label( string $level ): string {
		switch ( $level ) {
			case 'read':
				return __( 'Read-only', 'smarto-smart-mcp' );
			case 'editor':
				return __( 'Like an Editor', 'smarto-smart-mcp' );
			case 'custom':
				return __( 'Custom', 'smarto-smart-mcp' );
			default:
				return __( 'Full access', 'smarto-smart-mcp' );
		}
	}
}
