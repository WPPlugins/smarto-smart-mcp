<?php
/**
 * Remembers the last PHP fatal errors and which plugin or theme caused them.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores names and numbers only (source, file inside it, line, time), never the
 * error text, so the list is safe to show in the Dashboard and to the AI. Kept
 * in a small option, so it can be read even when signed-in requests fail.
 */
final class Fatal_Log {

	public const OPTION = 'smartmcp_fatals';

	private const KEEP = 10;

	/**
	 * Start watching for fatal errors.
	 */
	public static function register(): void {
		register_shutdown_function( array( self::class, 'capture' ) );
		// WordPress's own fatal error page ends the request before later shutdown functions run, so read the error there too.
		add_filter( 'wp_php_error_message', array( self::class, 'capture_from_message' ), 10, 2 );
	}

	/**
	 * Record the error WordPress is about to show its error page for. The message is passed on unchanged.
	 *
	 * @param mixed $message Error page message.
	 * @param mixed $error   Error from error_get_last().
	 * @return mixed
	 */
	public static function capture_from_message( $message, $error = null ) {
		if ( is_array( $error ) ) {
			self::record( $error );
		}
		return $message;
	}

	/**
	 * At the end of a request, record the error that stopped it, if there was one.
	 */
	public static function capture(): void {
		$error = error_get_last();
		if ( $error ) {
			self::record( $error );
		}
	}

	/**
	 * Store one fatal error.
	 *
	 * @param array<string, mixed> $error Error from error_get_last().
	 */
	private static function record( array $error ): void {
		if ( ! isset( $error['type'], $error['file'], $error['line'] ) || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			return;
		}

		$source = self::source( (string) $error['file'] );
		$entry  = array(
			'time'   => time(),
			'type'   => self::type_label( (int) $error['type'] ),
			'kind'   => $source['kind'],
			'source' => $source['name'],
			'file'   => $source['file'],
			'line'   => (int) $error['line'],
			'where'  => self::request_kind(),
			'count'  => 1,
		);

		$list = self::all();
		$last = $list[0] ?? null;
		if ( $last && $last['source'] === $entry['source'] && $last['file'] === $entry['file'] && $last['line'] === $entry['line'] ) {
			// The same fatal on every page load: count it, and write at most once a minute.
			if ( $entry['time'] - (int) $last['time'] < 60 ) {
				return;
			}
			$entry['count'] = (int) $last['count'] + 1;
			array_shift( $list );
		}

		array_unshift( $list, $entry );
		try {
			update_option( self::OPTION, array_slice( $list, 0, self::KEEP ), false );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * The recorded fatals, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/**
	 * Fatals recorded in the last number of seconds.
	 *
	 * @param int $seconds Window.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $seconds = DAY_IN_SECONDS ): array {
		$since = time() - $seconds;
		return array_values( array_filter( self::all(), static fn( $e ) => (int) ( $e['time'] ?? 0 ) >= $since ) );
	}

	/**
	 * Which plugin, theme or part of WordPress a file belongs to.
	 *
	 * @param string $file Absolute file path.
	 * @return array{kind: string, name: string, file: string}
	 */
	public static function source( string $file ): array {
		$file  = wp_normalize_path( $file );
		$roots = array(
			'plugin'    => wp_normalize_path( WP_PLUGIN_DIR ),
			'mu-plugin' => wp_normalize_path( WPMU_PLUGIN_DIR ),
			'theme'     => wp_normalize_path( get_theme_root() ),
		);
		foreach ( $roots as $kind => $root ) {
			$root = trailingslashit( $root );
			if ( 0 === strpos( $file, $root ) ) {
				$parts = explode( '/', substr( $file, strlen( $root ) ), 2 );
				return array(
					'kind' => $kind,
					'name' => $parts[0],
					'file' => $parts[1] ?? $parts[0],
				);
			}
		}

		$abspath = trailingslashit( wp_normalize_path( ABSPATH ) );
		if ( 0 === strpos( $file, $abspath . 'wp-admin/' ) || 0 === strpos( $file, $abspath . 'wp-includes/' ) ) {
			return array(
				'kind' => 'core',
				'name' => 'WordPress',
				'file' => substr( $file, strlen( $abspath ) ),
			);
		}

		return array(
			'kind' => 'other',
			'name' => '',
			'file' => basename( $file ),
		);
	}

	/**
	 * Plain wording for the Dashboard and the AI.
	 *
	 * @param array<string, mixed> $entry Recorded fatal.
	 */
	public static function describe( array $entry ): string {
		$name = 'core' === $entry['kind'] ? 'WordPress' : ( '' !== $entry['source'] ? $entry['source'] : __( 'a file outside plugins and themes', 'smarto-smart-mcp' ) );
		return sprintf(
			/* translators: 1: plugin or theme name, 2: file, 3: line number, 4: date and time, 5: number of times. */
			__( '%1$s (%2$s, line %3$d), last on %4$s, %5$d time(s)', 'smarto-smart-mcp' ),
			$name,
			(string) $entry['file'],
			(int) $entry['line'],
			wp_date( 'Y-m-d H:i', (int) $entry['time'] ),
			(int) $entry['count']
		);
	}

	/**
	 * Fatals in a form the AI can read.
	 *
	 * @param int $limit How many to return.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_report( int $limit = 5 ): array {
		$out = array();
		foreach ( array_slice( self::all(), 0, $limit ) as $entry ) {
			$out[] = array(
				'source_type' => $entry['kind'],
				'source'      => $entry['source'],
				'file'        => $entry['file'],
				'line'        => (int) $entry['line'],
				'error_type'  => $entry['type'],
				'request'     => $entry['where'],
				'times'       => (int) $entry['count'],
				'last_at'     => gmdate( 'c', (int) $entry['time'] ),
			);
		}
		return $out;
	}

	/**
	 * Name of an error level.
	 *
	 * @param int $type PHP error level.
	 */
	private static function type_label( int $type ): string {
		switch ( $type ) {
			case E_PARSE:
				return 'parse error';
			case E_COMPILE_ERROR:
			case E_CORE_ERROR:
				return 'compile error';
		}
		return 'fatal error';
	}

	/**
	 * What kind of request was running.
	 */
	private static function request_kind(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'wp-cli';
		}
		if ( wp_doing_cron() ) {
			return 'cron';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		if ( wp_doing_ajax() ) {
			return 'ajax';
		}
		return is_admin() ? 'admin' : 'front';
	}
}
