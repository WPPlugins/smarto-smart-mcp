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
		return __( 'Undo AI changes. list shows recent conversations with the posts, pages and products they changed or created, and the settings, users and orders. undo puts back everything changed in a conversation and moves posts and products created there to the trash (media files are kept). Two methods: restore_point (default) restores everything Smart MCP saved: content, title, status, Elementor data, custom fields, categories and tags, WooCommerce product data. revision restores the WordPress revision saved before the first change: title, content, excerpt and the Elementor design, the same as the Revisions screen; products have no revisions. Both save the current version as a revision first, so an undo can be reverted. Also puts back WooCommerce orders (items, addresses, payment, totals, status; order emails are not sent again), customers, and store, tax, shipping method, widget and menu settings changed in the conversation; orders created there go to the trash. Add-ons may undo their own items too, such as more site settings, users or Divi design settings; the result lists them. Anything changed again after the AI changed it (by a person, a payment or another plugin) is left as it is now and listed in left_as_is, as are refunds (the money was already returned) and user accounts created in the conversation (never deleted). Not covered: shipping zones, emails already sent, and changes made with PHP, WP-CLI or the REST API tool. Without session it undoes the current conversation. Use when the user says undo, revert or go back; ask which method only if the user mentions revisions.', 'smarto-smart-mcp' );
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
				'method'  => array(
					'type'        => 'string',
					'enum'        => array( 'restore_point', 'revision' ),
					'description' => __( 'undo only. restore_point (default) or revision (WordPress revisions).', 'smarto-smart-mcp' ),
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

		$method = 'revision' === ( $arguments['method'] ?? '' ) ? 'revision' : 'restore_point';
		$result = Change_Tracker::undo( (string) ( $arguments['session'] ?? '' ), $user, $method );

		return is_wp_error( $result ) ? $this->error( $result->get_error_message() ) : $this->success( $result );
	}
}
