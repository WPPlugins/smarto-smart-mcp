<?php
/**
 * Uninstall routine: removes tables and options.
 *
 * @package SmartMCP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop custom tables.
$smartmcp_tables = array(
	$wpdb->prefix . 'smartmcp_conversations',
	$wpdb->prefix . 'smartmcp_messages',
	$wpdb->prefix . 'smartmcp_audit_log',
	$wpdb->prefix . 'smartmcp_approvals',
);

foreach ( $smartmcp_tables as $smartmcp_table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Table names cannot be prepared placeholders; uninstall drops only this plugin's own tables.
	$wpdb->query( "DROP TABLE IF EXISTS {$smartmcp_table}" );
}

// Remove options.
delete_option( 'smartmcp_settings' );
delete_option( 'smartmcp_api_keys' );
delete_option( 'smartmcp_db_version' );
delete_option( 'smartmcp_fatals' );
delete_option( 'smartmcp_undo_sessions' );
delete_option( 'smartmcp_mcp_keys' );
delete_option( 'smartmcp_mcp_key_usage' );
delete_option( 'smartmcp_mcp_activity' );
delete_option( 'smartmcp_mcp_requests' );
delete_option( 'smartmcp_mcp_tool_lists' );
delete_option( 'smartmcp_tool_policy' );
delete_option( 'smartmcp_connection_access' );
delete_option( 'smartmcp_migrated_telegram_policy' );
delete_option( 'smartmcp_oauth_clients' );
delete_option( 'smartmcp_oauth_registered' );

// Remove restore points saved for undo.
delete_post_meta_by_key( '_smartmcp_undo' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing this plugin's own per-post undo options on uninstall.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'smartmcp_undo_p' ) . '%' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing this plugin's own undo records for settings, users and orders.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'smartmcp_undo_x_' ) . '%' ) );
