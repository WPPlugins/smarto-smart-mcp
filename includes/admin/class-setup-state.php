<?php
/**
 * Set up wizard state.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Mcp\Mcp_Keys;
use SmartMCP\OAuth\OAuth_Manager;
use SmartMCP\Settings\Api_Key_Manager;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the Set up wizard is finished, and whether a new AI app has
 * made its first call. The flag keeps its original name so older notices
 * and add-ons that read it keep working.
 */
final class Setup_State {

	public const DONE_OPTION      = 'smartmcp_onboarding_completed';
	public const CHECKED_OPTION   = 'smartmcp_setup_existing_checked';
	public const DISMISSED_META   = 'smartmcp_dismissed_first_call';
	public const SKIPPED_OPTION   = 'smartmcp_setup_skipped';
	public const MAX_LOOKBACK     = DAY_IN_SECONDS;
	public const FIRST_CALL_DAYS  = 3;

	/**
	 * Whether setup is finished.
	 */
	public static function is_done(): bool {
		return (bool) get_option( self::DONE_OPTION, 0 );
	}

	/**
	 * Mark setup as finished.
	 */
	public static function mark_done(): void {
		update_option( self::DONE_OPTION, 1, false );
		delete_option( self::SKIPPED_OPTION );
	}

	/**
	 * Remember that the wizard was left before the end, for the Dashboard card.
	 */
	public static function mark_skipped(): void {
		update_option( self::SKIPPED_OPTION, 1, false );
	}

	/**
	 * Whether the wizard was left before the end and setup is still not done.
	 */
	public static function was_skipped(): bool {
		return ! self::is_done() && (bool) get_option( self::SKIPPED_OPTION, 0 );
	}

	/**
	 * Sites that already have a key, a browser sign-in or an AI provider key
	 * count as set up. Runs once; it only ever turns the flag on.
	 */
	public static function maybe_mark_existing_site(): void {
		if ( get_option( self::CHECKED_OPTION, 0 ) ) {
			return;
		}
		update_option( self::CHECKED_OPTION, 1, false );

		if ( self::is_done() ) {
			return;
		}
		if ( self::has_connection() || self::has_provider_key() ) {
			update_option( self::DONE_OPTION, 1, false );
		}
	}

	/**
	 * Whether any API key or browser sign-in exists.
	 */
	private static function has_connection(): bool {
		if ( count( Mcp_Keys::all() ) > 0 ) {
			return true;
		}
		return count( ( new OAuth_Manager() )->connections() ) > 0;
	}

	/**
	 * Whether any AI provider has a saved key.
	 */
	private static function has_provider_key(): bool {
		$keys = Api_Key_Manager::get_instance();
		foreach ( array_keys( \SmartMCP\Ai\Provider_Factory::available_providers() ) as $id ) {
			if ( $keys->has_key( (string) $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The newest app that used a key or signed in after a time. Read only.
	 *
	 * @param int $since Unix time. Clamped to the last 24 hours.
	 * @return array{connected: bool, app: string, time: int}
	 */
	public static function first_call( int $since ): array {
		$since  = max( $since, time() - self::MAX_LOOKBACK );
		$newest = array(
			'time' => 0,
			'app'  => '',
		);

		foreach ( Mcp_Keys::all() as $key ) {
			$time = (int) $key['last_used'];
			if ( $time > $since && $time > $newest['time'] ) {
				$app    = '' !== (string) $key['client'] ? (string) $key['client'] : ( '' !== (string) $key['app'] ? (string) $key['app'] : (string) $key['name'] );
				$newest = array(
					'time' => $time,
					'app'  => $app,
				);
			}
		}

		foreach ( ( new OAuth_Manager() )->connections() as $connection ) {
			$time = (int) $connection['renewed'];
			if ( $time > $since && $time > $newest['time'] ) {
				$newest = array(
					'time' => $time,
					'app'  => (string) $connection['name'],
				);
			}
		}

		return array(
			'connected' => $newest['time'] > 0,
			'app'       => $newest['app'],
			'time'      => $newest['time'],
		);
	}

	/**
	 * The most recent new connection for the Dashboard card: a key used for the
	 * first time, or a browser sign-in, in the last few days and not dismissed.
	 *
	 * @return array{id: string, app: string, time: int}|null
	 */
	public static function recent_first_call(): ?array {
		$dismissed = get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
		$dismissed = is_array( $dismissed ) ? $dismissed : array();
		$cutoff    = time() - self::FIRST_CALL_DAYS * DAY_IN_SECONDS;
		$found     = null;

		foreach ( Mcp_Keys::all() as $key ) {
			$created = (int) $key['created'];
			$used    = (int) $key['last_used'];
			if ( $created < $cutoff || $used < $created ) {
				continue;
			}
			$id = 'key:' . $key['id'];
			if ( in_array( $id, $dismissed, true ) || ( $found && $found['time'] >= $used ) ) {
				continue;
			}
			$app   = '' !== (string) $key['client'] ? (string) $key['client'] : ( '' !== (string) $key['app'] ? (string) $key['app'] : (string) $key['name'] );
			$found = array(
				'id'   => $id,
				'app'  => $app,
				'time' => $used,
			);
		}

		foreach ( ( new OAuth_Manager() )->connections() as $connection ) {
			$time = (int) $connection['renewed'];
			$id   = (string) $connection['connection'];
			if ( $time < $cutoff || in_array( $id, $dismissed, true ) || ( $found && $found['time'] >= $time ) ) {
				continue;
			}
			$found = array(
				'id'   => $id,
				'app'  => (string) $connection['name'],
				'time' => $time,
			);
		}

		return $found;
	}

	/**
	 * Hide a first-call card for the current user.
	 *
	 * @param string $id Connection id from recent_first_call().
	 */
	public static function dismiss_first_call( string $id ): void {
		$dismissed   = get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
		$dismissed   = is_array( $dismissed ) ? $dismissed : array();
		$dismissed[] = $id;
		update_user_meta( get_current_user_id(), self::DISMISSED_META, array_slice( array_values( array_unique( $dismissed ) ), -50 ) );
	}
}
