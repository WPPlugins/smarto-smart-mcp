<?php
/**
 * Abstract channel: shared AI dispatch, permission, and audit pipeline.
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
	 * Seconds a typing indicator stays visible on the platform. It is sent
	 * again after this long while the AI is still working.
	 *
	 * @var int
	 */
	protected int $typing_interval = 4;

	/**
	 * When the typing indicator was last sent.
	 *
	 * @var float
	 */
	private float $typing_sent_at = 0.0;

	/**
	 * Set while a typing indicator is being sent from inside another request.
	 *
	 * @var bool
	 */
	private bool $typing_in_progress = false;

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
			$model = (string) $settings->get( 'default_model', \SmartMCP\Settings\Settings::RECOMMENDED_OPENAI_MODEL );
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
			$conversation_id = (int) $repo->create_conversation( (int) $wp_user->ID, sanitize_text_field( mb_substr( $text, 0, 60 ) ) );
		}
		$repo->add_message( $conversation_id, 'user', $text );

		$messages = array_merge(
			array(
				array(
					'role'    => 'system',
					'content' => $this->system_prompt(),
				),
			),
			self::recent_history( $repo->get_messages( $conversation_id ) )
		);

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
	 * The newest messages that fit the history budget, oldest first. When
	 * older messages are left out, the AI is told so it can suggest /new.
	 *
	 * @param array<int, object> $rows Stored messages, oldest first.
	 * @return array<int, array{role: string, content: string}>
	 */
	public static function recent_history( array $rows ): array {
		/**
		 * Filters how many tokens of earlier conversation a messaging channel
		 * sends to the AI. About four characters make one token.
		 *
		 * @param int $tokens Token budget.
		 */
		$budget = max( 2000, (int) apply_filters( 'smartmcp_channel_history_tokens', 24000 ) ) * 4;
		$kept   = array();
		$used   = 0;

		foreach ( array_reverse( $rows ) as $row ) {
			$content = (string) $row->content;
			$length  = mb_strlen( $content );
			if ( $kept && $used + $length > $budget ) {
				break;
			}
			$used  += $length;
			$kept[] = array(
				'role'    => (string) $row->role,
				'content' => $content,
			);
		}

		$kept = array_reverse( $kept );
		while ( $kept && 'user' !== $kept[0]['role'] && count( $kept ) > 1 ) {
			array_shift( $kept );
		}

		if ( count( $kept ) < count( $rows ) ) {
			array_unshift(
				$kept,
				array(
					'role'    => 'system',
					'content' => 'Earlier messages in this chat were left out to stay within the memory limit. If the user refers to something you no longer see, say so briefly and suggest sending /new to start a fresh conversation.',
				)
			);
		}

		return $kept;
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
		\SmartMCP\Services\Change_Tracker::set_session( $this->get_id() . '-' . $conversation_id );
		$checker = new Permission_Checker();
		$tools   = $registry->to_provider_definitions();

		$turn_content  = '';
		$pending_calls = array();
		$tool_results  = array();

		// The user sees "typing..." for as long as the AI is thinking.
		$this->keep_typing( $recipient_id );
		$typing = $this->start_typing_while_waiting( $recipient_id );

		try {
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
		} finally {
			$this->stop_typing_while_waiting( $typing );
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
			$this->keep_typing( $recipient_id );

			if ( ! $tool ) {
				$tool_results[] = array(
					'id'      => $call_id,
					'name'    => $name,
					'content' => wp_json_encode(
						array(
							'success' => false,
							'error'   => __( 'Unknown tool. Nothing was done. Use one of the tools you were given.', 'smarto-smart-mcp' ),
						)
					),
				);
				continue;
			}

			$policy_override = $this->get_permission_policy_override();
			$decision        = $checker->check(
				$tool,
				$args,
				$wp_user,
				'' === $policy_override ? null : $policy_override,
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
							'error'   => ( $decision['reason'] ?? __( 'Blocked by permission policy.', 'smarto-smart-mcp' ) ) . ' ' . __( 'This action did not run. Tell the user, and do not say it was done.', 'smarto-smart-mcp' ),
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
	 * Send the typing indicator again once the last one has run out.
	 *
	 * @param string $recipient_id Platform-specific recipient identifier.
	 */
	protected function keep_typing( string $recipient_id ): void {
		if ( '' === $recipient_id || microtime( true ) - $this->typing_sent_at < $this->typing_interval ) {
			return;
		}
		$this->typing_sent_at = microtime( true );
		$this->send_typing( $recipient_id );
	}

	/**
	 * Keep the typing indicator going while the AI provider request runs.
	 *
	 * The provider answers in one long request, so the indicator would run out
	 * after a few seconds. WordPress's `http_api_curl` hook lets us ask cURL for
	 * progress updates on that request, and each update renews the indicator
	 * once it is due. Hosts without cURL simply see it less often.
	 *
	 * @param string $recipient_id Platform-specific recipient identifier.
	 * @return callable|null The hook callback, for stop_typing_while_waiting().
	 */
	private function start_typing_while_waiting( string $recipient_id ): ?callable {
		if ( '' === $recipient_id || ! defined( 'CURLOPT_XFERINFOFUNCTION' ) ) {
			return null;
		}

		$on_progress = function () use ( $recipient_id ): int {
			if ( ! $this->typing_in_progress ) {
				$this->typing_in_progress = true;
				$this->keep_typing( $recipient_id );
				$this->typing_in_progress = false;
			}
			return 0; // Keep the transfer going.
		};

		$hook = function ( $handle ) use ( $on_progress ): void {
			// Not on the typing request itself.
			if ( $this->typing_in_progress ) {
				return;
			}
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Adds a progress callback to the WordPress HTTP API request through its own http_api_curl hook.
			curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
			curl_setopt( $handle, CURLOPT_XFERINFOFUNCTION, $on_progress );
			// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_setopt
		};

		add_action( 'http_api_curl', $hook );

		return $hook;
	}

	/**
	 * Remove the hook added by start_typing_while_waiting().
	 *
	 * @param callable|null $hook Hook callback.
	 */
	private function stop_typing_while_waiting( ?callable $hook ): void {
		if ( null !== $hook ) {
			remove_action( 'http_api_curl', $hook );
		}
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
				'- The user sees a typing indicator while you work. DO NOT say "On it" or "Working". Just proceed directly with the task.',
				'- If a tool requires approval, call it anyway. Approval is handled automatically.',
				'- Keep responses concise. Messaging apps prefer brief messages.',
				'- After completing an action, confirm what you did in 1-2 sentences.',
				'- If a tool was blocked or needs approval, say so briefly.',
				'- Do not run redundant checks or repeat the same tool call.',
				'- Before you act, check the "When to ask first" cases below; if one applies, ask and change nothing in that reply.',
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
