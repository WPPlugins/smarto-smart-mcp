<?php
/**
 * Abstract base for tools.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Shared defaults for tool metadata.
 */
abstract class Abstract_Tool implements Tool_Interface {

	/**
	 * Required capability.
	 *
	 * @var string
	 */
	protected string $permission = 'read';

	/**
	 * Risk level.
	 *
	 * @var string
	 */
	protected string $risk = self::RISK_LOW;

	/**
	 * Whether this tool is hidden from the AI model.
	 *
	 * @var bool
	 */
	protected bool $internal = false;

	/**
	 * Get the required permission.
	 */
	public function get_required_permission(): string {
		return $this->permission;
	}

	/**
	 * Get the risk level.
	 */
	public function get_risk_level(): string {
		return $this->risk;
	}

	/**
	 * Whether this tool is internal (hidden from AI models).
	 */
	public function is_internal(): bool {
		return $this->internal;
	}

	/**
	 * Build a success result.
	 *
	 * @param array<string, mixed> $data Result data.
	 * @return array<string, mixed>
	 */
	protected function success( array $data ): array {
		return array( 'success' => true ) + $data;
	}

	/**
	 * Build an error result.
	 *
	 * @param string $message Error message.
	 * @return array<string, mixed>
	 */
	protected function error( string $message ): array {
		return array(
			'success' => false,
			'error'   => $message,
		);
	}
}
