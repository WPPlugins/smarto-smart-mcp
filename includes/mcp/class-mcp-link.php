<?php
/**
 * Connection requests: an app asks for an API key and an administrator approves.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\Settings\Settings;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An app that cannot sign in with OAuth (a server, another website) sends the
 * administrator to the approval page with a challenge. After approval the app
 * gets a one-time code in the browser and trades it, with the secret behind
 * the challenge, for its own API key. The key never travels through a URL.
 */
class Mcp_Link {

	public const QUERY_ARG = 'smartmcp_link';

	private const PREFIX = 'smartmcp_link_';

	private const TTL = 5 * MINUTE_IN_SECONDS;

	private const MAX_KEYS = 50;

	/**
	 * Address of the approval page.
	 */
	public static function approve_url(): string {
		return add_query_arg( self::QUERY_ARG, 'approve', home_url( '/' ) );
	}

	/**
	 * Read and check a connection request.
	 *
	 * @param array<string, mixed> $source Unslashed request values.
	 * @return array{name: string, app: string, app_url: string, host: string, return: string, challenge: string, state: string}|WP_Error
	 */
	public static function read_request( array $source ) {
		$text = static fn( string $key ): string => isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? trim( (string) $source[ $key ] ) : '';

		$name      = substr( sanitize_text_field( $text( 'app_name' ) ), 0, 60 );
		$app_url   = esc_url_raw( $text( 'app_url' ), array( 'http', 'https' ) );
		$return    = esc_url_raw( $text( 'return' ), array( 'http', 'https' ) );
		$challenge = $text( 'challenge' );
		$state     = $text( 'state' );
		$host      = strtolower( (string) wp_parse_url( $app_url, PHP_URL_HOST ) );

		if ( '' === $name || '' === $host || '' === $return ) {
			return new WP_Error( 'smartmcp_link_incomplete', __( 'This connection request is incomplete. Start it again from the app.', 'smarto-smart-mcp' ) );
		}
		if ( strtolower( (string) wp_parse_url( $return, PHP_URL_HOST ) ) !== $host ) {
			return new WP_Error( 'smartmcp_link_return', __( 'This connection request returns to a different address than the app that sent it, so it was stopped.', 'smarto-smart-mcp' ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $challenge ) || ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $state ) ) {
			return new WP_Error( 'smartmcp_link_invalid', __( 'This connection request is not valid. Start it again from the app.', 'smarto-smart-mcp' ) );
		}

		return array(
			'name'      => $name,
			'app'       => sanitize_key( $text( 'app' ) ),
			'app_url'   => $app_url,
			'host'      => $host,
			'return'    => $return,
			'challenge' => $challenge,
			'state'     => $state,
		);
	}

	/**
	 * Whether the MCP server and access for AI apps are both on.
	 */
	public static function access_on(): bool {
		$settings = Settings::get_instance();
		return 1 === (int) $settings->get( 'mcp_enabled', 1 ) && 1 === (int) $settings->get( 'allow_external_mcp', 0 );
	}

	/**
	 * Approve a request: returns the one-time code for the app.
	 *
	 * @param array<string, string> $request Request from read_request().
	 * @param int                   $user_id Approving administrator.
	 */
	public static function approve( array $request, int $user_id ): string {
		$settings = Settings::get_instance();
		if ( 1 !== (int) $settings->get( 'mcp_enabled', 1 ) ) {
			$settings->set( 'mcp_enabled', 1 );
		}
		if ( 1 !== (int) $settings->get( 'allow_external_mcp', 0 ) ) {
			$settings->set( 'allow_external_mcp', 1 );
		}

		$code = wp_generate_password( 48, false, false );
		set_transient(
			self::PREFIX . hash( 'sha256', $code ),
			array(
				'challenge' => $request['challenge'],
				'name'      => $request['name'],
				'app'       => $request['app'],
				'host'      => $request['host'],
				'user'      => $user_id,
			),
			self::TTL
		);

		return $code;
	}

	/**
	 * Trade an approved code for a new API key. A code works once.
	 *
	 * @param string $code     Code from the approval page.
	 * @param string $verifier Secret behind the challenge.
	 * @return array{key: string, name: string}|WP_Error
	 */
	public static function redeem( string $code, string $verifier ) {
		$invalid = new WP_Error( 'smartmcp_link_code', __( 'This approval is not valid or has expired. Start the connection again.', 'smarto-smart-mcp' ), array( 'status' => 400 ) );
		if ( ! preg_match( '/^[A-Za-z0-9]{48}$/', $code ) || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier ) ) {
			return $invalid;
		}

		$id     = self::PREFIX . hash( 'sha256', $code );
		$stored = get_transient( $id );
		if ( ! is_array( $stored ) ) {
			return $invalid;
		}
		delete_transient( $id );

		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE challenge (RFC 7636), not obfuscation.
		if ( ! hash_equals( (string) ( $stored['challenge'] ?? '' ), $challenge ) ) {
			return $invalid;
		}

		if ( count( Mcp_Keys::all() ) >= self::MAX_KEYS ) {
			return new WP_Error( 'smartmcp_link_full', __( 'This site already has the most API keys it can hold. Remove one under Smart MCP > Connections, then start the connection again.', 'smarto-smart-mcp' ), array( 'status' => 409 ) );
		}

		$app  = (string) ( $stored['app'] ?? '' );
		$name = substr( sprintf( '%1$s (%2$s)', (string) $stored['name'], (string) $stored['host'] ), 0, 80 );
		$key  = Mcp_Keys::create( $name, ( '' !== $app && ( new \SmartMCP\Admin\Connect\Client_Registry() )->get( $app ) ) ? $app : '' );

		( new \SmartMCP\Audit\Audit_Logger() )->log(
			array(
				'user_id'    => (int) ( $stored['user'] ?? 0 ),
				'tool'       => 'connect_app_key',
				'parameters' => array(
					'app'  => (string) $stored['name'],
					'host' => (string) $stored['host'],
				),
				'status'     => 'success',
			)
		);

		return array(
			'key'  => $key['plain'],
			'name' => $name,
		);
	}
}
