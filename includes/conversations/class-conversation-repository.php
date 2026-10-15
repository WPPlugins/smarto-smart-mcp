<?php
/**
 * Conversation storage.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Conversations;

/**
 * Persists conversations and messages.
 */
class Conversation_Repository {

	/**
	 * Conversations table.
	 */
	private string $conversations_table;

	/**
	 * Messages table.
	 */
	private string $messages_table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->conversations_table = $wpdb->prefix . 'smartmcp_conversations';
		$this->messages_table      = $wpdb->prefix . 'smartmcp_messages';
	}

	/**
	 * Create a conversation.
	 *
	 * @param int    $user_id Owner.
	 * @param string $title   Initial title.
	 * @return int|false
	 */
	public function create_conversation( int $user_id, string $title = '' ): int|false {
		global $wpdb;

		if ( '' === $title ) {
			$title = __( 'New conversation', 'smarto-smart-mcp' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table; no WP object layer exists for it.
		$result = $wpdb->insert(
			$this->conversations_table,
			array(
				'title'      => sanitize_text_field( $title ),
				'user_id'    => $user_id,
				'status'     => 'active',
				'pinned'     => 0,
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%s', '%d', '%s', '%s' )
		);

		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * List conversations for a user.
	 *
	 * @param int $user_id User id.
	 * @return array<int, object>
	 */
	public function list_conversations( int $user_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; the table name and values are passed as placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE user_id = %d ORDER BY pinned DESC, updated_at DESC',
				$this->conversations_table,
				$user_id
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get a single conversation.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return object|null
	 */
	public function get_conversation( int $conversation_id ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; the table name and values are passed as placeholders.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$this->conversations_table,
				$conversation_id
			)
		);

		return is_object( $row ) ? $row : null;
	}

	/**
	 * Whether a conversation exists and belongs to a user.
	 *
	 * @param int $conversation_id Conversation id.
	 * @param int $user_id         User id.
	 */
	public function is_owner( int $conversation_id, int $user_id ): bool {
		$conversation = $this->get_conversation( $conversation_id );
		return $conversation && $user_id > 0 && (int) $conversation->user_id === $user_id;
	}

	/**
	 * Update a conversation (title, pinned).
	 *
	 * @param int                  $conversation_id Conversation id.
	 * @param array<string, mixed> $data            Fields.
	 * @return bool
	 */
	public function update_conversation( int $conversation_id, array $data ): bool {
		global $wpdb;

		$fields = array();

		if ( isset( $data['title'] ) ) {
			$fields['title'] = mb_substr( sanitize_text_field( (string) $data['title'] ), 0, 120 );
		}

		if ( isset( $data['pinned'] ) ) {
			$fields['pinned'] = empty( $data['pinned'] ) ? 0 : 1;
		}

		$fields['updated_at'] = current_time( 'mysql' );

		if ( empty( $fields ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; no WP object layer exists for it.
		$updated = $wpdb->update(
			$this->conversations_table,
			$fields,
			array( 'id' => $conversation_id )
		);

		return false !== $updated;
	}

	/**
	 * Delete a conversation and its messages.
	 *
	 * @param int $conversation_id Conversation id.
	 */
	public function delete_conversation( int $conversation_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables; no WP object layer exists for them.
		$wpdb->delete( $this->messages_table, array( 'conversation_id' => $conversation_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables; no WP object layer exists for them.
		$wpdb->delete( $this->conversations_table, array( 'id' => $conversation_id ), array( '%d' ) );
	}

	/**
	 * Add a message to a conversation.
	 *
	 * @param int    $conversation_id Conversation id.
	 * @param string $role            Message role (user/assistant/tool).
	 * @param string $content         Message content.
	 * @param string $model           Model used (assistant only).
	 * @param int    $tokens          Token count (assistant only).
	 * @return int|false
	 */
	public function add_message( int $conversation_id, string $role, string $content, string $model = '', int $tokens = 0 ): int|false {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table; no WP object layer exists for it.
		$result = $wpdb->insert(
			$this->messages_table,
			array(
				'conversation_id' => $conversation_id,
				'role'            => sanitize_key( $role ),
				'content'         => $content,
				'model'           => '' !== $model ? sanitize_text_field( $model ) : null,
				'tokens'          => $tokens > 0 ? $tokens : null,
				'created_at'      => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( $result ) {
			$this->update_conversation( $conversation_id, array() );
		}

		return $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Get messages for a conversation.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return array<int, object>
	 */
	public function get_messages( int $conversation_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; the table name and values are passed as placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id ASC',
				$this->messages_table,
				$conversation_id
			)
		);

		return is_array( $rows ) ? $rows : array();
	}
}
