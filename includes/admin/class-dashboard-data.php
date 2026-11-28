<?php
/**
 * Numbers for the Dashboard.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Audit\Audit_Logger;
use SmartMCP\Mcp\Mcp_Keys;
use SmartMCP\OAuth\OAuth_Manager;
use SmartMCP\Services\Change_Tracker;
use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;
use SmartMCP\Tools\Tool_Registry;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gathers Dashboard numbers from the audit log, connections, tools and change history.
 */
final class Dashboard_Data {

	private const CACHE_KEY = 'smartmcp_dashboard_data';

	/**
	 * All Dashboard numbers, cached for five minutes.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return array_merge( $cached, self::live() );
		}
		$data = self::slow();
		set_transient( self::CACHE_KEY, $data, 5 * MINUTE_IN_SECONDS );
		return array_merge( $data, self::live() );
	}

	/**
	 * Whether an AI provider is chosen and has its key (or needs none).
	 */
	public static function provider_ready(): bool {
		return (bool) self::live()['provider']['ready'];
	}

	/**
	 * Drop the cache, for example after a setting changed.
	 */
	public static function flush(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Cheap values read on every load so switches show their real state.
	 *
	 * @return array<string, mixed>
	 */
	private static function live(): array {
		$settings = Settings::get_instance();
		$provider = (string) $settings->get( 'provider', '' );
		$labels   = Provider_Factory::available_providers();
		$keyless  = in_array( $provider, array( 'ollama', 'custom' ), true );
		$ready    = '' !== $provider && ( $keyless || Api_Key_Manager::get_instance()->has_key( $provider ) );

		return array(
			'mcp_on'      => 1 === (int) $settings->get( 'mcp_enabled', 1 ),
			'external_on' => 1 === (int) $settings->get( 'allow_external_mcp', 0 ),
			'pending'     => Settings_Page::pending_count(),
			'provider'    => array(
				'ready' => $ready,
				'label' => (string) ( $labels[ $provider ] ?? $provider ),
			),
		);
	}

	/**
	 * Values that need queries.
	 *
	 * @return array<string, mixed>
	 */
	private static function slow(): array {
		$now    = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Audit rows are stored in site local time.
		$fmt    = 'Y-m-d H:i:s';
		$logger = new Audit_Logger();
		$today  = $logger->window_stats( gmdate( $fmt, $now - DAY_IN_SECONDS ), gmdate( $fmt, $now + 60 ) );
		$prev   = $logger->window_stats( gmdate( $fmt, $now - 2 * DAY_IN_SECONDS ), gmdate( $fmt, $now - DAY_IN_SECONDS ) );

		return array(
			'calls'        => $today['calls'],
			'calls_prev'   => $prev['calls'],
			'success'      => self::rate( $today ),
			'success_prev' => self::rate( $prev ),
			'apps'         => self::apps(),
			'tools'        => self::tools(),
			'changes'      => self::changes(),
		);
	}

	/**
	 * Success rate in percent, or null with no calls.
	 *
	 * @param array{calls: int, failures: int} $stats Stats.
	 */
	private static function rate( array $stats ): ?int {
		return $stats['calls'] > 0 ? (int) round( 100 * ( $stats['calls'] - $stats['failures'] ) / $stats['calls'] ) : null;
	}

	/**
	 * Connected apps: API keys and browser sign-in connections.
	 *
	 * @return array<int, array{name: string, kind: string, detail: string}>
	 */
	private static function apps(): array {
		$apps = array();
		foreach ( Mcp_Keys::all() as $key ) {
			$apps[] = array(
				'name'   => (string) $key['name'],
				'kind'   => 'key',
				'detail' => $key['last_used'] > 0
					/* translators: %s: time ago, for example "3 minutes". */
					? sprintf( __( 'Last used %s ago', 'smarto-smart-mcp' ), human_time_diff( (int) $key['last_used'] ) )
					: __( 'Not used yet', 'smarto-smart-mcp' ),
			);
		}
		foreach ( ( new OAuth_Manager() )->connections() as $connection ) {
			$apps[] = array(
				'name'   => '' !== $connection['name'] ? (string) $connection['name'] : __( 'AI app', 'smarto-smart-mcp' ),
				'kind'   => 'oauth',
				/* translators: %s: user display name. */
				'detail' => '' !== $connection['user'] ? sprintf( __( 'Approved by %s', 'smarto-smart-mcp' ), $connection['user'] ) : '',
			);
		}
		return $apps;
	}

	/**
	 * Tools AI apps can use, by risk.
	 *
	 * @return array<string, int>
	 */
	private static function tools(): array {
		$registry = Tool_Registry::get_instance();
		$counts   = array(
			'on'       => 0,
			'low'      => 0,
			'medium'   => 0,
			'high'     => 0,
			'critical' => 0,
		);
		foreach ( $registry->all() as $tool ) {
			if ( $tool->is_internal() || ! $registry->is_available( $tool, 'external' ) ) {
				continue;
			}
			$risk = $tool->get_risk_level();
			if ( isset( $counts[ $risk ] ) ) {
				++$counts[ $risk ];
				++$counts['on'];
			}
		}
		$policy = (string) Settings::get_instance()->get( 'permission_policy', 'full_control' );
		$free   = $counts['low'];
		if ( 'full_control' === $policy || 'permissive' === $policy ) {
			$free += $counts['medium'] + $counts['high'] + ( Settings::get_instance()->get( 'allow_critical', 0 ) ? $counts['critical'] : 0 );
		} elseif ( 'standard' === $policy ) {
			$free += $counts['medium'];
		}
		$counts['ask_free'] = $free;
		return $counts;
	}

	/**
	 * Items the AI changed in the last 7 days, from the change history.
	 *
	 * @return array{items: int, sessions: int}
	 */
	private static function changes(): array {
		$since = time() - 7 * DAY_IN_SECONDS;
		$items = 0;
		$count = 0;
		foreach ( Change_Tracker::sessions( wp_get_current_user() ) as $session ) {
			$started = strtotime( (string) $session['started'] );
			if ( false === $started || $started < $since ) {
				continue;
			}
			++$count;
			$items += count( (array) $session['changed'] ) + count( (array) $session['created'] );
		}
		return array(
			'items'    => $items,
			'sessions' => $count,
		);
	}
}
