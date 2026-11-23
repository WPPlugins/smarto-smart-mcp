<?php
/**
 * Rate limits for the MCP endpoint.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Mcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two cheap limits, chosen so normal traffic causes no database writes:
 *
 * - Failed sign-ins per client IP (wrong or missing key). Only failures are
 *   counted, so a working app never writes anything here.
 * - Requests per credential per minute, only when the site has a persistent
 *   object cache (counting in the database on every request would add the
 *   load this is meant to prevent).
 *
 * Behind Cloudflare the client IP comes from CF-Connecting-IP, but only when
 * the request really arrives from a Cloudflare address; otherwise the header
 * could be faked to dodge the limit.
 */
class Mcp_Rate_Limit {

	private const FAIL_PREFIX = 'smartmcp_mcp_fail_';

	private const WINDOW = 5 * MINUTE_IN_SECONDS;

	/**
	 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
	 */
	private const CLOUDFLARE = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
		'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/**
	 * Seconds to wait when this IP has failed too often, or 0.
	 */
	public static function blocked_for(): int {
		$data = get_transient( self::FAIL_PREFIX . md5( self::client_ip() ) );
		if ( ! is_array( $data ) || (int) $data['count'] < self::max_failures() ) {
			return 0;
		}
		return max( 1, (int) $data['until'] - time() );
	}

	/**
	 * Count one failed sign-in for this IP.
	 */
	public static function record_failure(): void {
		$key  = self::FAIL_PREFIX . md5( self::client_ip() );
		$data = get_transient( $key );
		$data = is_array( $data ) ? $data : array(
			'count' => 0,
			'until' => time() + self::WINDOW,
		);
		++$data['count'];
		set_transient( $key, $data, max( 1, (int) $data['until'] - time() ) );
	}

	/**
	 * Whether a credential is over its per-minute limit. Automatic (the
	 * default) counts only with a persistent object cache, as before. A limit
	 * an administrator sets applies everywhere; without an object cache it is
	 * counted in a short-lived transient.
	 *
	 * @param string $credential Credential id.
	 */
	public static function over_credential_limit( string $credential ): bool {
		if ( '' === $credential ) {
			return false;
		}
		$chosen = (int) \SmartMCP\Settings\Settings::get_instance()->get( 'mcp_rate_limit', 0 );
		if ( $chosen > 0 && ! wp_using_ext_object_cache() ) {
			$key   = 'smartmcp_rl_' . md5( $credential . gmdate( 'YmdHi' ) );
			$count = (int) get_transient( $key ) + 1;
			set_transient( $key, $count, 2 * MINUTE_IN_SECONDS );
			return $count > $chosen;
		}
		if ( ! wp_using_ext_object_cache() ) {
			return false;
		}
		$key   = 'cred_' . md5( $credential ) . '_' . gmdate( 'YmdHi' );
		$count = wp_cache_incr( $key, 1, 'smartmcp_rate' );
		if ( false === $count ) {
			wp_cache_add( $key, 1, 'smartmcp_rate', 2 * MINUTE_IN_SECONDS );
			$count = 1;
		}
		if ( $chosen > 0 ) {
			return $count > $chosen;
		}
		/**
		 * Filters the automatic requests per minute for one credential (object cache only).
		 *
		 * @param int $limit Requests per minute.
		 */
		return $count > (int) apply_filters( 'smartmcp_mcp_requests_per_minute', 600 );
	}

	/**
	 * Split an allowlist into valid entries (an IP or a CIDR range) and invalid lines.
	 *
	 * @param string $text One entry per line; commas and spaces also separate.
	 * @return array{valid: array<int, string>, invalid: array<int, string>}
	 */
	public static function parse_allowlist( string $text ): array {
		$out = array(
			'valid'   => array(),
			'invalid' => array(),
		);
		foreach ( preg_split( '/[\s,]+/', $text, -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			$entry = sanitize_text_field( $entry );
			if ( self::valid_entry( $entry ) ) {
				$out['valid'][] = strtolower( $entry );
			} else {
				$out['invalid'][] = $entry;
			}
		}
		$out['valid'] = array_values( array_unique( $out['valid'] ) );
		return $out;
	}

	/**
	 * Whether the client may reach the MCP endpoint: always when the allowlist is empty.
	 */
	public static function ip_allowed(): bool {
		$list = (string) \SmartMCP\Settings\Settings::get_instance()->get( 'mcp_ip_allowlist', '' );
		if ( '' === trim( $list ) ) {
			return true;
		}
		$ip = self::client_ip();
		foreach ( self::parse_allowlist( $list )['valid'] as $entry ) {
			if ( self::in_range( $ip, false === strpos( $entry, '/' ) ? $entry . '/' . ( false === strpos( $entry, ':' ) ? 32 : 128 ) : $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * An IP address, or a CIDR range with a sensible prefix.
	 *
	 * @param string $entry Entry.
	 */
	private static function valid_entry( string $entry ): bool {
		$parts = explode( '/', $entry );
		if ( count( $parts ) > 2 || ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( 1 === count( $parts ) ) {
			return true;
		}
		$max = false === strpos( $parts[0], ':' ) ? 32 : 128;
		return ctype_digit( $parts[1] ) && (int) $parts[1] >= 1 && (int) $parts[1] <= $max;
	}

	/**
	 * Failed sign-ins allowed per IP in five minutes.
	 */
	private static function max_failures(): int {
		/**
		 * Filters how many failed sign-ins one IP may make in five minutes.
		 *
		 * @param int $max Failed attempts.
		 */
		return max( 1, (int) apply_filters( 'smartmcp_mcp_max_failed_auth', 30 ) );
	}

	/**
	 * The client IP, with Cloudflare's visitor IP when the request comes through Cloudflare.
	 */
	public static function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = $remote;
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::is_cloudflare( $remote ) ) {
			$visitor = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( filter_var( $visitor, FILTER_VALIDATE_IP ) ) {
				$ip = $visitor;
			}
		}
		/**
		 * Filters the client IP used for MCP rate limits (for other proxies).
		 *
		 * @param string $ip     Client IP.
		 * @param string $remote REMOTE_ADDR.
		 */
		return (string) apply_filters( 'smartmcp_mcp_client_ip', $ip, $remote );
	}

	/**
	 * Whether an address is one of Cloudflare's.
	 *
	 * @param string $ip Address.
	 */
	private static function is_cloudflare( string $ip ): bool {
		foreach ( self::CLOUDFLARE as $range ) {
			if ( self::in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an address is inside a CIDR range (IPv4 or IPv6).
	 *
	 * @param string $ip    Address.
	 * @param string $range Range such as 203.0.113.0/24.
	 */
	private static function in_range( string $ip, string $range ): bool {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid addresses simply do not match.
		if ( false === $bin || false === strpos( $range, '/' ) ) {
			return false;
		}
		list( $subnet, $bits ) = explode( '/', $range );
		$net                   = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid ranges simply do not match.
		if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		return 0 === $rest || ( ( ord( $bin[ $bytes ] ) ^ ord( $net[ $bytes ] ) ) & ( 0xFF << ( 8 - $rest ) ) & 0xFF ) === 0;
	}
}
