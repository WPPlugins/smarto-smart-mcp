<?php
/**
 * Plain-language messages for failed AI provider requests.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Ai;

use WP_Error;

/**
 * Turns low-level HTTP errors (cURL codes and the like) into messages a
 * site owner can act on. Used by every provider, so the chat and every
 * channel show the same wording.
 */
class Provider_Error {

	/**
	 * Build a readable message from a failed wp_remote_*() call.
	 *
	 * @param WP_Error $error Request error.
	 * @return string
	 */
	public static function message( WP_Error $error ): string {
		$raw = $error->get_error_message();

		if ( self::is_timeout( $raw ) ) {
			return __( 'The AI service took too long to answer, so the request was stopped. This is a time limit on requests from your site, not a problem with your content. It usually happens with big jobs, like building a full page or editing many items in one go. Please try a smaller step. For long jobs, connect Claude, ChatGPT or another AI app on the Smart MCP > Connections page; those apps do not have this limit.', 'smarto-smart-mcp' );
		}

		return sprintf(
			/* translators: %s: Technical error from the server. */
			__( 'Could not reach the AI service. Please check that your site can connect to the internet and try again in a moment. Details: %s', 'smarto-smart-mcp' ),
			$raw
		);
	}

	/**
	 * Whether an error message describes a timeout.
	 *
	 * @param string $raw Error message.
	 * @return bool
	 */
	private static function is_timeout( string $raw ): bool {
		return false !== stripos( $raw, 'cURL error 28' )
			|| false !== stripos( $raw, 'timed out' )
			|| false !== stripos( $raw, 'timeout' );
	}
}
