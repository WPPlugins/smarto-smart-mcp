<?php
/**
 * REST controller for conversations.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Conversations\Conversation_Repository;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * CRUD for chat conversations and their messages.
 */
class Rest_Conversations_Controller extends Rest_Base {

	/**
	 * Repository instance.
	 *
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $repo;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->repo = new Conversation_Repository();
	}

	/**
	 * Register the conversation routes.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/conversations',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_conversations' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/conversations',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_conversation' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
		$this->register_route(
			'/conversations/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_conversation' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);
		$this->register_route(
			'/conversations/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_conversation' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);
		$this->register_route(
			'/conversations/(?P<id>\d+)/messages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_messages' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array(
					'id' => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);
	}

	/**
	 * GET /conversations — list for the current user.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function list_conversations( WP_REST_Request $request ): WP_REST_Response {
		$user = wp_get_current_user();
		$rows = $this->repo->list_conversations( (int) $user->ID );

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = array(
				'id'      => (int) $row->id,
				'title'   => $row->title,
				'pinned'  => (bool) $row->pinned,
				'created' => $row->created_at,
				'updated' => $row->updated_at,
			);
		}

		return new WP_REST_Response( array( 'conversations' => $items ), 200 );
	}

	/**
	 * POST /conversations — create a new conversation.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function create_conversation( WP_REST_Request $request ): WP_REST_Response {
		$user  = wp_get_current_user();
		$body  = $this->json_body( $request );
		$title = isset( $body['title'] ) ? sanitize_text_field( (string) $body['title'] ) : '';

		$id = $this->repo->create_conversation( (int) $user->ID, $title );

		if ( ! $id ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Could not create conversation.', 'smarto-smart-mcp' ),
				),
				500
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'id'      => $id,
			),
			201
		);
	}

	/**
	 * POST /conversations/{id} — rename or pin.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function update_conversation( WP_REST_Request $request ): WP_REST_Response {
		$id   = (int) $request->get_param( 'id' );
		$body = $this->json_body( $request );

		if ( ! $this->repo->is_owner( $id, get_current_user_id() ) ) {
			return $this->not_found();
		}

		if ( isset( $body['title'] ) && '' === trim( sanitize_text_field( (string) $body['title'] ) ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'The name cannot be empty.', 'smarto-smart-mcp' ),
				),
				400
			);
		}

		$this->repo->update_conversation( $id, $body );
		$conversation = $this->repo->get_conversation( $id );

		return new WP_REST_Response(
			array(
				'success' => true,
				'id'      => $id,
				'title'   => $conversation ? (string) $conversation->title : '',
			),
			200
		);
	}

	/**
	 * DELETE /conversations/{id} — delete conversation and messages.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function delete_conversation( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );

		if ( ! $this->repo->is_owner( $id, get_current_user_id() ) ) {
			return $this->not_found();
		}

		$this->repo->delete_conversation( $id );

		return new WP_REST_Response(
			array(
				'success' => true,
				'id'      => $id,
			),
			200
		);
	}

	/**
	 * GET /conversations/{id}/messages — messages for a conversation.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_messages( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );

		if ( ! $this->repo->is_owner( $id, get_current_user_id() ) ) {
			return $this->not_found();
		}

		$messages = $this->repo->get_messages( $id );

		$items = array();

		foreach ( $messages as $message ) {
			$items[] = array(
				'id'      => (int) $message->id,
				'role'    => $message->role,
				'content' => $message->content,
				'model'   => $message->model,
				'tokens'  => (int) $message->tokens,
				'created' => $message->created_at,
			);
		}

		return new WP_REST_Response( array( 'messages' => $items ), 200 );
	}

	/**
	 * Response for a conversation that does not exist or belongs to another user.
	 */
	private function not_found(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'success' => false,
				'message' => __( 'Conversation not found.', 'smarto-smart-mcp' ),
			),
			404
		);
	}
}
