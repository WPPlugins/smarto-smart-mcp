<?php
/**
 * Read custom fields of posts and terms.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads public custom fields (meta) of a post or term. Protected keys,
 * which start with an underscore and hold plugin internals, are never read.
 */
class Meta_Read_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'meta_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Read the public custom fields (meta) of a post, page, custom post type item or taxonomy term. Protected fields starting with "_" are not included.', 'smarto-smart-mcp' );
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
				'object_type' => array(
					'type'        => 'string',
					'enum'        => array( 'post', 'term' ),
					'description' => __( 'post (any post type) or term.', 'smarto-smart-mcp' ),
				),
				'object_id'   => array(
					'type'        => 'integer',
					'description' => __( 'Post ID or term ID.', 'smarto-smart-mcp' ),
				),
				'key'         => array(
					'type'        => 'string',
					'description' => __( 'Optional. Return one field only.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'object_type', 'object_id' ),
		);
	}

	/**
	 * Check the user may edit the object.
	 *
	 * @param string  $type Object type.
	 * @param int     $id   Object ID.
	 * @param WP_User $user Invoking user.
	 * @return string|null Error message, or null when allowed.
	 */
	public static function check_object( string $type, int $id, WP_User $user ): ?string {
		if ( 'post' === $type ) {
			$post = Content_Access::editable_post( $id, $user );
			return is_string( $post ) ? $post : null;
		}
		if ( 'term' === $type ) {
			$term = $id > 0 ? get_term( $id ) : null;
			if ( ! $term || is_wp_error( $term ) ) {
				return __( 'Term not found.', 'smarto-smart-mcp' );
			}
			return user_can( $user, 'edit_term', $term->term_id ) ? null : __( 'You are not allowed to edit this term.', 'smarto-smart-mcp' );
		}
		return __( 'object_type must be post or term.', 'smarto-smart-mcp' );
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$type  = sanitize_key( (string) ( $arguments['object_type'] ?? '' ) );
		$id    = (int) ( $arguments['object_id'] ?? 0 );
		$error = self::check_object( $type, $id, $user );
		if ( null !== $error ) {
			return $this->error( $error );
		}

		$key = isset( $arguments['key'] ) ? sanitize_text_field( (string) $arguments['key'] ) : '';
		if ( '' !== $key && is_protected_meta( $key, $type ) ) {
			return $this->error( __( 'Protected fields cannot be read with this tool.', 'smarto-smart-mcp' ) );
		}

		$all    = get_metadata( $type, $id );
		$fields = array();
		foreach ( (array) $all as $meta_key => $values ) {
			if ( is_protected_meta( (string) $meta_key, $type ) || ( '' !== $key && $meta_key !== $key ) ) {
				continue;
			}
			$values              = array_map( 'maybe_unserialize', (array) $values );
			$fields[ $meta_key ] = 1 === count( $values ) ? $values[0] : $values;
		}

		return $this->success(
			array(
				'object_type' => $type,
				'object_id'   => $id,
				'fields'      => $fields,
			)
		);
	}
}
