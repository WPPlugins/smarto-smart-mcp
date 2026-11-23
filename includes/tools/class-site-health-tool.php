<?php
/**
 * Site health tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Runs WordPress's built-in Site Health checks and returns the report.
 * Read-only.
 */
class Site_Health_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_options';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'site_health';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Run the WordPress Site Health checks and return the health report (direct, performance, security).', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'group' => array(
					'type'        => 'string',
					'enum'        => array( 'direct', 'performance', 'security', 'all' ),
					'description' => __( 'Which health check groups to run (default all).', 'smarto-smart-mcp' ),
				),
			),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user     Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		if ( ! class_exists( 'WP_Site_Health' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		}

		// The Site Health tests call admin helper functions (get_core_updates,
		// get_plugin_updates, wp_check_php_version, ...) that only exist once
		// the admin include files are loaded. Load them the same way the
		// wp-admin/site-health.php page does, guarding each with
		// function_exists() so repeated calls are safe.
		if ( ! function_exists( 'get_core_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}

		if ( ! function_exists( 'get_plugin_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! function_exists( 'wp_check_php_version' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		if ( ! class_exists( 'WP_Site_Health' ) ) {
			return $this->error( __( 'Site Health is not available.', 'smarto-smart-mcp' ) );
		}

		$health = \WP_Site_Health::get_instance();
		$tests  = $health->get_tests();

		// WP_Site_Health::get_tests() returns only 'direct' and 'async' keys.
		// 'performance' and 'security' are admin-UI tabs, not test groups —
		// keep accepting them for backwards compatibility and return the
		// full report in that case.
		$group = isset( $arguments['group'] ) ? sanitize_key( (string) $arguments['group'] ) : 'all';

		$groups = array( 'direct', 'async' );

		$report = array();

		foreach ( $groups as $test_group ) {
			if ( 'all' !== $group && ! in_array( $group, array( $test_group, 'performance', 'security' ), true ) ) {
				continue;
			}

			$results = array();

			foreach ( (array) ( $tests[ $test_group ] ?? array() ) as $test ) {
				$test  = (array) $test;
				$label = $test['label'] ?? '';

				// WP's own site-status handler resolves a string test name to a
				// get_test_* method on the WP_Site_Health instance and runs it
				// through perform_test(). A bare string is not callable, so
				// calling it directly would produce an empty result.
				$callback = $test['test'] ?? null;

				if ( is_string( $callback ) ) {
					$method   = 'get_test_' . $callback;
					$callback = method_exists( $health, $method ) ? array( $health, $method ) : null;
				}

				$result = is_callable( $callback ) ? call_user_func( $callback ) : array();

				// Async tests are meant to run client-side via the REST API,
				// so their "test" entry is just a name with no runnable
				// callback. Report them as pending instead of unknown.
				if ( ! is_callable( $callback ) ) {
					$results[] = array(
						'label'  => $label,
						'status' => 'pending',
						'badge'  => '',
						'desc'   => __( 'This check runs asynchronously in the browser and is not available via the MCP tool.', 'smarto-smart-mcp' ),
						'test'   => 'async',
					);
					continue;
				}

				if ( is_array( $result ) ) {
					$results[] = array(
						'label'  => $label,
						'status' => $result['status'] ?? 'unknown',
						'badge'  => $result['badge']['label'] ?? '',
						'desc'   => $result['description'] ?? '',
						'test'   => $test_group,
					);
				}
			}

			$report[ $test_group ] = $results;
		}

		$data = array(
			'groups'  => $report,
			'message' => __( 'Site Health checks completed.', 'smarto-smart-mcp' ),
		);

		$fatals = \SmartMCP\Services\Fatal_Log::for_report();
		if ( $fatals ) {
			$data['recent_php_fatals']      = $fatals;
			$data['recent_php_fatals_note'] = __( 'PHP fatal errors that stopped a page, newest first, with the plugin or theme they came from. Error text is not kept. Recorded since Smart MCP started watching, so older ones are not listed.', 'smarto-smart-mcp' );
		}

		return $this->success( $data );
	}
}
