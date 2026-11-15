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
	public const SLUG_CHAT      = 'smart-mcp';
	public const SLUG_CONNECT   = 'smart-mcp-connect';
	public const SLUG_PROVIDERS = 'smart-mcp-providers';
	public const SLUG_SETTINGS  = 'smart-mcp-settings';
	public const SLUG_CONTEXT   = 'smart-mcp-context';
	public const SLUG_ONBOARDING = 'smart-mcp-onboarding';

	/**
	 * Hook into admin_menu and admin_init.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_menu', array( $this, 'order_menu' ), 999 );
		add_action( 'admin_init', array( $this, 'register_telegram_hooks' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_to_onboarding' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_page_assets' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_onboarding_notice' ) );
		add_action( 'in_admin_header', array( $this, 'quiet_onboarding_notices' ) );
	}

	/**
	 * Keep Pro License (or Upgrade to Pro) and Settings at the end of the
	 * Smart MCP menu, after items that add-ons register later.
	 */
	public function order_menu(): void {
		global $submenu;
		if ( empty( $submenu[ self::SLUG_CHAT ] ) || ! is_array( $submenu[ self::SLUG_CHAT ] ) ) {
			return;
		}
		$last  = array( 'smartmcp-pro-license', Pro_Promo::PAGE_SLUG, self::SLUG_SETTINGS );
		$items = array();
		$tail  = array();
		foreach ( $submenu[ self::SLUG_CHAT ] as $item ) {
			$at = array_search( $item[2] ?? '', $last, true );
			if ( false === $at ) {
				$items[] = $item;
			} else {
				$tail[ $at ] = $item;
			}
		}
		ksort( $tail );
		$submenu[ self::SLUG_CHAT ] = array_merge( $items, array_values( $tail ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering our own submenu.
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
		if ( self::SLUG_ONBOARDING === $page ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}

	/**
	 * Redirect fresh installs to the onboarding wizard once.
	 */
	public function maybe_redirect_to_onboarding(): void {
		if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'smartmcp_onboarding_redirect' ) ) {
			return;
		}

		delete_transient( 'smartmcp_onboarding_redirect' );

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG_ONBOARDING === $page ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG_ONBOARDING ) );
		exit;
	}

	/**
	 * Show an onboarding prompt in the admin dashboard until setup is complete.
	 */
	public function maybe_show_onboarding_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( get_option( 'smartmcp_onboarding_completed', 0 ) ) {
			return;
		}

		$url = admin_url( 'admin.php?page=' . self::SLUG_ONBOARDING );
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
	 * Register the top-level menu and submenu pages.
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Smart MCP', 'smarto-smart-mcp' ),
			__( 'Smart MCP', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_CHAT,
			array( $this, 'render_workspace' ),
			'dashicons-format-chat',
			58
		);

		// Rename the auto-created first submenu entry to "Chat" (same slug
		// pattern as a top-level page with a self-named submenu).
		add_submenu_page(
			self::SLUG_CHAT,
			__( 'Chat', 'smarto-smart-mcp' ),
			__( 'Chat', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_CHAT,
			array( $this, 'render_workspace' )
		);

		add_submenu_page(
			self::SLUG_CHAT,
			__( 'Getting Started', 'smarto-smart-mcp' ),
			__( 'Getting Started', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_ONBOARDING,
			array( new Onboarding_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_CHAT,
			__( 'Connect', 'smarto-smart-mcp' ),
			__( 'Connect', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_CONNECT,
			array( new Connect_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_CHAT,
			__( 'AI Providers', 'smarto-smart-mcp' ),
			__( 'AI Providers', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_PROVIDERS,
			array( new Providers_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_CHAT,
			__( 'Settings', 'smarto-smart-mcp' ),
			__( 'Settings', 'smarto-smart-mcp' ) . self::pending_bubble(),
			'manage_options',
			self::SLUG_SETTINGS,
			array( new Settings_Page(), 'render_page' )
		);

		// Context sub-page.
		add_submenu_page(
			self::SLUG_CHAT,
			__( 'Context', 'smarto-smart-mcp' ),
			__( 'Context', 'smarto-smart-mcp' ),
			'manage_options',
			self::SLUG_CONTEXT,
			array( new Context_Page(), 'render_page' )
		);

		add_submenu_page(
			self::SLUG_CHAT,
			__( 'Audit Log', 'smarto-smart-mcp' ),
			__( 'Audit Log', 'smarto-smart-mcp' ),
			'manage_options',
			Audit_Log_Page::SLUG,
			array( new Audit_Log_Page(), 'render_page' )
		);

		// Telegram settings sub-page (unchanged).
		$telegram = new Telegram_Settings();
		add_submenu_page(
			self::SLUG_CHAT,
			__( 'Telegram Bot', 'smarto-smart-mcp' ),
			__( 'Telegram Bot', 'smarto-smart-mcp' ),
			'manage_options',
			'smart-mcp-telegram',
			array( $telegram, 'render_page' )
		);

		$this->reorder_submenus();
	}

	/**
	 * Reorder Smart MCP submenu items into the intended order.
	 */
	private function reorder_submenus(): void {
		global $submenu;

		$parent = self::SLUG_CHAT;
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}

		$order = array(
			self::SLUG_ONBOARDING,
			self::SLUG_CHAT,
			self::SLUG_CONNECT,
			self::SLUG_PROVIDERS,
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
	 * Enqueue page-specific assets for the new PHP subpages.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_page_assets( string $hook ): void {
		$pages = array(
			self::SLUG_CONNECT    => array( 'connect' ),
			self::SLUG_PROVIDERS  => array( 'providers', 'model-picker' ),
			self::SLUG_SETTINGS   => array( 'settings' ),
			self::SLUG_CONTEXT    => array( 'context' ),
			self::SLUG_ONBOARDING => array( 'onboarding', 'model-picker' ),
			'smart-mcp-telegram'  => array( 'telegram', 'model-picker' ),
		);

		// Resolve the current page from the query arg — more reliable than the
		// hook suffix across WP versions.
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Enqueue context page JS.
		if ( self::SLUG_CONTEXT === $current ) {
			wp_enqueue_script(
				'smartmcp-context',
				SMART_MCP_PLUGIN_URL . 'assets/admin/context.js',
				array(),
				SMART_MCP_VERSION,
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
			SMART_MCP_VERSION
		);

		if ( self::SLUG_CONNECT === $current ) {
			wp_enqueue_style(
				'smart-mcp-connect',
				SMART_MCP_PLUGIN_URL . 'assets/admin/connect.css',
				array(),
				SMART_MCP_VERSION
			);
		}

		if ( self::SLUG_ONBOARDING === $current ) {
			wp_enqueue_style(
				'smart-mcp-onboarding',
				SMART_MCP_PLUGIN_URL . 'assets/admin/onboarding.css',
				array(),
				SMART_MCP_VERSION
			);
		}

		if ( 'smart-mcp-telegram' === $current ) {
			wp_enqueue_style(
				'smart-mcp-telegram',
				SMART_MCP_PLUGIN_URL . 'assets/admin/telegram.css',
				array(),
				SMART_MCP_VERSION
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
				SMART_MCP_VERSION
			);
		}

		if ( self::SLUG_PROVIDERS === $current || self::SLUG_SETTINGS === $current ) {
			wp_enqueue_style(
				'smart-mcp-providers',
				SMART_MCP_PLUGIN_URL . 'assets/admin/providers.css',
				array( 'smart-mcp-design-system' ),
				SMART_MCP_VERSION
			);
		}

		foreach ( $pages[ $current ] as $script ) {
			wp_enqueue_script(
				'smart-mcp-' . $script,
				SMART_MCP_PLUGIN_URL . 'assets/admin/' . $script . '.js',
				array(),
				SMART_MCP_VERSION,
				true
			);
		}

		wp_localize_script(
			'smart-mcp-' . $pages[ $current ][0],
			'smartMcpAdmin',
			$this->connect_localization()
		);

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
			SMART_MCP_VERSION
		);

		wp_enqueue_style(
			'smart-mcp-connect',
			SMART_MCP_PLUGIN_URL . 'assets/admin/connect.css',
			array(),
			SMART_MCP_VERSION
		);

		wp_enqueue_script(
			'smart-mcp-connect',
			SMART_MCP_PLUGIN_URL . 'assets/admin/connect.js',
			array(),
			SMART_MCP_VERSION,
			true
		);

		wp_localize_script( 'smart-mcp-connect', 'smartMcpAdmin', $this->connect_localization() );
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
		$version = SMART_MCP_VERSION;

		wp_enqueue_style(
			'smart-mcp-chat',
			SMART_MCP_PLUGIN_URL . 'assets/admin/chat.css',
			array(),
			$version
		);

		wp_enqueue_script(
			'smart-mcp-chat',
			SMART_MCP_PLUGIN_URL . 'assets/admin/chat.js',
			array(),
			$version,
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
				'providersUrl' => esc_url_raw( admin_url( 'admin.php?page=' . self::SLUG_PROVIDERS ) ),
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
