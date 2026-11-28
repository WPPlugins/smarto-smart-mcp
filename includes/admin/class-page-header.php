<?php
/**
 * Global header for Smart MCP admin screens.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One header on every Smart MCP screen: brand bar, the screen's title and
 * description, and live status. Extensions add their screens with the
 * smartmcp_admin_header_pages filter.
 */
final class Page_Header {

	/**
	 * Hook the header and its styles.
	 */
	public static function register(): void {
		add_action( 'in_admin_header', array( self::class, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Screens that get the header: page slug => title, description, icon.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function pages(): array {
		$pages = array(
			Smart_MCP_Admin::SLUG_DASHBOARD  => array(
				'title'       => __( 'Dashboard', 'smarto-smart-mcp' ),
				'description' => __( 'Your connections, what the AI did lately, and anything that needs you.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-dashboard',
			),
			Smart_MCP_Admin::SLUG_SETUP      => array(
				'title'       => __( 'Set up', 'smarto-smart-mcp' ),
				'description' => __( 'Set up Smart MCP in a few minutes. Each step is saved as you go, and you can change everything later.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-flag',
			),
			Smart_MCP_Admin::SLUG_CHAT       => array(
				'title'       => __( 'Chat', 'smarto-smart-mcp' ),
				'description' => __( 'Ask your site anything. The AI can read, write and manage your content with your approval.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-format-chat',
			),
			Smart_MCP_Admin::SLUG_CONNECT    => array(
				'title'       => __( 'Connections', 'smarto-smart-mcp' ),
				'description' => __( 'Connect Claude, ChatGPT, Cursor and other AI apps in about two minutes, then choose what each connection can do.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-admin-links',
			),
			Smart_MCP_Admin::SLUG_TOOLS      => array(
				'title'       => __( 'Tools', 'smarto-smart-mcp' ),
				'description' => __( 'Choose which tools the AI can use and which ones ask you first, for AI apps, the Chat page and Telegram.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-admin-tools',
			),
			Smart_MCP_Admin::SLUG_PROVIDERS  => array(
				'title'       => __( 'AI Providers', 'smarto-smart-mcp' ),
				'description' => __( 'Choose the AI that powers the Chat page and your Telegram bot, and manage your API keys.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-cloud',
			),
			Smart_MCP_Admin::SLUG_CONTEXT    => array(
				'title'       => __( 'Context', 'smarto-smart-mcp' ),
				'description' => __( 'Review the system context agents receive, then add site-specific instructions that apply in every conversation.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-media-text',
			),
			'smart-mcp-telegram'             => array(
				'title'       => __( 'Telegram Bot', 'smarto-smart-mcp' ),
				'description' => __( 'Chat with your site from Telegram. Only the chat you link can use the bot.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-smartphone',
			),
			Audit_Log_Page::SLUG             => array(
				'title'       => __( 'Audit Log', 'smarto-smart-mcp' ),
				'description' => __( 'Every chat message and tool call made through Smart MCP, from the chat, AI apps and Telegram, with its result.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-list-view',
			),
			Smart_MCP_Admin::SLUG_SETTINGS   => array(
				'title'       => __( 'Settings', 'smarto-smart-mcp' ),
				'description' => __( 'Approvals, AI providers, content rules, context and your Telegram bot, all in one place.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-admin-generic',
			),
			Pro_Promo::PAGE_SLUG             => array(
				'title'       => __( 'Smart MCP Pro', 'smarto-smart-mcp' ),
				'description' => __( 'An add-on that lets the AI help run and maintain the whole site.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-star-filled',
			),
		);

		/**
		 * Filters the Smart MCP screens that show the global header.
		 *
		 * @param array<string, array<string, string>> $pages Page slug => title, description, icon.
		 */
		return (array) apply_filters( 'smartmcp_admin_header_pages', $pages );
	}

	/**
	 * Main tabs of the Smart MCP screens.
	 *
	 * @return array<string, string> Page slug => label.
	 */
	public static function tabs(): array {
		$tabs = array(
			Smart_MCP_Admin::SLUG_DASHBOARD => __( 'Dashboard', 'smarto-smart-mcp' ),
			Smart_MCP_Admin::SLUG_CHAT      => __( 'Chat', 'smarto-smart-mcp' ),
			Smart_MCP_Admin::SLUG_CONNECT   => __( 'Connections', 'smarto-smart-mcp' ),
			Smart_MCP_Admin::SLUG_TOOLS     => __( 'Tools', 'smarto-smart-mcp' ),
			Smart_MCP_Admin::SLUG_SETTINGS  => __( 'Settings', 'smarto-smart-mcp' ),
			Audit_Log_Page::SLUG            => __( 'Audit Log', 'smarto-smart-mcp' ),
		);

		/**
		 * Filters the main tabs shown on every Smart MCP screen.
		 *
		 * @param array<string, string> $tabs Page slug => label.
		 */
		return (array) apply_filters( 'smartmcp_admin_tabs', $tabs );
	}

	/**
	 * Which tab a page belongs to. Pages folded into Settings later already point there.
	 *
	 * @param string $slug Page slug.
	 */
	private static function tab_of( string $slug ): string {
		$settings = array( Smart_MCP_Admin::SLUG_PROVIDERS, Smart_MCP_Admin::SLUG_CONTEXT, 'smart-mcp-telegram' );
		return in_array( $slug, $settings, true ) ? Smart_MCP_Admin::SLUG_SETTINGS : $slug;
	}

	/**
	 * Current Smart MCP page slug, or ''.
	 */
	public static function current(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		return isset( self::pages()[ $page ] ) ? $page : '';
	}

	/**
	 * Styles on Smart MCP screens.
	 */
	public static function enqueue(): void {
		if ( '' === self::current() ) {
			return;
		}
		wp_enqueue_style( 'smart-mcp-design-system', SMART_MCP_PLUGIN_URL . 'assets/admin/design-system.css', array(), Assets::version( 'assets/admin/design-system.css' ) );
		wp_enqueue_style( 'smart-mcp-page-header', SMART_MCP_PLUGIN_URL . 'assets/admin/page-header.css', array( 'dashicons' ), Assets::version( 'assets/admin/page-header.css' ) );
	}

	/**
	 * Print the header.
	 */
	public static function render(): void {
		$slug = self::current();
		if ( '' === $slug || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = self::pages()[ $slug ];
		$icon = sanitize_html_class( (string) ( $page['icon'] ?? 'dashicons-admin-generic' ) );

		/**
		 * Filters the action links shown on the right of the header.
		 *
		 * @param array<int, array{label: string, url: string}> $actions Actions.
		 * @param string                                          $slug    Page slug.
		 */
		$actions = (array) apply_filters( 'smartmcp_admin_header_actions', array(), $slug );
		?>
		<div class="smcp-gh" role="banner">
			<div class="smcp-gh-bar">
				<div class="smcp-gh-brand">
					<span class="smcp-gh-mark" aria-hidden="true"><?php echo Connect\App_Logos::svg( 'smart-mcp' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by App_Logos::svg(). ?></span>
					<span class="smcp-gh-name"><?php esc_html_e( 'Smart MCP', 'smarto-smart-mcp' ); ?></span>
					<span class="smcp-gh-version">v<?php echo esc_html( SMART_MCP_VERSION ); ?></span>
					<?php if ( Pro_Promo::is_pro_active() ) : ?>
						<span class="smcp-gh-pro"><?php esc_html_e( 'Pro', 'smarto-smart-mcp' ); ?></span>
					<?php endif; ?>
				</div>
				<nav class="smcp-gh-links" aria-label="<?php esc_attr_e( 'Smart MCP help', 'smarto-smart-mcp' ); ?>">
					<a href="https://wpsmarto.com/smart-mcp/docs" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'smarto-smart-mcp' ); ?></a>
					<a href="https://wpsmarto.com/contact" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'smarto-smart-mcp' ); ?></a>
					<a href="<?php echo esc_url( Pro_Promo::IDEAS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Request a feature', 'smarto-smart-mcp' ); ?></a>
				</nav>
			</div>
			<nav class="smcp-gh-tabs" aria-label="<?php esc_attr_e( 'Smart MCP sections', 'smarto-smart-mcp' ); ?>">
				<?php $active = self::tab_of( $slug ); ?>
				<?php foreach ( self::tabs() as $tab_slug => $label ) : ?>
					<a class="smcp-gh-tab<?php echo $tab_slug === $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $tab_slug ) ); ?>"<?php echo $tab_slug === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="smcp-gh-main">
				<div class="smcp-gh-title">
					<span class="smcp-gh-icon dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
					<div>
						<h1><?php echo esc_html( (string) $page['title'] ); ?></h1>
						<?php if ( ! empty( $page['description'] ) ) : ?>
							<p><?php echo esc_html( (string) $page['description'] ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<div class="smcp-gh-side">
					<?php foreach ( self::status() as $pill ) : ?>
						<a class="smcp-gh-pill is-<?php echo esc_attr( $pill['tone'] ); ?>"<?php echo isset( $pill['key'] ) ? ' data-smcp-pill="' . esc_attr( $pill['key'] ) . '"' : ''; ?> href="<?php echo esc_url( $pill['url'] ); ?>">
							<span class="smcp-gh-dot" aria-hidden="true"></span><?php echo esc_html( $pill['label'] ); ?>
						</a>
					<?php endforeach; ?>
					<?php foreach ( $actions as $action ) : ?>
						<?php if ( ! empty( $action['label'] ) && ! empty( $action['url'] ) ) : ?>
							<a class="smcp-gh-action" href="<?php echo esc_url( (string) $action['url'] ); ?>"><?php echo esc_html( (string) $action['label'] ); ?></a>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Live status pills: approvals, connected apps and AI provider.
	 *
	 * @return array<int, array{label: string, tone: string, url: string, key?: string}>
	 */
	private static function status(): array {
		$data  = Dashboard_Data::get();
		$apps  = count( $data['apps'] );
		$pills = array();

		if ( $data['pending'] > 0 ) {
			$pills[] = array(
				/* translators: %s: number of actions. */
				'label' => sprintf( _n( '%s approval waiting', '%s approvals waiting', $data['pending'], 'smarto-smart-mcp' ), number_format_i18n( $data['pending'] ) ),
				'tone'  => 'warn',
				'url'   => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_SETTINGS . '#smcp-approvals' ),
			);
		}

		if ( ! $data['mcp_on'] ) {
			$access = array(
				'label' => __( 'AI access paused', 'smarto-smart-mcp' ),
				'tone'  => 'off',
				'url'   => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_DASHBOARD ),
			);
		} elseif ( empty( $data['external_on'] ) ) {
			$access = array(
				'label' => __( 'Access for AI apps is off', 'smarto-smart-mcp' ),
				'tone'  => 'warn',
				'url'   => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT ),
			);
		} else {
			$access = array(
				/* translators: %s: number of connected AI apps. */
				'label' => $apps > 0 ? sprintf( _n( '%s app connected', '%s apps connected', $apps, 'smarto-smart-mcp' ), number_format_i18n( $apps ) ) : __( 'No app connected', 'smarto-smart-mcp' ),
				'tone'  => $apps > 0 ? 'ok' : 'warn',
				'url'   => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT ),
			);
		}
		$access['key'] = 'access';
		$pills[]       = $access;

		$pills[] = array(
			/* translators: %s: AI provider name. */
			'label' => $data['provider']['ready'] ? sprintf( __( 'AI: %s', 'smarto-smart-mcp' ), $data['provider']['label'] ) : __( 'No AI provider', 'smarto-smart-mcp' ),
			'tone'  => $data['provider']['ready'] ? 'ok' : 'warn',
			'url'   => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_PROVIDERS ),
		);

		return $pills;
	}
}
