<?php
/**
 * Connect client registry.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Registry of all third-party AI clients the Connect page supports.
 * Builds the per-client config blob (JSON) the page JS renders, plus
 * the capability metadata shown on the step-2 pills.
 */
class Client_Registry {

	/**
	 * All client instances.
	 *
	 * @var Connect_Client_Interface[]
	 */
	private array $clients = array();

	/**
	 * Constructor — register built-in clients.
	 */
	public function __construct() {
		$this->clients = array(
			new Client_Claude_Code(),
			new Client_Claude_Desktop(),
			new Client_Claude_Ai(),
			new Client_Chatgpt(),
			new Client_Codex(),
			new Client_Codex_Cli(),
			new Client_Cursor(),
			new Client_Smart_Mcp_Hub(),
			new Client_Vscode(),
			new Client_GitHub_Copilot(),
			new Client_Antigravity(),
			new Client_Antigravity_Cli(),
			new Client_Windsurf(),
			new Client_Cline(),
			new Client_Roo(),
			new Client_Kilo_Code(),
			new Client_Amazon_Q(),
			new Client_Zed(),
			new Client_Opencode(),
			new Client_Custom(),
		);

		/**
		 * Extension point for third-party plugins to register their own
		 * AI client definitions for the Connect page.
		 *
		 * @param Connect_Client_Interface[] $clients Registered clients.
		 */
		$clients = apply_filters( 'smartmcp_connect_clients', $this->clients );

		$this->clients = array();
		foreach ( $clients as $client ) {
			if ( $client instanceof Connect_Client_Interface ) {
				$this->clients[ $client->get_id() ] = $client;
			}
		}
	}

	/**
	 * All clients keyed by id.
	 *
	 * @return Connect_Client_Interface[]
	 */
	public function all(): array {
		return $this->clients;
	}

	/**
	 * Get one client by id.
	 *
	 * @param string $id Client id.
	 * @return Connect_Client_Interface|null
	 */
	public function get( string $id ): ?Connect_Client_Interface {
		return $this->clients[ $id ] ?? null;
	}

	/**
	 * Capability metadata for every client (for the step-2 pills).
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @return array<string, array{label: string, oauth: bool, key: bool, modes: array<string, bool>}>
	 */
	public function capabilities( string $endpoint ): array {
		$out = array();

		foreach ( $this->clients as $id => $client ) {
			$modes = array();
			foreach ( self::auth_modes() as $mode ) {
				$modes[ $mode ] = $client->supports( $mode );
			}

			$out[ $id ] = array(
				'label' => $client->get_label(),
				'oauth' => $client->supports( 'oauth' ),
				'key'   => $client->supports( 'key' ),
				'modes' => $modes,
			);
		}

		return $out;
	}

	/**
	 * Build the per-mode config blob for every client, for the page JS.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function configs( string $endpoint ): array {
		$out = array();

		foreach ( $this->clients as $id => $client ) {
			$out[ $id ] = array();
			foreach ( self::auth_modes() as $mode ) {
				$out[ $id ][ $mode ] = $client->supports( $mode ) ? $client->get_config( $endpoint, $mode ) : null;
			}
		}

		return $out;
	}

	/**
	 * Auth modes offered on the Connect page.
	 *
	 * @return string[]
	 */
	public static function auth_modes(): array {
		/**
		 * Filters the auth modes offered on the Connect page.
		 *
		 * @param string[] $modes Auth modes ('key', 'oauth').
		 */
		$modes = apply_filters( 'smartmcp_connect_auth_modes', array( 'key', 'oauth' ) );

		return array_values( array_unique( array_map( 'strval', (array) $modes ) ) );
	}
}
