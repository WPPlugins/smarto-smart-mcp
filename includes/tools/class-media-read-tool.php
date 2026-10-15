<?php
/**
 * Media tools: read and upload.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * List and read media library items.
 */
class Media_Read_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'upload_files';
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'media_read';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'List media library items with filters for type, search, and date.', 'smarto-smart-mcp' );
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
				'mime_type' => array(
					'type'        => 'string',
					'description' => __( 'Filter by MIME type, e.g. "image", "image/png", "application/pdf".', 'smarto-smart-mcp' ),
				),
				'search'    => array(
					'type'        => 'string',
					'description' => __( 'Search by title or filename.', 'smarto-smart-mcp' ),
				),
				'year'      => array(
					'type'        => 'integer',
					'description' => __( 'Filter by year uploaded.', 'smarto-smart-mcp' ),
				),
				'limit'     => array(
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
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => min( 50, (int) ( $arguments['limit'] ?? 10 ) ),
			'no_found_rows'  => true,
		);

		if ( ! empty( $arguments['mime_type'] ) ) {
			$args['post_mime_type'] = sanitize_mime_type( (string) $arguments['mime_type'] );
		}

		if ( ! empty( $arguments['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $arguments['search'] );
		}

		if ( ! empty( $arguments['year'] ) ) {
			$args['year'] = (int) $arguments['year'];
		}

		$attachments = get_posts( $args );

		$items = array();

		foreach ( $attachments as $attachment ) {
			$items[] = array(
				'id'       => (int) $attachment->ID,
				'title'    => get_the_title( $attachment ),
				'mime'     => $attachment->post_mime_type,
				'url'      => wp_get_attachment_url( $attachment->ID ),
				'filename' => wp_basename( get_attached_file( $attachment->ID ) ),
				'date'     => $attachment->post_date,
			);
		}

		return $this->success( array( 'media' => $items ) );
	}
}
