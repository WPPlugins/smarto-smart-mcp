<?php
/**
 * Update or delete custom fields of posts and terms.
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
 * Sets or deletes public custom fields (meta) on a post or term. Protected
 * keys are refused, WordPress's per-key meta capabilities are enforced and
 * values are sanitized like post content.
 */
class Meta_Manage_Tool extends Abstract_Tool {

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
		return 'meta_manage';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Set or delete a public custom field (meta) on a post, page, custom post type item or taxonomy term. Protected fields starting with "_" cannot be changed.', 'smarto-smart-mcp' );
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
				'action'      => array(
					'type'        => 'string',
					'enum'        => array( 'update', 'delete' ),
					'description' => __( 'update sets the value (creating the field if needed). delete removes the field.', 'smarto-smart-mcp' ),
				),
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
					'description' => __( 'Field name.', 'smarto-smart-mcp' ),
				),
				'value'       => array(
					'type'        => 'string',
					'description' => __( 'New value for update, as text.', 'smarto-smart-mcp' ),
				),
				'value_json'  => array(
					'type'        => 'string',
					'description' => __( 'Optional. A JSON list or object to store instead of value, for structured fields.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action', 'object_type', 'object_id', 'key' ),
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
		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );
		$type   = sanitize_key( (string) ( $arguments['object_type'] ?? '' ) );
		$id     = (int) ( $arguments['object_id'] ?? 0 );
		$key    = sanitize_text_field( (string) ( $arguments['key'] ?? '' ) );

		$error = Meta_Read_Tool::check_object( $type, $id, $user );
		if ( null !== $error ) {
			return $this->error( $error );
		}
		if ( '' === $key || strlen( $key ) > 255 ) {
			return $this->error( __( 'Enter a field name.', 'smarto-smart-mcp' ) );
		}
		if ( 'post' === $type && in_array( strtolower( $key ), array( '_thumbnail_id', 'thumbnail', 'featured_image', 'featured_media', 'categories', 'category', 'tags', 'tag', 'post_tag' ), true ) ) {
			return $this->error( __( 'Nothing was changed. Categories, tags and the featured image are not custom fields: use the categories, tags or featured_image_id fields of post_edit.', 'smarto-smart-mcp' ) );
		}
		if ( is_protected_meta( $key, $type ) ) {
			return $this->error( __( 'Protected fields cannot be changed with this tool.', 'smarto-smart-mcp' ) );
		}

		// WordPress maps these to the right per-key capability (e.g. edit_post_meta).
		$cap = ( 'delete' === $action ? 'delete_' : 'edit_' ) . $type . '_meta';
		if ( ! user_can( $user, $cap, $id, $key ) ) {
			return $this->error( __( 'You are not allowed to change this field.', 'smarto-smart-mcp' ) );
		}

		if ( 'update' === $action ) {
			if ( isset( $arguments['value_json'] ) && '' !== (string) $arguments['value_json'] ) {
				$decoded = json_decode( (string) $arguments['value_json'], true );
				if ( ! is_array( $decoded ) ) {
					return $this->error( __( 'value_json must be a JSON list or object.', 'smarto-smart-mcp' ) );
				}
				$value = Content_Access::clean_value( $decoded );
			} elseif ( array_key_exists( 'value', $arguments ) && is_scalar( $arguments['value'] ) ) {
				$value = Content_Access::clean_value( (string) $arguments['value'] );
			} else {
				return $this->error( __( 'Provide a value.', 'smarto-smart-mcp' ) );
			}
			$acf = 'post' === $type ? Post_Fields::acf_field_key( $key, $id ) : '';
			if ( '' !== $acf ) {
				update_field( $acf, $value, $id );
			} else {
				// Meta functions expect slashed input.
				update_metadata( $type, $id, wp_slash( $key ), wp_slash( $value ) );
			}
			return $this->success(
				array(
					'object_type' => $type,
					'object_id'   => $id,
					'key'         => $key,
					'value'       => get_metadata( $type, $id, $key, true ),
				)
			);
		}

		if ( 'delete' === $action ) {
			if ( ! metadata_exists( $type, $id, $key ) ) {
				return $this->error( __( 'Field not found.', 'smarto-smart-mcp' ) );
			}
			delete_metadata( $type, $id, wp_slash( $key ) );
			return $this->success(
				array(
					'object_type' => $type,
					'object_id'   => $id,
					'key'         => $key,
					'deleted'     => true,
				)
			);
		}

		return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
	}
}
