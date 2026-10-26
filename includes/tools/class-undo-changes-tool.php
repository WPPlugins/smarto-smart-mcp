<?php
/**
 * Undo AI changes from a conversation.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Change_Tracker;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists restore points and undoes every change made in one conversation.
 */
class Undo_Changes_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'undo_changes';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Undo AI changes. list shows recent conversations with the posts and pages they changed or created. undo restores every post and page changed in a conversation to how it was before (content, title, status, Elementor data, custom fields) and moves posts created there to the trash. Media files are kept. Without session it undoes the current conversation. Use when the user says undo, revert or go back.', 'smarto-smart-mcp' );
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
				'action'  => array(
					'type' => 'string',
					'enum' => array( 'list', 'undo' ),
				),
				'session' => array(
					'type'        => 'string',
					'description' => __( 'Session from list. Omit for the current conversation.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		if ( 'list' === ( $arguments['action'] ?? '' ) ) {
			return $this->success( array( 'sessions' => Change_Tracker::sessions( $user ) ) );
		}

		if ( 'undo' !== ( $arguments['action'] ?? '' ) ) {
			return $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) );
		}

		$result = Change_Tracker::undo( (string) ( $arguments['session'] ?? '' ), $user );

		return is_wp_error( $result ) ? $this->error( $result->get_error_message() ) : $this->success( $result );
	}
}
