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
 * - permissive:   auto-allow everything (medium/high/critical).
 * - full_control: auto-allow everything for admins (same effect as
 *                 permissive, distinct label).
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
 * Evaluate whether a tool call may proceed.
 *
 * @param Tool_Interface       $tool         Tool being called.
 * @param array<string, mixed> $args         Tool arguments.
 * @param WP_User              $user         Invoking user.
 * @param string|null          $policy_override Optional policy override
 *                                              (permissive|full_control|standard|strict).
 *                                              null = use global setting.
 * @param bool|null            $critical_override Optional allow_critical override.
 *                                                null = use global setting.
 * @return array<string, mixed> { status, reason }.
 */
public function check( Tool_Interface $tool, array $args, WP_User $user, ?string $policy_override = null, ?bool $critical_override = null ): array {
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
	$risk   = $tool->get_risk_level();

	// Critical tools require the explicit allow_critical setting.
	if ( Tool_Interface::RISK_CRITICAL === $risk && ! $allow_critical ) {
		return array(
			'status' => self::BLOCK,
			'reason' => __( 'Critical tools are disabled. Enable "allow critical actions" in settings.', 'smarto-smart-mcp' ),
		);
	}

		// Low risk is always allowed.
		if ( Tool_Interface::RISK_LOW === $risk ) {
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
