<?php
/**
 * Lets users know that Smart MCP Pro exists.
 *
 * Everything here is informational and follows the WordPress.org plugin
 * guidelines: no license checks, nothing in the free plugin is locked, the
 * notice is dismissible and only appears on Smart MCP's own screens, and Pro
 * is never downloaded or installed from here. All of it disappears as soon as
 * Smart MCP Pro is active, except the "Request a feature" link to the public
 * ideas board on the Plugins screen.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upgrade link in the Smart MCP menu, a "Go Pro" link on the Plugins screen
 * and one dismissible notice on Smart MCP pages.
 */
class Pro_Promo {

	/**
	 * Free vs Pro comparison and plans on wpsmarto.com.
	 */
	public const COMPARE_URL = 'https://wpsmarto.com/smart-mcp/#compare';

	/**
	 * Pro plans on wpsmarto.com.
	 */
	public const PRICING_URL = 'https://wpsmarto.com/smart-mcp/#pricing';

	/**
	 * Public ideas board where users request features.
	 */
	public const IDEAS_URL = 'https://wpsmarto.com/ideas';

	/**
	 * Slug of the "Upgrade to Pro" page inside the Smart MCP menu.
	 */
	public const PAGE_SLUG = 'smart-mcp-upgrade';

	/**
	 * Days after first use before the notice may appear.
	 */
	private const NOTICE_DELAY_DAYS = 3;

	private const FIRST_SEEN_OPTION = 'smartmcp_first_seen';
	private const DISMISSED_META    = 'smartmcp_pro_notice_dismissed';
	private const AJAX_ACTION       = 'smartmcp_dismiss_pro_notice';

	/**
	 * Hook into WordPress.
	 */
	public function register_hooks(): void {
		// The ideas board is for everyone, so this link stays when Pro is active.
		add_filter( 'plugin_row_meta', array( $this, 'add_ideas_link' ), 10, 2 );
		if ( self::is_pro_active() ) {
			return;
		}

		// After the main menu is registered and reordered (priority 10).
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_page_styles' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SMART_MCP_PLUGIN_FILE ), array( $this, 'add_plugin_link' ) );
		add_action( 'admin_init', array( $this, 'remember_first_seen' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_notice' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'dismiss_notice' ) );
	}

	/**
	 * Whether the Smart MCP Pro add-on is active.
	 */
	public static function is_pro_active(): bool {
		return defined( 'SMART_MCP_PRO_VERSION' );
	}

	/**
	 * URL of the in-plugin "Upgrade to Pro" page.
	 */
	public static function page_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * "Upgrade to Pro" as the last item of the Smart MCP menu. Smart MCP Pro
	 * replaces it with its own "Pro License" page.
	 */
	public function add_page(): void {
		add_submenu_page(
			Smart_MCP_Admin::SLUG_DASHBOARD,
			__( 'Smart MCP Pro', 'smarto-smart-mcp' ),
			'<span class="smcp-upgrade-menu">' . esc_html__( 'Upgrade to Pro', 'smarto-smart-mcp' ) . '</span>',
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Styles for the menu item (all admin pages) and the upgrade page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_page_styles( string $hook ): void {
		wp_register_style( 'smart-mcp-upgrade', false, array(), SMART_MCP_VERSION );
		wp_enqueue_style( 'smart-mcp-upgrade' );

		$css = '#adminmenu .smcp-upgrade-menu{color:#72aee6;font-weight:600}';
		if ( false !== strpos( $hook, self::PAGE_SLUG ) ) {
			$css .= '
				.smcp-upgrade{max-width:1080px}
				.smcp-upgrade-hero{background:linear-gradient(135deg,#1d2327 0%,#2c3338 60%,#135e96 100%);color:#fff;border-radius:10px;padding:32px 36px;margin:20px 0 24px}
				.smcp-upgrade-hero .smcp-eyebrow{display:inline-block;font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#72aee6;margin:0 0 8px}
				.smcp-upgrade-hero h1{color:#fff;font-size:28px;line-height:1.25;margin:0 0 10px;padding:0}
				.smcp-upgrade-hero p{font-size:15px;color:#dcdcde;max-width:700px;margin:0 0 20px}
				.smcp-upgrade-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
				.smcp-upgrade-hero .button-secondary{background:transparent;color:#fff;border-color:#8c8f94}
				.smcp-upgrade-hero .button-secondary:hover,.smcp-upgrade-hero .button-secondary:focus{background:rgba(255,255,255,.08);color:#fff;border-color:#fff}
				.smcp-upgrade-hero .smcp-free-note{font-size:13px;color:#a7aaad;margin:14px 0 0}
				.smcp-upgrade h2{font-size:18px;margin:32px 0 12px}
				.smcp-upgrade-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px;margin:0}
				.smcp-upgrade-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px}
				.smcp-upgrade-card .dashicons{color:#2271b1;font-size:22px;width:22px;height:22px;margin-bottom:8px}
				.smcp-upgrade-card h3{margin:0 0 6px;font-size:14px}
				.smcp-upgrade-card p{margin:0;color:#50575e}
				.smcp-upgrade-table td,.smcp-upgrade-table th{vertical-align:middle}
				.smcp-upgrade-table .smcp-col{width:150px;text-align:center}
				.smcp-upgrade-table .smcp-group th{background:#f6f7f7;font-weight:600;text-transform:uppercase;font-size:11px;letter-spacing:.06em;color:#50575e}
				.smcp-upgrade-table .smcp-detail{display:block;color:#646970;font-size:12px;font-weight:400}
				.smcp-yes{color:#00a32a;font-weight:700}
				.smcp-no{color:#a7aaad}
				.smcp-upgrade-steps{counter-reset:step;list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}
				.smcp-upgrade-steps li{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 16px 16px 52px;position:relative;margin:0}
				.smcp-upgrade-steps li:before{counter-increment:step;content:counter(step);position:absolute;left:16px;top:16px;width:24px;height:24px;border-radius:50%;background:#2271b1;color:#fff;text-align:center;line-height:24px;font-weight:600}
				.smcp-upgrade-ideas{display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between;background:#f0f6fc;border:1px solid #c5d9ed;border-radius:8px;padding:18px 20px;margin:32px 0 8px}
				.smcp-upgrade-ideas h2{margin:0 0 4px;font-size:16px}
				.smcp-upgrade-ideas p{margin:0;color:#50575e;max-width:640px}
				@media (max-width:600px){.smcp-upgrade-hero{padding:24px 20px}.smcp-upgrade-hero h1{font-size:22px}.smcp-upgrade-table .smcp-col{width:70px}}
			';
		}
		wp_add_inline_style( 'smart-mcp-upgrade', $css );
	}

	/**
	 * Free vs Pro rows: label, optional detail, free value, pro value.
	 * true/false render as check marks; strings are shown as text.
	 *
	 * @return array<string, array<int, array{0:string,1:string,2:bool|string,3:bool|string}>>
	 */
	private function comparison(): array {
		return array(
			__( 'AI workspace', 'smarto-smart-mcp' )        => array(
				array( __( 'AI chat inside wp-admin', 'smarto-smart-mcp' ), __( 'OpenAI, Anthropic, Gemini, OpenRouter or any OpenAI-compatible API', 'smarto-smart-mcp' ), true, true ),
				array( __( 'Built-in MCP server', 'smarto-smart-mcp' ), __( 'Claude, ChatGPT, Cursor, VS Code and other AI apps', 'smarto-smart-mcp' ), true, true ),
				array( __( 'Telegram bot', 'smarto-smart-mcp' ), '', true, true ),
				array( __( 'Approvals, audit log and undo', 'smarto-smart-mcp' ), __( 'Undo everything the AI changed in a conversation', 'smarto-smart-mcp' ), true, true ),
				array( __( 'Access level for connected AI apps', 'smarto-smart-mcp' ), '', __( 'Non-administrative', 'smarto-smart-mcp' ), __( 'Administrator', 'smarto-smart-mcp' ) ),
			),
			__( 'Content and design', 'smarto-smart-mcp' )  => array(
				array( __( 'Posts, pages, media, menus, comments and taxonomies', 'smarto-smart-mcp' ), '', true, true ),
				array( __( 'Block editor and Site Editor', 'smarto-smart-mcp' ), __( 'Blocks, patterns, templates and revisions', 'smarto-smart-mcp' ), true, true ),
				array( __( 'Custom post types, taxonomies and fields', 'smarto-smart-mcp' ), '', true, true ),
				array( __( 'Elementor pages, including Elementor 4', 'smarto-smart-mcp' ), '', true, true ),
				array( __( 'WooCommerce store', 'smarto-smart-mcp' ), __( 'Products, orders, coupons, shipping and taxes', 'smarto-smart-mcp' ), true, true ),
				array( __( 'Internal links and free photos', 'smarto-smart-mcp' ), '', true, true ),
				array( __( 'Divi 5 design', 'smarto-smart-mcp' ), __( 'Pages, modules, Theme Builder, Library, presets and theme settings', 'smarto-smart-mcp' ), false, true ),
				array( __( 'Bulk Writer', 'smarto-smart-mcp' ), __( 'Plan and write many SEO blog posts in the background', 'smarto-smart-mcp' ), false, true ),
				array( __( 'SEO fields', 'smarto-smart-mcp' ), __( 'Popular SEO plugins: titles, descriptions, keywords and social fields', 'smarto-smart-mcp' ), false, true ),
				array( __( 'Forms and submissions', 'smarto-smart-mcp' ), __( 'Popular form plugins: forms and submissions', 'smarto-smart-mcp' ), false, true ),
				array( __( 'CRM, community and cart plugins', 'smarto-smart-mcp' ), __( 'Email automations, contacts and lists, community spaces and courses, and store products', 'smarto-smart-mcp' ), false, true ),
				array( __( 'Complex field types', 'smarto-smart-mcp' ), __( 'Repeaters, groups and relationships in popular custom field plugins', 'smarto-smart-mcp' ), false, true ),
			),
			__( 'Site management', 'smarto-smart-mcp' )     => array(
				array( __( 'Read plugin and theme information', 'smarto-smart-mcp' ), '', true, true ),
				array( __( 'Install, update, roll back and remove plugins and themes', 'smarto-smart-mcp' ), __( 'Plus WordPress core updates, with a restore point before each update', 'smarto-smart-mcp' ), false, true ),
				array( __( 'Users and roles', 'smarto-smart-mcp' ), '', false, true ),
				array( __( 'Site settings and maintenance mode', 'smarto-smart-mcp' ), '', false, true ),
				array( __( 'Theme editing', 'smarto-smart-mcp' ), __( 'Child themes, CSS, theme.json and templates', 'smarto-smart-mcp' ), false, true ),
			),
			__( 'Security', 'smarto-smart-mcp' )            => array(
				array( __( 'Security page with malware scans', 'smarto-smart-mcp' ), __( 'Quarantine, restore changed files, remove injected code with undo', 'smarto-smart-mcp' ), false, true ),
				array( __( 'Known security holes in plugins and themes', 'smarto-smart-mcp' ), '', false, true ),
				array( __( 'One-click hardening and scheduled scans', 'smarto-smart-mcp' ), '', false, true ),
				array( __( 'Database backups', 'smarto-smart-mcp' ), '', false, true ),
			),
			__( 'Skills and developer tools', 'smarto-smart-mcp' ) => array(
				array( __( 'Skills library', 'smarto-smart-mcp' ), __( 'Your own reusable instructions, plus built-in skills for popular plugins and themes', 'smarto-smart-mcp' ), false, true ),
				array( __( 'File manager, PHP, WP-CLI and REST API', 'smarto-smart-mcp' ), '', false, true ),
			),
		);
	}

	/**
	 * Render one comparison cell.
	 *
	 * @param bool|string $value Cell value.
	 */
	private function render_cell( $value ): void {
		if ( is_string( $value ) ) {
			echo esc_html( $value );
		} elseif ( $value ) {
			echo '<span class="smcp-yes" aria-hidden="true">&#10003;</span><span class="screen-reader-text">' . esc_html__( 'Included', 'smarto-smart-mcp' ) . '</span>';
		} else {
			echo '<span class="smcp-no" aria-hidden="true">&#215;</span><span class="screen-reader-text">' . esc_html__( 'Not included', 'smarto-smart-mcp' ) . '</span>';
		}
	}

	/**
	 * The "Upgrade to Pro" page. Informational only: nothing here is loaded
	 * from outside the plugin, and nothing in the free plugin depends on it.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$reasons = array(
			array( 'admin-plugins', __( 'Run the whole site from chat', 'smarto-smart-mcp' ), __( 'Install, update and roll back plugins and themes, run core updates, and manage users and settings. A restore point is saved before each update.', 'smarto-smart-mcp' ) ),
			array( 'shield', __( 'Keep it secure', 'smarto-smart-mcp' ), __( 'A Security page with malware scans, known security holes in your plugins, one-click hardening, scheduled scans and database backups.', 'smarto-smart-mcp' ) ),
			array( 'admin-appearance', __( 'Design with Divi 5', 'smarto-smart-mcp' ), __( 'Pages and modules, Theme Builder, Library, presets and every theme setting, built with native Divi modules you can keep editing.', 'smarto-smart-mcp' ) ),
			array( 'edit-page', __( 'Write many posts at once', 'smarto-smart-mcp' ), __( 'Bulk Writer plans and writes SEO blog posts in the background, with featured images, internal links and scheduling.', 'smarto-smart-mcp' ) ),
			array( 'admin-generic', __( 'Work with your plugins', 'smarto-smart-mcp' ), __( 'SEO fields, forms and submissions, complex custom fields, and CRM, community and cart plugins from chat.', 'smarto-smart-mcp' ) ),
			array( 'welcome-learn-more', __( 'Skills and developer tools', 'smarto-smart-mcp' ), __( 'A Skills library with built-in skills for popular plugins and themes, plus files, PHP, WP-CLI and the REST API.', 'smarto-smart-mcp' ) ),
			array( 'admin-network', __( 'Full access for AI apps', 'smarto-smart-mcp' ), __( 'Let Claude, ChatGPT, Cursor and other apps work as an administrator, under the same approvals.', 'smarto-smart-mcp' ) ),
		);
		?>
		<div class="wrap smcp-upgrade">
			<div class="smcp-upgrade-hero">
				<span class="smcp-eyebrow"><?php esc_html_e( 'Smart MCP Pro', 'smarto-smart-mcp' ); ?></span>
				<h1><?php esc_html_e( 'Let the AI run and look after your whole site', 'smarto-smart-mcp' ); ?></h1>
				<p><?php esc_html_e( 'Smart MCP Pro is an optional add-on that installs next to this plugin. It adds tools for site management, security, Divi 5, bulk writing and your other plugins, under the same approvals, audit log and undo you already use.', 'smarto-smart-mcp' ); ?></p>
				<div class="smcp-upgrade-actions">
					<a class="button button-primary button-hero" href="<?php echo esc_url( self::PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans and pricing', 'smarto-smart-mcp' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'smarto-smart-mcp' ); ?></span></a>
					<a class="button button-secondary button-hero" href="#smcp-compare"><?php esc_html_e( 'Compare Free and Pro', 'smarto-smart-mcp' ); ?></a>
				</div>
				<p class="smcp-free-note"><?php esc_html_e( 'Everything in the free plugin stays free and works the same with or without Pro.', 'smarto-smart-mcp' ); ?></p>
			</div>

			<h2><?php esc_html_e( 'What Pro adds', 'smarto-smart-mcp' ); ?></h2>
			<div class="smcp-upgrade-grid">
				<?php foreach ( $reasons as $reason ) : ?>
					<div class="smcp-upgrade-card">
						<span class="dashicons dashicons-<?php echo esc_attr( $reason[0] ); ?>" aria-hidden="true"></span>
						<h3><?php echo esc_html( $reason[1] ); ?></h3>
						<p><?php echo esc_html( $reason[2] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>

			<h2 id="smcp-compare"><?php esc_html_e( 'Free and Pro compared', 'smarto-smart-mcp' ); ?></h2>
			<table class="widefat striped smcp-upgrade-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Feature', 'smarto-smart-mcp' ); ?></th>
						<th scope="col" class="smcp-col"><?php esc_html_e( 'Free', 'smarto-smart-mcp' ); ?></th>
						<th scope="col" class="smcp-col"><?php esc_html_e( 'Pro', 'smarto-smart-mcp' ); ?></th>
					</tr>
				</thead>
				<?php foreach ( $this->comparison() as $group => $rows ) : ?>
					<tbody>
						<tr class="smcp-group"><th scope="colgroup" colspan="3"><?php echo esc_html( $group ); ?></th></tr>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<th scope="row">
									<?php echo esc_html( $row[0] ); ?>
									<?php if ( '' !== $row[1] ) : ?>
										<span class="smcp-detail"><?php echo esc_html( $row[1] ); ?></span>
									<?php endif; ?>
								</th>
								<td class="smcp-col"><?php $this->render_cell( $row[2] ); ?></td>
								<td class="smcp-col"><?php $this->render_cell( $row[3] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				<?php endforeach; ?>
			</table>

			<h2><?php esc_html_e( 'How to get Pro', 'smarto-smart-mcp' ); ?></h2>
			<ol class="smcp-upgrade-steps">
				<li><strong><?php esc_html_e( 'Choose a plan', 'smarto-smart-mcp' ); ?></strong><br><?php esc_html_e( 'Pick a plan on wpsmarto.com.', 'smarto-smart-mcp' ); ?></li>
				<li><strong><?php esc_html_e( 'Download and install', 'smarto-smart-mcp' ); ?></strong><br><?php esc_html_e( 'Download Smart MCP Pro from your WP Smarto account dashboard and install it next to this plugin.', 'smarto-smart-mcp' ); ?></li>
				<li><strong><?php esc_html_e( 'Activate with one click', 'smarto-smart-mcp' ); ?></strong><br><?php esc_html_e( 'Open Smart MCP > Pro License, click Activate License and approve the site on wpsmarto.com.', 'smarto-smart-mcp' ); ?></li>
			</ol>

			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans and pricing', 'smarto-smart-mcp' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'smarto-smart-mcp' ); ?></span></a>
				<a class="button" href="<?php echo esc_url( self::COMPARE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Full comparison on wpsmarto.com', 'smarto-smart-mcp' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'smarto-smart-mcp' ); ?></span></a>
			</p>

			<div class="smcp-upgrade-ideas">
				<div>
					<h2><?php esc_html_e( 'Missing something?', 'smarto-smart-mcp' ); ?></h2>
					<p><?php esc_html_e( 'Tell us what you would like Smart MCP to do next. You can post an idea, vote on others and follow their progress on our ideas board.', 'smarto-smart-mcp' ); ?></p>
				</div>
				<a class="button button-secondary" href="<?php echo esc_url( self::IDEAS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Request a feature', 'smarto-smart-mcp' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'smarto-smart-mcp' ); ?></span></a>
			</div>
		</div>
		<?php
	}

	/**
	 * "Request a feature" under the plugin description on the Plugins screen.
	 *
	 * @param array  $links Row meta links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public function add_ideas_link( array $links, string $file ): array {
		if ( plugin_basename( SMART_MCP_PLUGIN_FILE ) === $file ) {
			$links[] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( self::IDEAS_URL ),
				esc_html__( 'Request a feature', 'smarto-smart-mcp' )
			);
		}
		return $links;
	}

	/**
	 * "Go Pro" next to Settings and Deactivate on the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function add_plugin_link( array $links ): array {
		$links[] = sprintf(
			'<a href="%1$s"><strong>%2$s</strong></a>',
			esc_url( self::page_url() ),
			esc_html__( 'Go Pro', 'smarto-smart-mcp' )
		);
		return $links;
	}

	/**
	 * Store when the plugin was first used, so the notice waits a few days.
	 */
	public function remember_first_seen(): void {
		if ( false === get_option( self::FIRST_SEEN_OPTION, false ) ) {
			add_option( self::FIRST_SEEN_OPTION, time(), '', false );
		}
	}

	/**
	 * Whether the current screen belongs to Smart MCP.
	 */
	private function is_smart_mcp_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return 'toplevel_page_' . Smart_MCP_Admin::SLUG_DASHBOARD === $screen->id
			|| 0 === strpos( $screen->id, Smart_MCP_Admin::SLUG_DASHBOARD . '_page_' );
	}

	/**
	 * One dismissible notice, on Smart MCP screens only, after setup is done
	 * and the plugin has been in use for a few days.
	 */
	public function maybe_show_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->is_smart_mcp_screen() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && false !== strpos( $screen->id, self::PAGE_SLUG ) ) {
			return;
		}
		if ( ! get_option( 'smartmcp_onboarding_completed', 0 ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) {
			return;
		}
		$first_seen = (int) get_option( self::FIRST_SEEN_OPTION, 0 );
		if ( ! $first_seen || time() - $first_seen < self::NOTICE_DELAY_DAYS * DAY_IN_SECONDS ) {
			return;
		}

		?>
		<div class="notice notice-info is-dismissible" id="smartmcp-pro-notice">
			<p>
				<strong><?php esc_html_e( 'Need more from Smart MCP?', 'smarto-smart-mcp' ); ?></strong>
				<?php esc_html_e( 'Smart MCP Pro is an optional add-on with more tools: plugin and theme management, security scans, backups, users and settings, plus a Skills library. Everything you use today stays free.', 'smarto-smart-mcp' ); ?>
				<a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Compare Free and Pro', 'smarto-smart-mcp' ); ?></a>
			</p>
		</div>
		<?php

		wp_register_script( 'smart-mcp-pro-notice', '', array(), SMART_MCP_VERSION, true );
		wp_enqueue_script( 'smart-mcp-pro-notice' );
		wp_add_inline_script(
			'smart-mcp-pro-notice',
			sprintf(
				'(function () {
					var notice = document.getElementById( "smartmcp-pro-notice" );
					if ( ! notice ) { return; }
					notice.addEventListener( "click", function ( e ) {
						if ( ! e.target.classList.contains( "notice-dismiss" ) ) { return; }
						var body = new FormData();
						body.append( "action", %1$s );
						body.append( "nonce", %2$s );
						fetch( %3$s, { method: "POST", credentials: "same-origin", body: body } );
					} );
				})();',
				wp_json_encode( self::AJAX_ACTION ),
				wp_json_encode( wp_create_nonce( self::AJAX_ACTION ) ),
				wp_json_encode( admin_url( 'admin-ajax.php' ) )
			)
		);
	}

	/**
	 * Remember the dismissal for this user, so the notice never returns.
	 */
	public function dismiss_notice(): void {
		check_ajax_referer( self::AJAX_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::DISMISSED_META, time() );
		wp_send_json_success();
	}
}
