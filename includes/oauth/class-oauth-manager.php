<?php
/**
 * OAuth manager.
 *
 * @package SmartMCP
 */

namespace SmartMCP\OAuth;

use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;
use WP_Error;

/**
 * OAuth 2.0 authorization-code + PKCE server for the MCP endpoint.
 *
 * - Issues single-use authorization codes (stored in a transient with
 *   the PKCE challenge).
 * - Exchanges codes for short-lived access tokens + rotating refresh
 *   tokens, stored encrypted in `smartmcp_oauth_tokens`.
 * - Validates Bearer access tokens for the MCP proxy.
 */
class OAuth_Manager {

	/**
	 * Log an OAuth failure, only when the site has debug logging on. Never
	 * pass codes, tokens or secrets.
	 *
	 * @param string $message Message.
	 */
	public static function debug_log( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only with WP_DEBUG_LOG on, for support.
			error_log( $message );
		}
	}

	/**
	 * Access token TTL (seconds).
	 */
	private const ACCESS_TTL = HOUR_IN_SECONDS;

	/**
	 * Seconds an access token lasts: the saved setting, or one hour.
	 */
	public static function access_ttl(): int {
		$ttl = (int) Settings::get_instance()->get( 'oauth_access_ttl', self::ACCESS_TTL );
		return max( 300, min( 86400, $ttl ) );
	}

	/**
	 * Seconds a sign-in stays valid without use. 0 means no limit, which is how
	 * sign-ins always worked until an administrator sets one.
	 */
	public static function refresh_ttl(): int {
		$ttl = (int) Settings::get_instance()->get( 'oauth_refresh_ttl', 0 );
		return $ttl <= 0 ? 0 : max( DAY_IN_SECONDS, min( 365 * DAY_IN_SECONDS, $ttl ) );
	}

	/**
	 * Whether apps may register themselves. On unless turned off.
	 */
	public static function dcr_enabled(): bool {
		return 0 !== (int) Settings::get_instance()->get( 'oauth_dcr_enabled', 1 );
	}

	/**
	 * Option with the app name per OAuth client id, for the Connect page.
	 */
	private const CLIENTS_OPTION = 'smartmcp_oauth_clients';

	/**
	 * Client ids this site issued through self-registration (id => time).
	 */
	private const REGISTERED_OPTION = 'smartmcp_oauth_registered';

	/**
	 * OAuth tokens table name (with prefix).
	 *
	 * @var string
	 */
	private string $table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;

		$this->table = $wpdb->prefix . 'smartmcp_oauth_tokens'; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Whether OAuth is enabled and configured.
	 */
	public function is_enabled(): bool {
		$settings = Settings::get_instance();

		return 1 === (int) $settings->get( 'mcp_oauth_enabled', 0 )
			&& '' !== (string) $settings->get( 'mcp_oauth_client_id', '' );
	}

	/**
	 * Whether a client secret is configured.
	 */
	public function has_client_secret(): bool {
		return '' !== (string) Settings::get_instance()->get( 'mcp_oauth_client_secret', '' );
	}

	/**
	 * Validate a client_secret against the stored (hashed) value.
	 *
	 * @param string $secret Submitted client secret.
	 */
	public function validate_client_secret( string $secret ): bool {
		$stored = (string) Settings::get_instance()->get( 'mcp_oauth_client_secret', '' );

		return '' !== $stored && hash_equals( $stored, (string) wp_hash( $secret, 'smartmcp_oauth' ) );
	}

	/**
	 * Create the plugin's client id when browser sign-in is turned on without
	 * one, so the OAuth server is actually set up. Apps register their own
	 * clients (dynamic registration), so the generated secret is not needed.
	 */
	public function ensure_client(): void {
		if ( '' === (string) Settings::get_instance()->get( 'mcp_oauth_client_id', '' ) ) {
			$this->generate_client_credentials();
		}
	}

	/**
	 * Generate the plugin's OAuth client id + secret (secret returned in
	 * plaintext once; only the hash is stored).
	 *
	 * @return array{client_id: string, client_secret: string}
	 */
	public function generate_client_credentials(): array {
		$client_id     = 'smartmcp_' . wp_generate_password( 24, false, false );
		$client_secret = wp_generate_password( 40, false, false ); // Letters and digits only, safe in headers and forms.

		$settings = Settings::get_instance();
		$settings->set( 'mcp_oauth_client_id', $client_id );
		$settings->set( 'mcp_oauth_client_secret', (string) wp_hash( $client_secret, 'smartmcp_oauth' ) );

		return array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
		);
	}

	/**
	 * Whether a client id has the allowed form (same pattern as the consent
	 * page). Generated ids (smartmcp_ or smartmcp_dcr_ plus letters and
	 * digits) always match; the form never contains ':'.
	 *
	 * @param string $client_id Client id.
	 */
	public static function valid_client_id( string $client_id ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_\-\.]{1,100}$/', $client_id );
	}

	/**
	 * Remember a client id issued by self-registration. Keeps the newest 500.
	 *
	 * @param string $client_id Client id.
	 */
	public static function remember_registered( string $client_id ): void {
		$ids = get_option( self::REGISTERED_OPTION, array() );
		$ids = is_array( $ids ) ? $ids : array();
		unset( $ids[ $client_id ] );
		$ids[ $client_id ] = time();
		update_option( self::REGISTERED_OPTION, array_slice( $ids, -500, null, true ), false );
	}

	/**
	 * Whether an app may ask for approval with this client id. With
	 * self-registration on, any well-formed id works as before. With it off,
	 * only ids this site knows: the fixed client, ids it issued, and apps
	 * that signed in before.
	 *
	 * @param string $client_id Client id.
	 */
	public function client_allowed( string $client_id ): bool {
		if ( ! self::valid_client_id( $client_id ) ) {
			return false;
		}
		if ( self::dcr_enabled() ) {
			return true;
		}
		$fixed = (string) Settings::get_instance()->get( 'mcp_oauth_client_id', '' );
		if ( '' !== $fixed && hash_equals( $fixed, $client_id ) ) {
			return true;
		}
		$issued = get_option( self::REGISTERED_OPTION, array() );
		if ( is_array( $issued ) && isset( $issued[ $client_id ] ) ) {
			return true;
		}
		$seen = get_option( self::CLIENTS_OPTION, array() );
		if ( is_array( $seen ) && isset( $seen[ $client_id ] ) ) {
			return true;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE client_id = %s LIMIT 1', $this->table, $client_id ) );
	}

	/**
	 * Issue an authorization code for a user + client, storing the PKCE
	 * challenge in a transient.
	 *
	 * @param int    $user_id        WP user id granting consent.
	 * @param string $client_id      Client id.
	 * @param string $code_challenge PKCE S256 challenge.
	 * @param string $redirect_uri   Allowed redirect URI.
	 * @return string The one-time code, or '' when the client id is not valid.
	 */
	public function issue_code( int $user_id, string $client_id, string $code_challenge, string $redirect_uri, string $scope = '' ): string {
		if ( ! $this->client_allowed( $client_id ) ) {
			self::debug_log( 'SmartMCP OAuth: Invalid or unknown client_id at authorization' );
			return '';
		}

		$code = wp_generate_password( 48, false, false );

		$this->remember_client( $client_id, $redirect_uri );

		set_transient(
			$this->code_transient_key( $code ),
			array(
				'user_id'        => $user_id,
				'client_id'      => $client_id,
				'code_challenge' => $code_challenge,
				'redirect_uri'   => $redirect_uri,
				'scope'          => $scope,
			),
			5 * MINUTE_IN_SECONDS
		);

		return $code;
	}

	/**
	 * Exchange an authorization code for tokens.
	 *
	 * @param string $code          Authorization code.
	 * @param string $client_id     Client id.
	 * @param string $code_verifier PKCE verifier.
	 * @param string $client_secret Client secret (may be empty).
	 * @param string $redirect_uri  Redirect URI.
	 * @return array<string, mixed>|WP_Error
	 */
	public function exchange_code( string $code, string $client_id, string $code_verifier, string $client_secret = '', string $redirect_uri = '' ): array|WP_Error {
		$key    = $this->code_transient_key( $code );
		$stored = get_transient( $key );

		if ( ! is_array( $stored ) ) {
			self::debug_log( 'SmartMCP OAuth: Invalid or expired auth code.' );
			return new WP_Error( 'smartmcp_oauth_invalid_code', __( 'Invalid or expired authorization code.', 'smarto-smart-mcp' ) );
		}

		// Single-use.
		delete_transient( $key );

		if ( '' === $client_id || ! self::valid_client_id( $client_id ) || ! hash_equals( (string) ( $stored['client_id'] ?? '' ), $client_id ) ) {
			self::debug_log( 'SmartMCP OAuth: Missing or mismatched client_id in token exchange' );
			return new WP_Error( 'smartmcp_oauth_client_mismatch', __( 'Client id does not match the authorization code.', 'smarto-smart-mcp' ) );
		}

		// PKCE S256 verification — always required for public clients.
		$challenge = $stored['code_challenge'] ?? '';
		if ( '' === $challenge ) {
			self::debug_log( 'SmartMCP OAuth: Missing code_challenge in stored auth code' );
			return new WP_Error( 'smartmcp_oauth_pkce_failed', __( 'PKCE code_challenge is missing.', 'smarto-smart-mcp' ) );
		}

		if ( '' === $code_verifier ) {
			self::debug_log( 'SmartMCP OAuth: Missing code_verifier in token request' );
			return new WP_Error( 'smartmcp_oauth_pkce_failed', __( 'PKCE code_verifier is required.', 'smarto-smart-mcp' ) );
		}

		// Standard PKCE S256 base64url encoding.
		$computed = rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		if ( ! hash_equals( $challenge, $computed ) ) {
			self::debug_log( 'SmartMCP OAuth: PKCE verification failed for client ' . $client_id );
			return new WP_Error( 'smartmcp_oauth_pkce_failed', __( 'PKCE verification failed.', 'smarto-smart-mcp' ) );
		}

		$scope = $stored['scope'] ?? '';

		$tokens = $this->issue_tokens( (int) $stored['user_id'], $client_id, $scope );
		if ( ! is_wp_error( $tokens ) ) {
			\SmartMCP\Admin\Dashboard_Data::flush();
		}

		return $tokens;
	}

	/**
	 * Create a new access + refresh token pair for a user + client.
	 *
	 * @param int    $user_id   WP user id.
	 * @param string $client_id Client id.
	 * @return array<string, mixed>
	 */
	public function issue_tokens( int $user_id, string $client_id, string $scope = '' ): array|WP_Error {
		$access  = $this->random_token();
		$refresh = $this->random_token();
		$now     = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $this->insert(
			array(
				'client_id'          => $client_id,
				'user_id'            => $user_id,
				'access_token_hash'  => hash( 'sha256', $access ),
				'access_token_enc'   => Api_Key_Manager::get_instance()->encrypt( $access ),
				'refresh_token_hash' => hash( 'sha256', $refresh ),
				'refresh_token_enc'  => Api_Key_Manager::get_instance()->encrypt( $refresh ),
				'scope'              => $scope,
				'expires_at'         => gmdate( 'Y-m-d H:i:s', $now + self::access_ttl() ),
				'created_at'         => gmdate( 'Y-m-d H:i:s', $now ),
			)
		);

		if ( false === $inserted ) {
			self::debug_log( 'SmartMCP OAuth: Failed to insert token row for client ' . $client_id );
			return new WP_Error( 'smartmcp_oauth_token_error', __( 'Failed to issue tokens.', 'smarto-smart-mcp' ) );
		}

		return array(
			'access_token'  => $access,
			'token_type'    => 'Bearer',
			'expires_in'    => self::access_ttl(),
			'refresh_token' => $refresh,
			'scope'         => $scope,
		);
	}

	/**
	 * Rotate a refresh token into a new token pair.
	 *
	 * @param string $refresh_token Refresh token.
	 * @param string $client_id     Client id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function refresh( string $refresh_token, string $client_id ): array|WP_Error {
		global $wpdb;

		$hash = hash( 'sha256', $refresh_token );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE refresh_token_hash = %s', $this->table, $hash )
		);

		if ( ! $row ) {
			return new WP_Error( 'smartmcp_oauth_invalid_refresh', __( 'Invalid refresh token.', 'smarto-smart-mcp' ) );
		}

		if ( $row->client_id !== $client_id ) {
			return new WP_Error( 'smartmcp_oauth_client_mismatch', __( 'Client id does not match.', 'smarto-smart-mcp' ) );
		}

		// Sign-ins used to stay valid until revoked. The limit (0 = none) applies only once an
		// administrator sets a lifetime, so existing connections keep working.
		$limit = self::refresh_ttl();
		if ( $limit > 0 && ! empty( $row->created_at ) && strtotime( (string) $row->created_at . ' UTC' ) + $limit < time() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $this->table, array( 'id' => (int) $row->id ), array( '%d' ) );
			return new WP_Error( 'smartmcp_oauth_invalid_refresh', __( 'Invalid refresh token.', 'smarto-smart-mcp' ) );
		}

		// Revoke the old pair, issue a new one.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $this->table, array( 'id' => (int) $row->id ), array( '%d' ) );

		return $this->issue_tokens( (int) $row->user_id, $client_id );
	}

	/**
	 * Validate an access token and return the owning user.
	 *
	 * @param string $access_token Access token.
	 * @return int User id, or 0 when invalid/expired.
	 */
	public function validate_access_token( string $access_token ): int {
		$row = $this->access_token_row( $access_token );

		return $row ? (int) $row->user_id : 0;
	}

	/**
	 * The token row of a valid access token, or null when the token is
	 * unknown or expired. Same lookup and expiry rule as validate_access_token().
	 *
	 * @param string $access_token Access token.
	 * @return object|null Token row (client_id, user_id and the other columns), or null.
	 */
	public function access_token_row( string $access_token ): ?object {
		global $wpdb;

		$hash = hash( 'sha256', $access_token );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE access_token_hash = %s', $this->table, $hash )
		);

		if ( ! is_object( $row ) ) {
			return null;
		}

		if ( ! empty( $row->expires_at ) && strtotime( (string) $row->expires_at ) < time() ) {
			return null;
		}

		return $row;
	}

	/**
	 * Revoke a token (used by /oauth/revoke).
	 *
	 * @param string $token Access or refresh token.
	 */
	public function revoke( string $token ): void {
		global $wpdb;

		$hash = hash( 'sha256', $token );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			$this->table,
			array( 'access_token_hash' => $hash ),
			array( '%s' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			$this->table,
			array( 'refresh_token_hash' => $hash ),
			array( '%s' )
		);
	}

	/**
	 * Drop the access choice of an app and user once their last token row is
	 * gone (used when an administrator disconnects a sign-in). The id is the
	 * full 'oauth:<client_id>:<user_id>', never a prefix.
	 *
	 * @param string $client_id Client id.
	 * @param int    $user_id   User id.
	 * @return bool Whether the access record was removed.
	 */
	private function forget_access_if_last( string $client_id, int $user_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE client_id = %s AND user_id = %d', $this->table, $client_id, $user_id ) );
		if ( $left > 0 ) {
			return false;
		}
		\SmartMCP\Permissions\Connection_Access::remove( 'oauth:' . $client_id . ':' . $user_id );
		return true;
	}

	/**
	 * Remember which app a client id belongs to, so the Connect page can name
	 * the connection. Keeps the newest 100.
	 *
	 * @param string $client_id    Client id.
	 * @param string $redirect_uri Redirect URI the app sent.
	 */
	private function remember_client( string $client_id, string $redirect_uri ): void {
		$clients = get_option( self::CLIENTS_OPTION, array() );
		$clients = is_array( $clients ) ? $clients : array();
		$name    = OAuth_Consent::label_for_redirect( $redirect_uri );
		if ( '' === $name ) {
			$name = (string) wp_parse_url( $redirect_uri, PHP_URL_HOST );
		}

		unset( $clients[ $client_id ] );
		$clients[ $client_id ] = substr( sanitize_text_field( $name ), 0, 80 );
		update_option( self::CLIENTS_OPTION, array_slice( $clients, -100, null, true ), false );
	}

	/**
	 * Browser sign-in connections, newest first. An app can hold several token
	 * rows for the same account (it signed in again); they show as one
	 * connection with the newest row's id and date, and `ids` lists them all.
	 * Sign-ins past the "ends after this long without use" limit are left out.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function connections(): array {
		global $wpdb;

		$limit  = self::refresh_ttl();
		$cutoff = $limit > 0 ? gmdate( 'Y-m-d H:i:s', time() - $limit ) : '1970-01-01 00:00:00';

		// One row per app and account: the newest token row and every row id.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT MAX(id) AS newest, client_id, user_id, MAX(created_at) AS created_at, GROUP_CONCAT(id ORDER BY id DESC) AS ids FROM %i WHERE created_at >= %s GROUP BY client_id, user_id ORDER BY newest DESC LIMIT 200', $this->table, $cutoff ) );
		$clients = get_option( self::CLIENTS_OPTION, array() );
		$clients = is_array( $clients ) ? $clients : array();
		$out     = array();

		foreach ( (array) $rows as $row ) {
			$connection         = 'oauth:' . $row->client_id . ':' . (int) $row->user_id;
			$user               = get_userdata( (int) $row->user_id );
			$out[ $connection ] = array(
				'id'         => (int) $row->newest,
				'ids'        => array_map( 'intval', explode( ',', (string) $row->ids ) ),
				'name'       => (string) ( $clients[ $row->client_id ] ?? '' ),
				'user'       => $user ? (string) $user->display_name : '',
				'renewed'    => (int) strtotime( (string) $row->created_at . ' UTC' ),
				'client_id'  => (string) $row->client_id,
				'user_id'    => (int) $row->user_id,
				'connection' => $connection,
			);
		}

		return array_values( $out );
	}

	/**
	 * Disconnect one browser sign-in connection: every token row of that app
	 * and account. The app has to sign in again.
	 *
	 * @param int $id Id of any token row of the connection.
	 * @return bool Whether a connection was removed.
	 */
	public function revoke_connection( int $id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT client_id, user_id FROM %i WHERE id = %d', $this->table, $id ) );

		if ( ! is_object( $row ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = (bool) $wpdb->delete(
			$this->table,
			array(
				'client_id' => (string) $row->client_id,
				'user_id'   => (int) $row->user_id,
			),
			array( '%s', '%d' )
		);

		// The access choice belongs to the app and user; drop it once their last sign-in is gone.
		if ( $deleted ) {
			$this->forget_access_if_last( (string) $row->client_id, (int) $row->user_id );
		}

		\SmartMCP\Admin\Dashboard_Data::flush();
		return $deleted;
	}

	/**
	 * Transient key for an authorization code.
	 *
	 * @param string $code Code.
	 */
	private function code_transient_key( string $code ): string {
		return 'smartmcp_oauth_code_' . md5( $code );
	}

	/**
	 * Cryptographically random token.
	 */
	private function random_token(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Insert a token row.
	 *
	 * @param array<string, mixed> $data Row data.
	 * @return int|false The number of rows inserted, or false on error.
	 */
	private function insert( array $data ): int|false {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->insert( $this->table, $data );
	}
}
