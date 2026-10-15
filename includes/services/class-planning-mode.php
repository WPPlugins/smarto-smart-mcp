<?php
/**
 * Planning mode service.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

/**
 * Builds a step-by-step plan proposal for aggregate/dangerous operations
 * (e.g. "update all plugins") and resolves whether the plan has been
 * approved by the site admin. Reuses the existing approval system, so
 * no separate planning table is needed.
 */
class Planning_Mode {

	/**
	 * Build a plan proposal from a tool name and parameters.
	 *
	 * @param string               $tool_name  Tool name.
	 * @param array<string, mixed> $parameters Tool parameters.
	 * @return array<string, mixed> Plan proposal.
	 */
	public function build_plan( string $tool_name, array $parameters ): array {
		$summary = sprintf(
			/* translators: %s: Tool name. */
			__( 'Run the %s operation.', 'smarto-smart-mcp' ),
			$tool_name
		);

		$steps = $this->steps_for( $tool_name, $parameters );

		return array(
			'tool'       => $tool_name,
			'parameters' => $parameters,
			'summary'    => $summary,
			'steps'      => $steps,
		);
	}

	/**
	 * Resolve the plan status through the approval system.
	 *
	 * Looks up the newest pending approval for this user+tool and treats
	 * it as the plan's approval when the recorded parameters match.
	 *
	 * @param string               $tool_name  Tool name.
	 * @param array<string, mixed> $parameters Tool parameters.
	 * @param int                  $user_id    Acting user id.
	 * @return array<string, mixed>
	 *                       'status' => 'approved'|'pending'|'rejected'
	 *                       'approval_id' => int when pending.
	 */
	public function resolve( string $tool_name, array $parameters, int $user_id ): array {
		$approvals = new \SmartMCP\Permissions\Approval_Manager();

		$pending = $approvals->list(
			array(
				'status'  => 'pending',
				'user_id' => $user_id,
				'limit'   => 50,
			)
		);

		$approval = null;

		foreach ( $pending as $candidate ) {
			if ( $candidate->tool === $tool_name ) {
				$approval = $candidate;
				break;
			}
		}

		if ( ! $approval ) {
			return array(
				'status'      => 'rejected',
				'approval_id' => 0,
			);
		}

		$params = $approvals->parameters( $approval );

		// Only consider the approval valid if it was for the same
		// parameters and has not expired.
		if ( $params !== $parameters || $approvals->is_expired( (int) $approval->id ) ) {
			return array(
				'status'      => 'rejected',
				'approval_id' => (int) $approval->id,
			);
		}

		return array(
			'status'      => 'approved',
			'approval_id' => (int) $approval->id,
		);
	}

	/**
	 * A coarse step list for the given tool call.
	 *
	 * @param string               $tool_name  Tool name.
	 * @param array<string, mixed> $parameters Tool parameters.
	 * @return array<int, array<string, string>>
	 */
	private function steps_for( string $tool_name, array $parameters ): array {
		$steps = array(
			array(
				'icon'  => '🔒',
				'label' => __( 'Creating restore point', 'smarto-smart-mcp' ),
			),
		);

		// Reflect dry-run mode in the plan summary steps when requested.
		if ( ! empty( $parameters['dry_run'] ) ) {
			$steps[] = array(
				'icon'  => '👁️',
				'label' => __( 'Dry run — nothing will be changed', 'smarto-smart-mcp' ),
			);
		}

		$steps[] = array(
			'icon'  => '⚙️',
			'label' => sprintf( /* translators: %s: Tool name. */ __( 'Running %s', 'smarto-smart-mcp' ), $tool_name ),
		);

		$steps[] = array(
			'icon'  => '🧹',
			'label' => __( 'Clearing caches', 'smarto-smart-mcp' ),
		);
		$steps[] = array(
			'icon'  => '✅',
			'label' => __( 'Verifying the website', 'smarto-smart-mcp' ),
		);

		return $steps;
	}
}
