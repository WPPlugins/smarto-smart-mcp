<?php
/**
 * Runs tools and marks when a tool is running.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every tool call goes through run(), so safety filters (for example the
 * Elementor sanitizer) can apply to AI writes only, never to edits a person
 * makes in the WordPress or Elementor editor.
 *
 * The filters only apply to the tools this plugin registers itself. Tools
 * added by extensions (such as Smart MCP Pro) keep their own behavior.
 */
final class Tool_Runner {

	/**
	 * Object ids of running tools, innermost last.
	 *
	 * @var int[]
	 */
	private static array $stack = array();

	/**
	 * Object ids of the tool instances registered by this plugin. Identity,
	 * not names, so an extension tool with the same name never counts.
	 *
	 * @var array<int, true>
	 */
	private static array $core = array();

	/**
	 * Remember which tool instances belong to this plugin.
	 *
	 * @param Tool_Interface[] $tools Tool instances.
	 */
	public static function mark_core( array $tools ): void {
		foreach ( $tools as $tool ) {
			self::$core[ spl_object_id( $tool ) ] = true;
		}
	}

	/**
	 * Whether a tool instance belongs to this plugin.
	 *
	 * @param Tool_Interface $tool Tool.
	 */
	public static function is_core( Tool_Interface $tool ): bool {
		return isset( self::$core[ spl_object_id( $tool ) ] );
	}

	/**
	 * Whether a Smart MCP tool is executing right now.
	 */
	public static function is_running(): bool {
		return (bool) self::$stack;
	}

	/**
	 * Whether one of this plugin's own tools is executing right now.
	 */
	public static function is_running_core(): bool {
		return self::$stack && isset( self::$core[ end( self::$stack ) ] );
	}

	/**
	 * Execute a tool.
	 *
	 * @param Tool_Interface       $tool      Tool.
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Acting user.
	 * @return array<string, mixed>
	 */
	public static function run( Tool_Interface $tool, array $arguments, WP_User $user ): array {
		self::$stack[] = spl_object_id( $tool );
		try {
			return $tool->execute( $arguments, $user );
		} finally {
			array_pop( self::$stack );
		}
	}
}
