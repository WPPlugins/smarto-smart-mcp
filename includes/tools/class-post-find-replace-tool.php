<?php
/**
 * Find and replace text inside one post.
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
 * Replaces literal text in the title, content or excerpt of a single post.
 * It never touches the database directly: the post is saved through
 * wp_update_post(), which also stores a revision.
 */
class Post_Find_Replace_Tool extends Abstract_Tool {

	private const FIELDS = array(
		'title'   => 'post_title',
		'content' => 'post_content',
		'excerpt' => 'post_excerpt',
	);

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
		return 'post_find_replace';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Find and replace literal text in one post or page (title, content and/or excerpt). Use dry_run to count matches first. A revision is saved, so changes can be undone.', 'smarto-smart-mcp' );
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
				'post_id'        => array(
					'type'        => 'integer',
					'description' => __( 'Post ID.', 'smarto-smart-mcp' ),
				),
				'find'           => array(
					'type'        => 'string',
					'description' => __( 'Exact text to find (not a regular expression).', 'smarto-smart-mcp' ),
				),
				'replace'        => array(
					'type'        => 'string',
					'description' => __( 'Replacement text. May be empty to remove the text.', 'smarto-smart-mcp' ),
				),
				'fields'         => array(
					'type'        => 'array',
					'items'       => array(
						'type' => 'string',
						'enum' => array_keys( self::FIELDS ),
					),
					'description' => __( 'Fields to search. Default: content.', 'smarto-smart-mcp' ),
				),
				'case_sensitive' => array(
					'type'        => 'boolean',
					'description' => __( 'Match case. Default true.', 'smarto-smart-mcp' ),
				),
				'dry_run'        => array(
					'type'        => 'boolean',
					'description' => __( 'Only count matches, change nothing. Default false.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'post_id', 'find', 'replace' ),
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
		$post = Content_Access::editable_post( (int) ( $arguments['post_id'] ?? 0 ), $user );
		if ( is_string( $post ) ) {
			return $this->error( $post );
		}

		$find    = (string) ( $arguments['find'] ?? '' );
		$replace = (string) ( $arguments['replace'] ?? '' );
		if ( '' === $find ) {
			return $this->error( __( 'Enter the text to find.', 'smarto-smart-mcp' ) );
		}
		// The replacement may contain markup, but never scripts or other code.
		// (kses also normalizes "&" to "&amp;", so compare against that form.)
		if ( Content_Access::clean_html( $replace ) !== wp_kses_normalize_entities( $replace ) ) {
			$removed = Content_Access::take_removed();
			$tags    = $removed ? ' (' . implode( ', ', array_map( static fn( $tag ) => '<' . $tag . '>', $removed ) ) . ')' : '';
			/** This filter is documented in includes/tools/class-tool-runner.php */
			$hint = $removed ? (string) apply_filters( 'smartmcp_html_removed_hint', '', $removed ) : '';
			/* translators: %s: removed tag names in brackets, or empty. */
			return $this->error( trim( sprintf( __( 'Nothing was changed. The replacement contains HTML that is not allowed in post content%s, for example scripts, event handlers or custom elements.', 'smarto-smart-mcp' ), $tags ) . ' ' . $hint ) );
		}

		$fields = array_values( array_intersect( (array) ( $arguments['fields'] ?? array( 'content' ) ), array_keys( self::FIELDS ) ) );
		if ( ! $fields ) {
			$fields = array( 'content' );
		}
		$case_sensitive = ! isset( $arguments['case_sensitive'] ) || (bool) $arguments['case_sensitive'];
		$dry_run        = ! empty( $arguments['dry_run'] );

		$update  = array( 'ID' => $post->ID );
		$matches = array();
		foreach ( $fields as $field ) {
			$column = self::FIELDS[ $field ];
			$value  = (string) $post->$column;
			$count  = 0;
			$new    = $case_sensitive
				? str_replace( $find, $replace, $value, $count )
				: str_ireplace( $find, $replace, $value, $count );

			$matches[ $field ] = $count;
			if ( $count > 0 ) {
				$update[ $column ] = 'post_title' === $column ? sanitize_text_field( $new ) : $new;
			}
		}

		$total = array_sum( $matches );
		if ( $dry_run || 0 === $total ) {
			return $this->success(
				array(
					'post_id' => $post->ID,
					'matches' => $matches,
					'total'   => $total,
					'changed' => false,
				)
			);
		}

		// wp_update_post() expects slashed data.
		$result = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		return $this->success(
			array(
				'post_id' => $post->ID,
				'matches' => $matches,
				'total'   => $total,
				'changed' => true,
			)
		);
	}
}
