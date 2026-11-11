<?php
/**
 * Create posts/pages.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Create a new post or page.
 */
class Post_Create_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'publish_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'post_create';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Create a new WordPress post or page. Can duplicate an existing post with copy_from. Can also set status, schedule date, excerpt, slug, categories (created if missing), tags and the featured image in the same call.', 'smarto-smart-mcp' );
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
				'title'     => array(
					'type'        => 'string',
					'description' => __( 'Post title.', 'smarto-smart-mcp' ),
				),
				'content'   => array(
					'type'        => 'string',
					'description' => __( 'Post content (HTML or block markup).', 'smarto-smart-mcp' ),
				),
				'copy_from' => array(
					'type'        => 'integer',
					'description' => __( 'ID of a post or page to duplicate. Copies its body, excerpt, categories, tags, featured image and builder design; other fields here override the copy.', 'smarto-smart-mcp' ),
				),
				'post_type' => array(
					'type'        => 'string',
					'description' => __( 'Post type: post (default), page, or a custom post type slug from site_structure, e.g. product or event.', 'smarto-smart-mcp' ),
				),
			) + Post_Fields::schema(),
			'required'   => array(),
		);
	}

	/**
	 * Copy terms and custom fields (including builder data) to the duplicate.
	 *
	 * @param \WP_Post $source  Original post.
	 * @param int      $post_id New post ID.
	 */
	private static function copy_extras( \WP_Post $source, int $post_id ): void {
		foreach ( get_object_taxonomies( $source->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $source->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_set_object_terms( $post_id, $terms, $taxonomy );
			}
		}

		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_elementor_css' );
		foreach ( get_post_meta( $source->ID ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $post_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user     Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$fields = Post_Fields::post_data( $arguments, 'draft' );
		if ( is_string( $fields ) ) {
			return $this->error( $fields );
		}
		unset( $fields['edit_date'] );

		$post_type = sanitize_key( (string) ( $arguments['post_type'] ?? 'post' ) );
		$type_obj  = get_post_type_object( '' !== $post_type ? $post_type : 'post' );
		if ( ! $type_obj ) {
			// Accept a label such as "property" for the smqa_property type.
			foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $candidate ) {
				$names = array( strtolower( $candidate->label ), strtolower( (string) $candidate->labels->singular_name ) );
				if ( in_array( str_replace( array( '-', '_' ), ' ', $post_type ), $names, true ) || substr( $candidate->name, -strlen( $post_type ) - 1 ) === '_' . $post_type ) {
					$type_obj = $candidate;
					break;
				}
			}
		}
		if ( ! $type_obj || ! $type_obj->show_ui || in_array( $type_obj->name, array( 'attachment', 'revision', 'nav_menu_item', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ), true ) ) {
			return $this->error( __( 'Unknown post type. Call site_structure to see the post types of this site.', 'smarto-smart-mcp' ) );
		}
		$post_type = $type_obj->name;
		if ( ! user_can( $user, $type_obj->cap->create_posts ) ) {
			return $this->error( __( 'You are not allowed to create items of this type.', 'smarto-smart-mcp' ) );
		}
		if ( in_array( $fields['post_status'] ?? 'draft', array( 'publish', 'future', 'private' ), true ) && ! user_can( $user, $type_obj->cap->publish_posts ) ) {
			return $this->error( __( 'You are not allowed to publish items of this type. Save it as a draft or pending instead.', 'smarto-smart-mcp' ) );
		}

		$source = null;
		if ( ! empty( $arguments['copy_from'] ) ) {
			$source = Content_Access::editable_post( (int) $arguments['copy_from'], $user );
			if ( is_string( $source ) ) {
				return $this->error( $source );
			}
		} elseif ( '' === trim( (string) ( $arguments['title'] ?? '' ) ) ) {
			return $this->error( __( 'Give a title, or copy_from to duplicate a post.', 'smarto-smart-mcp' ) );
		}

		$post_data = array(
			'post_title'   => sanitize_text_field( (string) ( $arguments['title'] ?? '' ) ),
			'post_content' => \SmartMCP\Services\Link_Policy::clean( wp_kses_post( (string) ( $arguments['content'] ?? '' ) ), $post_type ),
			'post_type'    => $post_type,
			'post_status'  => 'draft',
			'post_author'  => $user->ID,
		);
		if ( $source ) {
			$post_data['post_type']    = $source->post_type;
			$post_data['post_excerpt'] = $source->post_excerpt;
			$post_data['post_parent']  = $source->post_parent;
			if ( '' === $post_data['post_title'] ) {
				/* translators: %s: Original title. */
				$post_data['post_title'] = sprintf( __( '%s (Copy)', 'smarto-smart-mcp' ), $source->post_title );
			}
			if ( ! isset( $arguments['content'] ) ) {
				$post_data['post_content'] = $source->post_content;
			}
		}

		if ( ! $source ) {
			$post_data['post_content'] = \SmartMCP\Services\Link_Policy::limit_new_links( '', $post_data['post_content'], $post_type );
		}

		$post_id = wp_insert_post( wp_slash( $fields + $post_data ), true );

		if ( is_wp_error( $post_id ) ) {
			return $this->error( $post_id->get_error_message() );
		}

		if ( $source ) {
			self::copy_extras( $source, (int) $post_id );
		}

		$extras = Post_Fields::apply( (int) $post_id, $arguments, $user );
		if ( isset( $extras['error'] ) ) {
			return $this->error(
				/* translators: 1: Post ID, 2: Error message. */
				sprintf( __( 'Post %1$d was created, but this part failed: %2$s', 'smarto-smart-mcp' ), (int) $post_id, $extras['error'] )
			);
		}

		$result = array(
			'id'        => (int) $post_id,
			'post_type' => $post_type,
			'status'    => get_post_status( $post_id ),
		) + Content_Access::links( (int) $post_id ) + \SmartMCP\Services\Link_Policy::take_removed() + $extras;

		$words = str_word_count( wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) ) );
		if ( ! $source && 'post' === $post_type && $words >= 300 && \SmartMCP\Services\Link_Policy::rule( 'post' )['internal'] ) {
			$range               = \SmartMCP\Services\Link_Policy::recommended( $words, 'post' );
			$result['next_step'] = sprintf(
				/* translators: 1: Post ID, 2: Minimum links, 3: Maximum links. */
				__( 'This is a blog post. Before you reply, add internal links: call internal_links with action suggest and id %1$d, then apply %2$d to %3$d of the best matches. Keep the status the user asked for; do not publish a draft.', 'smarto-smart-mcp' ),
				(int) $post_id,
				$range['min'],
				$range['max']
			);
		}

		if ( ! $source && ! in_array( $post_type, array( 'post', 'page' ), true ) ) {
			$custom_tax = array_values( array_diff( get_object_taxonomies( $post_type ), array( 'category', 'post_tag', 'post_format' ) ) );
			$fields     = Site_Structure_Tool::field_names( $post_type );
			if ( ( $custom_tax && empty( $arguments['terms'] ) ) || ( $fields && empty( $arguments['fields'] ) ) ) {
				$labels = array();
				foreach ( $custom_tax as $tax ) {
					$labels[] = $tax . ' (' . get_taxonomy( $tax )->label . ')';
				}
				$result['also_available'] = array(
					'taxonomies' => $labels,
					'fields'     => $fields,
					'note'       => __( 'This type has these taxonomies and custom fields. If the user gave values for any of them (for example a location, price or size), set them all now in one post_edit call using terms and fields.', 'smarto-smart-mcp' ),
					'example'    => wp_json_encode(
						array(
							'id'     => (int) $post_id,
							'terms'  => $custom_tax ? array( $custom_tax[0] => array( '...' ) ) : new \stdClass(),
							'fields' => $fields ? array( $fields[0] => '...' ) : new \stdClass(),
						)
					),
				);
			}
		}

		return $this->success( $result );
	}
}
