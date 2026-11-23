<?php
/**
 * Settings framework: defaults, sanitization, retrieval.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Settings;

/**
 * Stores and retrieves plugin settings from a single option row.
 */
class Settings {

	/**
	 * Option name.
	 */
	private const OPTION_NAME = 'smartmcp_settings';

	/**
	 * Default and recommended model per provider: fast, low cost and good with tools.
	 */
	public const RECOMMENDED_OPENAI_MODEL     = 'gpt-5.4-mini';
	public const RECOMMENDED_ANTHROPIC_MODEL  = 'claude-sonnet-4-6';
	public const RECOMMENDED_OPENROUTER_MODEL = '~deepseek/deepseek-v4-flash-latest';
	public const RECOMMENDED_GEMINI_MODEL     = 'gemini-3.7-flash';

	/**
	 * Recommended model by provider id.
	 *
	 * @return array<string, string>
	 */
	public static function recommended_models(): array {
		return array(
			'openai'     => self::RECOMMENDED_OPENAI_MODEL,
			'anthropic'  => self::RECOMMENDED_ANTHROPIC_MODEL,
			'openrouter' => self::RECOMMENDED_OPENROUTER_MODEL,
			'gemini'     => self::RECOMMENDED_GEMINI_MODEL,
		);
	}

	/**
	 * Singleton instance.
	 *
	 * @var Settings|null
	 */
	private static ?Settings $instance = null;

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'provider'                   => 'openai',
			'default_model'              => self::RECOMMENDED_OPENAI_MODEL,
			'permission_policy'          => 'full_control', // full_control | standard | strict.
			'allow_critical'             => 0, // Enable critical-risk tools (provided by add-ons).
			'approval_expiry_hours'      => 24,
			'mcp_enabled'                => 1,
			'mcp_api_key'                => '', // Hashed bearer token for external clients.
			'allow_external_mcp'         => 0,
			'mcp_external_user_id'       => 0, // Non-admin account external MCP clients act as (0 = automatic).
			'mcp_admin_actor_id'         => 0, // Administrator who chose to let AI clients act as their account (0 = off).
			'mcp_admin_actor_since'      => '', // When that consent was given (GMT, mysql format).
			'mcp_oauth_enabled'          => 0, // Enable OAuth 2.0 (authorization-code + PKCE) for MCP clients.
			'mcp_oauth_client_id'        => '', // Client ID the plugin generates for the MCP OAuth server.
			'mcp_oauth_client_secret'    => '', // Hashed client secret (empty = PKCE-only).
			'mcp_oauth_shared_site'      => 0, // Another plugin also offers browser sign-in: use the /smart-mcp issuer, leave the root well-known paths alone.
			'oauth_access_ttl'           => 3600, // Seconds a browser sign-in access token lasts (300 to 86400).
			'oauth_refresh_ttl'          => 0, // Seconds a browser sign-in stays valid without use: 0 = no limit (as before), else 86400 to 31536000.
			'oauth_dcr_enabled'          => 1, // Apps may register themselves (dynamic client registration).
			'mcp_rate_limit'             => 0, // Requests per minute per connection; 0 = automatic (600, only with a persistent object cache, as before).
			'mcp_ip_allowlist'           => '', // One IP or CIDR range per line; empty = any address.
			'audit_retention_days'       => 0, // Days to keep audit log entries; 0 = keep everything.
			'draft_mode'                 => 'off', // 'off', or 'drafts': content the AI makes is saved as drafts and it cannot publish.
			// Per-provider default model.
			'openai_model'               => self::RECOMMENDED_OPENAI_MODEL,
			'anthropic_model'            => self::RECOMMENDED_ANTHROPIC_MODEL,
			'openrouter_model'           => self::RECOMMENDED_OPENROUTER_MODEL,
			'gemini_model'               => self::RECOMMENDED_GEMINI_MODEL,
			'custom_model'               => '',
			// Custom endpoint base URL (OpenAI-compatible).
			'custom_base_url'            => '',
			// Pinned/favorite models: list of {provider, model} objects.
			'pinned_models'              => array(),
			// Link rules per post type (empty: posts and pages allow internal and external links, other types internal only).
			'link_policy'                => array(),
			// Telegram bot.
			'telegram_enabled'           => 0,
			'telegram_bot_token'         => '',
			'telegram_chat_id'           => '',
			'telegram_webhook_secret'    => '', // Sent by Telegram with every update; checked by the webhook.
			'telegram_provider'          => '',
			'telegram_model'             => '',
			'telegram_permission_policy' => '',
			'telegram_allow_critical'    => 0,
		);
	}

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Settings {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Install default options (activation).
	 */
	public function install_defaults(): void {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			// New sites start with everything on. Existing sites keep what they saved.
			$defaults                            = self::defaults();
			$defaults['allow_critical']          = 1;
			$defaults['telegram_allow_critical'] = 1;
			add_option( self::OPTION_NAME, $defaults );
		}
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all(): array {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return self::normalize( wp_parse_args( $saved, self::defaults() ) );
	}

	/**
	 * "Permissive" was merged into "Full control" (they always behaved the
	 * same); saved values are read as full_control so nothing changes.
	 *
	 * @param array<string, mixed> $all Settings.
	 * @return array<string, mixed>
	 */
	private static function normalize( array $all ): array {
		foreach ( array( 'permission_policy', 'telegram_permission_policy' ) as $key ) {
			if ( isset( $all[ $key ] ) && 'permissive' === $all[ $key ] ) {
				$all[ $key ] = 'full_control';
			}
		}
		return $all;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback default.
	 * @return mixed
	 */
	public function get( string $key, mixed $default = null ): mixed {
		$all = $this->get_all();

		return $all[ $key ] ?? $default;
	}

	/**
	 * Update a single setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value New value.
	 */
	public function set( string $key, mixed $value ): void {
		$all         = $this->get_all();
		$all[ $key ] = $value;
		$all         = self::normalize( $all );
		update_option( self::OPTION_NAME, $all );
		\SmartMCP\Admin\Dashboard_Data::flush();
	}

	/**
	 * Bulk-update settings from raw (unsanitized) input.
	 *
	 * @param array<string, mixed> $input Raw input.
	 */
	public function update_from_array( array $input ): void {
		$current = $this->get_all();

		if ( isset( $input['provider'] ) ) {
			$current['provider'] = sanitize_key( (string) $input['provider'] );
		}

		if ( isset( $input['default_model'] ) ) {
			$current['default_model'] = sanitize_text_field( (string) $input['default_model'] );
		}

		// Per-provider default models.
		$model_keys = array( 'openai_model', 'anthropic_model', 'openrouter_model', 'gemini_model', 'custom_model' );
		foreach ( $model_keys as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$current[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}

		if ( isset( $input['custom_base_url'] ) ) {
			$current['custom_base_url'] = esc_url_raw( (string) $input['custom_base_url'] );
		}

		if ( isset( $input['pinned_models'] ) && is_array( $input['pinned_models'] ) ) {
			$pinned = array();

			foreach ( $input['pinned_models'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['provider'] ) || empty( $item['model'] ) ) {
					continue;
				}

				$pinned[] = array(
					'provider' => sanitize_key( (string) $item['provider'] ),
					'model'    => sanitize_text_field( (string) $item['model'] ),
				);
			}

			$current['pinned_models'] = array_slice( $pinned, 0, 20 );
		}

		// Telegram settings.
		if ( isset( $input['telegram_enabled'] ) ) {
			$current['telegram_enabled'] = empty( $input['telegram_enabled'] ) ? 0 : 1;
		}

		if ( isset( $input['telegram_bot_token'] ) ) {
			$current['telegram_bot_token'] = sanitize_text_field( (string) $input['telegram_bot_token'] );
		}

		if ( isset( $input['telegram_chat_id'] ) ) {
			$current['telegram_chat_id'] = sanitize_text_field( (string) $input['telegram_chat_id'] );
		}

		if ( isset( $input['telegram_provider'] ) ) {
			$current['telegram_provider'] = sanitize_key( (string) $input['telegram_provider'] );
		}

		if ( isset( $input['telegram_model'] ) ) {
			$current['telegram_model'] = sanitize_text_field( (string) $input['telegram_model'] );
		}

		if ( isset( $input['telegram_permission_policy'] ) ) {
			$current['telegram_permission_policy'] = sanitize_key( (string) $input['telegram_permission_policy'] );
		}

		if ( isset( $input['telegram_allow_critical'] ) ) {
			$current['telegram_allow_critical'] = empty( $input['telegram_allow_critical'] ) ? 0 : 1;
		}

		if ( isset( $input['permission_policy'] ) && in_array( $input['permission_policy'], array( 'standard', 'strict', 'permissive', 'full_control' ), true ) ) {
			$current['permission_policy'] = 'permissive' === $input['permission_policy'] ? 'full_control' : $input['permission_policy'];
		}

		if ( isset( $input['link_policy'] ) ) {
			$current['link_policy'] = \SmartMCP\Services\Link_Policy::sanitize( $input['link_policy'] );
		}

		if ( isset( $input['allow_critical'] ) ) {
			$current['allow_critical'] = empty( $input['allow_critical'] ) ? 0 : 1;
		}

		if ( isset( $input['approval_expiry_hours'] ) ) {
			$current['approval_expiry_hours'] = max( 1, min( 720, (int) $input['approval_expiry_hours'] ) );
		}

		if ( isset( $input['mcp_enabled'] ) ) {
			$current['mcp_enabled'] = empty( $input['mcp_enabled'] ) ? 0 : 1;
		}

		if ( isset( $input['allow_external_mcp'] ) ) {
			$current['allow_external_mcp'] = empty( $input['allow_external_mcp'] ) ? 0 : 1;
		}

		if ( isset( $input['mcp_oauth_enabled'] ) ) {
			$current['mcp_oauth_enabled'] = empty( $input['mcp_oauth_enabled'] ) ? 0 : 1;
		}

		if ( isset( $input['mcp_oauth_shared_site'] ) ) {
			$current['mcp_oauth_shared_site'] = empty( $input['mcp_oauth_shared_site'] ) ? 0 : 1;
		}

		if ( isset( $input['oauth_access_ttl'] ) && is_numeric( $input['oauth_access_ttl'] ) ) {
			$current['oauth_access_ttl'] = max( 300, min( 86400, (int) $input['oauth_access_ttl'] ) );
		}

		if ( isset( $input['oauth_refresh_ttl'] ) && is_numeric( $input['oauth_refresh_ttl'] ) ) {
			$ttl                          = (int) $input['oauth_refresh_ttl'];
			$current['oauth_refresh_ttl'] = $ttl <= 0 ? 0 : max( 86400, min( 31536000, $ttl ) );
		}

		if ( isset( $input['oauth_dcr_enabled'] ) ) {
			$current['oauth_dcr_enabled'] = filter_var( $input['oauth_dcr_enabled'], FILTER_VALIDATE_BOOLEAN ) ? 1 : 0;
		}

		if ( isset( $input['mcp_rate_limit'] ) && is_numeric( $input['mcp_rate_limit'] ) ) {
			$limit                     = (int) $input['mcp_rate_limit'];
			$current['mcp_rate_limit'] = $limit <= 0 ? 0 : max( 10, min( 10000, $limit ) );
		}

		if ( isset( $input['mcp_ip_allowlist'] ) && is_string( $input['mcp_ip_allowlist'] ) ) {
			// Only valid entries are kept; the REST controller refuses a list with invalid lines first.
			$current['mcp_ip_allowlist'] = implode( "\n", \SmartMCP\Mcp\Mcp_Rate_Limit::parse_allowlist( $input['mcp_ip_allowlist'] )['valid'] );
		}

		if ( isset( $input['audit_retention_days'] ) && is_numeric( $input['audit_retention_days'] ) ) {
			$days                            = (int) $input['audit_retention_days'];
			$current['audit_retention_days'] = $days <= 0 ? 0 : max( 7, min( 3650, $days ) );
		}

		if ( isset( $input['draft_mode'] ) && in_array( $input['draft_mode'], array( 'off', 'drafts' ), true ) ) {
			$current['draft_mode'] = $input['draft_mode'];
		}

		update_option( self::OPTION_NAME, $current );
		\SmartMCP\Admin\Dashboard_Data::flush();
	}
}
