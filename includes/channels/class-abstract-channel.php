<?php
/**
 * Abstract channel — shared AI dispatch, permission, and audit pipeline.
 *
 * Every channel implementation extends this to reuse the full tool-calling
 * loop, permission checking, approval handling, and audit logging.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Channels;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Ai\Provider_Interface;
use SmartMCP\Audit\Audit_Logger;
use SmartMCP\Conversations\Conversation_Repository;
use SmartMCP\Mcp\Mcp_Auth;
use SmartMCP\Permissions\Approval_Manager;
use SmartMCP\Permissions\Permission_Checker;
use SmartMCP\Settings\Settings;
use SmartMCP\Tools\Tool_Registry;
use WP_User;

/**
 * Shared AI dispatch logic for all messaging channels.
 */
abstract class Abstract_Channel implements Channel_Interface {

	/**
	 * Maximum tool-call turns per request.
	 */
	protected const MAX_TURNS = 50;

	/**
	 * Maximum response length (platform-dependent).
	 *
	 * @var int
	 */
	protected int $max_response_length = 4000;

	/**
	 * Resolve a WP user for this channel.
	 *
	 * Messaging channels are remote, so they share the external MCP actor:
	 * a non-administrative user in the free plugin (Pro can override it via
	 * the `smartmcp_mcp_external_user_id` filter). Override in subclasses to
	 * map platform users to WP users.
	 *
	 * @return WP_User|null
	 */
	protected function resolve_wp_user(): ?WP_User {
		$user_id = Mcp_Auth::external_actor_user_id( 0 );

		if ( $user_id <= 0 ) {
			return null;
		}

		$user = get_user_by( 'ID', $user_id );

		return $user ? $user : null;
	}

	/**
	 * Process a message through the AI provider, all turns in this request.
	 *
	 * @param string  $text            Message text.
	 * @param WP_User $wp_user         WordPress user.
	 * @param int     $conversation_id Existing conversation ID to reuse (0 = create new).
	 * @param string  $recipient_id    Channel recipient.
	 * @return array<string, mixed> { response: string, conversation_id?: int }.
	 */
	protected function process_message( string $text, WP_User $wp_user, int $conversation_id = 0, string $recipient_id = '' ): array {
		$job = $this->start_job( $text, $wp_user, $conversation_id, $recipient_id );
		if ( isset( $job['error'] ) ) {
			return array( 'response' => $job['error'] );
		}

		do {
			$result = $this->run_turn( $job );
		} while ( null === $result );

		return $result;
	}

	/**
	 * Prepare a job: pick the provider, save the user message and build the
	 * history. The job is plain data, so an extension can store it and run
	 * its turns one at a time in separate requests (see run_turn()).
	 *
	 * @param string  $text            Message text.
	 * @param WP_User $wp_user         WordPress user.
	 * @param int     $conversation_id Existing conversation ID to reuse (0 = create new).
	 * @param string  $recipient_id    Channel recipient.
	 * @return array<string, mixed> The job, or { error: string }.
	 */
	public function start_job( string $text, WP_User $wp_user, int $conversation_id = 0, string $recipient_id = '' ): array {
		$settings    = Settings::get_instance();
		$provider_id = $this->get_provider_override();
		if ( '' === $provider_id ) {
			$provider_id = (string) $settings->get( 'provider', 'openai' );
		}

		$model = $this->get_model_override();
		if ( '' === $model ) {
			$model = (string) $settings->get( $provider_id . '_model', '' );
		}
		if ( '' === $model ) {
			$model = (string) $settings->get( 'default_model', 'gpt-4o-mini' );
		}

		$provider = Provider_Factory::create( $provider_id, $model );
		if ( is_wp_error( $provider ) ) {
			return array( 'error' => $provider->get_error_message() );
		}

		$repo = new Conversation_Repository();

		// Reuse existing conversation or create a new one.
		if ( $conversation_id > 0 ) {
			$existing = $repo->get_conversation( $conversation_id );
			if ( ! $existing ) {
				$conversation_id = 0;
			}
		}
		if ( 0 === $conversation_id ) {
			$conversation_id = (int) $repo->create_conversation( (int) $wp_user->ID, mb_substr( $text, 0, 60 ) );
		}
		$repo->add_message( $conversation_id, 'user', $text );

		$messages = array(
			array(
				'role'    => 'system',
				'content' => $this->system_prompt(),
			),
		);
		foreach ( $repo->get_messages( $conversation_id ) as $msg ) {
			$messages[] = array(
				'role'    => $msg->role,
				'content' => (string) $msg->content,
			);
		}

		return array(
			'user_id'         => (int) $wp_user->ID,
			'conversation_id' => $conversation_id,
			'recipient_id'    => $recipient_id,
			'prompt'          => $text,
			'provider_id'     => $provider_id,
			'model'           => $model,
			'messages'        => $messages,
			'turn'            => 0,
			'content'         => '',
			'acknowledged'    => false,
			'last_tools'      => array(),
		);
	}

	/**
	 * Run one AI turn of a job: one provider request, then the tools it
	 * asked for. Updates the job in place.
	 *
	 * @param array<string, mixed> $job Job from start_job().
	 * @return array<string, mixed>|null The final { response, conversation_id }, or null when more turns are needed.
	 */
	public function run_turn( array &$job ): ?array {
		$conversation_id = (int) $job['conversation_id'];
		$recipient_id    = (string) $job['recipient_id'];
		$provider_id     = (string) $job['provider_id'];
		$model           = (string) $job['model'];
		$text            = (string) $job['prompt'];

		if ( (int) $job['turn'] >= static::MAX_TURNS ) {
			return array(
				'response'        => __( 'Maximum tool-call turns reached. Try a simpler request.', 'smarto-smart-mcp' ),
				'conversation_id' => $conversation_id,
			);
		}
		++$job['turn'];
		$job['last_tools'] = array();

		$wp_user = get_user_by( 'ID', (int) $job['user_id'] );
		if ( ! $wp_user ) {
			return array(
				'response'        => __( 'No user with content permissions (for example an Editor) was found on this site.', 'smarto-smart-mcp' ),
				'conversation_id' => $conversation_id,
			);
		}

		$provider = Provider_Factory::create( $provider_id, $model );
		if ( is_wp_error( $provider ) ) {
			return array(
				'response'        => $provider->get_error_message(),
				'conversation_id' => $conversation_id,
			);
		}

		$repo     = new Conversation_Repository();
		$audit    = new Audit_Logger();
		$registry = Tool_Registry::get_instance();
		$registry->set_channel( $this->get_id() );
		$checker = new Permission_Checker();
		$tools   = $registry->to_provider_definitions();

		$turn_content  = '';
		$pending_calls = array();
		$tool_results  = array();

		foreach ( $provider->stream_chat( $job['messages'], $tools, array( 'model' => $model ) ) as $event ) {
			$type = $event['type'] ?? '';

			if ( Provider_Interface::EVENT_ERROR === $type ) {
				return array(
					'response'        => $event['message'] ?? 'Unknown error.',
					'conversation_id' => $conversation_id,
				);
			}

			if ( Provider_Interface::EVENT_DELTA === $type ) {
				$turn_content .= $event['content'] ?? '';
			}

			if ( Provider_Interface::EVENT_TOOL_CALL === $type && isset( $event['tool_call'] ) ) {
				$pending_calls[] = $event['tool_call'];
			}
		}

		$job['content'] .= $turn_content;
		$repo->add_message( $conversation_id, 'assistant', $turn_content, $model );

		if ( empty( $pending_calls ) ) {
			$audit->log(
				array(
					'user_id'  => (int) $wp_user->ID,
					'provider' => $provider_id,
					'model'    => $model,
					'prompt'   => $text,
					'result'   => $job['content'],
					'status'   => 'success',
				)
			);

			$response = (string) $job['content'];
			if ( mb_strlen( $response ) > $this->max_response_length ) {
				$response = mb_substr( $response, 0, $this->max_response_length ) . "\n\n... (truncated)";
			}

			return array(
				'response'        => $response,
				'conversation_id' => $conversation_id,
			);
		}

		// Notify the channel once the AI actually starts a task.
		if ( empty( $job['acknowledged'] ) && '' !== $recipient_id ) {
			$this->on_task_started( $recipient_id );
			$job['acknowledged'] = true;
		}

		// Process tool calls.
		foreach ( $pending_calls as $call ) {
			$call_id = (string) ( $call['id'] ?? '' );
			$name    = sanitize_key( (string) $call['name'] );
			$args    = is_array( $call['arguments'] ) ? $call['arguments'] : array();
			$tool    = $registry->get( $name );
			if ( $tool && ! $registry->is_available( $tool ) ) {
				$tool = null; // Turned off for this channel: treated as unknown.
			}

			$job['last_tools'][] = $name;

			if ( ! $tool ) {
				$tool_results[] = array(
					'id'      => $call_id,
					'name'    => $name,
					'content' => wp_json_encode(
						array(
							'success' => false,
							'error'   => __( 'Unknown tool.', 'smarto-smart-mcp' ),
						)
					),
				);
				continue;
			}

			$decision = $checker->check(
				$tool,
				$args,
				$wp_user,
				$this->get_permission_policy_override(),
				$this->get_allow_critical_override()
			);

			// Same content-only limit as MCP clients when an administrator account is used.
			if ( ! \SmartMCP\Mcp\Mcp_Auth::external_tool_allowed( $tool, $wp_user ) ) {
				$decision = array(
					'status' => Permission_Checker::BLOCK,
					'reason' => \SmartMCP\Mcp\Mcp_Server::content_only_hint(),
				);
			}

			if ( Permission_Checker::BLOCK === $decision['status'] ) {
				$tool_results[] = array(
					'id'      => $call_id,
					'name'    => $name,
					'content' => wp_json_encode(
						array(
							'success' => false,
							'error'   => $decision['reason'] ?? __( 'Blocked by permission policy.', 'smarto-smart-mcp' ),
						)
					),
				);
				$audit->log(
					array(
						'user_id'    => (int) $wp_user->ID,
						'provider'   => $provider_id,
						'model'      => $model,
						'tool'       => $name,
						'parameters' => $args,
						'status'     => 'blocked',
					)
				);
				continue;
			}

			if ( Permission_Checker::REQUIRES_APPROVAL === $decision['status'] ) {
				$approvals      = new Approval_Manager();
				$approval_id    = $approvals->create( (int) $wp_user->ID, $name, $args );
				$asked          = $approval_id && $this->on_approval_requested( $recipient_id, (int) $approval_id, $name, $args );
				$tool_results[] = array(
					'id'      => $call_id,
					'name'    => $name,
					'content' => wp_json_encode(
						array(
							'success'     => false,
							'error'       => $asked
								? __( 'Waiting for the user: they were sent Approve and Deny buttons for this action. In one short sentence, say what you want to do and that it runs when they tap Approve. Do not call the tool again.', 'smarto-smart-mcp' )
								: __( 'This action needs approval from an administrator in Smart MCP > Settings > Waiting for approval. Once approved it runs automatically; tell the user and do not try again.', 'smarto-smart-mcp' ),
							'approval_id' => $approval_id,
						)
					),
				);
				continue;
			}

			// Execute.
			$result = \SmartMCP\Tools\Tool_Runner::run( $tool, $args, $wp_user );

			$audit->log(
				array(
					'user_id'    => (int) $wp_user->ID,
					'provider'   => $provider_id,
					'model'      => $model,
					'tool'       => $name,
					'parameters' => $args,
					'result'     => $result,
					'status'     => $result['success'] ?? false ? 'success' : 'error',
				)
			);

			$tool_results[] = array(
				'id'      => $call_id,
				'name'    => $name,
				'content' => wp_json_encode( $result ),
			);
		}

		// Feed results back.
		$job['messages'][] = array(
			'role'       => 'assistant',
			'content'    => $turn_content,
			'tool_calls' => $this->tool_calls_for_messages( $pending_calls ),
		);

		foreach ( $tool_results as $result ) {
			$job['messages'][] = array(
				'role'         => 'tool',
				'tool_call_id' => $result['id'] ?? '',
				'content'      => $result['content'],
			);
		}

		return null;
	}

	/**
	 * Hook fired when the AI begins executing a task (makes a tool call).
	 * Channels may override this to send an instant acknowledgment.
	 *
	 * @param string $recipient_id Platform-specific recipient identifier.
	 */
	protected function on_task_started( string $recipient_id ): void {
		// No-op by default.
	}

	/**
	 * Ask the user to approve an action in the channel itself, for example
	 * with buttons. Return true when the channel asked.
	 *
	 * @param string               $recipient_id Channel recipient.
	 * @param int                  $approval_id  Approval id.
	 * @param string               $tool         Tool name.
	 * @param array<string, mixed> $args         Tool arguments.
	 */
	protected function on_approval_requested( string $recipient_id, int $approval_id, string $tool, array $args ): bool {
		unset( $recipient_id, $approval_id, $tool, $args );
		return false;
	}

	/**
	 * Default system prompt for channel bots.
	 * Includes user context and the skills catalog when available.
	 */
	protected function system_prompt(): string {
		$prompt = implode(
			"\n",
			array(
				'You are Smart MCP, an AI assistant managing a WordPress site via a messaging app.',
				'You can directly perform actions on the site using the tools available to you.',
				'',
				'Rules:',
				'- An instant acknowledgment is sent when a task starts. DO NOT say "On it" or "Working". Just proceed directly with the task.',
				'- If a tool requires approval, call it anyway. Approval is handled automatically.',
				'- Keep responses concise. Messaging apps prefer brief messages.',
				'- After completing an action, confirm what you did in 1-2 sentences.',
				'- If a tool was blocked or needs approval, say so briefly.',
				'- Do not run redundant checks or repeat the same tool call.',
			)
		) . "\n\n" . \SmartMCP\Rest\Rest_Chat_Controller::style_rules();

		// Append user context from the Context admin page.
		$prompt = \SmartMCP\Rest\Rest_Chat_Controller::append_user_context( $prompt );

		// Append the skills catalog via the smartmcp_chat_context filter.
		$prompt = apply_filters( 'smartmcp_chat_context', $prompt );

		return $prompt;
	}

	/**
	 * Format tool calls for provider message history.
	 *
	 * @param array<int, array<string, mixed>> $calls Tool calls.
	 * @return array<int, array<string, mixed>>
	 */
	private function tool_calls_for_messages( array $calls ): array {
		$formatted = array();

		foreach ( $calls as $call ) {
			$formatted[] = array(
				'id'       => (string) ( $call['id'] ?? '' ),
				'type'     => 'function',
				'function' => array(
					'name'      => (string) ( $call['name'] ?? '' ),
					'arguments' => wp_json_encode( $call['arguments'] ?? array() ),
				),
			);
		}

		return $formatted;
	}
}
