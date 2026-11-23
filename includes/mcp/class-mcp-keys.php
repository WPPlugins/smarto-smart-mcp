<?php
/**
 * MCP API keys, one per AI app.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

use SmartMCP\Permissions\Connection_Access;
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
	 * Why the last match() refused a known key: 'paused', 'expired' or ''.
	 *
	 * @var string
	 */
	private static string $refusal = '';

	/**
	 * Stored keys, newest first. Keys saved before pause, expiry and "works
	 * as" existed have no such fields: they are active, never expire and work
	 * as the site's AI account.
	 *
	 * @return array<string, array{name: string, app: string, hash: string, created: int, expires?: int, paused?: bool, user?: int}>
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
			$key   = is_array( $key ) ? $key : array();
			$user  = max( 0, (int) ( $key['user'] ?? 0 ) );
			$out[] = array(
				'id'        => (string) $id,
				'name'      => (string) ( $key['name'] ?? '' ),
				'app'       => (string) ( $key['app'] ?? '' ),
				'created'   => (int) ( $key['created'] ?? 0 ),
				'last_used' => (int) ( $usage[ $id ]['time'] ?? 0 ),
				'client'    => (string) ( $usage[ $id ]['client'] ?? '' ),
				'today'     => Mcp_Activity::today( 'key:' . $id ),
				'expires'   => self::expires_of( $key ),
				'paused'    => self::paused_of( $key ),
				'user'         => $user,
				'status'       => self::status_of( $key ),
				// The chosen account was deleted or may no longer be used: the key then has no access.
				'user_invalid' => $user > 0 && ! Mcp_Auth::key_user_usable( $user ),
			);
		}

		if ( '' !== (string) Settings::get_instance()->get( 'mcp_api_key', '' ) ) {
			// The earlier key has no stored row: it cannot be paused, expire or work as another account.
			$out[] = array(
				'id'        => self::LEGACY_ID,
				'name'      => __( 'Key from before this update', 'smarto-smart-mcp' ),
				'app'       => '',
				'created'   => 0,
				'last_used' => (int) ( $usage[ self::LEGACY_ID ]['time'] ?? 0 ),
				'client'    => (string) ( $usage[ self::LEGACY_ID ]['client'] ?? '' ),
				'today'     => Mcp_Activity::today( 'key:' . self::LEGACY_ID ),
				'expires'   => 0,
				'paused'    => false,
				'user'         => 0,
				'status'       => 'active',
				'user_invalid' => false,
			);
		}

		return $out;
	}

	/**
	 * Expiry time of a stored key (unix time), 0 when it never expires.
	 *
	 * @param array<string, mixed> $key Stored key.
	 */
	private static function expires_of( array $key ): int {
		return isset( $key['expires'] ) ? max( 0, (int) $key['expires'] ) : 0;
	}

	/**
	 * Whether a stored key is paused.
	 *
	 * @param array<string, mixed> $key Stored key.
	 */
	private static function paused_of( array $key ): bool {
		return isset( $key['paused'] ) && filter_var( $key['paused'], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Status of a stored key: 'active', 'paused' or 'expired'. Paused wins.
	 *
	 * @param array<string, mixed> $key Stored key.
	 */
	private static function status_of( array $key ): string {
		if ( self::paused_of( $key ) ) {
			return 'paused';
		}
		$expires = self::expires_of( $key );
		return ( $expires > 0 && $expires <= time() ) ? 'expired' : 'active';
	}

	/**
	 * The account a key works as, or 0 for the site's AI account (also for
	 * the earlier key and unknown keys). Callers must still check that the
	 * account may be used; see Mcp_Auth::key_actor_user_id().
	 *
	 * @param string $id Key id.
	 */
	public static function user_of( string $id ): int {
		if ( self::LEGACY_ID === $id ) {
			return 0;
		}
		$keys = self::stored();
		return isset( $keys[ $id ] ) && is_array( $keys[ $id ] ) ? max( 0, (int) ( $keys[ $id ]['user'] ?? 0 ) ) : 0;
	}

	/**
	 * Change a key's name, expiry, pause or the account it works as. The key
	 * itself does not change, so apps keep the same key. Unknown fields are
	 * ignored.
	 *
	 * The earlier key (LEGACY_ID) has no stored row, so it supports none of
	 * these fields and this returns false for it.
	 *
	 * @param string               $id     Key id.
	 * @param array<string, mixed> $fields Any of: name (string), expires (unix time, 0 = never), paused (bool), user (user id, 0 = site's AI account).
	 * @return bool Whether the key was found and every given field was valid and saved.
	 */
	public static function update( string $id, array $fields ): bool {
		$keys = self::stored();
		if ( self::LEGACY_ID === $id || ! isset( $keys[ $id ] ) || ! is_array( $keys[ $id ] ) ) {
			return false;
		}

		$key     = $keys[ $id ];
		$changed = false;

		if ( array_key_exists( 'name', $fields ) ) {
			$name = is_scalar( $fields['name'] ) ? substr( trim( sanitize_text_field( (string) $fields['name'] ) ), 0, 80 ) : '';
			if ( '' === $name ) {
				return false;
			}
			$key['name'] = $name;
			$changed     = true;
		}

		if ( array_key_exists( 'expires', $fields ) ) {
			if ( ! is_numeric( $fields['expires'] ) || (int) $fields['expires'] < 0 ) {
				return false;
			}
			$key['expires'] = (int) $fields['expires'];
			$changed        = true;
		}

		if ( array_key_exists( 'paused', $fields ) ) {
			$paused = filter_var( $fields['paused'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $paused ) {
				return false;
			}
			$key['paused'] = $paused;
			$changed       = true;
		}

		if ( array_key_exists( 'user', $fields ) ) {
			$user = is_numeric( $fields['user'] ) ? (int) $fields['user'] : -1;
			// Only the site's AI account (0), a non-administrative user who can
			// edit posts, or the administrator who turned on "act as my account".
			if ( $user < 0 || ( $user > 0 && ! Mcp_Auth::key_user_usable( $user ) ) ) {
				return false;
			}
			$key['user'] = $user;
			$changed     = true;
		}

		if ( ! $changed ) {
			return false;
		}

		$keys[ $id ] = $key;
		update_option( self::OPTION, $keys, true );
		\SmartMCP\Admin\Dashboard_Data::flush();
		return true;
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
		\SmartMCP\Admin\Dashboard_Data::flush();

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
		\SmartMCP\Admin\Dashboard_Data::flush();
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
			Connection_Access::remove( 'key:' . self::LEGACY_ID );
			\SmartMCP\Admin\Dashboard_Data::flush();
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
		Connection_Access::remove( 'key:' . $id );
		\SmartMCP\Admin\Dashboard_Data::flush();

		return true;
	}

	/**
	 * The key id that matches a bearer token, or '' when none does. A paused
	 * or expired key does not match; last_refusal() then says why.
	 *
	 * @param string $token Bearer token.
	 */
	public static function match( string $token ): string {
		self::$refusal = '';
		if ( '' === $token ) {
			return '';
		}

		$hash = (string) wp_hash( $token, 'smartmcp_mcp' );
		foreach ( self::stored() as $id => $key ) {
			if ( is_array( $key ) && hash_equals( (string) ( $key['hash'] ?? '' ), $hash ) ) {
				$status = self::status_of( $key );
				if ( 'active' !== $status ) {
					self::$refusal = $status;
					return '';
				}
				return (string) $id;
			}
		}

		$legacy = (string) Settings::get_instance()->get( 'mcp_api_key', '' );
		return ( '' !== $legacy && hash_equals( $legacy, $hash ) ) ? self::LEGACY_ID : '';
	}

	/**
	 * Why the last match() refused a key that exists: 'paused', 'expired', or
	 * '' when it matched or no key matched the token.
	 */
	public static function last_refusal(): string {
		return self::$refusal;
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
