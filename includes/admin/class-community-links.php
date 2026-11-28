<?php
/**
 * WP Smarto community links in the admin footer of this plugin's screens.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the WP Smarto Facebook support group and page in the footer bar of
 * this plugin's admin screens. Free and Pro both add it; it shows once.
 */
final class Community_Links {

	/**
	 * The official WP Smarto support group.
	 */
	const GROUP_URL = 'https://www.facebook.com/groups/wpsmarto';

	/**
	 * The official WP Smarto page.
	 */
	const PAGE_URL = 'https://www.facebook.com/WPSmarto';

	/**
	 * Admin page slugs (or slug prefixes) this plugin owns.
	 *
	 * @var string[]
	 */
	const PAGES = array( 'smart-mcp', 'smartmcp-pro-license' );

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ), 20 );
	}

	/**
	 * Replaces the footer text on this plugin's screens.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public static function footer_text( $text ) {
		if ( ! self::is_own_screen() || false !== strpos( (string) $text, self::GROUP_URL ) ) {
			return $text;
		}

		return sprintf(
			'<span class="wpsmarto-community-links">%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a> | <a href="%4$s" target="_blank" rel="noopener noreferrer">%5$s</a></span>',
			esc_html__( 'Questions or ideas?', 'smarto-smart-mcp' ),
			esc_url( self::GROUP_URL ),
			esc_html__( 'Join the WP Smarto support group on Facebook', 'smarto-smart-mcp' ),
			esc_url( self::PAGE_URL ),
			esc_html__( 'Follow WP Smarto on Facebook', 'smarto-smart-mcp' )
		);
	}

	/**
	 * Whether the current admin page belongs to this plugin.
	 *
	 * @return bool
	 */
	private static function is_own_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which admin page is open.
		if ( '' === $page ) {
			return false;
		}
		foreach ( self::PAGES as $prefix ) {
			if ( 0 === strpos( $page, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}
