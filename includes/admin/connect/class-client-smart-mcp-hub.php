<?php
/**
 * Smart MCP Hub connect client.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * Smart MCP Hub runs on another WordPress site and manages this one from
 * there. It asks for its own API key and an administrator approves on this
 * site, so nothing is copied by hand.
 */
class Client_Smart_Mcp_Hub extends Abstract_Client {

	/**
	 * Client id.
	 */
	public function get_id(): string {
		return 'smart-mcp-hub';
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return __( 'Smart MCP Hub', 'smarto-smart-mcp' );
	}

	/**
	 * The Hub connects with an API key only.
	 *
	 * @param string $mode Auth mode.
	 */
	public function supports( string $mode ): bool {
		return 'key' === $mode;
	}

	/**
	 * Config for the API key.
	 *
	 * @param string $endpoint MCP endpoint URL.
	 * @param string $mode     Auth mode.
	 * @return array<string, mixed>
	 */
	public function get_config( string $endpoint, string $mode ): array {
		return array(
			'kind'  => 'steps',
			'hint'  => __( 'Smart MCP Hub is a separate plugin on another WordPress site. It manages many sites from one place. You do not need to create or copy a key: the Hub asks for its own.', 'smarto-smart-mcp' ),
			'steps' => array(
				array(
					'title' => __( 'Add this site in the Hub', 'smarto-smart-mcp' ),
					'body'  => __( 'On the Hub site open Smart MCP Hub > Sites, choose Add a site and enter this address.', 'smarto-smart-mcp' ),
					'code'  => untrailingslashit( home_url() ),
				),
				array(
					'title' => __( 'Approve on this site', 'smarto-smart-mcp' ),
					'body'  => __( 'The Hub sends you here to approve. Sign in as an administrator and choose Approve. The Hub then gets its own key, which you can pause or remove on this page.', 'smarto-smart-mcp' ),
				),
				array(
					'title' => __( 'Or connect by hand', 'smarto-smart-mcp' ),
					'body'  => __( 'In the Hub choose "Paste a key" instead, then paste a key from this page and the server address below.', 'smarto-smart-mcp' ),
				),
			),
		);
	}
}
