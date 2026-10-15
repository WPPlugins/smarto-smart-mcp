<?php
/**
 * Settings read tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Reads the site's core WordPress settings (general, reading,
 * discussion, permalinks).
 */
class Settings_Read_Tool extends Abstract_Tool {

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
		return 'settings_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Read the site\'s WordPress settings: general, reading, discussion and permalink configuration.', 'smarto-smart-mcp' );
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
					'enum'        => array( 'general', 'reading', 'discussion', 'permalinks', 'all' ),
					'description' => __( 'Settings group to read (default all).', 'smarto-smart-mcp' ),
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
		$group = isset( $arguments['group'] ) ? sanitize_key( (string) $arguments['group'] ) : 'all';

		$all = array();

		if ( 'all' === $group || 'general' === $group ) {
			$all['general'] = array(
				'blogname'        => get_option( 'blogname' ),
				'blogdescription' => get_option( 'blogdescription' ),
				'siteurl'         => get_option( 'siteurl' ),
				'home'            => get_option( 'home' ),
				'admin_email'     => get_option( 'admin_email' ),
				'timezone_string' => get_option( 'timezone_string' ),
				'date_format'     => get_option( 'date_format' ),
				'time_format'     => get_option( 'time_format' ),
				'start_of_week'   => (int) get_option( 'start_of_week' ),
				'language'        => get_locale(),
			);
		}

		if ( 'all' === $group || 'reading' === $group ) {
			$all['reading'] = array(
				'show_on_front'  => get_option( 'show_on_front' ),
				'page_on_front'  => (int) get_option( 'page_on_front' ),
				'page_for_posts' => (int) get_option( 'page_for_posts' ),
				'posts_per_page' => (int) get_option( 'posts_per_page' ),
				'blog_public'    => (int) get_option( 'blog_public' ),
			);
		}

		if ( 'all' === $group || 'discussion' === $group ) {
			$all['discussion'] = array(
				'default_comment_status' => get_option( 'default_comment_status' ),
				'default_ping_status'    => get_option( 'default_ping_status' ),
				'comments_notify'        => (int) get_option( 'comments_notify' ),
				'moderation_notify'      => (int) get_option( 'moderation_notify' ),
				'comment_moderation'     => (int) get_option( 'comment_moderation' ),
				'comment_registration'   => (int) get_option( 'comment_registration' ),
			);
		}

		if ( 'all' === $group || 'permalinks' === $group ) {
			$all['permalinks'] = array(
				'permalink_structure' => get_option( 'permalink_structure' ),
				'category_base'       => get_option( 'category_base' ),
				'tag_base'            => get_option( 'tag_base' ),
			);
		}

		return $this->success( $all );
	}
}
