<?php
/**
 * Permission engine.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Permissions;

use SmartMCP\Settings\Settings;
use SmartMCP\Tools\Tool_Interface;
use WP_User;

/**
 * Gates every tool invocation. Checks the invoking user's capability
 * against the tool's required permission, then applies the configured
 * risk policy:
 *
 * - full_control: auto-allow everything ("permissive" is accepted as an
 *                 alias; the two were merged).
 * - standard:     auto-allow low + medium, require approval for
 *                 high/critical.
 * - strict:       auto-allow low, require approval for medium, block
 *                 high/critical.
 *
 * Critical tools additionally require the `allow_critical` setting to
 * be enabled; when disabled they are hard-blocked.
 */
class Permission_Checker {

	/**
	 * Result: allowed immediately.
	 */
	public const ALLOW = 'allow';

	/**
	 * Result: requires approval.
	 */
	public const REQUIRES_APPROVAL = 'requires_approval';

	/**
	 * Result: blocked.
	 */
	public const BLOCK = 'block';

	/**
	 * Message for a tool the connection serving the request may not use.
	 */
	public static function connection_blocked_message(): string {
		return __( 'This connection is not allowed to use this tool. An administrator can change it on Smart MCP > Connections.', 'smarto-smart-mcp' );
	}

	/**
 * Evaluate whether a tool call may proceed.
 *
 * @param Tool_Interface       $tool         Tool being called.
 * @param array<string, mixed> $args         Tool arguments.
 * @param WP_User              $user         Invoking user.
 * @param string|null          $policy_override Optional policy override
 *                                              (full_control|standard|strict).
 *                                              null = use global setting.
 * @param bool|null            $critical_override Optional allow_critical override.
 *                                                null = use global setting.
 * @param bool                 $approved     True when a person already approved this exact call;
 *                                           the Tools page off and ask choices are skipped.
 * @return array<string, mixed> { status, reason }.
 */
public function check( Tool_Interface $tool, array $args, WP_User $user, ?string $policy_override = null, ?bool $critical_override = null, bool $approved = false ): array {
	// Capability gate — never bypassable.
	if ( ! user_can( $user, $tool->get_required_permission() ) ) {
		return array(
			'status' => self::BLOCK,
			'reason' => __( 'You do not have the required capability for this tool.', 'smarto-smart-mcp' ),
		);
	}

	$settings = Settings::get_instance();

	$policy = $policy_override ?? (string) $settings->get( 'permission_policy', 'standard' );
	$allow_critical = $critical_override ?? ! empty( $settings->get( 'allow_critical', 0 ) );
	// Some tools are riskier for some arguments only (rest_api: GET reads vs writes).
	$risk   = method_exists( $tool, 'get_risk_for_args' ) ? (string) $tool->get_risk_for_args( $args ) : $tool->get_risk_level();

	// Critical tools require the explicit allow_critical setting.
	if ( Tool_Interface::RISK_CRITICAL === $risk && ! $allow_critical ) {
		return array(
			'status' => self::BLOCK,
			'reason' => __( 'Critical tools are disabled. Enable "allow critical actions" in settings.', 'smarto-smart-mcp' ),
		);
	}

		// Switched off on the Tools page for this channel.
		$channel = \SmartMCP\Tools\Tool_Registry::get_instance()->get_channel();
		$choices = ! $approved && ! $tool->is_internal();
		if ( $choices && Tool_Policy::is_off( $channel, $tool->get_name() ) ) {
			return array(
				'status' => self::BLOCK,
				'reason' => __( 'This tool is switched off for this channel on Smart MCP > Tools.', 'smarto-smart-mcp' ),
			);
		}

		// Not allowed for the connection (API key or browser sign-in) serving this MCP request.
		$connection = Connection_Access::current();
		if ( ! $approved && 'external' === $channel && '' !== $connection && ! Connection_Access::allows( $connection, $tool ) ) {
			return array(
				'status' => self::BLOCK,
				'reason' => self::connection_blocked_message(),
			);
		}

		// Low risk is always allowed.
		if ( Tool_Interface::RISK_LOW === $risk ) {
			return array( 'status' => self::ALLOW );
		}

		// An Ask first choice from the Tools page wins over the policy for this tool.
		$ask = $choices ? Tool_Policy::ask( $channel, $tool->get_name() ) : null;
		if ( true === $ask ) {
			return array( 'status' => self::REQUIRES_APPROVAL );
		}
		// Allow never lifts the Strict block on high-risk tools.
		if ( false === $ask && ! ( 'strict' === $policy && Tool_Interface::RISK_MEDIUM !== $risk ) ) {
			return array( 'status' => self::ALLOW );
		}

		// Medium+ risk behavior depends on policy.
		switch ( $policy ) {
			case 'permissive':
			case 'full_control':
				return array( 'status' => self::ALLOW );

			case 'strict':
				if ( Tool_Interface::RISK_MEDIUM === $risk ) {
					return array( 'status' => self::REQUIRES_APPROVAL );
				}

				return array(
					'status' => self::BLOCK,
					'reason' => __( 'High-risk actions are blocked by your permission policy.', 'smarto-smart-mcp' ),
				);

			case 'standard':
			default:
				// Medium risk is safe enough to run directly; high/critical
				// still need approval.
				if ( Tool_Interface::RISK_MEDIUM === $risk ) {
					return array( 'status' => self::ALLOW );
				}

				return array( 'status' => self::REQUIRES_APPROVAL );
		}
	}
}
