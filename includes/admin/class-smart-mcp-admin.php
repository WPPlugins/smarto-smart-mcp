<?php
/**
 * Admin menu and asset enqueueing.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

/**
 * Registers the Smart MCP admin pages and their assets.
 */
class Smart_MCP_Admin {

	/**
	 * Menu slugs.
	 */
	public const SLUG_DASHBOARD  = 'smart-mcp';
	public const SLUG_CHAT       = 'smart-mcp-chat';
	public const SLUG_CONNECT    = 'smart-mcp-connect';
	public const SLUG_TOOLS      = 'smart-mcp-tools';
	public const SLUG_PROVIDERS  = 'smart-mcp-providers';
	public const SLUG_SETTINGS   = 'smart-mcp-settings';
	public const SLUG_CONTEXT    = 'smart-mcp-context';
	public const SLUG_SETUP      = 'smart-mcp-setup';
	// The earlier address of the Set up page. It redirects to SLUG_SETUP.
	public const SLUG_ONBOARDING = 'smart-mcp-onboarding';

	/**
	 * Menu item that opens the AI providers tab of Settings.
	 */
	public const MENU_PROVIDERS = 'admin.php?page=smart-mcp-settings&tab=providers';

	/**
	 * Hook into admin_menu and admin_init.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'redirect_old_pages' ), 1 );
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_menu', array( $this, 'order_menu' ), 999 );
		add_filter( 'submenu_file', array( $this, 'highlight_providers_item' ) );
		Community_Links::register();
		add_action( 'admin_init', array( $this, 'register_telegram_hooks' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_to_onboarding' ) );
		add_action( 'admin_init', array( $this, 'redirect_chat_links' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_page_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'menu_icon_style' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_onboarding_notice' ) );
		add_action( 'admin_head', array( $this, 'hide_finished_setup_item' ) );
		add_action( 'in_admin_header', array( $this, 'quiet_onboarding_notices' ) );
	}

	/**
	 * Keep Pro License (or Upgrade to Pro) and Settings at the end of the
	 * Smart MCP menu, after items that add-ons register later.
	 */
	public function order_menu(): void {
		global $submenu;
		if ( empty( $submenu[ self::SLUG_DASHBOARD ] ) || ! is_array( $submenu[ self::SLUG_DASHBOARD ] ) ) {
			return;
		}
		if ( Setup_State::is_done() ) {
			foreach ( $submenu[ self::SLUG_DASHBOARD ] as $index => $item ) {
				if ( self::SLUG_SETUP === ( $item[2] ?? '' ) ) {
					$submenu[ self::SLUG_DASHBOARD ][ $index ][4] = 'smartmcp-menu-hidden'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Hiding our own submenu item; the page still opens by its address.
				}
			}
		}
		$last  = array( 'smartmcp-pro-license', Pro_Promo::PAGE_SLUG, self::SLUG_SETTINGS );
		$items = array();
		$tail  = array();
		foreach ( $submenu[ self::SLUG_DASHBOARD ] as $item ) {
			$at = array_search( $item[2] ?? '', $last, true );
			if ( false === $at ) {
				$items[] = $item;
			} else {
				$tail[ $at ] = $item;
			}
		}
		ksort( $tail );
		$submenu[ self::SLUG_DASHBOARD ] = array_merge( $items, array_values( $tail ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering our own submenu.
	}

	/**
	 * On the AI providers tab of Settings, mark the AI Providers menu item as current instead of Settings.
	 *
	 * @param string|null $submenu_file Current submenu item.
	 * @return string|null
	 */
	public function highlight_providers_item( $submenu_file ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only check of the current admin page.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable
		return self::SLUG_SETTINGS === $page && 'providers' === $tab ? self::MENU_PROVIDERS : $submenu_file;
	}

	/**
	 * Once setup is done the Set up item leaves the menu. The page still opens
	 * by its address, so the item is hidden, not removed.
	 */
	public function hide_finished_setup_item(): void {
		if ( Setup_State::is_done() && current_user_can( 'manage_options' ) ) {
			echo '<style>#adminmenu .wp-submenu li.smartmcp-menu-hidden{display:none}</style>';
		}
	}

	/**
	 * Menu count of approval requests waiting, like the comments count.
	 */
	private static function pending_bubble(): string {
		$count = current_user_can( 'manage_options' ) ? Settings_Page::pending_count() : 0;
		if ( $count < 1 ) {
			return '';
		}
		/* translators: %s: number of actions. */
		$label = sprintf( _n( '%s AI action waiting for your approval', '%s AI actions waiting for your approval', $count, 'smarto-smart-mcp' ), number_format_i18n( $count ) );
		return ' <span class="awaiting-mod count-' . absint( $count ) . '" title="' . esc_attr( $label ) . '"><span class="pending-count" aria-hidden="true">' . absint( $count ) . '</span><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
	}

	/**
	 * Keep the setup wizard focused: no notices from other plugins on it.
	 */
	public function quiet_onboarding_notices(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG_SETUP === $page ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}

	/**
	 * Redirect fresh installs to the onboarding wizard once.
	 */
	public function maybe_redirect_to_onboarding(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Sites that already have a connection or an AI key are not sent to setup.
		Setup_State::maybe_mark_existing_site();

		if ( ! get_transient( 'smartmcp_onboarding_redirect' ) ) {
			return;
		}

		delete_transient( 'smartmcp_onboarding_redirect' );

		if ( Setup_State::is_done() ) {
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG_SETUP === $page ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG_SETUP ) );
		exit;
	}

	/**
	 * Show an onboarding prompt in the admin dashboard until setup is complete.
	 */
	public function maybe_show_onboarding_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( Setup_State::is_done() || Setup_State::was_skipped() ) {
			return;
		}

		$url = admin_url( 'admin.php?page=' . self::SLUG_SETUP );
		?>
		<div class="notice notice-info is-dismissible">
			<p>
				<?php esc_html_e( 'Smart MCP is almost ready. Complete the quick setup to configure your AI provider and connect your clients.', 'smarto-smart-mcp' ); ?>
				<a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Finish setup', 'smarto-smart-mcp' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Chat used to live at the top-level slug. Links that carry a chat prompt still open Chat.
	 */
	public function redirect_chat_links(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing of a menu link.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::SLUG_DASHBOARD !== $page || ! isset( $_GET['ask'] ) || ! is_string( $_GET['ask'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// The prompt is only URL-encoded into an admin redirect, and chat.js puts it in a textarea, so it is kept as typed (UTF-8 checked, length limited).
		$ask = mb_substr( wp_check_invalid_utf8( wp_unslash( $_GET['ask'] ), true ), 0, 2000 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See the comment above.
		// phpcs:enable
		wp_safe_redirect( add_query_arg( 'ask', rawurlencode( $ask ), admin_url( 'admin.php?page=' . self::SLUG_CHAT ) ) );
		exit;
	}

	/**
	 * Register the top-level menu and submenu pages.
	 */
	public function register_menu(): void {
		$dashboard = new Dashboard_Page();
		add_menu_page(
			__( 'Smart MCP', 'smarto-smart-mcp' ),
			__( 'Smart MCP', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_DASHBOARD,
			array( $dashboard, 'render_page' ),
			'none',
			58
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'Dashboard', 'smarto-smart-mcp' ),
			__( 'Dashboard', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_DASHBOARD,
			array( $dashboard, 'render_page' )
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'Chat', 'smarto-smart-mcp' ),
			__( 'Chat', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_CHAT,
			array( $this, 'render_workspace' )
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'Set up', 'smarto-smart-mcp' ),
			__( 'Set up', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_SETUP,
			array( new Onboarding_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'Connections', 'smarto-smart-mcp' ),
			__( 'Connections', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_CONNECT,
			array( new Connect_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'Tools', 'smarto-smart-mcp' ),
			__( 'Tools', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_TOOLS,
			array( new Tools_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'AI Providers', 'smarto-smart-mcp' ),
			__( 'AI Providers', 'smarto-smart-mcp' ),
			'manage_options',
			self::MENU_PROVIDERS
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'Settings', 'smarto-smart-mcp' ),
			__( 'Settings', 'smarto-smart-mcp' ) . self::pending_bubble(),
			'manage_options',
			self::SLUG_SETTINGS,
			array( new Settings_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_DASHBOARD,
			__( 'Audit Log', 'smarto-smart-mcp' ),
			__( 'Audit Log', 'smarto-smart-mcp' ),
			'manage_options',
			Audit_Log_Page::SLUG,
			array( new Audit_Log_Page(), 'render_page' )
		);

		$this->reorder_submenus();
	}

	/**
	 * Reorder Smart MCP submenu items into the intended order.
	 */
	private function reorder_submenus(): void {
		global $submenu;

		$parent = self::SLUG_DASHBOARD;
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}

		$order = array(
			self::SLUG_DASHBOARD,
			self::SLUG_CHAT,
			self::SLUG_SETUP,
			self::SLUG_CONNECT,
			self::SLUG_TOOLS,
			self::SLUG_PROVIDERS,
			self::MENU_PROVIDERS,
			self::SLUG_CONTEXT,
			'smart-mcp-telegram',
			Audit_Log_Page::SLUG,
			self::SLUG_SETTINGS,
		);

		$by_slug = array();
		foreach ( $submenu[ $parent ] as $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			$by_slug[ $slug ] = $item;
		}

		$ordered = array();
		foreach ( $order as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				$ordered[] = $by_slug[ $slug ];
				unset( $by_slug[ $slug ] );
			}
		}

		foreach ( $by_slug as $item ) {
			$ordered[] = $item;
		}

		$submenu[ $parent ] = $ordered;
	}

	/**
	 * AI Providers, Context and Telegram Bot are tabs of Settings now, and Getting
	 * Started is Set up. Their old addresses (bookmarks, links from add-ons and older versions) open the tab,
	 * keeping any other query arguments. Runs on admin_menu, before WordPress
	 * checks that the page exists. Form posts are never redirected.
	 */
	public function redirect_old_pages(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing of an old address.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = array_search( $page, Settings_Page::TAB_PAGES, true );
		if ( ( false === $tab && self::SLUG_ONBOARDING !== $page ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method ) {
			return;
		}
		$args = array();
		foreach ( wp_unslash( $_GET ) as $key => $value ) {
			if ( 'page' !== $key && is_string( $value ) ) {
				$args[ sanitize_key( $key ) ] = rawurlencode( sanitize_text_field( $value ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG_ONBOARDING === $page ) {
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG_SETUP ) ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( $args, Settings_Page::tab_url( (string) $tab ) ) );
		exit;
	}

	/**
	 * Register Telegram settings hooks (admin_post, admin notices).
	 */
	public function register_telegram_hooks(): void {
		$telegram = new Telegram_Settings();
		$telegram->register_hooks();
		add_action( 'admin_notices', array( $telegram, 'admin_notices' ) );
	}

	/**
	 * Render the React mount shell.
	 */
	public function render_workspace(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$this->enqueue_assets();

		echo '<div id="smart-mcp-root"></div>';
	}

	/**
	 * Show the Smart MCP mark as the menu icon. A CSS background keeps its
	 * colors; an icon passed to add_menu_page() is repainted in one color.
	 */
	public function menu_icon_style(): void {
		$icon = Connect\App_Logos::data_uri( 'smart-mcp' );
		if ( '' === $icon ) {
			return;
		}
		wp_add_inline_style(
			'common',
			'#adminmenu .toplevel_page_' . self::SLUG_DASHBOARD . ' .wp-menu-image{background:url("' . esc_url_raw( $icon, array( 'data' ) ) . '") center/24px auto no-repeat}'
		);
	}

	/**
	 * Enqueue page-specific assets for the new PHP subpages.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_page_assets( string $hook ): void {
		$pages = array(
			self::SLUG_DASHBOARD  => array( 'dashboard' ),
			self::SLUG_CONNECT    => array( 'connect' ),
			self::SLUG_TOOLS      => array( 'tools' ),
			self::SLUG_PROVIDERS  => array( 'providers', 'model-picker' ),
			self::SLUG_SETTINGS   => array( 'settings' ),
			self::SLUG_CONTEXT    => array( 'context' ),
			self::SLUG_SETUP      => array( 'onboarding', 'model-picker' ),
			'smart-mcp-telegram'  => array( 'telegram', 'model-picker' ),
		);

		// Resolve the current page from the query arg, which is more reliable than
		// the hook suffix across WP versions.
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// A Settings tab that used to be its own page loads that page's assets.
		if ( self::SLUG_SETTINGS === $current ) {
			$tab     = Settings_Page::current_tab();
			$current = Settings_Page::TAB_PAGES[ $tab ] ?? $current;
		}

		// Enqueue context page JS.
		if ( self::SLUG_CONTEXT === $current ) {
			wp_enqueue_script(
				'smartmcp-context',
				SMART_MCP_PLUGIN_URL . 'assets/admin/context.js',
				array(),
				Assets::version( 'assets/admin/context.js' ),
				true
			);
		}

		if ( ! isset( $pages[ $current ] ) ) {
			return;
		}

		wp_enqueue_style(
			'smart-mcp-admin-pages',
			SMART_MCP_PLUGIN_URL . 'assets/admin/admin-pages.css',
			array(),
			Assets::version( 'assets/admin/admin-pages.css' )
		);

		$app_pages = array( self::SLUG_DASHBOARD, self::SLUG_TOOLS, self::SLUG_CONNECT );

		if ( in_array( $current, $app_pages, true ) ) {
			wp_enqueue_style( 'smart-mcp-app', SMART_MCP_PLUGIN_URL . 'assets/admin/admin.css', array(), Assets::version( 'assets/admin/admin.css' ) );
		}

		if ( self::SLUG_DASHBOARD === $current ) {
			wp_enqueue_style( 'smart-mcp-design-system', SMART_MCP_PLUGIN_URL . 'assets/admin/design-system.css', array(), Assets::version( 'assets/admin/design-system.css' ) );
			wp_enqueue_style( 'smart-mcp-dashboard', SMART_MCP_PLUGIN_URL . 'assets/admin/dashboard.css', array( 'smart-mcp-design-system', 'smart-mcp-app' ), Assets::version( 'assets/admin/dashboard.css' ) );
		}

		if ( self::SLUG_TOOLS === $current ) {
			wp_enqueue_style( 'smart-mcp-tools', SMART_MCP_PLUGIN_URL . 'assets/admin/tools.css', array( 'smart-mcp-app' ), Assets::version( 'assets/admin/tools.css' ) );
		}

		if ( self::SLUG_CONNECT === $current ) {
			wp_enqueue_style(
				'smart-mcp-connect',
				SMART_MCP_PLUGIN_URL . 'assets/admin/connect.css',
				array(),
				Assets::version( 'assets/admin/connect.css' )
			);
			$this->enqueue_connections_assets();
		}

		if ( self::SLUG_SETUP === $current ) {
			wp_enqueue_style(
				'smart-mcp-onboarding',
				SMART_MCP_PLUGIN_URL . 'assets/admin/onboarding.css',
				array(),
				Assets::version( 'assets/admin/onboarding.css' )
			);
		}

		if ( 'smart-mcp-telegram' === $current ) {
			wp_enqueue_style(
				'smart-mcp-telegram',
				SMART_MCP_PLUGIN_URL . 'assets/admin/telegram.css',
				array(),
				Assets::version( 'assets/admin/telegram.css' )
			);
		}

		if (
			self::SLUG_PROVIDERS === $current
			|| self::SLUG_SETTINGS === $current
			|| self::SLUG_CONTEXT === $current
		) {
			wp_enqueue_style(
				'smart-mcp-design-system',
				SMART_MCP_PLUGIN_URL . 'assets/admin/design-system.css',
				array(),
				Assets::version( 'assets/admin/design-system.css' )
			);
		}

		if ( self::SLUG_PROVIDERS === $current || self::SLUG_SETTINGS === $current ) {
			wp_enqueue_style(
				'smart-mcp-providers',
				SMART_MCP_PLUGIN_URL . 'assets/admin/providers.css',
				array( 'smart-mcp-design-system' ),
				Assets::version( 'assets/admin/providers.css' )
			);
		}

		foreach ( $pages[ $current ] as $script ) {
			wp_enqueue_script(
				'smart-mcp-' . $script,
				SMART_MCP_PLUGIN_URL . 'assets/admin/' . $script . '.js',
				'connect' === $script ? array( 'smart-mcp-connections' ) : array(),
				Assets::version( 'assets/admin/' . $script . '.js' ),
				true
			);
		}

		wp_localize_script(
			'smart-mcp-' . $pages[ $current ][0],
			'smartMcpAdmin',
			$this->connect_localization()
		);

		if ( self::SLUG_DASHBOARD === $current ) {
			wp_add_inline_script(
				'smart-mcp-dashboard',
				'window.smcpDash = ' . wp_json_encode(
					array(
						'connectUrl' => esc_url_raw( admin_url( 'admin.php?page=' . self::SLUG_CONNECT ) ),
						'i18n'       => array(
							'allOk'      => __( 'All checks passed.', 'smarto-smart-mcp' ),
							/* translators: %d: number of checks to review. */
							'some'       => __( '%d things to review.', 'smarto-smart-mcp' ),
							'one'        => __( '1 thing to review.', 'smarto-smart-mcp' ),
							'failed'     => __( 'The site check could not run. Reload the page to try again.', 'smarto-smart-mcp' ),
							'saving'     => __( 'Saving...', 'smarto-smart-mcp' ),
							'paused'     => __( 'AI access is paused.', 'smarto-smart-mcp' ),
							'resumed'    => __( 'AI access is on.', 'smarto-smart-mcp' ),
							'confirmOff' => __( 'Pause AI access? Every AI app stops working until you turn it back on.', 'smarto-smart-mcp' ),
							'saveFailed' => __( 'Could not save. Try again.', 'smarto-smart-mcp' ),
							'copied'     => __( 'Copied.', 'smarto-smart-mcp' ),
							'copyFailed' => __( 'Could not copy. Select the text and copy it by hand.', 'smarto-smart-mcp' ),
							'fixIt'      => __( 'Fix it', 'smarto-smart-mcp' ),
							'approve'    => __( 'Approve', 'smarto-smart-mcp' ),
							'deny'       => __( 'Deny', 'smarto-smart-mcp' ),
							'approved'   => __( 'Approved and run.', 'smarto-smart-mcp' ),
							'denied'     => __( 'Denied.', 'smarto-smart-mcp' ),
							'details'    => __( 'What the AI wants to do', 'smarto-smart-mcp' ),
							/* translators: %s: the reason the action failed. */
							'approvedErr' => __( 'Approved, but the action failed: %s', 'smarto-smart-mcp' ),
							/* translators: %s: tool name. */
							'approveLabel' => __( 'Approve %s', 'smarto-smart-mcp' ),
							/* translators: %s: tool name. */
							'denyLabel'  => __( 'Deny %s', 'smarto-smart-mcp' ),
							/* translators: %s: the reason the list could not reload. */
							'reloadFailed' => __( 'Could not reload the list: %s', 'smarto-smart-mcp' ),
							'pillPaused' => __( 'AI access paused', 'smarto-smart-mcp' ),
							'pillOn'     => __( 'AI access on', 'smarto-smart-mcp' ),
							/* translators: 1: user name, 2: date and time. */
							'requested'  => __( 'Asked by %1$s on %2$s', 'smarto-smart-mcp' ),
							/* translators: 1: site check results, 2: system info. */
							'prompt'     => __( "I use the Smart MCP plugin on my WordPress site and an AI app cannot connect or work. Here is my site check and system info. Explain in plain words what is wrong and how to fix it, step by step.\n\nSite check:\n%1\$s\n\nSystem info:\n%2\$s", 'smarto-smart-mcp' ),
						),
					)
				) . ';',
				'before'
			);
		}

		if ( self::SLUG_TOOLS === $current ) {
			wp_add_inline_script(
				'smart-mcp-tools',
				'window.smcpTools = ' . wp_json_encode(
					array(
						'channel'     => Tools_Page::current_channel(),
						'connectUrl'  => esc_url_raw( admin_url( 'admin.php?page=' . self::SLUG_CONNECT . '&view=permissions#smcp-pro-features' ) ),
						'settingsUrl' => esc_url_raw( admin_url( 'admin.php?page=' . self::SLUG_SETTINGS ) ),
						'inactive'    => $this->inactive_integrations(),
						'i18n'        => $this->tools_strings(),
					)
				) . ';',
				'before'
			);
		}

		if ( in_array( 'model-picker', $pages[ $current ], true ) ) {
			wp_add_inline_script(
				'smart-mcp-model-picker',
				'window.smcpModelPicker = ' . wp_json_encode(
					array(
						'recommended' => \SmartMCP\Settings\Settings::recommended_models(),
						'i18n'        => array(
							'recommended' => __( 'Recommended', 'smarto-smart-mcp' ),
							/* translators: %s: number of models. */
							'total'       => __( '%s models. Type to search, words in any order.', 'smarto-smart-mcp' ),
							/* translators: %s: number of models. */
							'matches'     => __( '%s matching models', 'smarto-smart-mcp' ),
							/* translators: %s: number of models not shown. */
							'more'        => __( '%s more. Type more words to narrow the list.', 'smarto-smart-mcp' ),
							/* translators: %s: what the user typed. */
							'custom'      => __( 'No model matches. "%s" will be used as a custom model name.', 'smarto-smart-mcp' ),
							'noList'      => __( 'No model list yet. Save the API key to load the models, or type a model name.', 'smarto-smart-mcp' ),
						),
					)
				) . ';',
				'before'
			);
		}
	}

	/**
	 * Supported plugins that are not active, so a search for one can say why it has no tools.
	 *
	 * @return string[]
	 */
	private function inactive_integrations(): array {
		$labels = class_exists( \SmartMCP\Integrations\Cache_Integrations::class ) ? \SmartMCP\Integrations\Cache_Integrations::inactive_labels() : array();
		$labels = array_merge( $labels, \SmartMCP\Integrations\Tool_Integrations::inactive_labels() );
		/**
		 * Plugin names with dedicated tools that appear only while that plugin is active.
		 *
		 * @param string[] $labels Inactive supported plugins.
		 */
		$labels = (array) apply_filters( 'smartmcp_inactive_integrations', $labels );
		return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $labels ) ) ) );
	}

	/**
	 * Strings for tools.js.
	 *
	 * @return array<string, string>
	 */
	private function tools_strings(): array {
		return array(
			'channelExternal'   => __( 'AI apps', 'smarto-smart-mcp' ),
			'channelChat'       => __( 'Chat page', 'smarto-smart-mcp' ),
			'channelTelegram'   => __( 'Telegram', 'smarto-smart-mcp' ),
			'sharedNote'        => __( 'AI apps and the Chat page share the preset and the critical switch.', 'smarto-smart-mcp' ),
			'telegramNote'      => __( 'Telegram can use its own preset and critical switch.', 'smarto-smart-mcp' ),
			'telegramDefault'   => __( 'Telegram default', 'smarto-smart-mcp' ),
			/* translators: %s: the permission preset name. */
			'inForce'           => __( 'In force now: %s', 'smarto-smart-mcp' ),
			'presetStrict'      => __( 'Strict', 'smarto-smart-mcp' ),
			'presetStandard'    => __( 'Standard', 'smarto-smart-mcp' ),
			'presetFull'        => __( 'Full control', 'smarto-smart-mcp' ),
			'groupRead'         => __( 'Read', 'smarto-smart-mcp' ),
			'groupChange'       => __( 'Changes', 'smarto-smart-mcp' ),
			'groupRisky'        => __( 'Risky', 'smarto-smart-mcp' ),
			'groupCritical'     => __( 'Critical', 'smarto-smart-mcp' ),
			/* translators: 1: number of tools that are on, 2: number of tools in the group. */
			'groupCount'        => __( '%1$s of %2$s on', 'smarto-smart-mcp' ),
			/* translators: 1: number of tools that are on, 2: total number of tools. */
			'summaryCount'      => __( '%1$s of %2$s tools on', 'smarto-smart-mcp' ),
			/* translators: %s: number of tools that ask first. */
			'summaryAsk'        => __( '%s ask first', 'smarto-smart-mcp' ),
			/* translators: %s: number of tools that are off. */
			'offCount'          => __( '%s off', 'smarto-smart-mcp' ),
			'heldOne'           => __( '1 waiting for review', 'smarto-smart-mcp' ),
			/* translators: %s: number of tools that wait for review. */
			'heldMany'          => __( '%s waiting for review', 'smarto-smart-mcp' ),
			'enableAll'         => __( 'Enable all', 'smarto-smart-mcp' ),
			'disableAll'        => __( 'Disable all', 'smarto-smart-mcp' ),
			'askFirst'          => __( 'Ask first', 'smarto-smart-mcp' ),
			/* translators: %s: the tool name. */
			'askFirstFor'       => __( 'Ask first for %s', 'smarto-smart-mcp' ),
			/* translators: %s: the tool group name, such as Read or Risky. */
			'enableAllIn'       => __( 'Enable all in %s', 'smarto-smart-mcp' ),
			/* translators: %s: the tool group name, such as Read or Risky. */
			'disableAllIn'      => __( 'Disable all in %s', 'smarto-smart-mcp' ),
			/* translators: %s: the tool group name, such as Read or Risky. */
			'askFirstIn'        => __( 'Ask first for all in %s', 'smarto-smart-mcp' ),
			'extSharedNote'     => __( 'The Chat page and Telegram share these switches.', 'smarto-smart-mcp' ),
			'offInPro'          => __( 'Off in Smart MCP Pro features', 'smarto-smart-mcp' ),
			/* translators: %s: the tool name. */
			'offInProFor'       => __( '%s is off in Smart MCP Pro features. Turn its group on under Pro features at the top of this page.', 'smarto-smart-mcp' ),
			'criticalDescApps'  => __( 'The most powerful tools, added by extensions such as Smart MCP Pro (for example running PHP code). When off they are blocked on the Chat page and for AI clients. The Telegram bot has its own switch.', 'smarto-smart-mcp' ),
			'criticalDescTelegram' => __( 'The most powerful tools, added by extensions such as Smart MCP Pro (for example running PHP code). When off they are blocked in the Telegram bot. AI apps and the Chat page have a separate switch.', 'smarto-smart-mcp' ),
			'emptyRegistry'     => __( 'No tools are registered right now, so the AI has nothing to use. Reload the page. If the list stays empty, contact Smart MCP support.', 'smarto-smart-mcp' ),
			'fromPreset'        => __( 'From preset', 'smarto-smart-mcp' ),
			'badgeNew'          => __( 'New', 'smarto-smart-mcp' ),
			'waitingReview'     => __( 'Waiting for review', 'smarto-smart-mcp' ),
			'needsWoo'          => __( 'Needs WooCommerce', 'smarto-smart-mcp' ),
			'blockedStrict'     => __( 'Blocked by the Strict preset', 'smarto-smart-mcp' ),
			'blockedCritical'   => __( 'Blocked because critical tools are off', 'smarto-smart-mcp' ),
			/* translators: %s: the tool group name, such as Read or Risky. */
			'collapseGroup'     => __( 'Collapse %s', 'smarto-smart-mcp' ),
			/* translators: %s: the tool group name, such as Read or Risky. */
			'expandGroup'       => __( 'Expand %s', 'smarto-smart-mcp' ),
			'changesOne'        => __( '1 change', 'smarto-smart-mcp' ),
			/* translators: %s: number of unsaved changes. */
			'changesMany'       => __( '%s changes', 'smarto-smart-mcp' ),
			'saving'            => __( 'Saving...', 'smarto-smart-mcp' ),
			'saved'             => __( 'Saved.', 'smarto-smart-mcp' ),
			/* translators: %s: the reason saving failed. */
			'saveFailed'        => __( 'Save failed: %s', 'smarto-smart-mcp' ),
			/* translators: %s: the reason the list could not load. */
			'loadFailed'        => __( 'Could not load the tools: %s', 'smarto-smart-mcp' ),
			'confirmDiscard'    => __( 'Discard your unsaved changes?', 'smarto-smart-mcp' ),
			'confirmPreset'     => __( 'Apply this preset? Your unsaved changes on this page are discarded.', 'smarto-smart-mcp' ),
			'confirmCritical'   => __( 'Turn on critical tools? These are the most powerful tools and can change or break the site.', 'smarto-smart-mcp' ),
			'confirmReset'      => __( 'Reset this channel to its default? Your own tool choices for it are removed.', 'smarto-smart-mcp' ),
			'confirmLeave'      => __( 'You have unsaved changes. Leave this page?', 'smarto-smart-mcp' ),
			'searchPlaceholder' => __( 'Search tools', 'smarto-smart-mcp' ),
			'resultsOne'        => __( '1 tool shown', 'smarto-smart-mcp' ),
			/* translators: %s: number of tools shown after filtering. */
			'resultsMany'       => __( '%s tools shown', 'smarto-smart-mcp' ),
			'emptyResults'      =>__( 'No tools match your search.', 'smarto-smart-mcp' ),
			/* translators: %s: plugin name. */
			'inactiveHint'      => __( '%s is supported, but it is not active on this site, so its tools are not listed. Activate it, then reload this page.', 'smarto-smart-mcp' ),
			'loading'           => __( 'Loading tools...', 'smarto-smart-mcp' ),
			'filterAny'         => __( 'Any status', 'smarto-smart-mcp' ),
			'filterOn'          => __( 'On', 'smarto-smart-mcp' ),
			'filterOff'         => __( 'Off', 'smarto-smart-mcp' ),
			'filterAsk'         => __( 'Asks first', 'smarto-smart-mcp' ),
			'filterHeld'        => __( 'Waiting for review', 'smarto-smart-mcp' ),
			'reconnect'         => __( 'Reconnect your AI apps to load the new tools', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Enqueue Smart MCP's Connect page assets (CSS + JS + localization).
	 *
	 * Shared by the native Connect submenu page and the generic admin-page
	 * override (see Admin_Page_Override).
	 */
	public function enqueue_connect_assets(): void {
		wp_enqueue_style(
			'smart-mcp-admin-pages',
			SMART_MCP_PLUGIN_URL . 'assets/admin/admin-pages.css',
			array(),
			Assets::version( 'assets/admin/admin-pages.css' )
		);

		wp_enqueue_style(
			'smart-mcp-connect',
			SMART_MCP_PLUGIN_URL . 'assets/admin/connect.css',
			array(),
			Assets::version( 'assets/admin/connect.css' )
		);

		$this->enqueue_connections_assets();

		wp_enqueue_script(
			'smart-mcp-connect',
			SMART_MCP_PLUGIN_URL . 'assets/admin/connect.js',
			array( 'smart-mcp-connections' ),
			Assets::version( 'assets/admin/connect.js' ),
			true
		);

		wp_localize_script( 'smart-mcp-connect', 'smartMcpAdmin', $this->connect_localization() );
	}

	/**
	 * Brand styles and the Connected apps script for the Connect page. The
	 * script loads before connect.js, which hands its key lists to it.
	 */
	private function enqueue_connections_assets(): void {
		wp_enqueue_style( 'smart-mcp-app', SMART_MCP_PLUGIN_URL . 'assets/admin/admin.css', array(), Assets::version( 'assets/admin/admin.css' ) );
		wp_enqueue_style( 'smart-mcp-connections', SMART_MCP_PLUGIN_URL . 'assets/admin/connections.css', array( 'smart-mcp-app', 'smart-mcp-connect' ), Assets::version( 'assets/admin/connections.css' ) );
		wp_enqueue_script( 'smart-mcp-connections', SMART_MCP_PLUGIN_URL . 'assets/admin/connections.js', array(), Assets::version( 'assets/admin/connections.js' ), true );
		wp_add_inline_script(
			'smart-mcp-connections',
			'window.smcpConnectionsData = ' . wp_json_encode(
				array(
					'restUrl' => esc_url_raw( rest_url( 'smart-mcp/v1/' ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'locale'  => str_replace( '_', '-', get_user_locale() ),
					'logos'   => \SmartMCP\Admin\Connect\App_Logos::all(),
					'i18n'    => $this->connections_strings(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Strings for connections.js. Counts are shown as "Label: 3", so the
	 * script needs no plural forms; relative times come from the browser in
	 * the user's locale.
	 *
	 * @return array<string, string>
	 */
	private function connections_strings(): array {
		return array(
			'justNow'           => __( 'just now', 'smarto-smart-mcp' ),
			'level_full'        => __( 'Full access', 'smarto-smart-mcp' ),
			'level_read'        => __( 'Read-only', 'smarto-smart-mcp' ),
			'level_editor'      => __( 'Like an Editor', 'smarto-smart-mcp' ),
			'level_custom'      => __( 'Custom', 'smarto-smart-mcp' ),
			'levelDesc_full'    => __( 'Every tool the account is allowed to use.', 'smarto-smart-mcp' ),
			'levelDesc_read'    => __( 'Look at things only. Nothing can be changed.', 'smarto-smart-mcp' ),
			'levelDesc_editor'  => __( 'Only what a WordPress Editor can do.', 'smarto-smart-mcp' ),
			'levelDesc_custom'  => __( 'Choose what it can read and change, area by area.', 'smarto-smart-mcp' ),
			'statusActive'      => __( 'Active', 'smarto-smart-mcp' ),
			'statusPaused'      => __( 'Paused', 'smarto-smart-mcp' ),
			'statusExpired'     => __( 'Expired', 'smarto-smart-mcp' ),
			'statusAccount'     => __( 'Account issue', 'smarto-smart-mcp' ),
			'anyApp'            => __( 'Any app', 'smarto-smart-mcp' ),
			'otherApp'          => __( 'Other app', 'smarto-smart-mcp' ),
			'browserApp'        => __( 'Browser sign-in app', 'smarto-smart-mcp' ),
			'siteAccount'       => __( 'The site AI account', 'smarto-smart-mcp' ),
			/* translators: %s: user display name. */
			'siteAccountNamed'  => __( 'The site AI account (%s)', 'smarto-smart-mcp' ),
			/* translators: 1: user display name, 2: role name. */
			'siteAccountOption' => __( 'The site AI account: %1$s (%2$s)', 'smarto-smart-mcp' ),
			/* translators: 1: user display name, 2: role name. */
			'userOption'        => __( '%1$s (%2$s)', 'smarto-smart-mcp' ),
			'unknownAccount'    => __( 'An account that no longer exists', 'smarto-smart-mcp' ),
			/* translators: %s: account name. */
			'worksAs'           => __( 'Works as %s', 'smarto-smart-mcp' ),
			/* translators: %s: how long ago, such as "3 minutes ago". */
			'lastUsed'          => __( 'Last used %s', 'smarto-smart-mcp' ),
			/* translators: 1: how long ago, such as "3 minutes ago", 2: app name. */
			'lastUsedBy'        => __( 'Last used %1$s by %2$s', 'smarto-smart-mcp' ),
			'neverUsed'         => __( 'Not used yet', 'smarto-smart-mcp' ),
			/* translators: %s: number of requests. */
			'requestsToday'     => __( 'Requests today: %s', 'smarto-smart-mcp' ),
			'neverExpires'      => __( 'Never expires', 'smarto-smart-mcp' ),
			/* translators: %s: relative time in the future, such as "in 5 days". */
			'expiresRel'        => __( 'Expires %s', 'smarto-smart-mcp' ),
			/* translators: %s: relative time in the past, such as "3 days ago". */
			'expiredRel'        => __( 'Expired %s', 'smarto-smart-mcp' ),
			/* translators: %s: date. */
			'expiresOn'         => __( 'Expires on %s', 'smarto-smart-mcp' ),
			/* translators: %s: user display name. */
			'approvedBy'        => __( 'Approved by %s', 'smarto-smart-mcp' ),
			'approvedUnknown'   => __( 'Approved by an account that no longer exists', 'smarto-smart-mcp' ),
			/* translators: %s: how long ago, such as "2 hours ago". */
			'renewed'           => __( 'Sign-in renewed %s', 'smarto-smart-mcp' ),
			'accountIssue'      => __( 'The chosen account can no longer be used, so this key cannot do anything. Pick another account.', 'smarto-smart-mcp' ),
			'pickAccount'       => __( 'Pick another account', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'pickAccountFor'    => __( 'Pick another account for %s', 'smarto-smart-mcp' ),
			'legacyNote'        => __( 'This key is from an earlier version, so it cannot be paused, expire or work as another account. Create a new key if you need those options.', 'smarto-smart-mcp' ),
			'editAccess'        => __( 'Edit access', 'smarto-smart-mcp' ),
			/* translators: %s: key or app name. */
			'editAccessFor'     => __( 'Edit access for %s', 'smarto-smart-mcp' ),
			'pause'             => __( 'Pause', 'smarto-smart-mcp' ),
			'resume'            => __( 'Resume', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'pauseFor'          => __( 'Pause %s', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'resumeFor'         => __( 'Resume %s', 'smarto-smart-mcp' ),
			'rename'            => __( 'Rename', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'renameFor'         => __( 'Rename %s', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'newNameFor'        => __( 'New name for %s', 'smarto-smart-mcp' ),
			'nameEmpty'         => __( 'Enter a name.', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'renamed'           => __( 'Renamed to %s.', 'smarto-smart-mcp' ),
			'deleteKey'         => __( 'Delete key', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'deleteFor'         => __( 'Delete %s', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'deleteTitle'       => __( 'Delete "%s"?', 'smarto-smart-mcp' ),
			'deleteBody'        => __( 'Apps using this key stop working until you give them a new key. This cannot be undone.', 'smarto-smart-mcp' ),
			/* translators: %s: how long ago, such as "3 minutes ago". */
			'deleteUsed'        => __( 'It was last used %s, so an app may still use it. That app stops working until you give it a new key. This cannot be undone.', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'deleted'           => __( '%s was deleted.', 'smarto-smart-mcp' ),
			'disconnect'        => __( 'Disconnect', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'disconnectFor'     => __( 'Disconnect %s', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'disconnectTitle'   => __( 'Disconnect %s?', 'smarto-smart-mcp' ),
			'disconnectBody'    => __( 'The app has to sign in again before it can reach this site.', 'smarto-smart-mcp' ),
			/* translators: %s: app name. */
			'disconnected'      => __( '%s was disconnected.', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'pausedToast'       => __( '%s is paused. Apps using it stop working until you resume it.', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'resumedToast'      => __( '%s works again.', 'smarto-smart-mcp' ),
			/* translators: %s: key name. */
			'resumedExpired'    => __( '%s is resumed, but it has expired. Set a new expiry in Edit access.', 'smarto-smart-mcp' ),
			'undo'              => __( 'Undo', 'smarto-smart-mcp' ),
			'dismiss'           => __( 'Dismiss', 'smarto-smart-mcp' ),
			'close'             => __( 'Close', 'smarto-smart-mcp' ),
			'save'              => __( 'Save', 'smarto-smart-mcp' ),
			'cancel'            => __( 'Cancel', 'smarto-smart-mcp' ),
			'saving'            => __( 'Saving...', 'smarto-smart-mcp' ),
			'saved'             => __( 'Saved.', 'smarto-smart-mcp' ),
			/* translators: %s: key or app name. */
			'savedFor'          => __( 'Access saved for %s.', 'smarto-smart-mcp' ),
			/* translators: %s: error message. */
			'error'             => __( 'Something went wrong: %s', 'smarto-smart-mcp' ),
			/* translators: %s: error message. */
			'loadFailed'        => __( 'Could not load the connections: %s', 'smarto-smart-mcp' ),
			'retry'             => __( 'Try again', 'smarto-smart-mcp' ),
			'noKeysTitle'       => __( 'No API keys yet', 'smarto-smart-mcp' ),
			'noKeysText'        => __( 'Create a key for a desktop app or coding tool. Each key works only for the app you give it to.', 'smarto-smart-mcp' ),
			'createKey'         => __( 'Create a key', 'smarto-smart-mcp' ),
			'noMatch'           => __( 'No keys match your search.', 'smarto-smart-mcp' ),
			'noOauthTitle'      => __( 'No browser sign-ins yet', 'smarto-smart-mcp' ),
			'noOauthText'       => __( 'Claude.ai and ChatGPT connect this way. Choose one of them under Connect an app.', 'smarto-smart-mcp' ),
			'connectApp'        => __( 'Connect an app', 'smarto-smart-mcp' ),
			/* translators: 1: key name, 2: app name. */
			'drawerKeySub'      => __( '%1$s, API key for %2$s', 'smarto-smart-mcp' ),
			/* translators: 1: app name, 2: user display name. */
			'drawerOauthSub'    => __( '%1$s, approved by %2$s', 'smarto-smart-mcp' ),
			'accessLevel'       => __( 'Access level', 'smarto-smart-mcp' ),
			'areas'             => __( 'Areas', 'smarto-smart-mcp' ),
			'area'              => __( 'Area', 'smarto-smart-mcp' ),
			'read'              => __( 'Read', 'smarto-smart-mcp' ),
			'write'             => __( 'Write', 'smarto-smart-mcp' ),
			/* translators: %s: area name. */
			'readArea'          => __( 'Read %s', 'smarto-smart-mcp' ),
			/* translators: %s: area name. */
			'writeArea'         => __( 'Write %s', 'smarto-smart-mcp' ),
			/* translators: %s: area name. */
			'readIncluded'      => __( 'Read %s, included with Write', 'smarto-smart-mcp' ),
			/* translators: 1: number of tools that only read, 2: number of tools that change things. */
			'areaCounts'        => __( 'Read tools: %1$s, change tools: %2$s', 'smarto-smart-mcp' ),
			/* translators: 1: number of areas with access, 2: number of areas. */
			'areasOn'           => __( 'Areas with access: %1$s of %2$s', 'smarto-smart-mcp' ),
			'selectAll'         => __( 'Select all', 'smarto-smart-mcp' ),
			'clear'             => __( 'Clear', 'smarto-smart-mcp' ),
			'searchAreas'       => __( 'Filter areas', 'smarto-smart-mcp' ),
			'noAreaMatch'       => __( 'No areas match.', 'smarto-smart-mcp' ),
			'loadingAreas'      => __( 'Loading areas...', 'smarto-smart-mcp' ),
			'noneTicked'        => __( 'With nothing ticked, this app can use no tools.', 'smarto-smart-mcp' ),
			'keySettings'       => __( 'Key settings', 'smarto-smart-mcp' ),
			'worksAsLabel'      => __( 'Works as', 'smarto-smart-mcp' ),
			'worksAsHelp'       => __( 'The AI acts as this account and can never do more than it can.', 'smarto-smart-mcp' ),
			'chooseAccount'     => __( 'Choose an account', 'smarto-smart-mcp' ),
			'expiresLabel'      => __( 'Expires', 'smarto-smart-mcp' ),
			'expiresHelp'       => __( 'After this the key stops working. You can change it any time.', 'smarto-smart-mcp' ),
			/* translators: %s: date. */
			'keepExpiry'        => __( 'Keep: expires on %s', 'smarto-smart-mcp' ),
			/* translators: %s: date. */
			'keepExpired'       => __( 'Keep: expired on %s', 'smarto-smart-mcp' ),
			'never'             => __( 'Never', 'smarto-smart-mcp' ),
			'days7'             => __( 'In 7 days', 'smarto-smart-mcp' ),
			'days30'            => __( 'In 30 days', 'smarto-smart-mcp' ),
			'days60'            => __( 'In 60 days', 'smarto-smart-mcp' ),
			'days90'            => __( 'In 90 days', 'smarto-smart-mcp' ),
			'onDate'            => __( 'On a date...', 'smarto-smart-mcp' ),
			'expiryDate'        => __( 'Expiry date', 'smarto-smart-mcp' ),
			'pickDate'          => __( 'Pick the date the key should stop working.', 'smarto-smart-mcp' ),
			'accessNote'        => __( 'Access never goes beyond the Tools page or what the account can do in WordPress.', 'smarto-smart-mcp' ),
			'accessRange'       => __( 'Enter 5 minutes to 24 hours.', 'smarto-smart-mcp' ),
			'refreshRange'      => __( 'Enter 1 to 365 days.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Localization payload shared by all Connect page variants.
	 *
	 * @return array<string, mixed>
	 */
	private function connect_localization(): array {
		return array(
			'restUrl'      => esc_url_raw( rest_url( 'smart-mcp/v1/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'adminUrl'     => esc_url_raw( admin_url() ),
			'mcpUrl'       => esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) ),
			'wellKnownUrl' => esc_url_raw( rest_url( 'smart-mcp/v1/.well-known/mcp.json' ) ),
			'i18n'         => array(
				'keyExists'       => __( 'A MCP API key exists', 'smarto-smart-mcp' ),
				'clientExists'    => __( 'A client id exists', 'smarto-smart-mcp' ),
				'saving'          => __( 'Saving…', 'smarto-smart-mcp' ),
				'saved'           => __( 'Settings saved.', 'smarto-smart-mcp' ),
				'saveFailed'      => __( 'Save failed.', 'smarto-smart-mcp' ),
				'testing'         => __( 'Testing…', 'smarto-smart-mcp' ),
				'testOk'          => __( 'Connection successful.', 'smarto-smart-mcp' ),
				'testFailed'      => __( 'Connection failed.', 'smarto-smart-mcp' ),
				'fetchingModels'  => __( 'Fetching models…', 'smarto-smart-mcp' ),
				'generating'      => __( 'Generating…', 'smarto-smart-mcp' ),
				'copied'          => __( 'Copied!', 'smarto-smart-mcp' ),
				'keySaved'        => __( 'key saved', 'smarto-smart-mcp' ),
				'savedAccess'     => __( 'Access settings saved.', 'smarto-smart-mcp' ),
				'copy'            => __( 'Copy', 'smarto-smart-mcp' ),
				'manualConfig'    => __( 'Manual configuration', 'smarto-smart-mcp' ),
				'keyMissing'      => __( 'Generate an API key in step 1 to fill this snippet automatically.', 'smarto-smart-mcp' ),
				'addConnector'    => __( 'Add the connector to', 'smarto-smart-mcp' ),
				'oneClickInstall' => __( 'One-click install in', 'smarto-smart-mcp' ),
				'addConfig'       => __( 'Add this to your config', 'smarto-smart-mcp' ),
				'signIn'          => __( 'Sign in', 'smarto-smart-mcp' ),
				'signInNote'      => __( 'The next time your AI client connects, your browser opens so you can authorize it.', 'smarto-smart-mcp' ),
			),
		);
	}

	/**
	 * Enqueue the chat workspace assets.
	 *
	 * The chat UI is a readable, un-minified vanilla JS/CSS implementation
	 * (assets/admin/chat.js + chat.css) that talks to the same REST
	 * endpoints and consumes the same server-sent events as before.
	 */
	private function enqueue_assets(): void {
		// Use version from the main plugin file.
		wp_enqueue_style(
			'smart-mcp-chat',
			SMART_MCP_PLUGIN_URL . 'assets/admin/chat.css',
			array(),
			Assets::version( 'assets/admin/chat.css' )
		);

		wp_enqueue_script(
			'smart-mcp-chat',
			SMART_MCP_PLUGIN_URL . 'assets/admin/chat.js',
			array(),
			Assets::version( 'assets/admin/chat.js' ),
			true
		);

		wp_localize_script(
			'smart-mcp-chat',
			'smartMcp',
			array(
				'siteHosts'    => array_values( array_unique( array_filter( array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ), wp_parse_url( admin_url(), PHP_URL_HOST ) ) ) ) ),
				'restUrl'      => esc_url_raw( rest_url( 'smart-mcp/v1/' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'adminUrl'     => esc_url_raw( admin_url() ),
				'mcpUrl'       => esc_url_raw( rest_url( 'smart-mcp/v1/mcp' ) ),
				'wellKnownUrl' => esc_url_raw( rest_url( 'smart-mcp/v1/.well-known/mcp.json' ) ),
				'siteName'     => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'model'        => $this->chat_model(),
				'providersUrl' => esc_url_raw( Settings_Page::tab_url( 'providers' ) ),
				'providerOk'   => Dashboard_Data::provider_ready(),
				'i18n'         => array(
					'noProviderTitle'  => __( 'Add an AI provider first', 'smarto-smart-mcp' ),
					'noProviderText'   => __( 'The chat needs an AI provider and its API key. Add one on the AI Providers page, then come back here to chat.', 'smarto-smart-mcp' ),
					'noProviderButton' => __( 'Add a provider', 'smarto-smart-mcp' ),
					'noProviderInput'  => __( 'Add an AI provider to start chatting', 'smarto-smart-mcp' ),
					'noProviderNotice' => __( 'No AI provider is set up, so new messages cannot be sent. Your earlier chats can still be read.', 'smarto-smart-mcp' ),
				),
			)
		);
	}

	/**
	 * The model the chat uses, for the label under the message box.
	 */
	private function chat_model(): string {
		$settings = \SmartMCP\Settings\Settings::get_instance();
		$provider = sanitize_key( (string) $settings->get( 'provider', 'openai' ) );
		$model    = (string) $settings->get( $provider . '_model', '' );

		return '' !== $model ? $model : (string) $settings->get( 'default_model', '' );
	}
}
