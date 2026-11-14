<?php
/**
 * Global header for Smart MCP admin screens.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

use SmartMCP\Ai\Provider_Factory;
use SmartMCP\Settings\Api_Key_Manager;
use SmartMCP\Settings\Settings;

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
			Smart_MCP_Admin::SLUG_ONBOARDING => array(
				'title'       => __( 'Getting Started', 'smarto-smart-mcp' ),
				'description' => __( 'Set up Smart MCP in a few minutes. Each step is saved as you go, and you can change everything later.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-flag',
			),
			Smart_MCP_Admin::SLUG_CHAT       => array(
				'title'       => __( 'Chat', 'smarto-smart-mcp' ),
				'description' => __( 'Ask your site anything. The AI can read, write and manage your content with your approval.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-format-chat',
			),
			Smart_MCP_Admin::SLUG_CONNECT    => array(
				'title'       => __( 'Connect AI Apps', 'smarto-smart-mcp' ),
				'description' => __( 'Use Smart MCP from Claude, ChatGPT, Cursor and other AI apps. Pick your app and follow the steps; it takes about two minutes.', 'smarto-smart-mcp' ),
				'icon'        => 'dashicons-admin-links',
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
				'description' => __( 'Decide what the AI may do without asking, and approve actions that are waiting.', 'smarto-smart-mcp' ),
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
		wp_enqueue_style( 'smart-mcp-design-system', SMART_MCP_PLUGIN_URL . 'assets/admin/design-system.css', array(), SMART_MCP_VERSION );
		wp_enqueue_style( 'smart-mcp-page-header', SMART_MCP_PLUGIN_URL . 'assets/admin/page-header.css', array( 'dashicons' ), SMART_MCP_VERSION );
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
					<span class="smcp-gh-mark" aria-hidden="true">SM</span>
					<span class="smcp-gh-name"><?php esc_html_e( 'Smart MCP', 'smarto-smart-mcp' ); ?></span>
					<span class="smcp-gh-version">v<?php echo esc_html( SMART_MCP_VERSION ); ?></span>
					<?php if ( Pro_Promo::is_pro_active() ) : ?>
						<span class="smcp-gh-pro"><?php esc_html_e( 'Pro', 'smarto-smart-mcp' ); ?></span>
					<?php endif; ?>
				</div>
				<nav class="smcp-gh-links" aria-label="<?php esc_attr_e( 'Smart MCP help', 'smarto-smart-mcp' ); ?>">
					<a href="https://wpsmarto.com/smart-mcp/docs" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'smarto-smart-mcp' ); ?></a>
					<a href="https://wpsmarto.com/contact" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'smarto-smart-mcp' ); ?></a>
				</nav>
			</div>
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
						<a class="smcp-gh-pill is-<?php echo esc_attr( $pill['tone'] ); ?>" href="<?php echo esc_url( $pill['url'] ); ?>">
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
	 * Live status pills: AI provider and MCP server.
	 *
	 * @return array<int, array{label: string, tone: string, url: string}>
	 */
	private static function status(): array {
		$settings  = Settings::get_instance();
		$provider  = (string) $settings->get( 'provider', '' );
		$labels    = Provider_Factory::available_providers();
		$keyless   = in_array( $provider, array( 'ollama', 'custom' ), true );
		$ready     = '' !== $provider && ( $keyless || Api_Key_Manager::get_instance()->has_key( $provider ) );
		$mcp_on    = 1 === (int) $settings->get( 'mcp_enabled', 1 );
		$providers = admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_PROVIDERS );

		return array(
			array(
				/* translators: %s: AI provider name. */
				'label' => $ready ? sprintf( __( 'AI: %s', 'smarto-smart-mcp' ), $labels[ $provider ] ?? $provider ) : __( 'No AI provider', 'smarto-smart-mcp' ),
				'tone'  => $ready ? 'ok' : 'warn',
				'url'   => $providers,
			),
			array(
				'label' => $mcp_on ? __( 'MCP server on', 'smarto-smart-mcp' ) : __( 'MCP server off', 'smarto-smart-mcp' ),
				'tone'  => $mcp_on ? 'ok' : 'off',
				'url'   => admin_url( 'admin.php?page=' . Smart_MCP_Admin::SLUG_CONNECT ),
			),
		);
	}
}
