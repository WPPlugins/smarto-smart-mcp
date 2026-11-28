<?php
/**
 * Core plugin class.
 *
 * @package SmartMCP
 */

namespace SmartMCP;

use SmartMCP\Tools\Comment_Moderate_Tool;
use SmartMCP\Tools\Elementor_Page_Tool;
use SmartMCP\Tools\Elementor_Page_Settings_Tool;
use SmartMCP\Tools\Elementor_Query_Tool;
use SmartMCP\Tools\Elementor_Element_Tool;
use SmartMCP\Tools\Elementor_Widget_Tool;
use SmartMCP\Tools\Elementor_Template_Tool;
use SmartMCP\Tools\Elementor_Global_Tool;
use SmartMCP\Tools\Media_Delete_Tool;
use SmartMCP\Tools\Media_Read_Tool;
use SmartMCP\Tools\Media_Upload_Tool;
use SmartMCP\Tools\Menu_Manage_Tool;
use SmartMCP\Tools\Plugin_Abandoned_Tool;
use SmartMCP\Tools\Plugin_Compatibility_Tool;
use SmartMCP\Tools\Plugin_Read_Info_Tool;
use SmartMCP\Tools\Plugin_Search_Installed_Tool;
use SmartMCP\Tools\Plugin_Search_Wp_Tool;
use SmartMCP\Tools\Post_Create_Tool;
use SmartMCP\Tools\Post_Edit_Tool;
use SmartMCP\Tools\Post_Read_Tool;
use SmartMCP\Tools\Post_Trash_Tool;
use SmartMCP\Tools\Settings_Read_Tool;
use SmartMCP\Tools\Site_Health_Tool;
use SmartMCP\Tools\Site_Info_Tool;
use SmartMCP\Tools\Taxonomy_Manage_Tool;
use SmartMCP\Tools\Image_Search_Tool;
use SmartMCP\Tools\Post_Sections_Tool;
use SmartMCP\Tools\Site_Structure_Tool;
use SmartMCP\Tools\Internal_Links_Tool;
use SmartMCP\Tools\Taxonomy_Read_Tool;
use SmartMCP\Tools\Theme_Read_Info_Tool;
use SmartMCP\Tools\Theme_Read_Templates_Tool;
use SmartMCP\Tools\Theme_Search_Installed_Tool;
use SmartMCP\Tools\Tool_Registry;
use SmartMCP\Tools\User_Read_Tool;
use SmartMCP\Tools\Widget_Manage_Tool;
use SmartMCP\Tools\Elementor_Schema_Tool;
use SmartMCP\Tools\Elementor_Section_Tool;
use SmartMCP\Tools\Elementor_Page_Build_Tool;
use SmartMCP\Tools\Elementor_Style_Kit_Tool;
use SmartMCP\Tools\Elementor_Component_Tool;
use SmartMCP\Tools\Elementor_Advanced_Tool;
use SmartMCP\Tools\Agent_Context_Tool;
use SmartMCP\Tools\Upload_Link_Tool;
use SmartMCP\Tools\WooCommerce_Helper;
use SmartMCP\Tools\WooCommerce_Product_Tool;
use SmartMCP\Tools\WooCommerce_Order_Tool;
use SmartMCP\Tools\WooCommerce_Customer_Tool;
use SmartMCP\Tools\WooCommerce_Coupon_Tool;
use SmartMCP\Tools\WooCommerce_Report_Tool;
use SmartMCP\Tools\WooCommerce_Taxonomy_Tool;
use SmartMCP\Tools\WooCommerce_Shipping_Tool;
use SmartMCP\Tools\WooCommerce_Tax_Tool;
use SmartMCP\Tools\WooCommerce_Store_Tool;
use SmartMCP\Tools\WooCommerce_Review_Tool;
use SmartMCP\Channels\Channel_Registry;
use SmartMCP\Channels\Telegram_Channel;

/**
 * Main plugin class. Registers hooks and wires subsystems together.
 */
final class Core {

	/**
	 * Singleton instance.
	 *
	 * @var Core|null
	 */
	private static ?Core $instance = null;

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Core {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor. Hooks everything into WordPress.
	 */
	private function __construct() {
		$this->register_hooks();
	}

	/**
	 * Register shared hooks.
	 */
	private function register_hooks(): void {
		// Deactivation. (Activation is registered in the main plugin file.)
		register_deactivation_hook( SMART_MCP_PLUGIN_FILE, array( $this, 'deactivate' ) );

		self::maybe_migrate_telegram_policy();

		// Schedule cleanup of old conversations (every 24 hours).
		add_action( 'smartmcp_cleanup_old_conversations', array( $this, 'cleanup_old_conversations' ) );
		add_action( 'smartmcp_cleanup_old_conversations', array( $this, 'prune_audit_log' ) );
		if ( ! wp_next_scheduled( 'smartmcp_cleanup_old_conversations' ) ) {
			wp_schedule_event( time(), 'daily', 'smartmcp_cleanup_old_conversations' );
		}

		// REST API.
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// Serve OAuth well-known metadata on init at priority 0 so it runs
		// MCP clients discover SmartMCP's OAuth endpoints, not another plugin's.
		add_action( 'init', array( $this, 'serve_well_known_oauth' ), 0 );

		// Serve the MCP discovery file at the site root (/.well-known/mcp.json)
		// where MCP clients look by default, in addition to the REST route,
		// and handle the front-end OAuth consent route (auth_redirect-based,
		// avoiding the REST login loop).
		add_action( 'template_redirect', array( $this, 'serve_well_known_mcp' ) );
		add_action( 'template_redirect', array( $this, 'route_oauth_consent' ) );
		add_action( 'template_redirect', array( $this, 'route_link_request' ) );

		// Tool registry.
		add_action( 'init', array( $this, 'register_tools' ) );

		// Channels.
		add_action( 'init', array( $this, 'register_channels' ), 20 );

		// Early identity resolution for external MCP routes (Bearer API key).
		// Runs before plugins that globally intercept Bearer headers, so
		// Smart MCP's own credentials authenticate on its routes.
		( new Auth\Auth_Shim() )->register_hooks();

		// AI tools never store HTML or code widgets, custom CSS/JS or unsafe links in Elementor data.
		Services\Elementor_Sanitizer::register();
		// Restore points so every AI change can be undone per conversation.
		Services\Change_Tracker::register();
		Services\Draft_Mode::register();
		// Repairs Elementor page settings that older versions saved as JSON text.
		Services\Elementor_Page_Settings::register();
		// Running tools cannot change the Tools page choices.
		Permissions\Tool_Policy::register();

		// Remembers the last PHP fatals and the plugin or theme that caused them.
		Services\Fatal_Log::register();

		// Site Health test and its REST route; runs on REST requests too.
		Admin\Site_Health::register();

		// Admin UI.
		if ( is_admin() ) {
			( new Admin\Smart_MCP_Admin() )->register_hooks();
			Admin\Page_Header::register();
			( new Admin\Audit_Log_Page() )->register_hooks();
			( new Admin\Mcp_Actor_Section() )->register_hooks();

			// Informational links to Smart MCP Pro, hidden once Pro is active.
			( new Admin\Pro_Promo() )->register_hooks();

			// Generic override: lets Smart MCP take over a configured admin
			// page (via SMART_MCP_OVERRIDE_ADMIN_PAGE or the
			// smartmcp_override_admin_page filter). Disabled by default.
			( new Admin\Admin_Page_Override() )->register_hooks();

			// Conflict detector removed: the heuristic scan was unreliable
			// (false positives from scanning its own source files) and the
			// notice was confusing. The auth-shim handles the interception
			// pattern at priority 25, which is sufficient.

			// Ensure schema is present even if activation hook missed it.
			add_action( 'admin_init', array( Db\Schema::get_instance(), 'maybe_upgrade' ) );
		}
	}

	/**
	 * One-time: Telegram's "Same as Settings" used to work as Standard. Bots
	 * already set up keep that behavior, now saved as an explicit Standard.
	 */
	private static function maybe_migrate_telegram_policy(): void {
		$flag = 'smartmcp_migrated_telegram_policy';
		if ( false !== get_option( $flag, false ) || ! class_exists( Settings\Settings::class ) ) {
			return;
		}

		$settings = Settings\Settings::get_instance();
		$raw      = get_option( 'smartmcp_settings', array() );
		if ( is_array( $raw )
			&& '' === (string) $settings->get( 'telegram_permission_policy', '' )
			&& '' !== (string) $settings->get( 'telegram_bot_token', '' )
			&& 'standard' !== (string) $settings->get( 'permission_policy', 'standard' )
		) {
			// Only this key changes; the rest of the saved option stays exactly as stored.
			$raw['telegram_permission_policy'] = 'standard';
			update_option( 'smartmcp_settings', $raw );
			if ( class_exists( Admin\Dashboard_Data::class ) ) {
				Admin\Dashboard_Data::flush();
			}
		}

		add_option( $flag, 1, '', true );
	}

	/**
	 * Plugin deactivation: clean up scheduled events.
	 */
	public function deactivate(): void {
		$timestamp = wp_next_scheduled( 'smartmcp_cleanup_old_conversations' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'smartmcp_cleanup_old_conversations' );
		}
	}

	/**
	 * Remove audit log entries older than the retention an administrator chose.
	 * Keeping everything is the default.
	 */
	public function prune_audit_log(): void {
		$days = (int) Settings\Settings::get_instance()->get( 'audit_retention_days', 0 );
		if ( $days > 0 ) {
			( new Audit\Audit_Logger() )->prune( $days );
		}
	}

	/**
	 * Remove old conversations, only when the site sets a retention period.
	 *
	 * Chat history is kept by default. Whole conversations that have been
	 * inactive longer than the period are removed with their messages, so a
	 * conversation still in use never loses earlier messages.
	 */
	public function cleanup_old_conversations(): void {
		global $wpdb;

		/**
		 * Filters how many days inactive conversations are kept. 0 keeps them.
		 *
		 * @param int $days Days to keep. Default 0 (keep).
		 */
		$days = (int) apply_filters( 'smartmcp_conversation_retention_days', 0 );
		if ( $days <= 0 ) {
			return;
		}

		// Stored times are site-local (current_time( 'mysql' )).
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables; no WP object layer exists for them.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE m FROM %i m INNER JOIN %i c ON c.id = m.conversation_id WHERE c.updated_at < %s',
				$wpdb->prefix . 'smartmcp_messages',
				$wpdb->prefix . 'smartmcp_conversations',
				$cutoff
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables; no WP object layer exists for them.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE updated_at < %s',
				$wpdb->prefix . 'smartmcp_conversations',
				$cutoff
			)
		);
	}

	/**
	 * Serve OAuth well-known metadata at the site root on init (priority 0),
	 * for MCP clients that only check root-level well-known paths.
	 *
	 * Smart MCP answers only its own documents, so another plugin's sign-in
	 * on the same site keeps working:
	 * - /.well-known/oauth-protected-resource/<Smart MCP endpoint path>
	 * - /.well-known/oauth-authorization-server/smart-mcp and the OIDC forms
	 * - the bare root documents, unless the site is marked as shared
	 */
	public function serve_well_known_oauth(): void {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
		$path        = $path ? untrailingslashit( $path ) : '';

		if ( false === strpos( $path, '/.well-known/' ) ) {
			return;
		}

		$metadata    = new \SmartMCP\OAuth\OAuth_Metadata();
		$mcp_url     = esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) );
		$mcp_path    = untrailingslashit( (string) wp_parse_url( $mcp_url, PHP_URL_PATH ) );
		$path_issuer = $metadata->path_issuer_url();
		$issuer_path = untrailingslashit( (string) wp_parse_url( $path_issuer, PHP_URL_PATH ) );
		$shared      = $metadata->shares_site();

		$resource_paths = array( '/.well-known/oauth-protected-resource' . $mcp_path );
		$issuer_paths   = array(
			'/.well-known/oauth-authorization-server' . $issuer_path,
			'/.well-known/openid-configuration' . $issuer_path,
			$issuer_path . '/.well-known/openid-configuration',
			$issuer_path . '/.well-known/oauth-authorization-server',
		);
		$root_paths     = array( '/.well-known/oauth-authorization-server' );
		if ( ! $shared ) {
			$resource_paths[] = '/.well-known/oauth-protected-resource';
		}

		$is_resource = in_array( $path, $resource_paths, true );
		$is_issuer   = in_array( $path, $issuer_paths, true );
		$is_root     = ! $shared && in_array( $path, $root_paths, true );

		if ( ! $is_resource && ! $is_issuer && ! $is_root ) {
			return;
		}

		$settings = \SmartMCP\Settings\Settings::get_instance();
		$mcp_on   = 1 === (int) $settings->get( 'mcp_enabled', 1 ) && 1 === (int) $settings->get( 'allow_external_mcp', 0 );

		if ( ! $mcp_on || ! $metadata->is_enabled() ) {
			return;
		}

		if ( $is_resource ) {
			$this->serve_json( $metadata->protected_resource( $mcp_url ) );
			return;
		}

		$this->serve_json( $metadata->authorization_server( $is_issuer ? $path_issuer : '' ) );
	}

	/**
	 * Serve the MCP discovery file and OAuth fallback redirects at the site
	 * root so MCP clients that fall back to origin + /authorize + /token
	 * can still connect:
	 *
	 * - /.well-known/mcp.json
	 * - /authorize  (fallback → REST authorize)
	 * - /token      (fallback → REST token)
	 */
	public function serve_well_known_mcp(): void {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$path = $path ? untrailingslashit( $path ) : '';

		$settings = \SmartMCP\Settings\Settings::get_instance();
		$mcp_on   = 1 === (int) $settings->get( 'mcp_enabled', 1 ) && 1 === (int) $settings->get( 'allow_external_mcp', 0 );

		// OAuth fallback redirects (only when OAuth is enabled and no other
		// plugin's sign-in shares the site root).
		$metadata = new \SmartMCP\OAuth\OAuth_Metadata();
		if ( $mcp_on && $metadata->is_enabled() && ! $metadata->shares_site() ) {
			// Claude's origin fallback: /authorize and /token.
			if ( '/authorize' === $path ) {
				// Forward the original query, URL-encoding each value so
				// add_query_arg() builds a valid, safe query string.
				$forward = array();
				foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					if ( is_string( $value ) ) {
						$forward[ $key ] = rawurlencode( $value );
					}
				}

				wp_safe_redirect( add_query_arg( $forward, rest_url( 'smart-mcp/v1/oauth/authorize' ) ) );
				exit;
			}

			if ( '/token' === $path ) {
				wp_safe_redirect( rest_url( 'smart-mcp/v1/oauth/token' ) );
				exit;
			}
		}

		// Root-level MCP discovery file.
		if ( '/.well-known/mcp.json' === $path ) {
			if ( ! $mcp_on ) {
				status_header( 404 );
				nocache_headers();
				exit;
			}

			$this->serve_json( ( new Rest\Rest_Discovery_Controller() )->discovery_payload() );

			return;
		}
	}

	/**
	 * Emit a JSON document with the right headers and stop.
	 *
	 * @param array<string, mixed> $payload JSON-serializable payload.
	 */
	private function serve_json( array $payload ): void {
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: application/json' );
		echo wp_json_encode( $payload ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Dispatch the front-end OAuth consent route when requested.
	 */
	public function route_oauth_consent(): void {
		$consent = new \SmartMCP\OAuth\OAuth_Consent_Controller();

		if ( $consent->is_consent_request() ) {
			$consent->handle();
		}
	}

	/**
	 * Show the approval page for an app that asks for an API key.
	 */
	public function route_link_request(): void {
		$page = new \SmartMCP\Mcp\Mcp_Link_Page();

		if ( $page->is_request() ) {
			$page->handle();
		}
	}

	/**
	 * Register built-in tools into the registry.
	 */
	public function register_tools(): void {
		$registry = Tool_Registry::get_instance();

		$tools = array(
			// Core content tools.
			new Site_Info_Tool(),
			new Post_Read_Tool(),
			new Post_Create_Tool(),
			new Post_Edit_Tool(),
			new Post_Trash_Tool(),
			new Comment_Moderate_Tool(),
			new Tools\Comment_Read_Tool(),
			new Tools\Comment_Write_Tool(),
			// Content depth: search, types, revisions, custom fields, previews.
			new Tools\Content_Search_Tool(),
			new Tools\Post_Types_Read_Tool(),
			new Tools\Revision_Read_Tool(),
			new Tools\Revision_Restore_Tool(),
			new Tools\Meta_Read_Tool(),
			new Tools\Meta_Manage_Tool(),
			new Tools\Post_Preview_Link_Tool(),
			new Tools\Post_Find_Replace_Tool(),
			// Block editor and Site Editor.
			new Tools\Block_Read_Tool(),
			new Tools\Block_Edit_Tool(),
			new Tools\Site_Editor_Read_Tool(),
			new Tools\Site_Editor_Edit_Tool(),
			new Media_Read_Tool(),
			new Media_Upload_Tool(),
			new Tools\Media_Edit_Tool(),
			new Media_Delete_Tool(),
			new User_Read_Tool(),
			new Elementor_Page_Tool(),
			// Plugin read/query tools.
			new Plugin_Search_Installed_Tool(),
			new Tools\Updates_List_Tool(),
			new Plugin_Search_Wp_Tool(),
			new Plugin_Read_Info_Tool(),
			new Plugin_Compatibility_Tool(),
			new Plugin_Abandoned_Tool(),
			// Theme read/query tools.
			new Theme_Search_Installed_Tool(),
			new Theme_Read_Info_Tool(),
			new Theme_Read_Templates_Tool(),
			// Settings & site health (read-only).
			new Settings_Read_Tool(),
			new Site_Health_Tool(),
			// Taxonomies, menus, widgets.
			new Taxonomy_Read_Tool(),
			new Taxonomy_Manage_Tool(),
			new Image_Search_Tool(),
			new Post_Sections_Tool(),
			new Site_Structure_Tool(),
			new Internal_Links_Tool(),
			new Menu_Manage_Tool(),
			new Widget_Manage_Tool(),
			// Elementor native tools.
			new Elementor_Schema_Tool(),
			new Elementor_Section_Tool(),
			new Elementor_Page_Build_Tool(),
			new Elementor_Page_Settings_Tool(),
			new Elementor_Style_Kit_Tool(),
			new Elementor_Query_Tool(),
			new Elementor_Element_Tool(),
			new Elementor_Widget_Tool(),
			new Elementor_Template_Tool(),
			new Elementor_Global_Tool(),
			new Elementor_Component_Tool(),
			new Elementor_Advanced_Tool(),
			new Tools\Elementor_Design_Tool(),
			new Tools\Content_Check_Tool(),
			new Tools\Undo_Changes_Tool(),
			new Tools\Safe_Edit_Tool(),
			// Agent context & uploads.
			new Agent_Context_Tool(),
			new Upload_Link_Tool(),
			// WooCommerce (detected at runtime, safe to register always).
			new WooCommerce_Product_Tool(),
			new WooCommerce_Order_Tool(),
			new WooCommerce_Customer_Tool(),
			new WooCommerce_Coupon_Tool(),
			new WooCommerce_Report_Tool(),
			new WooCommerce_Taxonomy_Tool(),
			new WooCommerce_Shipping_Tool(),
			new WooCommerce_Tax_Tool(),
			new WooCommerce_Store_Tool(),
			new WooCommerce_Review_Tool(),
		);

		// Cache plugins (includes/integrations/plugins/<plugin>/), only when one is active.
		$tools = array_merge( $tools, Integrations\Cache_Integrations::tools() );
		// Plugins with their own tools (forms), only when that plugin is active.
		$tools = array_merge( $tools, Integrations\Tool_Integrations::tools() );

		foreach ( $tools as $tool ) {
			$registry->register_tool( $tool );
		}

		// Safety filters apply to these tools only, never to extension tools.
		Tools\Tool_Runner::mark_core( $tools );

		/**
		 * Extension point for third-party plugins to register their own
		 * MCP tools.
		 *
		 * @param Tool_Registry $registry The tool registry.
		 */
		do_action( 'smartmcp_tools_register', $registry );
	}

	/**
	 * Register channels (messaging platforms).
	 */
	public function register_channels(): void {
		$registry = Channel_Registry::get_instance();
		$registry->register( new Telegram_Channel() );

		/**
		 * Extension point for third-party plugins to register their own
		 * messaging channels.
		 *
		 * @param Channel_Registry $registry The channel registry.
		 */
		do_action( 'smartmcp_channels_register', $registry );
	}

	/**
	 * Register REST routes for all controllers.
	 */
	public function register_rest_routes(): void {
		$controllers = array(
			Rest\Rest_Settings_Controller::class,
			Rest\Rest_Approvals_Controller::class,
			Rest\Rest_Audit_Controller::class,
			Rest\Rest_Conversations_Controller::class,
			Rest\Rest_Chat_Controller::class,
			Rest\Rest_Mcp_Controller::class,
			Rest\Rest_Discovery_Controller::class,
			Rest\Rest_OAuth_Controller::class,
			Rest\Rest_Telegram_Controller::class,
			Rest\Rest_Upload_Controller::class,
			Rest\Rest_Host_Check_Controller::class,
			Rest\Rest_Connect_Controller::class,
			Rest\Rest_Tools_Controller::class,
			Rest\Rest_Link_Controller::class,
		);

		foreach ( $controllers as $controller_class ) {
			$controller = new $controller_class();
			$controller->register_routes();
		}
	}
}
