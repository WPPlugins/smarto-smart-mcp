<?php
/**
 * User tools (read-only in MVP).
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Search users. Read-only for the MVP.
 */
class User_Read_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'list_users';
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'user_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Search WordPress users with role filtering and account details.', 'smarto-smart-mcp' );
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
				'search' => array(
					'type'        => 'string',
					'description' => __( 'Search by login, email or name.', 'smarto-smart-mcp' ),
				),
				'role'   => array(
					'type'        => 'string',
					'description' => __( 'Filter by role, e.g. "administrator", "editor", "subscriber".', 'smarto-smart-mcp' ),
				),
				'limit'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 50,
					'description' => __( 'Maximum number of results.', 'smarto-smart-mcp' ),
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
		$args = array(
			'number' => min( 50, (int) ( $arguments['limit'] ?? 10 ) ),
			'fields' => array( 'ID', 'user_login', 'user_email', 'display_name', 'roles', 'user_registered' ),
		);

		if ( ! empty( $arguments['search'] ) ) {
			$args['search'] = sanitize_text_field( (string) $arguments['search'] );
		}

		if ( ! empty( $arguments['role'] ) ) {
			$args['role'] = sanitize_key( (string) $arguments['role'] );
		}

		$users   = get_users( $args );
		$results = array();

		foreach ( $users as $found ) {
			$results[] = array(
				'id'           => (int) $found->ID,
				'login'        => $found->user_login,
				'email'        => $found->user_email,
				'display_name' => $found->display_name,
				'roles'        => $found->roles,
				'registered'   => $found->user_registered,
				'last_seen'    => (string) get_user_meta( (int) $found->ID, 'last_login', true ),
			);
		}

		return $this->success( array( 'users' => $results ) );
	}
}
