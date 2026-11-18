<?php
/**
 * Notice when an AI app still holds an old tool list.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\Tools\Tool_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI apps load the tool list once and keep it, so after an update or a Pro
 * feature switch they can miss new tools. This remembers which list each
 * credential loaded last. When it no longer matches, tool results carry a
 * short note asking the AI to have the user reconnect, and the Connect page
 * shows the same reminder.
 */
class Mcp_Tool_Sync {

	private const OPTION = 'smartmcp_mcp_tool_lists';

	private const MAX_CREDENTIALS = 30;

	/**
	 * Lists loaded longer ago than this do not count as a connected app.
	 */
	private const ACTIVE_FOR = 30 * DAY_IN_SECONDS;

	/**
	 * Current fingerprint, computed once per request.
	 *
	 * @var string|null
	 */
	private static ?string $current = null;

	/**
	 * Note which tool list a credential just loaded.
	 *
	 * @param string $credential Credential id.
	 */
	public static function listed( string $credential ): void {
		$lists = self::lists();
		$now   = self::current();
		if ( isset( $lists[ $credential ] ) && $lists[ $credential ]['list'] === $now && time() - $lists[ $credential ]['time'] < DAY_IN_SECONDS ) {
			return;
		}

		unset( $lists[ $credential ] );
		$lists = array( $credential => array( 'list' => $now, 'time' => time() ) ) + $lists;
		update_option( self::OPTION, array_slice( $lists, 0, self::MAX_CREDENTIALS, true ), false );
	}

	/**
	 * Whether a credential loaded the tool list before it last changed.
	 *
	 * @param string $credential Credential id.
	 */
	public static function is_stale( string $credential ): bool {
		$lists = self::lists();
		return isset( $lists[ $credential ] ) && $lists[ $credential ]['list'] !== self::current();
	}

	/**
	 * Whether any app used in the last 30 days still holds an old list.
	 */
	public static function any_stale(): bool {
		foreach ( self::lists() as $entry ) {
			if ( time() - $entry['time'] < self::ACTIVE_FOR && $entry['list'] !== self::current() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Text added to tool results for an app with an old list.
	 */
	public static function stale_note(): string {
		return __( 'Note for the assistant: Smart MCP on this site was updated or its tool settings changed after this app loaded its tool list, so some tools may be missing or out of date here. Tell the user in one short sentence: to see every tool, reconnect Smart MCP in this app (or reopen the app) and start a new chat. Say it only once per chat.', 'smarto-smart-mcp' );
	}

	/**
	 * Fingerprint of the current external tool list.
	 */
	private static function current(): string {
		if ( null === self::$current ) {
			self::$current = Tool_Registry::get_instance()->external_fingerprint();
		}
		return self::$current;
	}

	/**
	 * Stored lists, newest first.
	 *
	 * @return array<string, array{list: string, time: int}>
	 */
	private static function lists(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $credential => $entry ) {
			if ( is_array( $entry ) && isset( $entry['list'], $entry['time'] ) ) {
				$out[ (string) $credential ] = array(
					'list' => (string) $entry['list'],
					'time' => (int) $entry['time'],
				);
			}
		}
		return $out;
	}
}
