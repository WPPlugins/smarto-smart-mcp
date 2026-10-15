<?php
/**
 * Tool interface.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Contract for tools callable by the AI. Tools declare metadata,
 * JSON-schema parameters, a required permission and a risk level so
 * the permission engine can gate every invocation.
 */
interface Tool_Interface {

	/**
	 * Risk: harmless read operations.
	 */
	public const RISK_LOW = 'low';

	/**
	 * Risk: mutates content, reversible.
	 */
	public const RISK_MEDIUM = 'medium';

	/**
	 * Risk: significant or hard-to-reverse changes.
	 */
	public const RISK_HIGH = 'high';

	/**
	 * Risk: destructive / system-level.
	 */
	public const RISK_CRITICAL = 'critical';

	/**
	 * Tool name (snake_case, unique).
	 */
	public function get_name(): string;

	/**
	 * Human-readable description for the model.
	 */
	public function get_description(): string;

	/**
	 * JSON Schema for the tool's parameters.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array;

	/**
	 * WordPress capability required to invoke this tool.
	 */
	public function get_required_permission(): string;

	/**
	 * Risk level, one of the RISK_* constants.
	 */
	public function get_risk_level(): string;

	/**
	 * Whether this tool is internal and should not be exposed to
	 * the AI model (hidden from tool definitions sent to providers
	 * and MCP clients).
	 */
	public function is_internal(): bool;

	/**
	 * Execute the tool.
	 *
	 * @param array<string, mixed> $arguments Parsed arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed> Tool result.
	 */
	public function execute( array $arguments, WP_User $user ): array;
}
