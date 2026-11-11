<?php
/**
 * Edit posts/pages.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Link_Policy;
use WP_User;

/**
 * Update the title, content or status of an existing post.
 */
class Post_Edit_Tool extends Abstract_Tool {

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
		return 'post_edit';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Edit an existing post or page: title, status, schedule date, excerpt, slug, categories, tags, featured image, or add text with append_content. Do not send content unless the user asked to rewrite the whole body.', 'smarto-smart-mcp' );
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
				'id'              => array(
					'type'        => 'integer',
					'description' => __( 'Post ID.', 'smarto-smart-mcp' ),
				),
				'title'           => array(
					'type'        => 'string',
					'description' => __( 'New title.', 'smarto-smart-mcp' ),
				),
				'append_content'  => array(
					'type'        => 'string',
					'description' => __( 'HTML to add at the end of the existing body. Use this to add a paragraph or section.', 'smarto-smart-mcp' ),
				),
				'prepend_content' => array(
					'type'        => 'string',
					'description' => __( 'HTML to add at the start of the existing body.', 'smarto-smart-mcp' ),
				),
				'content'         => array(
					'type'        => 'string',
					'description' => __( 'New full body. Replaces ALL existing content. Only send it with the complete rewritten body when the user asked to rewrite the post; to add text use append_content or prepend_content, to change a phrase use post_find_replace.', 'smarto-smart-mcp' ),
				),
				'replace_content' => array(
					'type'        => 'boolean',
					'description' => __( 'Set true only when the message from the user asks to replace the whole body with much shorter content.', 'smarto-smart-mcp' ),
				),
			) + Post_Fields::schema(),
			'required'   => array( 'id' ),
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
		$post_id = (int) ( $arguments['id'] ?? 0 );
		$post    = Content_Access::editable_post( $post_id, $user );

		if ( is_string( $post ) ) {
			return $this->error( $post );
		}

		$post_data = array( 'ID' => $post_id );

		if ( isset( $arguments['title'] ) ) {
			$post_data['post_title'] = sanitize_text_field( (string) $arguments['title'] );
		}

		if ( isset( $arguments['content'] ) ) {
			$new_content = Link_Policy::clean( wp_kses_post( (string) $arguments['content'] ), $post->post_type );
			$old_length  = strlen( wp_strip_all_tags( $post->post_content ) );
			$new_length  = strlen( wp_strip_all_tags( $new_content ) );

			if ( $old_length > 300 && $new_length < $old_length / 2 && empty( $arguments['replace_content'] ) ) {
				return $this->error(
					sprintf(
						/* translators: 1: Old length, 2: New length. */
						__( 'Nothing was changed. The new content (%2$d characters) would replace the current body (%1$d characters). To change only the title, categories, tags or featured image, call post_edit again without content. Send replace_content true only if the user asked to replace the body.', 'smarto-smart-mcp' ),
						$old_length,
						$new_length
					)
				);
			}

			$old_links = preg_match_all( '#<a\s[^>]*href=#i', $post->post_content );
			$new_links = preg_match_all( '#<a\s[^>]*href=#i', $new_content );
			if ( $new_links < $old_links && empty( $arguments['replace_content'] ) ) {
				return $this->error(
					sprintf(
						/* translators: %d: Number of links that would be lost. */
						__( 'Nothing was changed. The new content would remove %d existing link(s). To add a link use internal_links apply; to change one paragraph use post_sections. Send replace_content true only if the user asked to rewrite the whole post.', 'smarto-smart-mcp' ),
						$old_links - $new_links
					)
				);
			}

			$post_data['post_content'] = $new_content;
		}

		if ( isset( $arguments['append_content'] ) || isset( $arguments['prepend_content'] ) ) {
			$body = $post_data['post_content'] ?? $post->post_content;
			if ( isset( $arguments['prepend_content'] ) ) {
				$body = Link_Policy::clean( wp_kses_post( (string) $arguments['prepend_content'] ), $post->post_type ) . "\n\n" . $body;
			}
			if ( isset( $arguments['append_content'] ) ) {
				$body .= "\n\n" . Link_Policy::clean( wp_kses_post( (string) $arguments['append_content'] ), $post->post_type );
			}
			$post_data['post_content'] = $body;
		}

		$fields = Post_Fields::post_data( $arguments, $post->post_status );
		if ( is_string( $fields ) ) {
			return $this->error( $fields );
		}
		$post_data += $fields;

		if ( isset( $post_data['post_content'] ) ) {
			$post_data['post_content'] = Link_Policy::limit_new_links( $post->post_content, $post_data['post_content'], $post->post_type );
		}

		if ( count( $post_data ) > 1 ) {
			$updated = wp_update_post( $post_data, true );

			if ( is_wp_error( $updated ) ) {
				return $this->error( $updated->get_error_message() );
			}
		}

		$extras = Post_Fields::apply( $post_id, $arguments, $user );
		if ( isset( $extras['error'] ) ) {
			return $this->error( $extras['error'] );
		}

		$saved  = get_post( $post_id );
		$result = array(
			'id'     => $post_id,
			'status' => $saved->post_status,
			'date'   => $saved->post_date,
		) + Content_Access::links( $post_id ) + Link_Policy::take_removed() + $extras;

		if ( ! in_array( $saved->post_type, array( 'post', 'page' ), true ) ) {
			$empty = array();
			foreach ( array_diff( get_object_taxonomies( $saved->post_type ), array( 'category', 'post_tag', 'post_format' ) ) as $tax ) {
				$tax_obj = get_taxonomy( $tax );
				if ( $tax_obj && $tax_obj->show_ui && ! wp_get_object_terms( $post_id, $tax, array( 'fields' => 'ids' ) ) ) {
					$empty[] = $tax . ' (' . $tax_obj->label . ')';
				}
			}
			if ( $empty ) {
				$result['empty_taxonomies'] = $empty;
				$result['empty_note']       = __( 'These taxonomies have no terms on this item. If the user mentioned a value for one (for example a location), set it with post_edit terms, e.g. {"terms": {"taxonomy_slug": ["Value"]}}.', 'smarto-smart-mcp' );
			}
		}

		return $this->success( $result );
	}
}
