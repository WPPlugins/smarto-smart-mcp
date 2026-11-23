<?php
/**
 * Hosting checks for the chat.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compares the server settings that matter for the chat with what Smart MCP
 * needs, and keeps the result of the live reply test.
 */
final class Host_Check {

	public const TEST_OPTION = 'smartmcp_host_stream_test';

	/**
	 * Every check: id, label, recommended, current, status (ok, warn, fail) and help.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function checks(): array {
		$checks = array();

		$php      = PHP_VERSION;
		$checks[] = array(
			'id'          => 'php',
			'label'       => __( 'PHP version', 'smarto-smart-mcp' ),
			'recommended' => '8.1 or newer',
			'current'     => $php,
			'status'      => version_compare( $php, '8.1', '>=' ) ? 'ok' : 'warn',
			'help'        => __( 'PHP 8.0 works, but newer versions are faster and get security updates. Your host can switch the PHP version in its control panel.', 'smarto-smart-mcp' ),
		);

		$limit    = (int) ini_get( 'max_execution_time' );
		$raise    = self::can_raise_time_limit();
		$checks[] = array(
			'id'          => 'time_limit',
			'label'       => __( 'PHP time limit', 'smarto-smart-mcp' ),
			'recommended' => __( '120 seconds or more', 'smarto-smart-mcp' ),
			'current'     => 0 === $limit ? __( 'No limit', 'smarto-smart-mcp' ) : sprintf( /* translators: %d: seconds */ __( '%d seconds', 'smarto-smart-mcp' ), $limit ) . ( $raise && 0 !== $limit && $limit < 120 ? ' ' . __( '(Smart MCP raises it for the chat)', 'smarto-smart-mcp' ) : '' ),
			'status'      => ( 0 === $limit || $limit >= 120 || $raise ) ? 'ok' : 'warn',
			'help'        => __( 'Long AI tasks need time. Ask your host to set max_execution_time to 120 or more, or to allow set_time_limit().', 'smarto-smart-mcp' ),
		);

		$memory   = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$checks[] = array(
			'id'          => 'memory',
			'label'       => __( 'PHP memory', 'smarto-smart-mcp' ),
			'recommended' => '256M',
			'current'     => (string) ini_get( 'memory_limit' ),
			'status'      => ( $memory < 0 || $memory >= 256 * MB_IN_BYTES ) ? 'ok' : ( $memory >= 128 * MB_IN_BYTES ? 'warn' : 'fail' ),
			'help'        => __( 'Big pages and long conversations need memory. Ask your host for a memory_limit of 256M, or set WP_MEMORY_LIMIT in wp-config.php.', 'smarto-smart-mcp' ),
		);

		$curl     = function_exists( 'curl_version' );
		$checks[] = array(
			'id'          => 'curl',
			'label'       => __( 'cURL and OpenSSL', 'smarto-smart-mcp' ),
			'recommended' => __( 'Installed', 'smarto-smart-mcp' ),
			'current'     => $curl && extension_loaded( 'openssl' ) ? __( 'Installed', 'smarto-smart-mcp' ) : __( 'Missing', 'smarto-smart-mcp' ),
			'status'      => $curl && extension_loaded( 'openssl' ) ? 'ok' : 'fail',
			'help'        => __( 'Smart MCP talks to AI services over secure connections. Ask your host to turn on the PHP cURL and OpenSSL extensions.', 'smarto-smart-mcp' ),
		);

		$zlib     = filter_var( ini_get( 'zlib.output_compression' ), FILTER_VALIDATE_BOOLEAN );
		$checks[] = array(
			'id'          => 'compression',
			'label'       => __( 'PHP output compression', 'smarto-smart-mcp' ),
			'recommended' => __( 'Off', 'smarto-smart-mcp' ),
			'current'     => $zlib ? __( 'On', 'smarto-smart-mcp' ) : __( 'Off', 'smarto-smart-mcp' ),
			'status'      => $zlib ? 'warn' : 'ok',
			'help'        => __( 'With zlib.output_compression on, replies arrive all at once at the end instead of live. Ask your host to turn it off; your web server can still compress pages.', 'smarto-smart-mcp' ),
		);

		$proxy = self::proxy();
		if ( '' !== $proxy ) {
			$checks[] = array(
				'id'          => 'proxy',
				'label'       => __( 'Proxy or CDN', 'smarto-smart-mcp' ),
				'recommended' => __( 'Allows long requests', 'smarto-smart-mcp' ),
				'current'     => $proxy,
				'status'      => 'warn',
				'help'        => __( 'Requests to your site pass through a proxy that can stop long requests (Cloudflare stops them after 100 seconds). Smart MCP keeps the chat connection busy, but very long tasks work best in small steps.', 'smarto-smart-mcp' ),
			);
		}

		$checks[] = self::stream_check();
		return $checks;
	}

	/**
	 * Overall status: ok, warn or fail.
	 *
	 * @param array<int, array<string, string>> $checks Checks.
	 */
	public static function summary( array $checks ): string {
		$statuses = array_column( $checks, 'status' );
		if ( in_array( 'fail', $statuses, true ) ) {
			return 'fail';
		}
		return in_array( 'warn', $statuses, true ) ? 'warn' : 'ok';
	}

	/**
	 * Save the live reply test result from the browser.
	 *
	 * @param array<string, mixed> $result Result.
	 */
	public static function save_test( array $result ): void {
		update_option(
			self::TEST_OPTION,
			array(
				'time'     => time(),
				'complete' => ! empty( $result['complete'] ),
				'buffered' => ! empty( $result['buffered'] ),
				'seconds'  => max( 0, min( 600, (int) ( $result['seconds'] ?? 0 ) ) ),
				'server'   => sanitize_text_field( (string) ( $result['server'] ?? '' ) ),
			),
			false
		);
	}

	/**
	 * Raise the time limit for a long request when the host allows it.
	 *
	 * @param int $seconds Seconds.
	 */
	public static function raise_time_limit( int $seconds = 300 ): void {
		if ( self::can_raise_time_limit() ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A chat reply with several AI steps may take minutes; raised only for these requests.
			set_time_limit( $seconds );
		}
		wp_raise_memory_limit( 'admin' );
	}

	/**
	 * Whether set_time_limit() may be called.
	 */
	private static function can_raise_time_limit(): bool {
		if ( ! function_exists( 'set_time_limit' ) ) {
			return false;
		}
		$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
		return ! in_array( 'set_time_limit', $disabled, true );
	}

	/**
	 * Proxy in front of the site, when the request shows one.
	 */
	private static function proxy(): string {
		if ( ! empty( $_SERVER['HTTP_CF_RAY'] ) ) {
			return 'Cloudflare';
		}
		if ( ! empty( $_SERVER['HTTP_X_SUCURI_CLIENTIP'] ) ) {
			return 'Sucuri';
		}
		return '';
	}

	/**
	 * The live reply test as a check row.
	 *
	 * @return array<string, string>
	 */
	private static function stream_check(): array {
		$test = get_option( self::TEST_OPTION, array() );
		$row  = array(
			'id'          => 'stream',
			'label'       => __( 'Live replies', 'smarto-smart-mcp' ),
			'recommended' => __( 'Arrive live, connection stays open', 'smarto-smart-mcp' ),
			'current'     => __( 'Not tested yet', 'smarto-smart-mcp' ),
			'status'      => 'warn',
			'help'        => __( 'Run the live reply test to check that replies arrive as they are written and that your host keeps the connection open.', 'smarto-smart-mcp' ),
		);
		if ( ! is_array( $test ) || empty( $test['time'] ) ) {
			return $row;
		}
		$when = human_time_diff( (int) $test['time'] ) . ' ' . __( 'ago', 'smarto-smart-mcp' );
		$host = '' !== (string) $test['server'] ? ', ' . $test['server'] : '';
		if ( $test['complete'] && ! $test['buffered'] ) {
			$row['current'] = __( 'Works', 'smarto-smart-mcp' ) . ' (' . $when . $host . ')';
			$row['status']  = 'ok';
			$row['help']    = '';
		} elseif ( $test['buffered'] ) {
			$row['current'] = __( 'Replies arrive all at once', 'smarto-smart-mcp' ) . ' (' . $when . $host . ')';
			$row['help']    = __( 'Something on the server holds the reply until it is finished, usually a cache, compression or a proxy. The chat still works, but you see the answer only at the end. Ask your host to turn off response buffering for /wp-json/.', 'smarto-smart-mcp' );
		} else {
			/* translators: %d: seconds */
			$row['current'] = sprintf( __( 'Connection closed after %d seconds', 'smarto-smart-mcp' ), (int) $test['seconds'] ) . ' (' . $when . $host . ')';
			$row['status']  = 'fail';
			$row['help']    = __( 'Your host or a proxy ends requests early, so big tasks get cut off. Ask the AI for smaller steps, ask your host to raise the request timeout, or use Claude, ChatGPT or another AI app from Smart MCP > Connections for long jobs.', 'smarto-smart-mcp' );
		}
		return $row;
	}
}
