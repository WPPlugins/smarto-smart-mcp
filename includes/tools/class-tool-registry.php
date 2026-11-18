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
	 * Where the current request comes from: external (MCP clients), chat or
	 * telegram.
	 *
	 * @var string
	 */
	private string $channel = 'chat';

	/**
	 * Set the channel of the current request.
	 *
	 * @param string $channel external, chat or telegram.
	 */
	public function set_channel( string $channel ): void {
		$this->channel = sanitize_key( $channel );
	}

	/**
	 * The channel of the current request.
	 */
	public function get_channel(): string {
		return $this->channel;
	}

	/**
	 * Whether a tool is offered and may run in a channel. Extensions use the
	 * filter to switch tools off per channel.
	 *
	 * @param Tool_Interface $tool    Tool.
	 * @param string|null    $channel Channel; the current one when null.
	 */
	public function is_available( Tool_Interface $tool, ?string $channel = null ): bool {
		// Store tools only show up when WooCommerce runs, so the AI does not pick them for blog content.
		$available = 0 !== strpos( $tool->get_name(), 'woocommerce_' ) || WooCommerce_Helper::is_active();

		/**
		 * Filters whether a tool is available in a channel.
		 *
		 * @param bool           $available Whether the tool is available.
		 * @param Tool_Interface $tool      Tool.
		 * @param string         $channel   external, chat or telegram.
		 */
		return (bool) apply_filters( 'smartmcp_tool_available', $available, $tool, $channel ?? $this->channel );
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
			if ( $tool->is_internal() || ! $this->is_available( $tool ) ) {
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
			if ( $tool->is_internal() || ! $this->is_available( $tool ) ) {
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
	 * Short hash of the tool list external AI clients get. It changes when an
	 * update or a Pro feature switch adds, removes or changes a tool.
	 *
	 * @param array<int, array<string, mixed>>|null $definitions Definitions already built, if any.
	 */
	public function external_fingerprint( ?array $definitions = null ): string {
		if ( null === $definitions ) {
			$channel       = $this->channel;
			$this->channel = 'external';
			$definitions   = $this->to_mcp_definitions();
			$this->channel = $channel;
		}

		return substr( md5( (string) wp_json_encode( $definitions ) ), 0, 12 );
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
