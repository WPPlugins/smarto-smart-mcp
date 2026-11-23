<?php
/**
 * Smart MCP site check in WordPress Site Health.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Rest\Rest_Connect_Controller;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the Dashboard site check to Tools > Site Health.
 */
final class Site_Health {

	/**
	 * Hook the test.
	 */
	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'add_test' ) );
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
	}

	/**
	 * Register the async test, which Site Health runs through REST so the page itself stays fast.
	 *
	 * @param array<string, mixed> $tests Tests.
	 * @return array<string, mixed>
	 */
	public static function add_test( $tests ) {
		$tests['async']['smartmcp_connection'] = array(
			'label'             => __( 'Smart MCP can be reached by AI apps', 'smarto-smart-mcp' ),
			'test'              => rest_url( 'smart-mcp/v1/site-health' ),
			'has_rest'          => true,
			'async_direct_test' => array( self::class, 'run' ),
		);
		return $tests;
	}

	/**
	 * REST route the Site Health screen calls for the test.
	 */
	public static function register_route(): void {
		register_rest_route(
			'smart-mcp/v1',
			'/site-health',
			array(
				'methods'             => 'GET',
				'callback'            => static fn() => rest_ensure_response( self::run() ),
				'permission_callback' => static fn() => current_user_can( 'view_site_health_checks' ),
			)
		);
	}

	/**
	 * Run the checks and report the worst result.
	 *
	 * @return array<string, mixed>
	 */
	public static function run(): array {
		$checks = (array) ( ( new Rest_Connect_Controller() )->checks()->get_data()['checks'] ?? array() );
		$bad    = array_filter( $checks, static fn( $c ) => in_array( $c['status'] ?? '', array( 'warn', 'fail' ), true ) );
		$fail   = (bool) array_filter( $bad, static fn( $c ) => 'fail' === ( $c['status'] ?? '' ) );
		$items  = '';
		foreach ( $bad as $check ) {
			$items .= '<li><strong>' . esc_html( (string) $check['label'] ) . ':</strong> ' . esc_html( (string) $check['text'] ) . '</li>';
		}

		return array(
			'label'       => $bad ? __( 'Smart MCP found something to review', 'smarto-smart-mcp' ) : __( 'Smart MCP can be reached by AI apps', 'smarto-smart-mcp' ),
			'status'      => $fail ? 'critical' : ( $bad ? 'recommended' : 'good' ),
			'badge'       => array(
				'label' => __( 'Smart MCP', 'smarto-smart-mcp' ),
				'color' => 'blue',
			),
			'description' => $bad ? '<ul>' . $items . '</ul>' : '<p>' . esc_html__( 'All Smart MCP checks passed.', 'smarto-smart-mcp' ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_DASHBOARD ) ) . '">' . esc_html__( 'Open the Smart MCP Dashboard', 'smarto-smart-mcp' ) . '</a></p>',
			'test'        => 'smartmcp_connection',
		);
	}
}
