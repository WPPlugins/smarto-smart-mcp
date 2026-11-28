<?php
/**
 * Shared helpers for the form plugin tools.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Integrations;

use SmartMCP\Tools\Abstract_Tool;
use SmartMCP\Tools\Content_Access;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base for tools that work with a form plugin's forms through its own API.
 * Forms are content (posts of the plugin's post type); the plugin's global
 * settings are never changed.
 */
abstract class Form_Tool_Base extends Abstract_Tool {

	/**
	 * Most entries returned per call.
	 */
	protected const MAX_LIMIT = 50;

	/**
	 * Actions that only read.
	 *
	 * @var string[]
	 */
	protected array $read_actions = array();

	/**
	 * Actions that cannot be undone.
	 *
	 * @var string[]
	 */
	protected array $high_actions = array();

	/**
	 * Reads are low risk, permanent deletes high.
	 *
	 * @param array<string, mixed> $args Arguments.
	 */
	public function get_risk_for_args( array $args ): string {
		$action = (string) ( $args['action'] ?? '' );
		if ( in_array( $action, $this->read_actions, true ) ) {
			return self::RISK_LOW;
		}
		return in_array( $action, $this->high_actions, true ) ? self::RISK_HIGH : self::RISK_MEDIUM;
	}

	/**
	 * Run a callback as the acting user, so the form plugin's own capability
	 * checks (which read the current user) apply to that user.
	 *
	 * @param WP_User  $user     Acting user.
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	protected function as_user( WP_User $user, callable $callback ) {
		$previous = get_current_user_id();
		if ( $previous === $user->ID ) {
			return $callback();
		}
		wp_set_current_user( $user->ID );
		try {
			return $callback();
		} finally {
			wp_set_current_user( $previous );
		}
	}

	/**
	 * HTML with only the tags allowed in post content.
	 *
	 * @param mixed $html HTML.
	 */
	protected function clean_html( $html ): string {
		return trim( Content_Access::clean_html( (string) $html ) );
	}

	/**
	 * One line of plain text without line breaks (mail headers, addresses).
	 *
	 * @param mixed $text Text.
	 */
	protected function one_line( $text ): string {
		return trim( (string) preg_replace( '/[\r\n\t]+/', ' ', wp_check_invalid_utf8( (string) $text ) ) );
	}

	/**
	 * Integer argument.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param string               $key  Key.
	 */
	protected function int_arg( array $args, string $key ): int {
		return isset( $args[ $key ] ) ? absint( $args[ $key ] ) : 0;
	}

	/**
	 * Entries limit and offset.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array{0:int,1:int}
	 */
	protected function paging( array $args ): array {
		$limit = isset( $args['limit'] ) ? max( 1, min( self::MAX_LIMIT, absint( $args['limit'] ) ) ) : 20;
		return array( $limit, $this->int_arg( $args, 'offset' ) );
	}

	/**
	 * Posts and pages whose content contains one of the needles (a shortcode or
	 * block of a form), newest first.
	 *
	 * @param string[] $needles Up to three texts to look for.
	 * @return array<int, array<string, mixed>>
	 */
	protected function used_in( array $needles ): array {
		global $wpdb;
		$needles = array_slice( array_values( array_filter( array_map( 'strval', $needles ) ) ), 0, 3 );
		if ( ! $needles ) {
			return array();
		}
		$needles = array_pad( $needles, 3, $needles[0] );
		$likes   = array_map( static fn( $n ) => '%' . $wpdb->esc_like( $n ) . '%', $needles );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A fresh read of where a form is placed.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_type, post_status FROM {$wpdb->posts} WHERE ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) AND post_type NOT IN ( 'revision', 'wpcf7_contact_form', 'wpforms' ) AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) ORDER BY ID DESC LIMIT 20", $likes[0], $likes[1], $likes[2] ) );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'id'     => (int) $row->ID,
				'title'  => (string) $row->post_title,
				'type'   => (string) $row->post_type,
				'status' => (string) $row->post_status,
			);
		}
		return $out;
	}
}
