<?php
/**
 * Database schema management.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Db;

/**
 * Creates and upgrades the custom tables used by the plugin.
 */
class Schema {

	/**
	 * Option name storing the current schema version.
	 */
	private const DB_VERSION_OPTION = 'smartmcp_db_version';

	/**
	 * Singleton instance.
	 *
	 * @var Schema|null
	 */
	private static ?Schema $instance = null;

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Schema {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Create or update the tables once after each plugin update.
	 *
	 * dbDelta() only adds missing tables, columns and indexes; it never drops
	 * or empties anything, so saved data is kept across updates.
	 */
	public function maybe_upgrade(): void {
		if ( (string) get_option( self::DB_VERSION_OPTION, '' ) === SMART_MCP_VERSION ) {
			return;
		}

		$this->create_tables();

		update_option( self::DB_VERSION_OPTION, SMART_MCP_VERSION );
	}

	/**
	 * Create or update the plugin's tables via dbDelta.
	 */
	private function create_tables(): void {
		global $wpdb;

		if ( ! function_exists( 'db_delta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();
		$prefix          = $wpdb->prefix;

		$conversations = "CREATE TABLE {$prefix}smartmcp_conversations (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			title TEXT NOT NULL,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			pinned TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY status (status)
		) {$charset_collate};";

		$messages = "CREATE TABLE {$prefix}smartmcp_messages (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			conversation_id BIGINT(20) UNSIGNED NOT NULL,
			role VARCHAR(20) NOT NULL,
			content LONGTEXT NULL,
			model VARCHAR(100) NULL,
			tokens INT(11) UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY role (role)
		) {$charset_collate};";

		$audit_log = "CREATE TABLE {$prefix}smartmcp_audit_log (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			provider VARCHAR(50) NULL,
			model VARCHAR(100) NULL,
			prompt LONGTEXT NULL,
			tool VARCHAR(100) NULL,
			parameters LONGTEXT NULL,
			result LONGTEXT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'success',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY tool (tool),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		$approvals = "CREATE TABLE {$prefix}smartmcp_approvals (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			tool VARCHAR(100) NOT NULL,
			parameters LONGTEXT NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			requested_at DATETIME NOT NULL,
			expires_at DATETIME NULL,
			decided_by BIGINT(20) UNSIGNED NULL,
			decided_at DATETIME NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY status (status),
			KEY tool (tool)
		) {$charset_collate};";

		$oauth_tokens = "CREATE TABLE {$prefix}smartmcp_oauth_tokens (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			client_id VARCHAR(100) NOT NULL,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			access_token_hash VARCHAR(64) NOT NULL,
			access_token_enc TEXT NOT NULL,
			refresh_token_hash VARCHAR(64) NULL,
			refresh_token_enc TEXT NULL,
			scope VARCHAR(255) NULL,
			expires_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY access_token_hash (access_token_hash),
			KEY refresh_token_hash (refresh_token_hash),
			KEY user_id (user_id)
		) {$charset_collate};";

		dbDelta( $conversations );
		dbDelta( $messages );
		dbDelta( $audit_log );
		dbDelta( $approvals );
		dbDelta( $oauth_tokens );
	}
}
