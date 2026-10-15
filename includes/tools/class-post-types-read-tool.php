<?php
/**
 * Read post types and post statuses.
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
 * Lists the content types and statuses registered on the site.
 */
class Post_Types_Read_Tool extends Abstract_Tool {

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
		return 'post_types_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'List the post types (including custom post types) and post statuses registered on the site, with labels, supported features and taxonomies.', 'smarto-smart-mcp' );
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
				'post_type' => array(
					'type'        => 'string',
					'description' => __( 'Optional. Return details for one post type only.', 'smarto-smart-mcp' ),
				),
			),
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
		$only  = sanitize_key( (string) ( $arguments['post_type'] ?? '' ) );
		$types = array();

		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( '' !== $only && $type->name !== $only ) {
				continue;
			}
			$types[] = array(
				'name'         => $type->name,
				'label'        => $type->label,
				'public'       => (bool) $type->public,
				'hierarchical' => (bool) $type->hierarchical,
				'supports'     => array_keys( get_all_post_type_supports( $type->name ) ),
				'taxonomies'   => get_object_taxonomies( $type->name ),
				'rest_base'    => $type->show_in_rest ? ( $type->rest_base ? $type->rest_base : $type->name ) : null,
				'can_create'   => user_can( $user, $type->cap->create_posts ),
			);
		}

		if ( '' !== $only && ! $types ) {
			return $this->error( __( 'Unknown post type.', 'smarto-smart-mcp' ) );
		}

		$statuses = array();
		foreach ( get_post_stati( array( 'show_in_admin_status_list' => true ), 'objects' ) as $status ) {
			$statuses[] = array(
				'name'   => $status->name,
				'label'  => $status->label,
				'public' => (bool) $status->public,
			);
		}

		return $this->success(
			array(
				'post_types' => $types,
				'statuses'   => $statuses,
			)
		);
	}
}
