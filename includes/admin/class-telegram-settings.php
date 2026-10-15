<?php
/**
 * Telegram bot settings admin page.
 *
 * Renders a sub-page under Smart MCP for configuring the Telegram bot
 * and registering the webhook with Telegram's API.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Channels\Telegram_Channel;
use SmartMCP\Services\Model_Cache;
use SmartMCP\Settings\Settings;

/**
 * Renders the Telegram settings form and handles direct POST submissions.
 */
class Telegram_Settings {

	/**
	 * Register hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_smartmcp_telegram_settings', array( $this, 'handle_save' ) );
		add_action( 'admin_post_smartmcp_telegram_register_webhook', array( $this, 'handle_register_webhook' ) );
		add_action( 'admin_post_smartmcp_telegram_unregister_webhook', array( $this, 'handle_unregister_webhook' ) );
		add_action( 'admin_post_smartmcp_telegram_test', array( $this, 'handle_test_connection' ) );
	}

	/**
	 * Render the settings page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'smarto-smart-mcp' ) );
		}

		$settings = Settings::get_instance();

		$enabled           = (int) $settings->get( 'telegram_enabled', 0 );
		$bot_token         = (string) $settings->get( 'telegram_bot_token', '' );
		$chat_id           = (string) $settings->get( 'telegram_chat_id', '' );
		$provider          = (string) $settings->get( 'telegram_provider', '' );
		$model             = (string) $settings->get( 'telegram_model', '' );
		$permission_policy = (string) $settings->get( 'telegram_permission_policy', '' );
		$allow_critical    = (int) $settings->get( 'telegram_allow_critical', 0 );

		$webhook_url = '' !== $bot_token ? rest_url( 'smart-mcp/v1/telegram/webhook' ) : '';
		$has_token   = '' !== $bot_token;

		$providers       = Provider_Factory::available_providers();
		$global_provider = (string) $settings->get( 'provider', 'openai' );

		$webhook_info  = null;
		$webhook_error = '';
		if ( $has_token ) {
			$channel = new Telegram_Channel();
			$info    = $channel->get_webhook_info();
			if ( $info['success'] && $info['webhook'] ) {
				$webhook_info = $info['webhook'];
			} elseif ( ! $info['success'] ) {
				$webhook_error = $info['message'];
			}
		}

		Page_Helpers::print_clipboard_script();

		echo '<div class="wrap">';
		echo '<div class="smcp-telegram-page" id="smartmcp-telegram-page">';

		$this->render_header( $enabled, $has_token );

		$this->render_settings_card(
			$providers,
			$global_provider,
			$enabled,
			$has_token,
			$bot_token,
			$chat_id,
			$provider,
			$model,
			$permission_policy,
			$allow_critical
		);

		if ( $has_token ) {
			$this->render_connection_card( $webhook_url, $webhook_info, $webhook_error );
		}

		echo '</div>';
		echo '</div>';

		$this->render_model_picker_script();
	}

	/**
	 * Modern page header with a status badge.
	 *
	 * @param bool $enabled   Whether Telegram is enabled.
	 * @param bool $has_token Whether a bot token is saved.
	 */
	private function render_header( bool $enabled, bool $has_token ): void {
		$active = $enabled && $has_token;

		echo '<header class="smcp-telegram-header">';
		echo '<div class="smcp-telegram-title-group">';
		echo '<h1>' . esc_html__( 'Telegram Bot', 'smarto-smart-mcp' ) . '</h1>';
		echo '<p>' . esc_html__( 'Configure the Telegram channel and manage its webhook connection.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';
		echo '<div class="smcp-status-badge ' . ( $active ? 'is-active' : 'is-off' ) . '">';
		echo '<span class="smcp-status-dot"></span>';
		echo '<span>' . esc_html( $active ? __( 'Bot Active', 'smarto-smart-mcp' ) : __( 'Bot Inactive', 'smarto-smart-mcp' ) ) . '</span>';
		echo '</div>';
		echo '</header>';
	}

	/**
	 * Bot settings card.
	 *
	 * @param array<string, string> $providers         Provider id => label.
	 * @param string                $global_provider   Global provider id.
	 * @param int                   $enabled           Telegram enabled flag.
	 * @param bool                  $has_token         Whether a token exists.
	 * @param string                $bot_token         Bot token.
	 * @param string                $chat_id           Allowed chat id.
	 * @param string                $provider          Provider override.
	 * @param string                $model             Model override.
	 * @param string                $permission_policy Permission policy override.
	 * @param int                   $allow_critical    Allow critical flag.
	 */
	private function render_settings_card( array $providers, string $global_provider, int $enabled, bool $has_token, string $bot_token, string $chat_id, string $provider, string $model, string $permission_policy, int $allow_critical ): void {
		echo '<section class="smcp-telegram-step-card">';
		$this->render_step_heading( 1, __( 'Bot settings', 'smarto-smart-mcp' ), __( 'Connect a Telegram bot and choose how it uses Smart MCP.', 'smarto-smart-mcp' ) );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'smartmcp_telegram_settings', '_wpnonce' );
		echo '<input type="hidden" name="action" value="smartmcp_telegram_settings">';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'telegram_enabled', 'telegram_enabled', __( 'Enable Telegram Bot', 'smarto-smart-mcp' ), __( 'Receive and respond to messages through Telegram.', 'smarto-smart-mcp' ), 1 === $enabled );
		echo '</div>';

		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_bot_token">' . esc_html__( 'Bot Token', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="password" id="telegram_bot_token" name="telegram_bot_token" value="' . esc_attr( $bot_token ) . '" class="regular-text" autocomplete="off">';
		if ( $has_token ) {
			echo '<p class="description">' . esc_html__( 'Token is saved. Enter a new value to replace it.', 'smarto-smart-mcp' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'The token from @BotFather on Telegram.', 'smarto-smart-mcp' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_chat_id">' . esc_html__( 'Allowed Chat ID', 'smarto-smart-mcp' ) . '</label>';
		echo '<input type="text" id="telegram_chat_id" name="telegram_chat_id" value="' . esc_attr( $chat_id ) . '" class="regular-text">';
		echo '<p class="description">' . esc_html__( 'Leave empty to allow any chat (not recommended). Send a message to your bot, then visit', 'smarto-smart-mcp' ) . ' <code>https://api.telegram.org/bot&lt;TOKEN&gt;/getUpdates</code> ' . esc_html__( 'to find your chat ID.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_provider">' . esc_html__( 'AI Provider', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="telegram_provider" name="telegram_provider">';
		echo '<option value="">' . esc_html__( '— Use global provider —', 'smarto-smart-mcp' ) . '</option>';
		foreach ( $providers as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '" ' . selected( $provider, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">';
		printf(
			/* translators: %s: global provider name. */
			esc_html__( 'Override the global provider (%s) for this channel. Leave as "Use global" to use the main settings.', 'smarto-smart-mcp' ),
			esc_html( $providers[ $global_provider ] ?? $global_provider )
		);
		echo '</p>';
		echo '</div>';

		echo '<div class="smcp-telegram-field">';
		echo '<label>' . esc_html__( 'AI Model', 'smarto-smart-mcp' ) . '</label>';
		$cached_models = Model_Cache::get_models( $provider ?: $global_provider );
		echo '<div class="smcp-model-picker" data-target="telegram">';
		echo '<input type="hidden" id="telegram_model" name="telegram_model" value="' . esc_attr( $model ) . '">';
		echo '<div class="smcp-model-picker-trigger">';
		echo '<button type="button" class="smcp-btn smcp-btn-secondary smcp-model-picker-btn" data-target="telegram">' . esc_html( $model ?: __( 'Select model…', 'smarto-smart-mcp' ) ) . '</button>';
		echo '</div>';
		echo '<div class="smcp-model-picker-dropdown" data-target="telegram" style="display:none;">';
		echo '<div class="smcp-model-picker-search">';
		echo '<input type="text" class="smcp-model-picker-filter" data-target="telegram" placeholder="' . esc_attr__( 'Search models…', 'smarto-smart-mcp' ) . '">';
		echo '</div>';
		echo '<div class="smcp-model-picker-list" data-target="telegram" data-models="' . esc_attr( wp_json_encode( $cached_models ) ) . '"></div>';
		echo '</div>';
		echo '</div>';
		echo '<p class="description">' . esc_html__( 'Override the model for this channel. Click to search and select from cached models, or type directly. Leave empty to use the global default.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-telegram-field">';
		echo '<label for="telegram_permission_policy">' . esc_html__( 'Permission Policy', 'smarto-smart-mcp' ) . '</label>';
		echo '<select id="telegram_permission_policy" name="telegram_permission_policy">';
		echo '<option value="">' . esc_html__( '— Use global policy —', 'smarto-smart-mcp' ) . '</option>';
		$policies = array(
			'full_control' => __( 'Full Control — auto-allow everything', 'smarto-smart-mcp' ),
			'permissive'   => __( 'Permissive — auto-allow all actions', 'smarto-smart-mcp' ),
			'standard'     => __( 'Standard — require approval for high-risk actions', 'smarto-smart-mcp' ),
			'strict'       => __( 'Strict — block high-risk actions', 'smarto-smart-mcp' ),
		);
		foreach ( $policies as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $permission_policy, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Override the global permission policy for this channel.', 'smarto-smart-mcp' ) . '</p>';
		echo '</div>';

		echo '<div class="smcp-toggle-group">';
		$this->render_toggle( 'telegram_allow_critical', 'telegram_allow_critical', __( 'Allow Critical Tools', 'smarto-smart-mcp' ), __( 'Allow critical-risk tools for this channel.', 'smarto-smart-mcp' ), 1 === $allow_critical );
		echo '</div>';

		echo '<div class="smcp-telegram-save-row">';
		echo '<button type="submit" class="smcp-btn smcp-btn-primary">' . esc_html__( 'Save Settings', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';

		echo '</form>';
		echo '</section>';
	}

	/**
	 * Connection and webhook card.
	 *
	 * @param string                 $webhook_url   Webhook URL.
	 * @param array<string, mixed>|null $webhook_info Webhook info from Telegram.
	 * @param string                 $webhook_error Webhook error message.
	 */
	private function render_connection_card( string $webhook_url, ?array $webhook_info, string $webhook_error ): void {
		echo '<section class="smcp-telegram-step-card">';
		$this->render_step_heading( 2, __( 'Connection & Webhook', 'smarto-smart-mcp' ), __( 'Test the bot connection and register the webhook with Telegram.', 'smarto-smart-mcp' ) );

		echo '<div class="smcp-telegram-actions">';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'smartmcp_telegram_test', '_wpnonce' );
		echo '<input type="hidden" name="action" value="smartmcp_telegram_test">';
		echo '<button type="submit" class="smcp-btn smcp-btn-secondary">' . esc_html__( 'Test Connection', 'smarto-smart-mcp' ) . '</button>';
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'smartmcp_telegram_register_webhook', '_wpnonce' );
		echo '<input type="hidden" name="action" value="smartmcp_telegram_register_webhook">';
		echo '<button type="submit" class="smcp-btn smcp-btn-secondary">' . esc_html__( 'Register Webhook', 'smarto-smart-mcp' ) . '</button>';
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'smartmcp_telegram_unregister_webhook', '_wpnonce' );
		echo '<input type="hidden" name="action" value="smartmcp_telegram_unregister_webhook">';
		echo '<button type="submit" class="smcp-btn smcp-btn-secondary">' . esc_html__( 'Remove Webhook', 'smarto-smart-mcp' ) . '</button>';
		echo '</form>';

		echo '</div>';

		echo '<div class="smcp-url-row-group">';
		echo '<div class="smcp-url-row">';
		echo '<div class="smcp-url-meta"><span class="smcp-url-label">' . esc_html__( 'Webhook URL', 'smarto-smart-mcp' ) . '</span><span class="smcp-url-text" id="smcp-telegram-webhook-url">' . esc_html( $webhook_url ) . '</span></div>';
		echo '<button type="button" class="smcp-copy-sm smartmcp-copy-btn" data-copy-target="smcp-telegram-webhook-url">' . esc_html__( 'Copy', 'smarto-smart-mcp' ) . '</button>';
		echo '</div>';
		echo '</div>';

		if ( $webhook_info ) {
			$connected = ! empty( $webhook_info['url'] );
			echo '<div class="smcp-telegram-status ' . ( $connected ? 'is-connected' : 'is-warning' ) . '">';
			echo '<span class="smcp-status-dot"></span>';
			echo '<span>' . esc_html( $connected ? __( 'Connected', 'smarto-smart-mcp' ) : __( 'Not connected', 'smarto-smart-mcp' ) ) . '</span>';
			echo '</div>';
			if ( $connected && ! empty( $webhook_info['pending_update_count'] ) ) {
				echo '<p class="description">';
				printf(
					/* translators: %d: number of pending updates. */
					esc_html__( 'Pending updates: %d', 'smarto-smart-mcp' ),
					(int) $webhook_info['pending_update_count']
				);
				echo '</p>';
			}
		} elseif ( '' !== $webhook_error ) {
			echo '<div class="smcp-telegram-status is-error">';
			echo '<span class="smcp-status-dot"></span>';
			echo '<span>' . esc_html( $webhook_error ) . '</span>';
			echo '</div>';
		}

		echo '</section>';
	}

	/**
	 * Step card heading.
	 *
	 * @param int    $number      Step number.
	 * @param string $title       Step title.
	 * @param string $description Step description.
	 */
	private function render_step_heading( int $number, string $title, string $description ): void {
		echo '<div class="smcp-step-header">';
		echo '<div class="smcp-step-number">' . esc_html( (string) $number ) . '</div>';
		echo '<div class="smcp-step-title-area">';
		echo '<h2>' . esc_html( $title ) . '</h2>';
		echo '<p>' . esc_html( $description ) . '</p>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Switch-style toggle row.
	 *
	 * @param string $id      Input id.
	 * @param string $name    Input name.
	 * @param string $label   Toggle label.
	 * @param string $sub     Optional sub-label.
	 * @param bool   $checked Initial checked state.
	 */
	private function render_toggle( string $id, string $name, string $label, string $sub, bool $checked ): void {
		echo '<div class="smcp-toggle-row">';
		echo '<div class="smcp-toggle-info">';
		echo '<span class="smcp-toggle-label">' . esc_html( $label ) . '</span>';
		if ( '' !== $sub ) {
			echo '<span class="smcp-toggle-sub">' . esc_html( $sub ) . '</span>';
		}
		echo '</div>';
		echo '<label class="smcp-switch">';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, true, false ) . '>';
		echo '<span class="smcp-slider"></span>';
		echo '</label>';
		echo '</div>';
	}

	/**
	 * Inline model-picker script (preserved from the original page).
	 */
	private function render_model_picker_script(): void {
		wp_register_script( 'smart-mcp-telegram-picker', '', array(), SMART_MCP_VERSION, true );
		wp_enqueue_script( 'smart-mcp-telegram-picker' );

		wp_add_inline_script(
			'smart-mcp-telegram-picker',
			'(function() {
				"use strict";
				var dropdown = document.querySelector( ".smcp-model-picker-dropdown[data-target=\"telegram\"]" );
				var btn = document.querySelector( ".smcp-model-picker-btn[data-target=\"telegram\"]" );
				var hidden = document.getElementById( "telegram_model" );
				var listEl = dropdown ? dropdown.querySelector( ".smcp-model-picker-list" ) : null;
				var filter = dropdown ? dropdown.querySelector( ".smcp-model-picker-filter" ) : null;
				var models = [];

				try {
					if ( listEl && listEl.dataset.models ) {
						models = JSON.parse( listEl.dataset.models );
					}
				} catch( e ) { models = []; }

				if ( Array.isArray( models ) && models.length ) {
					renderList( models );
				}

				function renderList( arr ) {
					if ( ! listEl ) { return; }
					listEl.innerHTML = "";
					if ( ! arr.length ) {
						listEl.innerHTML = "<div class=\"smcp-model-picker-empty\">' . esc_js( __( 'No models cached. Fetch models from the AI Providers page.', 'smarto-smart-mcp' ) ) . '</div>";
						return;
					}
					var current = hidden ? hidden.value : "";
					arr.forEach( function( m ) {
						var item = document.createElement( "div" );
						item.className = "smcp-model-picker-item";
						if ( m === current ) { item.classList.add( "selected" ); }
						item.textContent = m;
						item.addEventListener( "click", function() {
							if ( hidden ) { hidden.value = m; }
							if ( btn ) { btn.textContent = m; }
							if ( dropdown ) { dropdown.style.display = "none"; }
						} );
						listEl.appendChild( item );
					} );
				}

				if ( btn ) {
					btn.addEventListener( "click", function( e ) {
						e.stopPropagation();
						if ( dropdown ) {
							var open = dropdown.style.display !== "none";
							closeAll();
							if ( ! open ) {
								dropdown.style.display = "";
								if ( filter ) { setTimeout( function() { filter.focus(); }, 50 ); }
							}
						}
					} );
				}

				if ( filter ) {
					filter.addEventListener( "input", function() {
						var q = this.value.toLowerCase();
						if ( ! listEl ) { return; }
						Array.prototype.forEach.call( listEl.children, function( item ) {
							var match = item.textContent.toLowerCase().indexOf( q ) !== -1;
							item.style.display = match ? "" : "none";
						} );
					} );
				}

				function closeAll() {
					document.querySelectorAll( ".smcp-model-picker-dropdown" ).forEach( function( d ) {
						d.style.display = "none";
					} );
				}

				document.addEventListener( "click", function( e ) {
					if ( ! e.target.closest( ".smcp-model-picker" ) ) {
						closeAll();
					}
				} );
			})();'
		);
	}

	/**
	 * Handle saving the settings form.
	 */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'smarto-smart-mcp' ) );
		}

		check_admin_referer( 'smartmcp_telegram_settings' );

		$settings = Settings::get_instance();

		$settings->set( 'telegram_enabled', empty( $_POST['telegram_enabled'] ) ? 0 : 1 );

		if ( isset( $_POST['telegram_bot_token'] ) && '' !== $_POST['telegram_bot_token'] ) {
			$settings->set( 'telegram_bot_token', sanitize_text_field( wp_unslash( $_POST['telegram_bot_token'] ) ) );
		}

		if ( isset( $_POST['telegram_chat_id'] ) ) {
			$settings->set( 'telegram_chat_id', sanitize_text_field( wp_unslash( $_POST['telegram_chat_id'] ) ) );
		}

		if ( isset( $_POST['telegram_provider'] ) ) {
			$settings->set( 'telegram_provider', sanitize_key( wp_unslash( $_POST['telegram_provider'] ) ) );
		}

		if ( isset( $_POST['telegram_model'] ) ) {
			$settings->set( 'telegram_model', sanitize_text_field( wp_unslash( $_POST['telegram_model'] ) ) );
		}

		if ( isset( $_POST['telegram_permission_policy'] ) ) {
			$settings->set( 'telegram_permission_policy', sanitize_key( wp_unslash( $_POST['telegram_permission_policy'] ) ) );
		}

		$settings->set( 'telegram_allow_critical', empty( $_POST['telegram_allow_critical'] ) ? 0 : 1 );

		wp_safe_redirect(
			add_query_arg(
				array( 'page' => 'smart-mcp-telegram', 'updated' => 'true' ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle test connection.
	 */
	public function handle_test_connection(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'smarto-smart-mcp' ) );
		}

		check_admin_referer( 'smartmcp_telegram_test' );

		$channel = new Telegram_Channel();
		$result  = $channel->test_connection();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'smart-mcp-telegram',
					'test'    => $result['success'] ? 'ok' : 'fail',
					'message' => rawurlencode( $result['message'] ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle registering the webhook with Telegram.
	 */
	public function handle_register_webhook(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'smarto-smart-mcp' ) );
		}

		check_admin_referer( 'smartmcp_telegram_register_webhook' );

		$channel = new Telegram_Channel();
		$result  = $channel->register_webhook();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'smart-mcp-telegram',
					'webhook' => $result['success'] ? 'registered' : 'error',
					'message' => rawurlencode( $result['message'] ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle removing the webhook from Telegram.
	 */
	public function handle_unregister_webhook(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'smarto-smart-mcp' ) );
		}

		check_admin_referer( 'smartmcp_telegram_unregister_webhook' );

		$channel = new Telegram_Channel();
		$result  = $channel->unregister_webhook();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'smart-mcp-telegram',
					'webhook' => $result['success'] ? 'removed' : 'error',
					'message' => rawurlencode( $result['message'] ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Show admin notices for this page.
	 */
	public function admin_notices(): void {
		$screen = get_current_screen();

		if ( ! $screen || 'smart-mcp_page_smart-mcp-telegram' !== $screen->id ) {
			return;
		}

		// Read-only GET params used only to display a notice; values are sanitized and escaped below.
		$updated = isset( $_GET['updated'] ) ? sanitize_text_field( wp_unslash( $_GET['updated'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'true' === $updated ) {
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo esc_html__( 'Telegram settings saved.', 'smarto-smart-mcp' );
			echo '</p></div>';
		}

		$test    = isset( $_GET['test'] ) ? sanitize_text_field( wp_unslash( $_GET['test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $test && '' !== $message ) {
			$class = 'ok' === $test ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>';
			echo esc_html( $message );
			echo '</p></div>';
		}

		$webhook = isset( $_GET['webhook'] ) ? sanitize_text_field( wp_unslash( $_GET['webhook'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $webhook && '' !== $message ) {
			$class = 'error' === $webhook ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>';
			echo esc_html( $message );
			echo '</p></div>';
		}
	}
}
