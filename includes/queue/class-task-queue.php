<?php
/**
 * Async task queue wrapper.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Queue;

/**
 * Thin wrapper around Action Scheduler. Falls back to an immediate
 * synchronous run when Action Scheduler is not available (e.g. during
 * development without the bundled library).
 */
class Task_Queue {

	/**
	 * Whether Action Scheduler is available.
	 */
	private static ?bool $available = null;

	/**
	 * Enqueue a one-off task.
	 *
	 * @param string               $hook   Action hook.
	 * @param array<string, mixed> $args   Task arguments.
	 * @param int                  $delay  Delay in seconds.
	 * @return int Task id.
	 */
	public static function schedule( string $hook, array $args = array(), int $delay = 0 ): int {
		if ( self::is_available() ) {
			$timestamp = time() + $delay;

			return (int) as_schedule_single_action( $timestamp, $hook, $args );
		}

		// Fallback: run synchronously.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Generic task queue; callers pass their own prefixed hook names.
		do_action( $hook, $args );

		return 0;
	}

	/**
	 * Detect Action Scheduler.
	 */
	public static function is_available(): bool {
		if ( null === self::$available ) {
			self::$available = function_exists( 'as_schedule_single_action' );
		}

		return self::$available;
	}
}
