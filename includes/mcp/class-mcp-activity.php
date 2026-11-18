<?php
/**
 * Recent requests from AI apps, for the Connect page check.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the last few requests from outside AI apps: when, which credential,
 * which app and what it asked for. The Connect page reads it to show
 * "Connected" while the site owner sets an app up.
 */
class Mcp_Activity {

	private const OPTION = 'smartmcp_mcp_activity';

	private const MAX_EVENTS = 20;

	private const COUNT_OPTION = 'smartmcp_mcp_requests';

	/**
	 * Methods that are always recorded: the handshake and the tool list are
	 * what prove a new connection works.
	 */
	private const KEY_METHODS = array( 'initialize', 'tools/list' );

	/**
	 * Record one request.
	 *
	 * @param string $credential Credential id: "key:<id>", "oauth" or "other".
	 * @param string $method     JSON-RPC method.
	 * @param string $client     App name from the handshake, or ''.
	 */
	public static function record( string $credential, string $method, string $client = '' ): void {
		$events = self::events();
		$last   = $events[0] ?? null;

		// Busy apps make many calls; keep writes rare outside the handshake.
		if ( ! in_array( $method, self::KEY_METHODS, true ) && $last && $last['credential'] === $credential && time() - (int) $last['time'] < 30 ) {
			return;
		}

		if ( '' === $client ) {
			foreach ( $events as $event ) {
				if ( $event['credential'] === $credential && '' !== $event['client'] ) {
					$client = $event['client'];
					break;
				}
			}
		}

		array_unshift(
			$events,
			array(
				'time'       => time(),
				'credential' => $credential,
				'method'     => substr( sanitize_text_field( $method ), 0, 60 ),
				'client'     => substr( sanitize_text_field( $client ), 0, 80 ),
			)
		);

		update_option( self::OPTION, array_slice( $events, 0, self::MAX_EVENTS ), false );
	}

	/**
	 * Count one request for a credential today. Only POST requests reach
	 * this (GET streams get a 405 first), so a working app adds one small
	 * write per request, like its audit log entries.
	 *
	 * @param string $credential Credential id.
	 */
	public static function count( string $credential ): void {
		$counts = get_option( self::COUNT_OPTION, array() );
		$counts = is_array( $counts ) ? $counts : array();
		$today  = gmdate( 'Ymd' );
		$row    = $counts[ $credential ] ?? array();
		if ( ( $row['day'] ?? '' ) !== $today ) {
			$row = array(
				'day'   => $today,
				'count' => 0,
			);
		}
		++$row['count'];
		$counts[ $credential ] = $row;
		// Keep the option small: drop credentials with no requests today.
		$counts = array_filter( $counts, static fn( $r ) => is_array( $r ) && ( $r['day'] ?? '' ) === $today );
		update_option( self::COUNT_OPTION, $counts, false );
	}

	/**
	 * Requests today for a credential.
	 *
	 * @param string $credential Credential id.
	 */
	public static function today( string $credential ): int {
		$counts = get_option( self::COUNT_OPTION, array() );
		$row    = is_array( $counts ) ? ( $counts[ $credential ] ?? array() ) : array();
		return ( $row['day'] ?? '' ) === gmdate( 'Ymd' ) ? (int) $row['count'] : 0;
	}

	/**
	 * Events, newest first, optionally only those after a time.
	 *
	 * @param int $since Unix time; 0 for all.
	 * @return array<int, array{time: int, credential: string, method: string, client: string}>
	 */
	public static function events( int $since = 0 ): array {
		$events = get_option( self::OPTION, array() );
		$events = is_array( $events ) ? $events : array();

		if ( $since > 0 ) {
			$events = array_values(
				array_filter(
					$events,
					static function ( $event ) use ( $since ) {
						return (int) $event['time'] >= $since;
					}
				)
			);
		}

		return $events;
	}
}
