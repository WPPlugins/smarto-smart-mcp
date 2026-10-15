<?php
/**
 * Progress tracker.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

/**
 * Records granular steps of a long-running operation (e.g. "Installing
 * plugin", "Updating files") and emits them through an optional callable
 * so the chat SSE stream and the MCP layer can surface live progress.
 */
class Progress_Tracker {

	/**
	 * Step status constants.
	 */
	public const STATUS_RUNNING = 'running';
	public const STATUS_DONE    = 'done';
	public const STATUS_ERROR   = 'error';

	/**
	 * Optional callable invoked for every step emission.
	 *
	 * @var callable|null
	 */
	private $emitter;

	/**
	 * Steps recorded so far.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $steps = array();

	/**
	 * Constructor.
	 *
	 * @param callable|null $emitter Optional callable receiving
	 *                               array{icon, label, status, detail?}.
	 */
	public function __construct( ?callable $emitter = null ) {
		$this->emitter = $emitter;
	}

	/**
	 * Record and emit a step.
	 *
	 * @param string $icon   Icon/symbol for the step.
	 * @param string $label  Human-readable step label.
	 * @param string $status One of the STATUS_* constants.
	 * @param mixed  $detail Optional detail payload for the step.
	 */
	public function step( string $icon, string $label, string $status = self::STATUS_RUNNING, mixed $detail = null ): void {
		$entry = array(
			'icon'   => $icon,
			'label'  => $label,
			'status' => $status,
		);

		if ( null !== $detail ) {
			$entry['detail'] = $detail;
		}

		$this->steps[] = $entry;

		if ( is_callable( $this->emitter ) ) {
			call_user_func( $this->emitter, $entry );
		}
	}

	/**
	 * All steps recorded so far.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function steps(): array {
		return $this->steps;
	}

	/**
	 * Whether any steps have been recorded.
	 */
	public function has_steps(): bool {
		return ! empty( $this->steps );
	}
}
