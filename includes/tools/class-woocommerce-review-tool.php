<?php
/**
 * WooCommerce product reviews — list, get, create, update, delete.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * List, get, create, update, and delete WooCommerce product reviews.
 */
class WooCommerce_Review_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_woocommerce';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'woocommerce_review';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce product reviews: list, get, create, update, delete.', 'smarto-smart-mcp' );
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
				'action'   => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'get', 'create', 'update', 'delete' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'id'       => array(
					'type'        => 'integer',
					'description' => __( 'Review ID (get, update, delete).', 'smarto-smart-mcp' ),
				),
				'product_id' => array(
					'type'        => 'integer',
					'description' => __( 'Product ID filter (list) or target (create).', 'smarto-smart-mcp' ),
				),
				'rating'   => array(
					'type'        => 'integer',
					'description' => __( 'Rating 1-5 (create/update).', 'smarto-smart-mcp' ),
				),
				'review'   => array(
					'type'        => 'string',
					'description' => __( 'Review content (create/update).', 'smarto-smart-mcp' ),
				),
				'author'   => array(
					'type'        => 'string',
					'description' => __( 'Review author name (create).', 'smarto-smart-mcp' ),
				),
				'email'    => array(
					'type'        => 'string',
					'description' => __( 'Review author email (create).', 'smarto-smart-mcp' ),
				),
				'status'   => array(
					'type'        => 'string',
					'enum'        => array( 'approve', 'hold', 'spam', 'trash' ),
					'description' => __( 'Review status.', 'smarto-smart-mcp' ),
				),
				'limit'    => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 20, max 100).', 'smarto-smart-mcp' ),
				),
				'page'     => array(
					'type'        => 'integer',
					'description' => __( 'Page number.', 'smarto-smart-mcp' ),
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
		$wc_error = WooCommerce_Helper::require_woocommerce();
		if ( null !== $wc_error ) {
			return $wc_error;
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'list'   => $this->list_reviews( $arguments ),
			'get'    => $this->get_review( $arguments ),
			'create' => $this->create_review( $arguments, $user ),
			'update' => $this->update_review( $arguments ),
			'delete' => $this->delete_review( $arguments ),
			default  => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List reviews.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_reviews( array $args ): array {
		$query_args = array(
			'post_type' => 'product',
			'status'    => 'approve',
			'number'    => min( (int) ( $args['limit'] ?? 20 ), 100 ),
			'paged'     => max( 1, (int) ( $args['page'] ?? 1 ) ),
		);

		if ( isset( $args['product_id'] ) ) {
			$query_args['post_id'] = (int) $args['product_id'];
		}
		if ( isset( $args['status'] ) ) {
			$query_args['status'] = $args['status'];
		}

		$comments = get_comments( $query_args );
		$data     = array();

		foreach ( $comments as $comment ) {
			$data[] = $this->format_review( $comment );
		}

		return $this->success( array(
			'reviews' => $data,
			'count'   => count( $data ),
		) );
	}

	/**
	 * Get a single review.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_review( array $args ): array {
		$id      = (int) ( $args['id'] ?? 0 );
		$comment = get_comment( $id );

		if ( ! $comment || 'product' !== get_post_type( $comment->comment_post_ID ) ) {
			return $this->error( __( 'Review not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'review' => $this->format_review( $comment ),
		) );
	}

	/**
	 * Create a review.
	 *
	 * @param array   $args Arguments.
	 * @param WP_User $user Invoking user.
	 * @return array<string, mixed>
	 */
	private function create_review( array $args, WP_User $user ): array {
		$product_id = (int) ( $args['product_id'] ?? 0 );
		$product    = wc_get_product( $product_id );

		if ( ! $product ) {
			return $this->error( __( 'Product not found.', 'smarto-smart-mcp' ) );
		}

		$review  = isset( $args['review'] ) ? sanitize_textarea_field( (string) $args['review'] ) : '';
		$rating  = isset( $args['rating'] ) ? max( 1, min( 5, (int) $args['rating'] ) ) : 0;
		$author  = isset( $args['author'] ) ? sanitize_text_field( (string) $args['author'] ) : $user->display_name;
		$email   = isset( $args['email'] ) ? sanitize_email( (string) $args['email'] ) : $user->user_email;

		$comment_id = wp_insert_comment( array(
			'comment_post_ID'      => $product_id,
			'comment_content'      => $review,
			'comment_author'       => $author,
			'comment_author_email' => $email,
			'comment_author_url'   => '',
			'comment_type'         => 'review',
			'user_id'              => $user->ID,
			'comment_approved'     => isset( $args['status'] ) && 'approve' === $args['status'] ? 1 : 0,
		) );

		if ( $rating ) {
			update_comment_meta( $comment_id, 'rating', $rating );
		}

		return $this->success( array(
			'review'    => $this->format_review( get_comment( $comment_id ) ),
			'created'   => true,
		) );
	}

	/**
	 * Update a review.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_review( array $args ): array {
		$id      = (int) ( $args['id'] ?? 0 );
		$comment = get_comment( $id );

		if ( ! $comment || 'product' !== get_post_type( $comment->comment_post_ID ) ) {
			return $this->error( __( 'Review not found.', 'smarto-smart-mcp' ) );
		}

		$update = array( 'comment_ID' => $id );
		if ( isset( $args['review'] ) ) {
			$update['comment_content'] = sanitize_textarea_field( (string) $args['review'] );
		}
		if ( isset( $args['author'] ) ) {
			$update['comment_author'] = sanitize_text_field( (string) $args['author'] );
		}
		if ( isset( $args['status'] ) ) {
			$update['comment_approved'] = 'approve' === $args['status'] ? 1 : ( 'hold' === $args['status'] ? 0 : $args['status'] );
		}

		wp_update_comment( $update );

		if ( isset( $args['rating'] ) ) {
			$rating = max( 1, min( 5, (int) $args['rating'] ) );
			update_comment_meta( $id, 'rating', $rating );
		}

		return $this->success( array(
			'review'  => $this->format_review( get_comment( $id ) ),
			'updated' => true,
		) );
	}

	/**
	 * Delete a review.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_review( array $args ): array {
		$id      = (int) ( $args['id'] ?? 0 );
		$comment = get_comment( $id );

		if ( ! $comment || 'product' !== get_post_type( $comment->comment_post_ID ) ) {
			return $this->error( __( 'Review not found.', 'smarto-smart-mcp' ) );
		}

		wp_delete_comment( $id, true );

		return $this->success( array(
			'deleted' => true,
			'id'      => $id,
		) );
	}

	/**
	 * Format a review comment for response.
	 *
	 * @param \WP_Comment $comment Comment object.
	 * @return array
	 */
	private function format_review( $comment ): array {
		$rating = get_comment_meta( $comment->comment_ID, 'rating', true );

		return array(
			'id'         => (int) $comment->comment_ID,
			'product_id' => (int) $comment->comment_post_ID,
			'author'     => $comment->comment_author,
			'email'      => $comment->comment_author_email,
			'review'     => $comment->comment_content,
			'rating'     => $rating ? (int) $rating : null,
			'status'     => wp_get_comment_status( $comment->comment_ID ),
			'date'       => $comment->comment_date,
		);
	}
}