<?php
/**
 * Tool registry.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

/**
 * Central registry of tools. This is the single source of truth for
 * both the AI chat tool-calling layer and the MCP tools/list + tools/call.
 */
class Tool_Registry {

	/**
	 * Registered tools keyed by name.
	 *
	 * @var array<string, Tool_Interface>
	 */
	private array $tools = array();

	/**
	 * Singleton instance.
	 *
	 * @var Tool_Registry|null
	 */
	private static ?Tool_Registry $instance = null;

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Tool_Registry {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register a tool. Future extension SDK hook point.
	 *
	 * @param Tool_Interface $tool Tool instance.
	 */
	public function register_tool( Tool_Interface $tool ): void {
		$this->tools[ $tool->get_name() ] = $tool;
	}

	/**
	 * Get a tool by name, or null.
	 *
	 * @param string $name Tool name.
	 * @return Tool_Interface|null
	 */
	public function get( string $name ): ?Tool_Interface {
		return $this->tools[ $name ] ?? null;
	}

	/**
	 * All registered tools.
	 *
	 * @return array<string, Tool_Interface>
	 */
	public function all(): array {
		return $this->tools;
	}

	/**
	 * Tool definitions formatted for the AI provider (OpenAI format).
	 * Internal tools are excluded.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function to_provider_definitions(): array {
		$definitions = array();

		foreach ( $this->tools as $tool ) {
			if ( $tool->is_internal() ) {
				continue;
			}

			$definitions[] = array(
				'type'     => 'function',
				'function' => array(
					'name'        => $tool->get_name(),
					'description' => $tool->get_description(),
					'parameters'  => $this->normalize_schema( $tool->get_parameters() ),
				),
			);
		}

		return $definitions;
	}

	/**
	 * Tool definitions formatted for MCP (tools/list).
	 * Internal tools are excluded.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function to_mcp_definitions(): array {
		$definitions = array();

		foreach ( $this->tools as $tool ) {
			if ( $tool->is_internal() ) {
				continue;
			}

			$definitions[] = array(
				'name'        => $tool->get_name(),
				'description' => $tool->get_description(),
				'inputSchema' => $this->normalize_schema( $tool->get_parameters() ),
			);
		}

		return $definitions;
	}

	/**
	 * Normalize a parameter schema for JSON encoding.
	 *
	 * JSON Schema requires `properties` to be an object, but PHP encodes an
	 * empty array as `[]`. Empty property sets become `stdClass` so they
	 * serialize as `{}`, matching MCP/OpenAI expectations.
	 *
	 * @param array<string, mixed> $parameters Parameter schema.
	 * @return array<string, mixed>
	 */
	private function normalize_schema( array $parameters ): array {
		if ( isset( $parameters['properties'] ) && array() === $parameters['properties'] ) {
			$parameters['properties'] = new \stdClass();
		}

		return $parameters;
	}
}
