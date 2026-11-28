<?php
/**
 * REST controller for streaming chat.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Rest;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Ai\Provider_Interface;
use SmartMCP\Audit\Audit_Logger;
use SmartMCP\Conversations\Conversation_Repository;
use SmartMCP\Permissions\Approval_Manager;
use SmartMCP\Permissions\Permission_Checker;
use SmartMCP\Services\Progress_Tracker;
use SmartMCP\Settings\Settings;
use SmartMCP\Tools\Tool_Registry;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Handles POST /chat — streams an AI response as server-sent events.
 *
 * WP's REST server normally serializes the callback's return value as
 * JSON. For streaming we bypass that: the callback writes SSE directly
 * and returns a WP_REST_Response carrying the text/event-stream content
 * type as a response header (so WP's send_headers() emits it), and the
 * rest_pre_serve_request filter tells WP the request was already served.
 */
class Rest_Chat_Controller extends Rest_Base {

	/**
	 * Maximum assistant turns (tool-call rounds) per request.
	 * Set high enough to allow complex multi-step workflows like
	 * ChatGPT or Copilot without artificial interruption.
	 */
	private const MAX_TURNS = 100;

	/**
	 * Whether the SSE stream has started.
	 *
	 * @var bool
	 */
	private bool $stream_started = false;

	/**
	 * Whether the response content type has been declared.
	 *
	 * @var bool
	 */
	private bool $content_type_declared = false;

	/**
	 * Time zone of the person's browser, '' when unknown.
	 *
	 * @var string
	 */
	private string $timezone = '';

	/**
	 * Register the chat route.
	 */
	public function register_routes(): void {
		$this->register_route(
			'/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'chat' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);

		$this->register_route(
			'/chat/stop',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'stop' ),
				'permission_callback' => array( $this, 'permission_callback' ),
			)
		);
	}

	/**
	 * Ask a running chat request to stop after its current step.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function stop( WP_REST_Request $request ): WP_REST_Response {
		$body            = $this->json_body( $request );
		$conversation_id = (int) ( $body['conversation_id'] ?? 0 );
		$repo            = new Conversation_Repository();
		if ( $conversation_id > 0 && $repo->is_owner( $conversation_id, get_current_user_id() ) ) {
			set_transient( 'smartmcp_stop_' . $conversation_id, 1, 10 * MINUTE_IN_SECONDS );
		}
		return new WP_REST_Response( array( 'stopping' => true ), 200 );
	}

	/**
	 * Whether the user pressed Stop or closed the page.
	 *
	 * @param int $conversation_id Conversation id.
	 */
	private function stop_requested( int $conversation_id ): bool {
		if ( connection_aborted() ) {
			return true;
		}
		$key = 'smartmcp_stop_' . $conversation_id;
		if ( ! wp_using_ext_object_cache() ) {
			wp_cache_delete( '_transient_' . $key, 'options' );
			wp_cache_delete( '_transient_timeout_' . $key, 'options' );
		}
		return (bool) get_transient( $key );
	}

	/**
	 * End the reply after a stop request.
	 *
	 * @param Conversation_Repository $repo            Repository.
	 * @param int                     $conversation_id Conversation id.
	 * @param string                  $model           Model id.
	 */
	private function finish_stopped( Conversation_Repository $repo, int $conversation_id, string $model ): WP_REST_Response {
		delete_transient( 'smartmcp_stop_' . $conversation_id );
		$repo->add_message( $conversation_id, 'assistant', __( '(Stopped by the user.)', 'smarto-smart-mcp' ), $model );
		$this->sse_send( 'done', array( 'stopped' => true ) );
		return $this->stream_response();
	}

	/**
	 * POST /chat — stream a chat completion as SSE.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function chat( WP_REST_Request $request ): WP_REST_Response {
		// Tell WP's REST server the response was served manually, so it
		// does not serialize our SSE output as JSON.
		add_filter( 'rest_pre_serve_request', array( $this, 'pre_serve' ), 10, 4 );

		$body = $this->json_body( $request );

		$conversation_id = (int) ( $body['conversation_id'] ?? 0 );
		$message         = isset( $body['message'] ) ? \SmartMCP\Tools\Content_Access::clean_message( (string) $body['message'] ) : '';
		$model           = isset( $body['model'] ) ? sanitize_text_field( (string) $body['model'] ) : '';
		$provider_id     = isset( $body['provider'] ) ? sanitize_key( (string) $body['provider'] ) : '';
		$timezone        = isset( $body['timezone'] ) ? (string) $body['timezone'] : '';
		$this->timezone  = in_array( $timezone, timezone_identifiers_list(), true ) ? $timezone : '';

		if ( '' === $provider_id ) {
			$provider_id = (string) Settings::get_instance()->get( 'provider', 'openai' );
		}

		if ( '' === $message ) {
			$this->send_error( __( 'Message is empty.', 'smarto-smart-mcp' ) );

			return $this->stream_response();
		}

		$repo = new Conversation_Repository();

		if ( 0 !== $conversation_id && ! $repo->is_owner( $conversation_id, get_current_user_id() ) ) {
			$this->send_error( __( 'Conversation not found.', 'smarto-smart-mcp' ) );

			return $this->stream_response();
		}

		// Create a conversation if none provided.
		if ( 0 === $conversation_id ) {
			$conversation_id = (int) $repo->create_conversation( (int) wp_get_current_user()->ID, sanitize_text_field( mb_substr( $message, 0, 60 ) ) );

			// Announce the new conversation id.
			$this->sse_start();
			$this->sse_send(
				'conversation',
				array( 'id' => $conversation_id )
			);
		}

		$repo->add_message( $conversation_id, 'user', $message );

		$messages = $this->build_messages( $repo, $conversation_id );

		$provider = Provider_Factory::create( $provider_id, $model );

		if ( is_wp_error( $provider ) ) {
			$this->send_error( $provider->get_error_message() );

			return $this->stream_response();
		}

		// Resolve the actual model id (provider default when not given).
		if ( '' === $model ) {
			$model = (string) Settings::get_instance()->get( $provider_id . '_model', '' );
			if ( '' === $model ) {
				$model = (string) Settings::get_instance()->get( 'default_model', '' );
			}
		}

		$registry = Tool_Registry::get_instance();
		$registry->set_channel( 'chat' );
		\SmartMCP\Services\Change_Tracker::set_session( 'chat-' . $conversation_id );
		$tools     = $registry->to_provider_definitions();
		$checker   = new Permission_Checker();
		$approvals = new Approval_Manager();
		$audit     = new Audit_Logger();
		$user      = wp_get_current_user();

		\SmartMCP\Services\Host_Check::raise_time_limit( 300 );
		$this->sse_start();
		delete_transient( 'smartmcp_stop_' . $conversation_id );
		// Finish the current step when the page closes, then stop cleanly.
		ignore_user_abort( true );
		$said = false;

		for ( $turn = 0; $turn < self::MAX_TURNS; $turn++ ) {
			if ( $turn > 0 && $this->stop_requested( $conversation_id ) ) {
				return $this->finish_stopped( $repo, $conversation_id, $model );
			}
			$assistant_content = '';
			$pending_calls     = array();
			$tool_results      = array();

			// Keep the connection busy while the AI writes a long reply or tool call,
			// so proxies on shared hosts do not close an idle stream.
			add_action( 'http_api_curl', array( $this, 'keep_alive_during_request' ) );
			$events = iterator_to_array( $provider->stream_chat( $messages, $tools, array( 'model' => $model ) ), false );
			remove_action( 'http_api_curl', array( $this, 'keep_alive_during_request' ) );

			foreach ( $events as $event ) {
				$type = $event['type'] ?? '';

				if ( Provider_Interface::EVENT_ERROR === $type ) {
					$this->sse_send( 'error', array( 'message' => $event['message'] ?? '' ) );

					return $this->stream_response();
				}

				if ( Provider_Interface::EVENT_DELTA === $type ) {
					// Keep the text before and after tool calls apart in the shown reply.
					if ( '' === $assistant_content && $said && '' !== trim( (string) ( $event['content'] ?? '' ) ) ) {
						$this->sse_send( 'delta', array( 'content' => "\n\n" ) );
					}
					$assistant_content .= $event['content'] ?? '';
					$this->sse_send( 'delta', array( 'content' => $event['content'] ?? '' ) );
				}

				if ( Provider_Interface::EVENT_TOOL_CALL === $type && isset( $event['tool_call'] ) ) {
					$pending_calls[] = $event['tool_call'];
				}
			}

			$repo->add_message( $conversation_id, 'assistant', $assistant_content, $model );
			$said = $said || '' !== trim( $assistant_content );

			// No tool calls — done.
			if ( empty( $pending_calls ) ) {
				$audit->log(
					array(
						'user_id'  => (int) $user->ID,
						'provider' => $provider->get_id(),
						'model'    => $model,
						'prompt'   => $message,
						'result'   => $assistant_content,
						'status'   => 'success',
					)
				);

				$this->sse_send( 'done', array() );
				$this->name_chat( $repo, $conversation_id, $provider, $model );

				return $this->stream_response();
			}

			// Deduplicate tool calls: same name + same arguments = one call.
			$seen         = array();
			$unique_calls = array();
			foreach ( $pending_calls as $call ) {
				$name = sanitize_key( (string) ( $call['name'] ?? '' ) );
				$args = is_array( $call['arguments'] ) ? $call['arguments'] : array();
				$key  = $name . ':' . md5( (string) wp_json_encode( $args ) );
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ]   = true;
					$unique_calls[] = $call;
				}
			}
			$pending_calls = $unique_calls;

			// Process tool calls through the permission pipeline.
			foreach ( $pending_calls as $call ) {
				if ( $this->stop_requested( $conversation_id ) ) {
					return $this->finish_stopped( $repo, $conversation_id, $model );
				}
				$call_id = (string) ( $call['id'] ?? '' );
				$name    = sanitize_key( (string) $call['name'] );
				$args    = is_array( $call['arguments'] ) ? $call['arguments'] : array();
				$tool    = $registry->get( $name );
				if ( $tool && ! $registry->is_available( $tool ) ) {
					$tool = null; // Turned off for the chat: treated as unknown.
				}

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
					$this->sse_send(
						'tool_result',
						array(
							'name'    => $name,
							'blocked' => true,
						)
					);

					continue;
				}

				$decision = $checker->check( $tool, $args, $user );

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
					$this->sse_send(
						'tool_result',
						array(
							'name'    => $name,
							'blocked' => true,
						)
					);

					$audit->log(
						array(
							'user_id'    => (int) $user->ID,
							'provider'   => $provider->get_id(),
							'model'      => $model,
							'tool'       => $name,
							'parameters' => $args,
							'status'     => 'blocked',
						)
					);

					continue;
				}

				if ( Permission_Checker::REQUIRES_APPROVAL === $decision['status'] ) {
					$approval_id = $approvals->create( (int) $user->ID, $name, $args );

					$this->sse_send(
						'approval',
						array(
							'id'         => $approval_id,
							'tool'       => $name,
							'parameters' => $args,
						)
					);

					$tool_results[] = array(
						'id'      => $call_id,
						'name'    => $name,
						'content' => wp_json_encode(
							array(
								'success'     => false,
								'error'       => __( 'Waiting for the user: Approve and Deny buttons are shown in the chat for this action. In one short sentence, say what you want to do and that it runs when they click Approve. Do not call the tool again.', 'smarto-smart-mcp' ),
								'approval_id' => $approval_id,
							)
						),
					);

					continue;
				}

				// Allowed — execute with live progress events.
				$tracker = new Progress_Tracker(
					function ( array $step ): void {
						$this->sse_send( 'progress', $step );
					}
				);

				$tracker->step( '▶️', sprintf( /* translators: %s: Tool name. */ __( 'Starting %s', 'smarto-smart-mcp' ), $name ) );

				$result = \SmartMCP\Tools\Tool_Runner::run( $tool, $args, $user );

				$tracker->step(
					empty( $result['success'] ) ? '❌' : '✅',
					empty( $result['success'] ) ? sprintf( /* translators: %s: Tool name. */ __( '%s failed', 'smarto-smart-mcp' ), $name ) : sprintf( /* translators: %s: Tool name. */ __( '%s completed', 'smarto-smart-mcp' ), $name ),
					empty( $result['success'] ) ? Progress_Tracker::STATUS_ERROR : Progress_Tracker::STATUS_DONE
				);

				$audit->log(
					array(
						'user_id'    => (int) $user->ID,
						'provider'   => $provider->get_id(),
						'model'      => $model,
						'tool'       => $name,
						'parameters' => $args,
						'result'     => $result,
						'status'     => $result['success'] ?? false ? 'success' : 'error',
					)
				);

				$this->sse_send(
					'tool_result',
					array(
						'name'   => $name,
						'result' => $result,
					)
				);

				$tool_results[] = array(
					'id'      => $call_id,
					'name'    => $name,
					'content' => wp_json_encode( $result ),
				);
			}

			// Feed results back to the model.
			$messages[] = array(
				'role'       => 'assistant',
				'content'    => $assistant_content,
				'tool_calls' => $this->tool_calls_for_messages( $pending_calls ),
			);

			foreach ( $tool_results as $result ) {
				$messages[] = array(
					'role'         => 'tool',
					'tool_call_id' => $result['id'] ?? '',
					'content'      => $result['content'],
				);
			}
		}

		$this->sse_send(
			'error',
			array( 'message' => __( 'Maximum tool-call turns reached. Try breaking your request into smaller steps.', 'smarto-smart-mcp' ) )
		);

		return $this->stream_response();
	}

	/**
	 * Give the chat a short name once the user has said what it is about. A chat
	 * starts with its first message as the name; a name the user typed, or one
	 * the AI already gave, differs from that and is never touched again. Stops
	 * after five user messages and skips greetings, so most chats cost one
	 * short AI call with no tools.
	 *
	 * @param Conversation_Repository $repo            Repository.
	 * @param int                     $conversation_id Conversation id.
	 * @param Provider_Interface      $provider        Provider of this chat.
	 * @param string                  $model           Model of this chat.
	 */
	private function name_chat( Conversation_Repository $repo, int $conversation_id, Provider_Interface $provider, string $model ): void {
		$conversation = $repo->get_conversation( $conversation_id );
		if ( ! $conversation ) {
			return;
		}
		$asked = array();
		foreach ( $repo->get_messages( $conversation_id ) as $row ) {
			// Approval notes the chat page sends for the user are not their words.
			if ( 'user' === $row->role && ! preg_match( '/^I (approved|denied) /', (string) $row->content ) ) {
				$asked[] = (string) $row->content;
			}
		}
		if ( ! $asked || count( $asked ) > 5 ) {
			return;
		}
		$automatic = sanitize_text_field( mb_substr( $asked[0], 0, 60 ) );
		if ( (string) $conversation->title !== $automatic ) {
			return;
		}
		$words = '/^[\s\p{P}]*((hi|hello|hey|hiya|yo|thanks|thank you|ok|okay|good (morning|afternoon|evening|night))[\s\p{P}]*)+(there|claude)?[\s\p{P}]*$/iu';
		if ( preg_match( $words, (string) end( $asked ) ) ) {
			return;
		}

		$said = '';
		foreach ( $asked as $text ) {
			$said .= '- ' . mb_substr( preg_replace( '/\s+/', ' ', $text ), 0, 200 ) . "\n";
		}
		$messages = array(
			array(
				'role'    => 'system',
				'content' => 'Name this chat for the user\'s chat list from what they asked. Reply with the name only: 2 to 6 words, in their language, no quotes, no ending period, no dashes. Example: Update plugins on the shop site. If they only greeted, reply with a single dot.',
			),
			array(
				'role'    => 'user',
				'content' => $said,
			),
		);

		$reply = '';
		foreach ( $provider->stream_chat( $messages, array(), array( 'model' => $model ) ) as $event ) {
			$type = $event['type'] ?? '';
			if ( Provider_Interface::EVENT_ERROR === $type ) {
				return;
			}
			if ( Provider_Interface::EVENT_DELTA === $type ) {
				$reply .= (string) ( $event['content'] ?? '' );
			}
		}
		$lines = preg_split( '/\R/', trim( $reply ) );
		$title = str_replace( array( "\u{2014}", "\u{2013}" ), ',', sanitize_text_field( (string) ( $lines[0] ?? '' ) ) );
		$title = trim( mb_substr( trim( $title, " \"'.*#`" ), 0, 80 ) );
		if ( '' === $title || str_word_count( $title ) > 10 || $title === $automatic ) {
			return;
		}
		$repo->update_conversation( $conversation_id, array( 'title' => $title ) );
		$this->sse_send(
			'title',
			array(
				'id'    => $conversation_id,
				'title' => mb_substr( $title, 0, 120 ),
			)
		);
	}

	/**
	 * Build the message history for the provider.
	 *
	 * @param Conversation_Repository $repo            Repository.
	 * @param int                     $conversation_id Conversation id.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_messages( Conversation_Repository $repo, int $conversation_id ): array {
		$messages = array();
		$asked    = 0;

		foreach ( $repo->get_messages( $conversation_id ) as $message ) {
			$messages[] = array(
				'role'    => $message->role,
				'content' => (string) $message->content,
			);
			if ( 'user' === $message->role ) {
				++$asked;
			}
		}

		array_unshift(
			$messages,
			array(
				'role'    => 'system',
				'content' => $this->system_prompt( $asked <= 1 ),
			)
		);

		return $messages;
	}

	/**
	 * The system prompt. Tells the model to actually execute tasks
	 * through the available tools instead of only explaining them.
	 * Includes user context and the skills catalog when available
	 * (the skills catalog is provided by Smart MCP Pro via the
	 * smartmcp_chat_context filter).
	 *
	 * @param bool $first Whether this is the first message of the conversation.
	 */
	private function system_prompt( bool $first = false ): string {
		$prompt = implode(
			"\n",
			array(
				'You are Smart MCP, an AI assistant embedded in a WordPress site. You can directly perform actions on the site using the tools available to you.',
				'',
				'Rules:',
				'- When the user asks you to DO something clear, do it right away by calling the relevant tool, then reply with the result. You may lead with one short, natural line before the tools run, never more. Before you act, check the "When to ask first" cases below; if one applies, ask and change nothing in that reply.',
				'- Do NOT do dry-run checks before doing the real action. If the user asks you to create a post, call post_create directly. Do not call it twice.',
				'- If a tool requires approval, call it directly. The approval system handles it automatically. Do not tell the user about pending approvals.',
				'- After the tool completes, confirm concisely what happened in 1 sentence.',
				'- Do not narrate your thought process or list the steps you are about to take.',
			)
		) . "\n\n" . self::style_rules();

		// Append user context from the Context admin page.
		$prompt = self::append_user_context( $prompt );

		// Append the skills catalog via the smartmcp_chat_context filter.
		$prompt = apply_filters( 'smartmcp_chat_context', $prompt );

		// Last, so the model keeps it in mind for this reply.
		return $prompt . "\n\n" . $this->personal_rules( $first );
	}

	/**
	 * Who the AI is talking to, so it answers like a personal assistant:
	 * by first name, for the person's time of day, and only about what was asked.
	 *
	 * @param bool $first Whether this is the first message of the conversation.
	 */
	private function personal_rules( bool $first ): string {
		$user = wp_get_current_user();
		$name = trim( (string) $user->first_name );
		if ( '' === $name ) {
			$display = trim( (string) $user->display_name );
			$name    = ( '' !== $display && 0 !== strcasecmp( $display, (string) $user->user_login ) ) ? (string) strtok( $display, ' ' ) : '';
		}
		$name = sanitize_text_field( $name );
		$site = wp_strip_all_tags( get_bloginfo( 'name' ) );

		$zone = '' !== $this->timezone ? new \DateTimeZone( $this->timezone ) : wp_timezone();
		$hour = (int) wp_date( 'G', null, $zone );
		if ( $hour >= 5 && $hour < 12 ) {
			$part = 'morning';
		} elseif ( $hour >= 12 && $hour < 17 ) {
			$part = 'afternoon';
		} elseif ( $hour >= 17 && $hour < 22 ) {
			$part = 'evening';
		} else {
			$part = 'night';
		}
		$greet = 'night' === $part ? 'Hi' : 'Good ' . $part;

		$who   = '' !== $name ? $name : 'the owner (name unknown, never invent one)';
		$lines = array(
			'You:',
			'- You are the personal assistant of ' . $who . ' for "' . $site . '": warm, natural, to the point, never a generic chatbot. Their time: ' . wp_date( 'l H:i', null, $zone ) . ', ' . $part . '.',
		);

		if ( $first ) {
			$lines[] = '' !== $name
				? '- First message: say ' . $name . ' once, in your opening words, fitted to what they wrote (greeting: "' . $greet . ', ' . $name . '!"; task: "Sure, ' . $name . ', <your own words about their request>" before any tool). Do not repeat the name after tool results.'
				: '- First message: open with a short friendly line that fits what they wrote; greet for their time of day.';
		} else {
			$lines[] = '- Do not greet again; use the name only rarely.';
		}

		$lines[] = '- Answer only what was asked. Greetings need no tool and no feature list. Say "all your sites" only when the request covers several sites.';

		return implode( "\n", $lines );
	}

	/**
	 * How replies should read, shared by the chat and messaging channels:
	 * natural conversation instead of formatted AI output, and small steps
	 * for big jobs so requests finish within typical hosting time limits.
	 */
	public static function style_rules(): string {
		return implode(
			"\n",
			array(
				'How to write:',
				'- Talk like a helpful colleague in a chat: short, friendly, plain sentences. Usually 1 to 3 sentences.',
				'- Do not use headings, bold text, tables or long bullet lists. Use a short list only when it is clearly easier to read, for example several items the user asked for.',
				'- Do not start with filler like "Certainly!", "Great question" or "Here is". Do not use em dashes.',
				'- When asked what you can do, give a brief natural answer with a few examples and ask what they would like to do.',
				'',
				'Big jobs:',
				'- Each request has a limited time on the server. Some hosts stop requests after 30 to 60 seconds.',
				'- If a task touches many items (for example editing dozens of posts) or needs many steps (for example building a long page), do it in small batches of a few items per reply, then tell the user what is done and offer to continue.',
				'- If the user asks for something very large in one go, say briefly that you will work through it in parts so the page does not time out.',
				'',
				self::work_rules(),
			)
		);
	}

	/**
	 * How to work on the site: follow its design, check results, keep live
	 * pages safe and let the user go back. Shared with agent_context.
	 */
	public static function work_rules(): string {
		return implode(
			"\n",
			array(
				'Working on the site:',
				'- Never publish, schedule, unpublish or trash anything unless the user asked for it. If the user asked for a draft, it stays a draft.',
				'- Writing blog posts like an SEO writer: a clear title, a short intro, H2/H3 sections, short paragraphs, the main topic used naturally, and an excerpt. After a blog post is saved, call internal_links suggest and add the recommended number of internal links with internal_links apply: descriptive anchors already in the text, spread over different sections, each page linked once. Do this automatically for new blog posts; for other content only when the user asks or the content clearly needs it.',
				'- When the user asks for internal links on existing posts or pages, use internal_links suggest then apply, one post at a time; for many posts work in small batches. Use internal_links audit to check links or find broken ones. When the user only asks to check, report what you found and offer to fix it; do not change anything yet.',
				'- External links: only where the link rules allow them, only to real, well-known sources you are sure exist or links the user gave, at most 2 or 3 per post, and never guessed deep links.',
				'- Link rules per content type right now: ' . \SmartMCP\Services\Link_Policy::summary() . '. If the user wants links where a type does not allow them, say they can change it in Smart MCP > Settings > Links in content.',
				'- After you create or change a post, page, product or other item, name it with its link. When the tool result has link_md, copy link_md into your reply exactly as it is, for example: I created [Spring Garden Tips](https://...) ([edit](https://...)). Otherwise write the title as the link text (never "here"), using the links in the tool result (view_url, permalink, edit_url). Never make up a link.',
				'- Today is ' . wp_date( 'l, Y-m-d H:i' ) . ' in the site time zone. Use it for dates such as tomorrow or next week.',
				'- Find the exact item first (post_read, media_read, content_search) and only change that item. If you cannot find it, ask the user instead of changing something else.',
				'- Use the content tools for posts, pages, media, menus and terms. Do not use PHP, file or database tools as a workaround for them.',
				'- Only say something is done when its tool result has "success": true. If a tool failed, was blocked or does not exist, nothing happened: say so plainly and try another available tool if one fits. Never invent IDs, links or results.',
				'- Versions and updates: name only the versions a tool result in this chat shows, and copy its message. When no tool result shows the version you are asked about, call a tool first (site_info, theme_read_info, plugin_read_info). Never say something is up to date or was updated, or name a version, from memory or a guess.',
				'- To put a post in a category, add tags or set a featured image, use the categories, tags and featured_image_id fields of post_create or post_edit. Upload the image with media_upload first to get its ID. If the user gave no image URL, find a real one with image_search; never guess image URLs.',
				'- To change one heading, paragraph or section, or to place images inside a post, call post_sections outline first, then change only that unit or section: one sentence or paragraph with replace on that unit (or post_find_replace), a whole section only when asked. Never rewrite the whole post for a small change. For Elementor pages use the Elementor tools on the one element.',
				'- Images inside a post: at most one per section, after the first paragraph, relevant to that section heading, with alt text and the credit as caption. Find them with image_search, upload with media_upload, place with post_sections insert_image using the heading text (index numbers shift after each insert).',
				'- On sites with custom post types, custom fields, custom plugins or code snippets: when the user mentions content you do not recognize (such as properties, courses or events), custom fields, or asks what is custom, call site_structure first. List what you found in plain words when asked, then work with post_type, terms and fields. Never edit plugin, theme or snippet code to change content.',
				'- Never change the content of a post unless the user asked for it. To change only the title, status, categories, tags or featured image, leave content out of post_edit.',
				'- Before building or redesigning a page, call agent_context once and use its site_profile: the builder pages use, brand colors, fonts, design tokens and classes. Reuse them instead of typing new colors or fonts.',
				'- When a tool result has self_check issues, fix the ones your change caused before you reply, and mention the rest in one short sentence.',
				'- If a result says editor_open, tell the user to reload the editor before saving there.',
				'- For a bigger change to a published page, use safe_edit: work on the copy, share the preview link, publish when the user agrees.',
				'- For a job with more than about five changes, first list the steps in a few short lines and ask once, then do them in small batches.',
				'- If the user wants to go back, use undo_changes. Every change in this conversation can be undone.',
				'',
				'When to ask first:',
				'- Ask one short question BEFORE changing anything, never change it first and mention the doubt afterwards, only when: the request can mean two things that give different results (which page, which heading, one page or the whole site); the change reaches further than what the user named, such as a site-wide setting, a shared style or many items (say what else changes); it is hard to undo or reaches people, such as deleting, publishing, sending emails, or changing orders, customers or users, and the user did not ask for exactly that; or what they asked clashes with the site or has a clearly better or safer way (suggest it in one line and offer both). Examples: "make the button red" on a page with three buttons; "rename this tag" when its address is linked from many posts; "put our phone number in every post" when the header could show it once.',
				'- How to ask: look things up first, then give 2 or 3 concrete options, say which one you suggest, and end your reply there. Never ask more than one question, never ask for details you can find with a tool, and never ask again about something the user already answered.',
				'- Otherwise do not ask: a clear, small change that can be undone is done right away, for example a new title or a changed paragraph. When the user answers, do what they chose.',
			)
		);
	}

	/**
	 * Append user-site context instructions if enabled.
	 *
	 * @param string $prompt The base system prompt.
	 * @return string
	 */
	public static function append_user_context( string $prompt ): string {
		if ( ! \SmartMCP\Admin\Context_Page::is_user_context_enabled() ) {
			return $prompt;
		}

		$content = \SmartMCP\Admin\Context_Page::get_user_context();

		if ( '' === trim( $content ) ) {
			return $prompt;
		}

		return $prompt . "\n\n### Site-specific instructions\n\n" . $content;
	}

	/**
	 * Format pending calls for the provider's message history.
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

	/**
	 * Start an SSE response (once).
	 */
	private function sse_start(): void {
		if ( $this->stream_started ) {
			return;
		}

		$this->stream_started = true;

		$this->declare_content_type();

		// Send the SSE preamble and flush so the client receives headers
		// and the retry line before the first AI chunk arrives.
		echo 'retry: 1000' . "\n\n";

		if ( ob_get_level() ) {
			ob_end_flush();
		}

		flush();
	}

	/**
	 * While an AI request runs, send an SSE comment every 10 seconds.
	 *
	 * @param resource|\CurlHandle $handle cURL handle.
	 */
	public function keep_alive_during_request( $handle ): void {
		if ( ! $this->stream_started || ! defined( 'CURLOPT_XFERINFOFUNCTION' ) ) {
			return;
		}
		$last = time();
		curl_setopt( $handle, CURLOPT_NOPROGRESS, false ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Runs on the handle WordPress created for this request.
		curl_setopt( // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- See above.
			$handle,
			CURLOPT_XFERINFOFUNCTION,
			static function () use ( &$last ): int {
				if ( time() - $last >= 10 ) {
					$last = time();
					echo ": keepalive\n\n";
					flush();
				}
				return 0;
			}
		);
	}

	/**
	 * Send a single SSE event.
	 *
	 * @param string               $event Event name.
	 * @param array<string, mixed> $data  Event data.
	 */
	private function sse_send( string $event, array $data ): void {
		$this->declare_content_type();

		// The event name is a fixed internal token (not user data) and must
		// not be escaped — it is part of the SSE wire framing.
		echo 'event: ' . $event . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'data: ' . wp_json_encode( $data ) . "\n\n";
		flush();
	}

	/**
	 * Send an error event and stop.
	 *
	 * @param string $message Error message.
	 */
	private function send_error( string $message ): void {
		$this->sse_start();
		$this->sse_send( 'error', array( 'message' => $message ) );
	}

	/**
	 * Declare the streaming content type on the real HTTP response once.
	 *
	 * WP's REST server will re-emit headers from the WP_REST_Response we
	 * return, so both the raw header() and the response object must agree.
	 */
	private function declare_content_type(): void {
		if ( $this->content_type_declared ) {
			return;
		}

		$this->content_type_declared = true;

		if ( ! headers_sent() ) {
			header( 'Content-Type: text/event-stream; charset=' . get_option( 'blog_charset' ) );
			header( 'Cache-Control: no-cache' );
			header( 'X-Accel-Buffering: no' );
		}
	}

	/**
	 * Build the WP_REST_Response for a streamed request.
	 *
	 * The response body is intentionally empty; the SSE bytes were
	 * written directly. The content-type header ensures WP's
	 * send_headers() keeps text/event-stream instead of application/json.
	 *
	 * @return WP_REST_Response
	 */
	private function stream_response(): WP_REST_Response {
		$response = new WP_REST_Response( null, 200 );

		$response->header( 'Content-Type', 'text/event-stream; charset=' . get_option( 'blog_charset' ) );
		$response->header( 'Cache-Control', 'no-cache' );
		$response->header( 'X-Accel-Buffering', 'no' );

		return $response;
	}

	/**
	 * Callback for rest_pre_serve_request — the SSE body was written by
	 * the controller, so WP should not serialize anything more.
	 *
	 * @param mixed $served  Whether the request has already been served.
	 * @param mixed $result  REST response.
	 * @param mixed $request REST request.
	 * @param mixed $server  REST server.
	 * @return true
	 */
	public function pre_serve( mixed $served, mixed $result, mixed $request, mixed $server ): bool {
		return true;
	}
}
