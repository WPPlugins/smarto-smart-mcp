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
	 * Whether a credential is over its per-minute limit. Only counts with a
	 * persistent object cache; without one it never limits.
	 *
	 * @param string $credential Credential id.
	 */
	public static function over_credential_limit( string $credential ): bool {
		if ( '' === $credential || ! wp_using_ext_object_cache() ) {
			return false;
		}
		$key   = 'cred_' . md5( $credential ) . '_' . gmdate( 'YmdHi' );
		$count = wp_cache_incr( $key, 1, 'smartmcp_rate' );
		if ( false === $count ) {
			wp_cache_add( $key, 1, 'smartmcp_rate', 2 * MINUTE_IN_SECONDS );
			$count = 1;
		}
		/**
		 * Filters the requests one credential may send per minute (object cache only).
		 *
		 * @param int $limit Requests per minute.
		 */
		return $count > (int) apply_filters( 'smartmcp_mcp_requests_per_minute', 600 );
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
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid addresses simply do not match.
		if ( false === $bin ) {
			return false;
		}
		foreach ( self::CLOUDFLARE as $range ) {
			list( $subnet, $bits ) = explode( '/', $range );
			$net                   = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixed list.
			if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
				continue;
			}
			$bits  = (int) $bits;
			$bytes = intdiv( $bits, 8 );
			if ( substr( $bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
				continue;
			}
			$rest = $bits % 8;
			if ( 0 === $rest || ( ( ord( $bin[ $bytes ] ) ^ ord( $net[ $bytes ] ) ) & ( 0xFF << ( 8 - $rest ) ) & 0xFF ) === 0 ) {
				return true;
			}
		}
		return false;
	}
}
