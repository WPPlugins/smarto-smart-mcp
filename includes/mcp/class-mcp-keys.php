<?php
/**
 * MCP API keys, one per AI app.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\Settings\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each AI app gets its own key, so creating or removing one never breaks
 * another app. Only a hash of each key is stored. The single key from
 * versions before 1.0.7 (`mcp_api_key` in the settings) keeps working and is
 * listed as the "earlier key" until the site owner removes it.
 */
class Mcp_Keys {

	private const OPTION = 'smartmcp_mcp_keys';

	private const USAGE_OPTION = 'smartmcp_mcp_key_usage';

	public const LEGACY_ID = 'earlier';

	private const MAX_KEYS = 50;

	/**
	 * Stored keys, newest first.
	 *
	 * @return array<string, array{name: string, app: string, hash: string, created: int}>
	 */
	private static function stored(): array {
		$keys = get_option( self::OPTION, array() );
		return is_array( $keys ) ? $keys : array();
	}

	/**
	 * Keys for display, without hashes, with their last use.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$usage = self::usage();
		$out   = array();

		foreach ( self::stored() as $id => $key ) {
			$out[] = array(
				'id'        => (string) $id,
				'name'      => (string) $key['name'],
				'app'       => (string) $key['app'],
				'created'   => (int) $key['created'],
				'last_used' => (int) ( $usage[ $id ]['time'] ?? 0 ),
				'client'    => (string) ( $usage[ $id ]['client'] ?? '' ),
				'today'     => Mcp_Activity::today( 'key:' . $id ),
			);
		}

		if ( '' !== (string) Settings::get_instance()->get( 'mcp_api_key', '' ) ) {
			$out[] = array(
				'id'        => self::LEGACY_ID,
				'name'      => __( 'Key from before this update', 'smarto-smart-mcp' ),
				'app'       => '',
				'created'   => 0,
				'last_used' => (int) ( $usage[ self::LEGACY_ID ]['time'] ?? 0 ),
				'client'    => (string) ( $usage[ self::LEGACY_ID ]['client'] ?? '' ),
				'today'     => Mcp_Activity::today( 'key:' . self::LEGACY_ID ),
			);
		}

		return $out;
	}

	/**
	 * Whether any key exists.
	 */
	public static function exists(): bool {
		return (bool) self::stored() || '' !== (string) Settings::get_instance()->get( 'mcp_api_key', '' );
	}

	/**
	 * Create a key. The plain key is returned once and never stored.
	 *
	 * @param string $name Name shown in the list.
	 * @param string $app  Connect client id, or ''.
	 * @return array{id: string, plain: string}
	 */
	public static function create( string $name, string $app = '' ): array {
		// Letters and digits only: "%" plus two hex digits would be removed by header sanitizing.
		$plain = wp_generate_password( 40, false, false );
		$id    = strtolower( wp_generate_password( 10, false, false ) );
		$keys  = self::stored();

		$keys = array(
			$id => array(
				'name'    => '' !== $name ? $name : __( 'AI app', 'smarto-smart-mcp' ),
				'app'     => $app,
				'hash'    => (string) wp_hash( $plain, 'smartmcp_mcp' ),
				'created' => time(),
			),
		) + $keys;

		update_option( self::OPTION, array_slice( $keys, 0, self::MAX_KEYS, true ), true );

		return array(
			'id'    => $id,
			'plain' => $plain,
		);
	}

	/**
	 * Give a key a new name. The key itself does not change, so apps keep working.
	 *
	 * @param string $id   Key id.
	 * @param string $name New name.
	 */
	public static function rename( string $id, string $name ): bool {
		$name = substr( trim( sanitize_text_field( $name ) ), 0, 80 );
		$keys = self::stored();
		if ( '' === $name || ! isset( $keys[ $id ] ) ) {
			return false;
		}
		$keys[ $id ]['name'] = $name;
		update_option( self::OPTION, $keys, true );
		return true;
	}

	/**
	 * Remove a key. Apps that used it stop connecting.
	 *
	 * @param string $id Key id.
	 */
	public static function delete( string $id ): bool {
		if ( self::LEGACY_ID === $id ) {
			if ( '' === (string) Settings::get_instance()->get( 'mcp_api_key', '' ) ) {
				return false;
			}
			Settings::get_instance()->set( 'mcp_api_key', '' );
			return true;
		}

		$keys = self::stored();
		if ( ! isset( $keys[ $id ] ) ) {
			return false;
		}
		unset( $keys[ $id ] );
		update_option( self::OPTION, $keys, true );

		$usage = self::usage();
		unset( $usage[ $id ] );
		update_option( self::USAGE_OPTION, $usage, false );

		return true;
	}

	/**
	 * The key id that matches a bearer token, or '' when none does.
	 *
	 * @param string $token Bearer token.
	 */
	public static function match( string $token ): string {
		if ( '' === $token ) {
			return '';
		}

		$hash = (string) wp_hash( $token, 'smartmcp_mcp' );
		foreach ( self::stored() as $id => $key ) {
			if ( hash_equals( (string) $key['hash'], $hash ) ) {
				return (string) $id;
			}
		}

		$legacy = (string) Settings::get_instance()->get( 'mcp_api_key', '' );
		return ( '' !== $legacy && hash_equals( $legacy, $hash ) ) ? self::LEGACY_ID : '';
	}

	/**
	 * Remember when a key was last used and by which app. Written at most
	 * once a minute per key, unless the app name changes.
	 *
	 * @param string $id     Key id.
	 * @param string $client App name from the MCP handshake, or ''.
	 */
	public static function touch( string $id, string $client = '' ): void {
		$usage = self::usage();
		$last  = $usage[ $id ] ?? array(
			'time'   => 0,
			'client' => '',
		);

		$client_changed = '' !== $client && $client !== $last['client'];
		if ( ! $client_changed && time() - (int) $last['time'] < MINUTE_IN_SECONDS ) {
			return;
		}

		$usage[ $id ] = array(
			'time'   => time(),
			'client' => '' !== $client ? $client : (string) $last['client'],
		);
		update_option( self::USAGE_OPTION, $usage, false );
	}

	/**
	 * Last use per key.
	 *
	 * @return array<string, array{time: int, client: string}>
	 */
	private static function usage(): array {
		$usage = get_option( self::USAGE_OPTION, array() );
		return is_array( $usage ) ? $usage : array();
	}
}
