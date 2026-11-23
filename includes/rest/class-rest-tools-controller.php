<?php
/**
 * REST endpoints for the Tools page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Permissions\Tool_Policy;
use SmartMCP\Settings\Settings;
use SmartMCP\Tools\Tool_Interface;
use SmartMCP\Tools\Tool_Registry;
use SmartMCP\Tools\Tool_Runner;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * List tools with their choices and save changes, per channel.
 */
class Rest_Tools_Controller extends Rest_Base {

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$admin = array( $this, 'permission_callback' );
		$this->register_route(
			'/tools',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_tools' ),
				'permission_callback' => $admin,
			)
		);
		foreach ( array( 'choices', 'preset', 'critical', 'hold', 'reset', 'extension' ) as $action ) {
			$this->register_route(
				'/tools/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_' . $action ),
					'permission_callback' => array( $this, 'write_permission' ),
				)
			);
		}
	}

	/**
	 * Saving needs manage_options, and no Smart MCP tool may be running: the AI
	 * must not change which tools it may use.
	 *
	 * @return true|WP_Error
	 */
	public function write_permission(): bool|WP_Error {
		if ( Tool_Runner::is_running() ) {
			return new WP_Error(
				'smartmcp_tools_locked',
				__( 'Tool choices cannot be changed while a Smart MCP tool is running. Change them on Smart MCP > Tools.', 'smarto-smart-mcp' ),
				array( 'status' => 403 )
			);
		}
		return $this->permission_callback();
	}

	/**
	 * Channel from a request, external by default.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function channel( WP_REST_Request $request ): string {
		$channel = sanitize_key( (string) $request->get_param( 'channel' ) );
		return in_array( $channel, Tool_Policy::CHANNELS, true ) ? $channel : 'external';
	}

	/**
	 * Tools and choices for a channel.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function list_tools( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( $this->payload( $this->channel( $request ) ) );
	}

	/**
	 * Save per-tool choices.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_choices( WP_REST_Request $request ): WP_REST_Response {
		$channel = $this->channel( $request );
		$choices = $request->get_param( 'choices' );
		if ( ! is_array( $choices ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Nothing to save.', 'smarto-smart-mcp' ) ), 400 );
		}
		$known = Tool_Registry::get_instance()->all();
		$clean = array();
		foreach ( $choices as $tool => $row ) {
			$tool = sanitize_key( (string) $tool );
			if ( ! isset( $known[ $tool ] ) || $known[ $tool ]->is_internal() || ! is_array( $row ) ) {
				continue;
			}
			foreach ( array( 'on', 'ask' ) as $key ) {
				if ( array_key_exists( $key, $row ) ) {
					$clean[ $tool ][ $key ] = null === $row[ $key ] ? null : rest_sanitize_boolean( $row[ $key ] );
				}
			}
		}
		Tool_Policy::save_choices( $channel, $clean );
		return new WP_REST_Response( $this->payload( $channel ) );
	}

	/**
	 * Apply a preset: save the policy and let it decide again for every tool.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_preset( WP_REST_Request $request ): WP_REST_Response {
		$channel = $this->channel( $request );
		$policy  = sanitize_key( (string) $request->get_param( 'policy' ) );
		$allowed = array( 'full_control', 'standard', 'strict' );
		if ( 'telegram' === $channel ) {
			$allowed[] = '';
		}
		if ( ! in_array( $policy, $allowed, true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Unknown preset.', 'smarto-smart-mcp' ) ), 400 );
		}
		Settings::get_instance()->update_from_array( array( 'telegram' === $channel ? 'telegram_permission_policy' : 'permission_policy' => $policy ) );
		Tool_Policy::clear_ask( $channel );
		return new WP_REST_Response( $this->payload( $channel ) );
	}

	/**
	 * Allow or block critical tools for a channel.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_critical( WP_REST_Request $request ): WP_REST_Response {
		$channel = $this->channel( $request );
		$on      = rest_sanitize_boolean( $request->get_param( 'on' ) ) ? 1 : 0;
		Settings::get_instance()->update_from_array( array( 'telegram' === $channel ? 'telegram_allow_critical' : 'allow_critical' => $on ) );
		return new WP_REST_Response( $this->payload( $channel ) );
	}

	/**
	 * Save the hold mode for tools that updates add.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_hold( WP_REST_Request $request ): WP_REST_Response {
		if ( ! Tool_Policy::set_hold( sanitize_key( (string) $request->get_param( 'mode' ) ) ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Unknown choice.', 'smarto-smart-mcp' ) ), 400 );
		}
		return new WP_REST_Response( $this->payload( $this->channel( $request ) ) );
	}

	/**
	 * Save one feature switch that an add-on owns, such as a Smart MCP Pro feature group.
	 * The add-on saves it through the filter; nothing else is changed.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_extension( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$channel = $this->channel( $request );
		$group   = sanitize_key( (string) $request->get_param( 'group' ) );
		$option  = sanitize_key( (string) $request->get_param( 'option' ) );
		$on      = rest_sanitize_boolean( $request->get_param( 'on' ) );

		/**
		 * Saves one add-on feature switch from the Tools page.
		 *
		 * @param bool|WP_Error|null $saved   Null until an add-on handles it; true when saved.
		 * @param string             $channel Channel: external, chat or telegram.
		 * @param string             $group   Group key.
		 * @param bool               $on      New state.
		 * @param string             $option  Sub-option key, or '' for the group switch.
		 */
		$saved = apply_filters( 'smartmcp_tools_extension_save', null, $channel, $group, $on, $option );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( true !== $saved ) {
			return new WP_REST_Response( array( 'message' => __( 'Unknown choice.', 'smarto-smart-mcp' ) ), 400 );
		}
		return new WP_REST_Response( $this->payload( $channel ) );
	}

	/**
	 * Feature groups that add-ons own, for the channel on screen.
	 *
	 * @param string $channel Channel.
	 * @return array<int, array<string, mixed>>
	 */
	private function extension_groups( string $channel ): array {
		/**
		 * Feature groups an add-on shows on the Tools page.
		 *
		 * Each group: key, label, description, on (bool), tools (names), status (optional text),
		 * options (optional list of key, label, on).
		 *
		 * @param array<int, array<string, mixed>> $groups  Groups.
		 * @param string                            $channel Channel: external, chat or telegram.
		 */
		$groups = apply_filters( 'smartmcp_tools_extension_groups', array(), $channel );
		$out    = array();
		foreach ( is_array( $groups ) ? $groups : array() as $group ) {
			if ( ! is_array( $group ) || '' === sanitize_key( (string) ( $group['key'] ?? '' ) ) ) {
				continue;
			}
			$options = array();
			foreach ( (array) ( $group['options'] ?? array() ) as $option ) {
				if ( is_array( $option ) && '' !== sanitize_key( (string) ( $option['key'] ?? '' ) ) ) {
					$options[] = array(
						'key'   => sanitize_key( (string) $option['key'] ),
						'label' => sanitize_text_field( (string) ( $option['label'] ?? '' ) ),
						'on'    => ! empty( $option['on'] ),
					);
				}
			}
			$out[] = array(
				'key'         => sanitize_key( (string) $group['key'] ),
				'label'       => sanitize_text_field( (string) ( $group['label'] ?? '' ) ),
				'description' => sanitize_text_field( (string) ( $group['description'] ?? '' ) ),
				'on'          => ! empty( $group['on'] ),
				'tools'       => array_values( array_map( 'sanitize_key', (array) ( $group['tools'] ?? array() ) ) ),
				'status'      => sanitize_text_field( (string) ( $group['status'] ?? '' ) ),
				'options'     => $options,
			);
		}
		return $out;
	}

	/**
	 * Remove every choice for a channel.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_reset( WP_REST_Request $request ): WP_REST_Response {
		$channel = $this->channel( $request );
		Tool_Policy::reset_channel( $channel );
		return new WP_REST_Response( $this->payload( $channel ) );
	}

	/**
	 * Everything the Tools page shows for a channel.
	 *
	 * Risk comes from get_risk_level(); some tools (get_risk_for_args) can be riskier for some arguments.
	 *
	 * @param string $channel Channel.
	 * @return array<string, mixed>
	 */
	private function payload( string $channel ): array {
		$settings = Settings::get_instance();
		$main     = (string) $settings->get( 'permission_policy', 'full_control' );
		$policy   = 'telegram' === $channel ? (string) $settings->get( 'telegram_permission_policy', '' ) : $main;
		$critical = 'telegram' === $channel ? ! empty( $settings->get( 'telegram_allow_critical', 0 ) ) : ! empty( $settings->get( 'allow_critical', 0 ) );
		// An empty Telegram policy follows the main policy.
		$applied  = '' === $policy ? $main : $policy;
		$registry = Tool_Registry::get_instance();
		$all      = $registry->all();
		$tools    = array();

		foreach ( $all as $name => $tool ) {
			if ( $tool->is_internal() ) {
				continue;
			}
			$risk    = $tool->get_risk_level();
			$choice  = Tool_Policy::choice( $channel, (string) $name );
			$on      = ! Tool_Policy::is_off( $channel, (string) $name );
			$blocked = $on && $this->blocked( $risk, $choice['ask'], $applied, $critical );
			$tools[] = array(
				'name'          => (string) $name,
				'description'   => wp_strip_all_tags( (string) $tool->get_description() ),
				'risk'          => $risk,
				'area'          => Tool_Policy::area( (string) $name ),
				'capability'    => (string) $tool->get_required_permission(),
				'on'            => $on,
				'ask'           => $choice['ask'],
				'ask_effective' => ! $blocked && $this->asks( $risk, $choice['ask'], $applied ),
				'blocked'       => $blocked,
				'held'          => Tool_Policy::is_held( (string) $name ),
				'available'     => 0 !== strpos( (string) $name, 'woocommerce_' ) || \SmartMCP\Tools\WooCommerce_Helper::is_active(),
				// Switched off by an extension, such as a Smart MCP Pro feature switch. The filter
				// starts from true, so the Tools page's own off state is not part of it.
				'extension_off' => ! apply_filters( 'smartmcp_tool_available', true, $tool, $channel ),
			);
		}

		return array(
			'channel'       => $channel,
			'policy'        => $policy,
			'policy_effective' => $applied,
			'policy_shared' => 'telegram' !== $channel,
			'critical'      => $critical,
			'hold'          => Tool_Policy::hold(),
			'held_count'    => Tool_Policy::held_count( $all ),
			// Hash of the tool list AI apps get, so the page knows when that list changed.
			'fingerprint'   => 'external' === $channel ? $registry->external_fingerprint() : '',
			'tools'         => $tools,
			'extension_groups' => $this->extension_groups( $channel ),
		);
	}

	/**
	 * Whether a tool is blocked outright for a channel, as the permission check decides:
	 * critical tools while the critical switch is off, and high or critical tools under
	 * the Strict preset unless the tool is set to ask first.
	 *
	 * @param string    $risk     Risk level.
	 * @param bool|null $choice   Ask choice.
	 * @param string    $policy   Policy in force.
	 * @param bool      $critical Whether critical tools are allowed in the channel.
	 */
	private function blocked( string $risk, ?bool $choice, string $policy, bool $critical ): bool {
		if ( Tool_Interface::RISK_CRITICAL === $risk && ! $critical ) {
			return true;
		}
		if ( 'strict' === $policy && in_array( $risk, array( Tool_Interface::RISK_HIGH, Tool_Interface::RISK_CRITICAL ), true ) ) {
			return true !== $choice;
		}
		return false;
	}

	/**
	 * Whether a tool asks first, from the saved choice or else the policy.
	 * Allow (false) never lifts the Strict block, so it falls through to the policy.
	 *
	 * @param string    $risk   Risk level.
	 * @param bool|null $choice Ask choice.
	 * @param string    $policy Policy in force.
	 */
	private function asks( string $risk, ?bool $choice, string $policy ): bool {
		if ( Tool_Interface::RISK_LOW === $risk ) {
			return false;
		}
		if ( true === $choice ) {
			return true;
		}
		if ( false === $choice && ! ( 'strict' === $policy && Tool_Interface::RISK_MEDIUM !== $risk ) ) {
			return false;
		}
		if ( 'strict' === $policy ) {
			return Tool_Interface::RISK_MEDIUM === $risk;
		}
		if ( 'standard' === $policy ) {
			return Tool_Interface::RISK_MEDIUM !== $risk;
		}
		return false;
	}
}
