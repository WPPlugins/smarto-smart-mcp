<?php
/**
 * Plugin abandoned check tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Flags installed plugins that look abandoned (no update for a long
 * time, low active installs, no WordPress.org data).
 */
class Plugin_Abandoned_Tool extends Abstract_Tool {

	/**
	 * Months without an update considered "abandoned".
	 */
	private const ABANDONED_MONTHS = 24;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'read';
		$this->risk       = self::RISK_LOW;
		$this->internal   = true;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'plugin_abandoned_check';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Detect installed plugins that appear abandoned: no updates for two years, few active installs, or missing from WordPress.org.', 'smarto-smart-mcp' );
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
				'slug'   => array(
					'type'        => 'string',
					'description' => __( 'Check a single plugin slug.', 'smarto-smart-mcp' ),
				),
				'months' => array(
					'type'        => 'integer',
					'description' => __( 'Months without an update to consider abandoned (default 24).', 'smarto-smart-mcp' ),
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
		$only_slug = isset( $arguments['slug'] ) ? sanitize_key( (string) $arguments['slug'] ) : '';
		$months    = isset( $arguments['months'] ) ? min( 60, max( 3, (int) $arguments['months'] ) ) : self::ABANDONED_MONTHS;

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		$results = array();

		foreach ( $plugins as $file => $data ) {
			$slug = dirname( $file );

			if ( '' !== $only_slug && $slug !== $only_slug ) {
				continue;
			}

			$findings = $this->analyze( $slug, $months );

			if ( $findings['abandoned'] ) {
				$results[] = $findings;
			}
		}

		return $this->success(
			array(
				'count'     => count( $results ),
				'abandoned' => $results,
			)
		);
	}

	/**
	 * Analyze a single plugin slug.
	 *
	 * @param string $slug   Plugin slug.
	 * @param int    $months Abandonment threshold in months.
	 * @return array<string, mixed>
	 */
	private function analyze( string $slug, int $months ): array {
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}

		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array(
					'active_installs' => true,
					'last_updated'    => true,
				),
			)
		);

		if ( is_wp_error( $api ) ) {
			// Not on WordPress.org at all.
			return array(
				'slug'      => $slug,
				'abandoned' => true,
				'reason'    => 'not_on_wporg',
				'note'      => __( 'Plugin is not listed on WordPress.org.', 'smarto-smart-mcp' ),
			);
		}

		$last_updated    = (string) ( $api->last_updated ?? '' );
		$active_installs = (int) ( $api->active_installs ?? 0 );
		$updated_months  = $this->months_since( $last_updated );

		$reasons = array();

		if ( '' !== $last_updated && $updated_months > $months ) {
			$reasons[] = sprintf(
				/* translators: %d: Number of months. */
				__( 'No update in %d months.', 'smarto-smart-mcp' ),
				$updated_months
			);
		}

		if ( '' !== $last_updated && $active_installs < 1000 ) {
			$reasons[] = __( 'Very low active installs.', 'smarto-smart-mcp' );
		}

		return array(
			'slug'            => $slug,
			'abandoned'       => ! empty( $reasons ),
			'reasons'         => $reasons,
			'last_updated'    => $last_updated,
			'active_installs' => $active_installs,
			'current_version' => (string) ( $api->version ?? '' ),
		);
	}

	/**
	 * Months since a date string, or null when unparseable.
	 *
	 * @param string $date Date string.
	 * @return int|null
	 */
	private function months_since( string $date ): ?int {
		$timestamp = strtotime( $date );

		if ( false === $timestamp ) {
			return null;
		}

		return (int) floor( ( time() - $timestamp ) / MONTH_IN_SECONDS );
	}
}
