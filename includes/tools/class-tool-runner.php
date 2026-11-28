<?php
/**
 * Runs tools and marks when a tool is running.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Integrations\Cache_Integrations;
use SmartMCP\Services\Change_Tracker;
use SmartMCP\Services\Draft_Mode;
use SmartMCP\Services\Elementor_Props;
use SmartMCP\Services\Error_Info;
use SmartMCP\Services\Page_Checker;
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
		$track = ! self::$stack && Tool_Interface::RISK_LOW !== $tool->get_risk_level() && 'undo_changes' !== $tool->get_name();
		if ( $track ) {
			Change_Tracker::start( $user, $tool->get_name() );
		}

		if ( ! self::$stack ) {
			Content_Access::take_removed();
			Draft_Mode::take_held();
		}
		self::$stack[] = spl_object_id( $tool );
		$touched       = array();
		try {
			$result = $tool->execute( $arguments, $user );
		} finally {
			array_pop( self::$stack );
			if ( $track ) {
				$touched = Change_Tracker::finish();
			}
		}

		$warnings = self::$stack ? array() : Elementor_Props::take_warnings();
		if ( $warnings ) {
			$result['style_warnings'] = array_slice( $warnings, 0, 15 );
		}

		$held = self::$stack ? array() : Draft_Mode::take_held();
		if ( $held && ! empty( $result['success'] ) ) {
			Draft_Mode::mark( $held );
			$result['saved_as_draft']      = $held;
			$result['saved_as_draft_note'] = __( 'Draft mode is on in Smart MCP settings: these items were saved as drafts and are NOT published. A person reviews and publishes them. Tell the user, give the edit links, and do not try to publish them again.', 'smarto-smart-mcp' );
		}

		$removed = self::$stack ? array() : Content_Access::take_removed();
		if ( $removed ) {
			Content_Access::remember_removed( $removed );
		}
		if ( $removed && ! empty( $result['success'] ) ) {
			$result['html_removed']      = $removed;
			$result['html_removed_note'] = sprintf(
				/* translators: %s: HTML tag names. */
				__( 'These HTML tags were removed because they are not allowed in post content, so they are NOT on the page: %s. Tell the user.', 'smarto-smart-mcp' ),
				implode( ', ', array_map( static fn( $tag ) => '<' . $tag . '>', $removed ) )
			);
			/**
			 * Extra advice for the AI when HTML tags were removed, such as where an add-on lets the site allow them.
			 *
			 * @param string   $hint    Default ''.
			 * @param string[] $removed Removed tag names.
			 */
			$hint = (string) apply_filters( 'smartmcp_html_removed_hint', '', $removed );
			if ( '' !== $hint ) {
				$result['html_removed_note'] .= ' ' . $hint;
			}
		}

		$skipped = self::$stack ? array() : self::unsupported_fields( $tool, $arguments );
		if ( $skipped ) {
			$result['not_applied']      = $skipped;
			$result['not_applied_note'] = sprintf(
				/* translators: %s: field names. */
				__( 'These fields are not supported by this tool or had an invalid value, so they were NOT changed: %s. Do not tell the user they were changed; use a tool that supports them or say it could not be done.', 'smarto-smart-mcp' ),
				implode( ', ', $skipped )
			);
		}

		$result = $touched && ! empty( $result['success'] ) ? self::after_change( $result, $touched ) : $result;

		return self::$stack ? $result : Error_Info::add( $result, $user );
	}

	/**
	 * Top-level arguments the tool's schema does not know, or whose value is not one of its allowed values.
	 *
	 * @param Tool_Interface       $tool      Tool.
	 * @param array<string, mixed> $arguments Arguments.
	 * @return string[]
	 */
	private static function unsupported_fields( Tool_Interface $tool, array $arguments ): array {
		$schema = $tool->get_parameters();
		$props  = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
		if ( ! $props || ! empty( $schema['additionalProperties'] ) ) {
			return array();
		}

		$skipped = array();
		foreach ( $arguments as $key => $value ) {
			if ( ! isset( $props[ $key ] ) ) {
				$skipped[] = (string) $key;
			} elseif ( isset( $props[ $key ]['enum'] ) && is_scalar( $value ) && ! in_array( $value, $props[ $key ]['enum'], false ) ) { // phpcs:ignore WordPress.PHP.StrictInArray.FoundNonStrictFalse -- Models send numbers as strings.
				$skipped[] = $key . '=' . $value;
			}
		}
		return $skipped;
	}

	/**
	 * Tell the AI about problems on the pages it just changed, and when a page
	 * is open in an editor, so it can fix them before replying.
	 *
	 * @param array<string, mixed> $result  Tool result.
	 * @param int[]                $touched Changed post ids.
	 * @return array<string, mixed>
	 */
	private static function after_change( array $result, array $touched ): array {
		$checker = new Page_Checker();
		$checks  = array();
		$open    = array();

		foreach ( $touched as $post_id ) {
			$type = get_post_type( $post_id );
			if ( ! $type || ! in_array( $type, array( 'page', 'post', 'elementor_library', 'product' ), true ) ) {
				continue;
			}
			if ( Change_Tracker::open_in_editor( $post_id ) ) {
				$open[] = $post_id;
			}
			if ( count( $checks ) < 2 ) {
				$issues = $checker->serious( $post_id );
				if ( $issues ) {
					$checks[] = array(
						'post_id' => $post_id,
						'issues'  => $issues,
					);
				}
			}
		}

		if ( $checks ) {
			$result['self_check'] = array(
				'pages' => $checks,
				'note'  => __( 'Automatic check of the changed page. Fix issues your change caused before you reply, and mention any others briefly. content_check gives the full list.', 'smarto-smart-mcp' ),
			);
		}
		// Visitors see the change at once: page builders save to post meta, which cache plugins do not watch.
		$cleared = class_exists( Cache_Integrations::class ) ? Cache_Integrations::clear_posts( $touched ) : array();
		if ( $cleared ) {
			/* translators: %s: cache plugin names. */
			$result['cache_cleared'] = sprintf( __( 'The page cache of the changed pages was cleared (%s).', 'smarto-smart-mcp' ), implode( ', ', $cleared ) );
		}
		if ( $open ) {
			$result['editor_open'] = sprintf(
				/* translators: %s: post ids. */
				__( 'Page %s is open in an editor right now. Tell the user to reload the editor before saving there, or the editor will overwrite this change.', 'smarto-smart-mcp' ),
				implode( ', ', array_map( static fn( $id ) => '#' . $id, $open ) )
			);
		}

		return $result;
	}
}
