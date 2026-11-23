<?php
/**
 * Tells the AI why a tool call failed and whether trying again can help.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds an error_info block to a failed tool result, so the AI stops repeating
 * calls that cannot succeed and tells the user what to do instead. The cause
 * is read from the error text; a tool that knows better can set it itself.
 */
final class Error_Info {

	public const PERMISSION    = 'permission';
	public const NOT_FOUND     = 'not_found';
	public const INVALID_INPUT = 'invalid_input';
	public const CONFLICT      = 'conflict';
	public const TEMPORARY     = 'temporary';
	public const UNKNOWN       = 'unknown';

	/**
	 * Add error_info to a failed result. A result that already has it, or that did not fail, is returned as it is.
	 *
	 * @param array<string, mixed> $result Tool result.
	 * @param WP_User              $user   Acting user.
	 * @return array<string, mixed>
	 */
	public static function add( array $result, WP_User $user ): array {
		if ( ! empty( $result['success'] ) || isset( $result['error_info'] ) || empty( $result['error'] ) || ! is_string( $result['error'] ) ) {
			return $result;
		}

		$cause = self::cause( $result['error'] );

		$result['error_info'] = array(
			'cause'           => $cause,
			'same_call_works' => self::TEMPORARY === $cause ? true : ( self::UNKNOWN === $cause ? null : false ),
			'user_is_admin'   => user_can( $user, 'manage_options' ),
			'next_step'       => self::next_step( $cause, user_can( $user, 'manage_options' ) ),
		);
		return $result;
	}

	/**
	 * Sort an error message into a cause.
	 *
	 * @param string $message Error text.
	 */
	public static function cause( string $message ): string {
		$text = strtolower( $message );
		$map  = array(
			self::PERMISSION    => array( 'permission', 'not allowed', 'capability', 'turned off', 'is off', 'disabled', 'not available to', 'only an administrator', 'requires approval', 'needs approval', 'not have access', 'forbidden' ),
			self::TEMPORARY     => array( 'timed out', 'timeout', 'try again', 'temporarily', 'rate limit', 'too many requests', 'could not connect', 'connection failed', 'locked by another' ),
			self::CONFLICT      => array( 'changed since', 'open in an editor', 'open in the editor', 'already exists', 'modified since', 'does not match', 'is not the one' ),
			self::NOT_FOUND     => array( 'not found', 'does not exist', 'no such', 'no post', 'no page', 'no product', 'no user', 'could not find', 'unknown tool', 'unknown action' ),
			self::INVALID_INPUT => array( 'required', 'provide ', 'invalid', 'must be', 'missing', 'not supported', 'unsupported', 'expected', 'cannot be empty', 'is not a valid' ),
		);
		foreach ( $map as $cause => $needles ) {
			foreach ( $needles as $needle ) {
				if ( false !== strpos( $text, $needle ) ) {
					return $cause;
				}
			}
		}
		return self::UNKNOWN;
	}

	/**
	 * One sentence for the AI on what to do next.
	 *
	 * @param string $cause    Cause.
	 * @param bool   $is_admin Whether the acting user is an administrator.
	 */
	private static function next_step( string $cause, bool $is_admin ): string {
		switch ( $cause ) {
			case self::PERMISSION:
				return $is_admin
					? __( 'Do not retry this call. Tell the user what is blocked and that they can change it in the Smart MCP settings.', 'smarto-smart-mcp' )
					: __( 'Do not retry this call. The account the AI uses cannot do this. Tell the user an administrator has to do it or change that account.', 'smarto-smart-mcp' );
			case self::NOT_FOUND:
				return __( 'Do not repeat the same call. Look the item up again, or tell the user it was not found.', 'smarto-smart-mcp' );
			case self::INVALID_INPUT:
				return __( 'Do not repeat the same call. Fix the arguments as the message says, or ask the user for what is missing.', 'smarto-smart-mcp' );
			case self::CONFLICT:
				return __( 'Do not repeat the same call. Read the current state first, then decide, or ask the user.', 'smarto-smart-mcp' );
			case self::TEMPORARY:
				return __( 'The same call may work if you try once more after a short wait. If it fails again, tell the user.', 'smarto-smart-mcp' );
		}
		return __( 'Do not repeat the same call more than once. If the next try fails, tell the user what the error said.', 'smarto-smart-mcp' );
	}
}
