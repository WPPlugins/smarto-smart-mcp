<?php
/**
 * Shared admin page helpers.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin;

/**
 * Shared markup helpers for the PHP-rendered Smart MCP admin pages.
 */
class Page_Helpers {

	/**
	 * Render the standard page header (title + description).
	 *
	 * @param string $title       Page title.
	 * @param string $description Optional description paragraph.
	 */
	public static function render_header( string $title, string $description = '' ): void {
		echo '<div class="wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		echo '<hr class="wp-header-end">';
		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
	}

	/**
	 * Render the black brand band at the top of the page.
	 *
	 * @param string $tagline Optional tagline shown beside the wordmark.
	 */
	public static function render_brand_band( string $tagline = '' ): void {
		echo '<div class="smartmcp-brand-band"><div class="smartmcp-brand-band-inner">';
		echo '<span class="smartmcp-brand-mark">SM</span>';
		echo '<span class="smartmcp-brand-name">' . esc_html__( 'Smart MCP', 'smarto-smart-mcp' ) . '</span>';
		if ( '' !== $tagline ) {
			echo '<span class="smartmcp-brand-tagline">' . esc_html( $tagline ) . '</span>';
		}
		echo '</div></div>';
	}

	/**
	 * Render a numbered step heading with the black circular badge.
	 *
	 * @param int    $number Step number.
	 * @param string $title  Step title.
	 */
	public static function render_step_heading( int $number, string $title ): void {
		echo wp_kses_post( self::step_heading_html( $number, $title ) );
	}

	/**
	 * Build a numbered step heading (returns HTML for concatenation).
	 *
	 * @param int    $number Step number.
	 * @param string $title  Step title.
	 * @return string HTML.
	 */
	public static function step_heading_html( int $number, string $title ): string {
		return '<h2 class="smartmcp-step-heading"><span class="smartmcp-step-badge">' . esc_html( (string) $number ) . '</span>' . esc_html( $title ) . '</h2>';
	}

	/**
	 * Render a small recommendation badge.
	 *
	 * @param string $text Text.
	 * @param string $tone green | amber.
	 */
	public static function render_badge( string $text, string $tone = 'green' ): void {
		echo wp_kses_post( self::badge_html( $text, $tone ) );
	}

	/**
	 * Build a recommendation badge (returns HTML for concatenation).
	 *
	 * @param string $text Text.
	 * @param string $tone green | amber.
	 * @return string HTML.
	 */
	public static function badge_html( string $text, string $tone = 'green' ): string {
		$class = 'amber' === $tone ? 'smartmcp-badge amber' : 'smartmcp-badge';
		return '<span class="' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Render a dismissible-style admin notice.
	 *
	 * @param string $message Notice text.
	 * @param string $type    success | warning | error | info.
	 */
	public static function render_notice( string $message, string $type = 'success' ): void {
		$allowed = array( 'success', 'warning', 'error', 'info' );
		$type    = in_array( $type, $allowed, true ) ? $type : 'info';
		echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Render an inline card section.
	 *
	 * @param string $title   Section title (or '' for none).
	 * @param string $content HTML content.
	 */
	public static function render_section( string $title, string $content ): void {
		echo '<div class="smartmcp-card">';
		if ( '' !== $title ) {
			echo '<h2>' . esc_html( $title ) . '</h2>';
		}
		echo wp_kses_post( $content );
		echo '</div>';
	}

	/**
	 * Render a copy-to-clipboard button + the shared clipboard JS once per page.
	 *
	 * @param string $target_id Element id whose textContent is copied.
	 */
	public static function render_copy_button( string $target_id ): void {
		echo '<button type="button" class="button smartmcp-copy-btn" data-copy-target="' . esc_attr( $target_id ) . '">' . esc_html__( 'Copy', 'smarto-smart-mcp' ) . '</button>';
	}

	/**
	 * Build a copy button (returned as a string, usable inside concatenation).
	 *
	 * @param string $target_id Element id whose textContent is copied.
	 * @return string HTML.
	 */
	public static function copy_button_html( string $target_id ): string {
		return '<button type="button" class="button smartmcp-copy-btn" data-copy-target="' . esc_attr( $target_id ) . '">' . esc_html__( 'Copy', 'smarto-smart-mcp' ) . '</button>';
	}

	/**
	 * Output the shared clipboard script (safe to call multiple times; guarded
	 * by a flag so it only prints once per request).
	 */
	public static function print_clipboard_script(): void {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;

		// Register a lightweight handle and attach the clipboard JS as inline
		// script so it is enqueued through the WordPress API rather than echoed.
		wp_register_script( 'smart-mcp-clipboard', '', array(), SMART_MCP_VERSION, true );
		wp_enqueue_script( 'smart-mcp-clipboard' );

		wp_add_inline_script(
			'smart-mcp-clipboard',
			'(function () {
				function copyText( text ) {
					if ( navigator.clipboard && navigator.clipboard.writeText ) {
						return navigator.clipboard.writeText( text );
					}
					return new Promise( function ( resolve, reject ) {
						var ta = document.createElement( "textarea" );
						ta.value = text;
						ta.setAttribute( "readonly", "" );
						ta.style.position = "fixed";
						ta.style.top = "-9999px";
						document.body.appendChild( ta );
						ta.select();
						var ok = false;
						try { ok = document.execCommand( "copy" ); } catch ( e ) { ok = false; }
						document.body.removeChild( ta );
						ok ? resolve() : reject( new Error( "copy rejected" ) );
					} );
				}
				document.addEventListener( "click", function ( ev ) {
					var btn = ev.target.closest( ".smartmcp-copy-btn" );
					if ( ! btn ) { return; }
					var el = document.getElementById( btn.getAttribute( "data-copy-target" ) );
					if ( ! el ) { return; }
					var text = el.dataset.copyValue !== undefined ? el.dataset.copyValue : el.textContent;
					// Buttons with an icon keep it; only their label changes.
					var label = btn.querySelector( ".smartmcp-copy-label" ) || btn;
					var orig = label.textContent;
					copyText( text ).then( function () {
						label.textContent = ' . wp_json_encode( __( 'Copied!', 'smarto-smart-mcp' ) ) . ';
						btn.classList.add( "is-copied" );
						setTimeout( function () { label.textContent = orig; btn.classList.remove( "is-copied" ); }, 1800 );
					} ).catch( function () {
						label.textContent = ' . wp_json_encode( __( 'Copy failed', 'smarto-smart-mcp' ) ) . ';
						setTimeout( function () { label.textContent = orig; }, 1800 );
					} );
				} );
			})();'
		);
	}
}
