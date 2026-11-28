<?php
/**
 * Per-tool choices for each channel: on or off, and ask first.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Permissions;

use SmartMCP\Tools\Tool_Interface;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the Tools page choices. An empty option means "behave as before":
 * every tool on, and the permission policy decides when to ask.
 */
final class Tool_Policy {

	public const OPTION     = 'smartmcp_tool_policy';
	public const CHANNELS   = array( 'external', 'chat', 'telegram' );
	public const HOLD_MODES = array( 'risky', 'all', 'none' );

	/**
	 * Request cache of the option.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $state = null;

	/**
	 * True while this class saves the option itself.
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * Hook the guard that keeps running tools from changing the choices.
	 */
	public static function register(): void {
		add_filter( 'pre_update_option_' . self::OPTION, array( self::class, 'guard_update' ), 10, 2 );
	}

	/**
	 * While a Smart MCP tool runs, keep the saved choices: the AI must not change
	 * which tools it may use. This class's own writes (such as recording new tools) pass.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Saved value.
	 * @return mixed
	 */
	public static function guard_update( $value, $old_value ) {
		if ( ! self::$writing && \SmartMCP\Tools\Tool_Runner::is_running() ) {
			return $old_value;
		}
		return $value;
	}

	/**
	 * Normalized state.
	 *
	 * @return array{choices: array<string, array<string, array<string, bool>>>, hold: string, known: array<string, int>, held: array<string, int>, versions: array{free: string, pro: string}}
	 */
	public static function state(): array {
		if ( null !== self::$state ) {
			return self::$state;
		}
		self::$state = self::normalize( get_option( self::OPTION, array() ) );
		return self::$state;
	}

	/**
	 * Normalize a saved option value.
	 *
	 * @param mixed $raw Saved value.
	 * @return array{choices: array<string, array<string, array<string, bool>>>, hold: string, known: array<string, int>, held: array<string, int>, versions: array{free: string, pro: string}}
	 */
	private static function normalize( $raw ): array {
		$raw     = is_array( $raw ) ? $raw : array();
		$choices = array();
		foreach ( self::CHANNELS as $channel ) {
			$choices[ $channel ] = isset( $raw['choices'][ $channel ] ) && is_array( $raw['choices'][ $channel ] ) ? $raw['choices'][ $channel ] : array();
		}
		return array(
			'choices' => $choices,
			'hold'    => in_array( $raw['hold'] ?? '', self::HOLD_MODES, true ) ? (string) $raw['hold'] : 'none',
			'known'   => isset( $raw['known'] ) && is_array( $raw['known'] ) ? $raw['known'] : array(),
			'held'    => isset( $raw['held'] ) && is_array( $raw['held'] ) ? $raw['held'] : array(),
			'versions' => array(
				'free' => isset( $raw['versions']['free'] ) ? (string) $raw['versions']['free'] : '',
				'pro'  => isset( $raw['versions']['pro'] ) ? (string) $raw['versions']['pro'] : '',
			),
		);
	}

	/**
	 * Save the state and drop the request cache.
	 *
	 * @param array<string, mixed> $state State.
	 */
	private static function write( array $state ): bool {
		self::$state   = null;
		self::$writing = true;
		try {
			update_option( self::OPTION, $state, true );
		} finally {
			self::$writing = false;
		}
		\SmartMCP\Admin\Dashboard_Data::flush();
		return true;
	}

	/**
	 * Saved choice for a tool in a channel.
	 *
	 * @param string $channel Channel.
	 * @param string $tool    Tool name.
	 * @return array{on: ?bool, ask: ?bool}
	 */
	public static function choice( string $channel, string $tool ): array {
		$row = self::state()['choices'][ $channel ][ $tool ] ?? array();
		return array(
			'on'  => isset( $row['on'] ) ? (bool) $row['on'] : null,
			'ask' => isset( $row['ask'] ) ? (bool) $row['ask'] : null,
		);
	}

	/**
	 * Whether a tool is switched off in a channel.
	 *
	 * @param string $channel Channel.
	 * @param string $tool    Tool name.
	 */
	public static function is_off( string $channel, string $tool ): bool {
		$on = self::choice( $channel, $tool )['on'];
		if ( null !== $on ) {
			return ! $on;
		}
		return self::is_held( $tool );
	}

	/**
	 * Ask-first choice, or null to follow the permission policy.
	 *
	 * @param string $channel Channel.
	 * @param string $tool    Tool name.
	 */
	public static function ask( string $channel, string $tool ): ?bool {
		return self::choice( $channel, $tool )['ask'];
	}

	/**
	 * Whether an update added this tool and it waits for review.
	 *
	 * @param string $tool Tool name.
	 */
	public static function is_held( string $tool ): bool {
		return ! empty( self::state()['held'][ $tool ] );
	}

	/**
	 * Number of tools waiting for review that are registered now. A held tool
	 * whose plugin was removed does not count.
	 *
	 * @param array<string, mixed>|null $tools Registered tools keyed by name; the registry when null.
	 */
	public static function held_count( ?array $tools = null ): int {
		$tools = $tools ?? \SmartMCP\Tools\Tool_Registry::get_instance()->all();
		return count( array_intersect_key( self::state()['held'], $tools ) );
	}

	/**
	 * Save choices for one channel.
	 *
	 * @param string                              $channel Channel.
	 * @param array<string, array<string, mixed>> $choices Tool => {on?, ask?}; null removes.
	 */
	public static function save_choices( string $channel, array $choices ): bool {
		if ( ! in_array( $channel, self::CHANNELS, true ) ) {
			return false;
		}
		return self::write( self::apply_choices( self::state(), $channel, $choices ) );
	}

	/**
	 * Apply choices for one channel to a state, without saving.
	 *
	 * A held tool is reviewed per channel: only switching it on releases the hold,
	 * and every other channel without its own on or off choice gets "off", so the
	 * tool stays off there until it is reviewed there too. Ask first alone, or
	 * switching it off, keeps the hold.
	 *
	 * @param array<string, mixed>                $state   State from state().
	 * @param string                              $channel Channel.
	 * @param array<string, array<string, mixed>> $choices Tool => {on?, ask?}; null removes.
	 * @return array<string, mixed>
	 */
	public static function apply_choices( array $state, string $channel, array $choices ): array {
		if ( ! in_array( $channel, self::CHANNELS, true ) ) {
			return $state;
		}
		foreach ( $choices as $tool => $row ) {
			$tool = sanitize_key( (string) $tool );
			if ( '' === $tool || ! is_array( $row ) ) {
				continue;
			}
			foreach ( array( 'on', 'ask' ) as $key ) {
				if ( ! array_key_exists( $key, $row ) ) {
					continue;
				}
				if ( null === $row[ $key ] ) {
					unset( $state['choices'][ $channel ][ $tool ][ $key ] );
				} else {
					$state['choices'][ $channel ][ $tool ][ $key ] = (bool) $row[ $key ];
				}
			}
			if ( empty( $state['choices'][ $channel ][ $tool ] ) ) {
				unset( $state['choices'][ $channel ][ $tool ] );
			}
			if ( empty( $state['held'][ $tool ] ) || ! array_key_exists( 'on', $row ) || true !== $row['on'] ) {
				continue;
			}
			unset( $state['held'][ $tool ] );
			foreach ( self::CHANNELS as $other ) {
				if ( $other !== $channel && ! isset( $state['choices'][ $other ][ $tool ]['on'] ) ) {
					$state['choices'][ $other ][ $tool ]['on'] = false;
				}
			}
		}
		return $state;
	}

	/**
	 * Remove every choice for one channel.
	 *
	 * @param string $channel Channel.
	 */
	public static function reset_channel( string $channel ): bool {
		if ( ! in_array( $channel, self::CHANNELS, true ) ) {
			return false;
		}
		$state                        = self::state();
		$state['choices'][ $channel ] = array();
		return self::write( $state );
	}

	/**
	 * Remove the ask-first choices of one channel, so the policy decides again.
	 *
	 * @param string $channel Channel.
	 */
	public static function clear_ask( string $channel ): bool {
		if ( ! in_array( $channel, self::CHANNELS, true ) ) {
			return false;
		}
		$state = self::state();
		foreach ( $state['choices'][ $channel ] as $tool => $row ) {
			unset( $row['ask'] );
			if ( $row ) {
				$state['choices'][ $channel ][ $tool ] = $row;
			} else {
				unset( $state['choices'][ $channel ][ $tool ] );
			}
		}
		return self::write( $state );
	}

	/**
	 * What happens to tools that an update adds.
	 */
	public static function hold(): string {
		return self::state()['hold'];
	}

	/**
	 * Set the hold mode.
	 *
	 * @param string $mode risky, all or none.
	 */
	public static function set_hold( string $mode ): bool {
		if ( ! in_array( $mode, self::HOLD_MODES, true ) ) {
			return false;
		}
		$state         = self::state();
		$state['hold'] = $mode;
		return self::write( $state );
	}

	/**
	 * Record the current tools. The first time, every tool is simply known.
	 * Later, tools a plugin update adds are held by the hold mode until reviewed.
	 *
	 * @param array<string, string> $tools Tool name => risk level.
	 */
	public static function sync( array $tools ): void {
		$state = self::state();
		if ( ! array_diff_key( $tools, $state['known'] ) && self::versions_now( $state ) === $state['versions'] ) {
			return;
		}

		// Work on the saved value, not the request cache, so a Tools page save
		// made a moment ago is kept.
		$state = self::fresh();
		$new   = array_diff_key( $tools, $state['known'] );
		$now   = self::versions_now( $state );
		if ( ! $new && $now === $state['versions'] ) {
			self::$state = $state;
			return;
		}
		$first   = empty( $state['known'] );
		$updated = ( '' !== $state['versions']['free'] && $state['versions']['free'] !== $now['free'] )
			|| ( '' !== $state['versions']['pro'] && $state['versions']['pro'] !== $now['pro'] );
		foreach ( $new as $tool => $risk ) {
			$state['known'][ $tool ] = 1;
			if ( $first || ! $updated ) {
				continue;
			}
			$risky = in_array( $risk, array( Tool_Interface::RISK_HIGH, Tool_Interface::RISK_CRITICAL ), true );
			if ( 'all' === $state['hold'] || ( 'risky' === $state['hold'] && $risky ) ) {
				$state['held'][ $tool ] = 1;
			}
		}
		$state['versions'] = $now;
		self::write( $state );
	}

	/**
	 * Plugin versions now. While Smart MCP Pro is inactive the last known Pro
	 * version is kept, so turning it off and on again is not seen as an update.
	 *
	 * @param array<string, mixed> $state State.
	 * @return array{free: string, pro: string}
	 */
	private static function versions_now( array $state ): array {
		return array(
			'free' => defined( 'SMART_MCP_VERSION' ) ? (string) SMART_MCP_VERSION : '',
			'pro'  => defined( 'SMART_MCP_PRO_VERSION' ) ? (string) SMART_MCP_PRO_VERSION : (string) $state['versions']['pro'],
		);
	}

	/**
	 * The option as saved in the database right now, past any cache.
	 *
	 * @return array<string, mixed>
	 */
	private static function fresh(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must bypass the option cache to see a save from another request.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION ) );
		return self::normalize( null === $raw ? array() : maybe_unserialize( $raw ) );
	}

	/**
	 * Area a tool belongs to, for grouping on the Tools page.
	 *
	 * @param string $tool Tool name.
	 * @return array{key: string, label: string}
	 */
	public static function area( string $tool ): array {
		$map = array(
			'cache'        => array( 'performance', __( 'Speed and cache', 'smarto-smart-mcp' ) ),
			'post_'        => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'content_'     => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'block_'       => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'revision_'    => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'meta_'        => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'safe_edit'    => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'internal_'    => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'media_'       => array( 'media', __( 'Media', 'smarto-smart-mcp' ) ),
			'image_'       => array( 'media', __( 'Media', 'smarto-smart-mcp' ) ),
			'upload_'      => array( 'media', __( 'Media', 'smarto-smart-mcp' ) ),
			'elementor_'   => array( 'elementor', __( 'Elementor', 'smarto-smart-mcp' ) ),
			'woocommerce_' => array( 'store', __( 'WooCommerce', 'smarto-smart-mcp' ) ),
			'comment_'     => array( 'comments', __( 'Comments', 'smarto-smart-mcp' ) ),
			'menu_'        => array( 'menus', __( 'Menus and widgets', 'smarto-smart-mcp' ) ),
			'widget_'      => array( 'menus', __( 'Menus and widgets', 'smarto-smart-mcp' ) ),
			'taxonomy_'    => array( 'terms', __( 'Categories and tags', 'smarto-smart-mcp' ) ),
			'site_editor_' => array( 'themes', __( 'Themes and site editor', 'smarto-smart-mcp' ) ),
			'theme_'       => array( 'themes', __( 'Themes and site editor', 'smarto-smart-mcp' ) ),
			'plugin_'      => array( 'plugins', __( 'Plugins', 'smarto-smart-mcp' ) ),
			'updates_'     => array( 'plugins', __( 'Plugins', 'smarto-smart-mcp' ) ),
			'user_'        => array( 'users', __( 'Users', 'smarto-smart-mcp' ) ),
			'site_'        => array( 'site', __( 'Site and settings', 'smarto-smart-mcp' ) ),
			'settings_'    => array( 'site', __( 'Site and settings', 'smarto-smart-mcp' ) ),
			'agent_'       => array( 'site', __( 'Site and settings', 'smarto-smart-mcp' ) ),
			'undo_'        => array( 'history', __( 'Undo', 'smarto-smart-mcp' ) ),
			'design_cleanup' => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'custom_fields' => array( 'content', __( 'Posts and pages', 'smarto-smart-mcp' ) ),
			'divi_' => array( 'divi', __( 'Divi', 'smarto-smart-mcp' ) ),
			'file_' => array( 'files', __( 'Files', 'smarto-smart-mcp' ) ),
			'list_directory' => array( 'files', __( 'Files', 'smarto-smart-mcp' ) ),
			'malware_' => array( 'security', __( 'Security', 'smarto-smart-mcp' ) ),
			'security_' => array( 'security', __( 'Security', 'smarto-smart-mcp' ) ),
			'db_' => array( 'database', __( 'Database', 'smarto-smart-mcp' ) ),
			'search_replace' => array( 'database', __( 'Database', 'smarto-smart-mcp' ) ),
			'execute_php' => array( 'code', __( 'Code and server', 'smarto-smart-mcp' ) ),
			'php_eval' => array( 'code', __( 'Code and server', 'smarto-smart-mcp' ) ),
			'wp_cli' => array( 'code', __( 'Code and server', 'smarto-smart-mcp' ) ),
			'code_snippets' => array( 'code', __( 'Code and server', 'smarto-smart-mcp' ) ),
			'rest_api' => array( 'code', __( 'Code and server', 'smarto-smart-mcp' ) ),
			'error_log_' => array( 'code', __( 'Code and server', 'smarto-smart-mcp' ) ),
			'seo_' => array( 'seo', __( 'SEO', 'smarto-smart-mcp' ) ),
			'redirect_' => array( 'seo', __( 'SEO', 'smarto-smart-mcp' ) ),
			'forms' => array( 'marketing', __( 'Marketing, forms and community', 'smarto-smart-mcp' ) ),
			'contact_form_7' => array( 'marketing', __( 'Marketing, forms and community', 'smarto-smart-mcp' ) ),
			'wpforms' => array( 'marketing', __( 'Marketing, forms and community', 'smarto-smart-mcp' ) ),
			'skill_' => array( 'skills', __( 'Skills', 'smarto-smart-mcp' ) ),
			'role_' => array( 'users', __( 'Users', 'smarto-smart-mcp' ) ),
			'admin_access_' => array( 'users', __( 'Users', 'smarto-smart-mcp' ) ),
			'core_update' => array( 'site', __( 'Site and settings', 'smarto-smart-mcp' ) ),
			'maintenance_mode' => array( 'site', __( 'Site and settings', 'smarto-smart-mcp' ) ),
			'option_manage' => array( 'site', __( 'Site and settings', 'smarto-smart-mcp' ) ),
			'custom_html_elements' => array( 'site', __( 'Site and settings', 'smarto-smart-mcp' ) ),
			'abilities' => array( 'abilities', __( 'Other plugins', 'smarto-smart-mcp' ) ),
			'ability_' => array( 'abilities', __( 'Other plugins', 'smarto-smart-mcp' ) ),
		);
		$area = array( 'other', __( 'Other', 'smarto-smart-mcp' ) );
		foreach ( $map as $prefix => $value ) {
			if ( 0 === strpos( $tool, $prefix ) ) {
				$area = $value;
				break;
			}
		}

		/**
		 * Filters the Tools page area of a tool, for add-ons with their own tools.
		 *
		 * @param array{key: string, label: string} $area Area.
		 * @param string                             $tool Tool name.
		 */
		$filtered = apply_filters(
			'smartmcp_tool_area',
			array(
				'key'   => $area[0],
				'label' => $area[1],
			),
			$tool
		);
		$filtered = is_array( $filtered ) ? $filtered : array();
		$key      = sanitize_key( (string) ( $filtered['key'] ?? '' ) );
		$label    = sanitize_text_field( (string) ( $filtered['label'] ?? '' ) );
		if ( '' === $key || '' === $label ) {
			return array(
				'key'   => 'other',
				'label' => __( 'Other', 'smarto-smart-mcp' ),
			);
		}
		return array(
			'key'   => $key,
			'label' => $label,
		);
	}
}
