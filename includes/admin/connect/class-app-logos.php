<?php
/**
 * Logos of the AI apps on the Connections screens.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Admin\Connect;

/**
 * One place for every app logo, used by Connect an app, Connected apps and the
 * Edit access panel. Apps without a logo here show their initials. It also
 * holds the Smart MCP mark used in the menu, the page header and the sign-in
 * pages.
 */
class App_Logos {

	/**
	 * Marks by name. Several apps can share one mark (see APPS).
	 */
	private const MARKS = array(
		// Smart MCP itself: the MCP badge.
		'smart-mcp'       => '<svg viewBox="0 0 56 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><rect x="1" y="4" width="54" height="27" rx="7" fill="#6fa30a"/><rect x="1" y="1" width="54" height="27" rx="7" fill="#9be10f"/><path fill="none" stroke="#0a2c7a" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" d="M8.5 20.5V8.5L13.5 15L18.5 8.5V20.5M34.2 10.3A6 6 0 1 0 34.2 18.7M39.5 20.5V8.5H44A3.4 3.4 0 0 1 44 15.3H39.5"/></svg>',
		// Claude (Claude Desktop, Claude.ai, Claude Code).
		'claude'          => '<svg viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path fill="#D97757" d="M6.2 21.024L12.416 17.536L12.52 17.232L12.416 17.064H12.112L11.072 17L7.52 16.904L4.44 16.776L1.456 16.616L0.704 16.456L0 15.528L0.072 15.064L0.704 14.64L1.608 14.72L3.608 14.856L6.608 15.064L8.784 15.192L12.008 15.528H12.52L12.592 15.32L12.416 15.192L12.28 15.064L9.176 12.96L5.816 10.736L4.056 9.456L3.104 8.808L2.624 8.2L2.416 6.872L3.28 5.92L4.44 6L4.736 6.08L5.912 6.984L8.424 8.928L11.704 11.344L12.184 11.744L12.376 11.608L12.4 11.512L12.184 11.152L10.4 7.928L8.496 4.648L7.648 3.288L7.424 2.472C7.344 2.136 7.288 1.856 7.288 1.512L8.272 0.176L8.816 0L10.128 0.176L10.68 0.656L11.496 2.52L12.816 5.456L14.864 9.448L15.464 10.632L15.784 11.728L15.904 12.064H16.112V11.872L16.28 9.624L16.592 6.864L16.896 3.312L17 2.312L17.496 1.112L18.48 0.464L19.248 0.832L19.88 1.736L19.792 2.32L19.416 4.76L18.68 8.584L18.2 11.144H18.48L18.8 10.824L20.096 9.104L22.272 6.384L23.232 5.304L24.352 4.112L25.072 3.544H26.432L27.432 5.032L26.984 6.568L25.584 8.344L24.424 9.848L22.76 12.088L21.72 13.88L21.816 14.024L22.064 14L25.824 13.2L27.856 12.832L30.28 12.416L31.376 12.928L31.496 13.448L31.064 14.512L28.472 15.152L25.432 15.76L20.904 16.832L20.848 16.872L20.912 16.952L22.952 17.144L23.824 17.192H25.96L29.936 17.488L30.976 18.176L31.6 19.016L31.496 19.656L29.896 20.472L27.736 19.96L22.696 18.76L20.968 18.328H20.728V18.472L22.168 19.88L24.808 22.264L28.112 25.336L28.28 26.096L27.856 26.696L27.408 26.632L24.504 24.448L23.384 23.464L20.848 21.328H20.68V21.552L21.264 22.408L24.352 27.048L24.512 28.472L24.288 28.936L23.488 29.216L22.608 29.056L20.8 26.52L18.936 23.664L17.432 21.104L17.248 21.208L16.36 30.768L15.944 31.256L14.984 31.624L14.184 31.016L13.76 30.032L14.184 28.088L14.696 25.552L15.112 23.536L15.488 21.032L15.712 20.2L15.696 20.144L15.512 20.168L13.624 22.76L10.752 26.64L8.48 29.072L7.936 29.288L6.992 28.8L7.08 27.928L7.608 27.152L10.752 23.152L12.648 20.672L13.872 19.24L13.864 19.032H13.792L5.44 24.456L3.952 24.648L3.312 24.048L3.392 23.064L3.696 22.744L6.208 21.016L6.2 21.024Z"/></svg>',
		// OpenAI (ChatGPT and the Codex app).
		'openai'          => '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path fill="currentColor" d="M22.2819 9.8211a5.9847 5.9847 0 0 0-.5157-4.9108 6.0462 6.0462 0 0 0-6.5098-2.9A6.0651 6.0651 0 0 0 4.9807 4.1818a5.9847 5.9847 0 0 0-3.9977 2.9 6.0462 6.0462 0 0 0 .7427 7.0966 5.98 5.98 0 0 0 .511 4.9107 6.051 6.051 0 0 0 6.5146 2.9001A5.9847 5.9847 0 0 0 13.2599 24a6.0557 6.0557 0 0 0 5.7718-4.2058 5.9894 5.9894 0 0 0 3.9977-2.9001 6.0557 6.0557 0 0 0-.7475-7.0729zm-9.022 12.6081a4.4755 4.4755 0 0 1-2.8764-1.0408l.1419-.0804 4.7783-2.7582a.7948.7948 0 0 0 .3927-.6813v-6.7369l2.02 1.1686a.071.071 0 0 1 .038.052v5.5826a4.504 4.504 0 0 1-4.4945 4.4944zm-9.6607-4.1254a4.4708 4.4708 0 0 1-.5346-3.0137l.142.0852 4.783 2.7582a.7712.7712 0 0 0 .7806 0l5.8428-3.3685v2.3324a.0804.0804 0 0 1-.0332.0615L9.74 19.9502a4.4992 4.4992 0 0 1-6.1408-1.6464zM2.3408 7.8956a4.485 4.485 0 0 1 2.3655-1.9728V11.6a.7664.7664 0 0 0 .3879.6765l5.8144 3.3543-2.0201 1.1685a.0757.0757 0 0 1-.071 0l-4.8303-2.7865A4.504 4.504 0 0 1 2.3408 7.872zm16.5963 3.8558L13.1038 8.364l2.0201-1.1685a.0757.0757 0 0 1 .071 0l4.8303 2.7913a4.4944 4.4944 0 0 1-.6765 8.1042v-5.6772a.79.79 0 0 0-.4043-.6813zm2.0107-3.0231l-.142-.0852-4.7735-2.7818a.7759.7759 0 0 0-.7854 0L9.409 9.2297V6.8974a.0662.0662 0 0 1 .0284-.0615l4.8303-2.7866a4.4992 4.4992 0 0 1 6.6802 4.66zM8.3065 12.863l-2.02-1.1638a.0804.0804 0 0 1-.038-.0567V6.0742a4.4992 4.4992 0 0 1 7.3757-3.4537l-.142.0805L8.704 5.459a.7948.7948 0 0 0-.3927.6813zm1.0976-2.3654l2.602-1.4998 2.6069 1.4998v2.9994l-2.5974 1.4997-2.6067-1.4997Z"/></svg>',
		// Smart MCP Hub: three stacked sites.
		'smart-mcp-hub'   => '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path fill="#6fa30a" stroke="#6fa30a" stroke-width="1.4" stroke-linejoin="round" d="M3 16.5L12 21L21 16.5V18.1L12 22.6L3 18.1Z"/><path fill="#9be10f" stroke="#9be10f" stroke-width="1.4" stroke-linejoin="round" d="M12 12L21 16.5L12 21L3 16.5Z"/><path fill="#b9c8ea" stroke="#b9c8ea" stroke-width="1.4" stroke-linejoin="round" d="M3 11.5L12 16L21 11.5V13.1L12 17.6L3 13.1Z"/><path fill="#e6edfc" stroke="#e6edfc" stroke-width="1.4" stroke-linejoin="round" d="M12 7L21 11.5L12 16L3 11.5Z"/><path fill="#0a3fb8" stroke="#0a3fb8" stroke-width="1.4" stroke-linejoin="round" d="M3 6.5L12 11L21 6.5V8.1L12 12.6L3 8.1Z"/><path fill="#0b5cf2" stroke="#0b5cf2" stroke-width="1.4" stroke-linejoin="round" d="M12 2L21 6.5L12 11L3 6.5Z"/></svg>',
		'cursor'          => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 292"><path fill="#26251e" d="M250.894 69.075 134.06 1.622a12.14 12.14 0 0 0-12.133 0L5.101 69.075A10.2 10.2 0 0 0 0 77.911v136.02a10.21 10.21 0 0 0 5.1 8.835l116.834 67.453a12.14 12.14 0 0 0 12.132 0L250.9 222.766a10.2 10.2 0 0 0 5.1-8.836V77.911a10.21 10.21 0 0 0-5.1-8.836zm-7.34 14.288L130.77 278.712c-.763 1.316-2.775.778-2.775-.746V150.053a7.17 7.17 0 0 0-3.582-6.203L13.64 79.897c-1.317-.763-.779-2.776.746-2.776h225.57c3.203 0 5.205 3.472 3.603 6.248h-.005z"/></svg>',
		'codex-cli'       => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#111827"><path d="M32 8c-13.3 0-24 10.7-24 24s10.7 24 24 24c5.2 0 10-1.7 13.9-4.5l-5.7-5.7A16 16 0 1 1 48 32h8C56 18.7 45.3 8 32 8Z" fill="none" stroke="currentColor" stroke-width="5"/><path d="m27 24 10 8-10 8M40 42h9" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		'vscode'          => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#007ACC"><path d="M44 7 20 27 9 18 4 22v20l5 4 11-9 24 20 12-5V12L44 7ZM44 18v28L27 32l17-14ZM9 27l7 5-7 5V27Z" fill="currentColor"/></svg>',
		'github-copilot'  => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#171717"><path d="M19 20c-7 0-11 5-11 12v10c0 5 4 8 9 8h6l5-6h8l5 6h6c5 0 9-3 9-8V32c0-7-4-12-11-12-4 0-7 2-9 5-2-3-5-5-9-5Z" fill="currentColor"/><path d="M20 34h5m14 0h5" stroke="white" stroke-width="4" stroke-linecap="round"/><path d="M26 45c4 3 8 3 12 0" fill="none" stroke="white" stroke-width="3" stroke-linecap="round"/></svg>',
		'antigravity'     => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#6D5DFB"><circle cx="32" cy="32" r="21" fill="none" stroke="currentColor" stroke-width="5"/><ellipse cx="32" cy="32" rx="11" ry="23" fill="none" stroke="currentColor" stroke-width="4" transform="rotate(45 32 32)"/><circle cx="32" cy="32" r="5" fill="currentColor"/></svg>',
		'antigravity-cli' => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#3867FF"><path d="M32 7 55 20v24L32 57 9 44V20L32 7Z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/><path d="m23 25 9 7-9 7m13 0h8" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		'windsurf'        => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#06A6D6"><path d="M7 39c10-1 12-17 22-17 7 0 8 9 14 9 4 0 7-3 14-10-3 13-9 21-17 21-9 0-10-9-16-9-5 0-8 5-17 6Z" fill="currentColor"/><path d="M10 49c9-1 13-8 19-8 6 0 8 5 14 5 4 0 7-2 11-6" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg>',
		'cline'           => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#12A879"><rect x="10" y="10" width="44" height="44" rx="13" fill="currentColor"/><path d="M21 28c0-5 4-8 11-8s11 3 11 8v10c0 5-4 8-11 8s-11-3-11-8V28Z" fill="white"/><circle cx="27" cy="32" r="2.5" fill="#12A879"/><circle cx="37" cy="32" r="2.5" fill="#12A879"/><path d="M27 39h10" stroke="#12A879" stroke-width="2.5" stroke-linecap="round"/></svg>',
		'roo'             => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#16A36A"><path d="M15 49 19 19l13-8 13 8 4 30-17-8-17 8Z" fill="currentColor"/><path d="m25 27 7 6 7-6M27 39h10" fill="none" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		'kilo-code'       => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#3157E8"><path d="M15 10h10v19l18-19h13L37 31l20 23H44L30 37l-5 5v12H15V10Z" fill="currentColor"/></svg>',
		'amazon-q'        => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#159BD7"><path d="M32 9a21 21 0 1 0 0 42 21 21 0 0 0 0-42Zm0 8a13 13 0 1 1 0 26 13 13 0 0 1 0-26Z" fill="currentColor"/><path d="m40 43 12 12" stroke="currentColor" stroke-width="6" stroke-linecap="round"/></svg>',
		'zed'             => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#202124"><path d="M12 14h42v8L23 42h31v8H12v-8l31-20H12v-8Z" fill="currentColor"/></svg>',
		'opencode'        => '<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#171717"><path d="M16 16h10v10H16zM28 16h10v10H28zM40 16h8v8h-8zM16 28h10v10H16zM40 28h8v20h-8zM28 40h10v8H28zM16 40h8v8h-8z" fill="currentColor"/></svg>',
	);

	/**
	 * App id => mark name, for apps that share a mark or whose id differs from it.
	 */
	private const APPS = array(
		'claude-desktop' => 'claude',
		'claude-ai'      => 'claude',
		'claude-code'    => 'claude',
		'chatgpt'        => 'openai',
		'codex'          => 'openai',
	);

	/**
	 * Tags and attributes a logo may use.
	 */
	private const TAGS = array(
		'svg'     => array(
			'xmlns'       => true,
			'viewbox'     => true,
			'fill'        => true,
			'color'       => true,
			'aria-hidden' => true,
			'focusable'   => true,
		),
		'path'    => array(
			'd'               => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
		),
		'circle'  => array(
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
		),
		'ellipse' => array(
			'cx'           => true,
			'cy'           => true,
			'rx'           => true,
			'ry'           => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'transform'    => true,
		),
		'rect'    => array(
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
			'fill'   => true,
		),
	);

	/**
	 * The logo of an app, ready to print, or '' when it has none.
	 *
	 * @param string $app_id App id, for example claude-desktop or cursor.
	 */
	public static function svg( string $app_id ): string {
		$mark = self::APPS[ $app_id ] ?? $app_id;
		return isset( self::MARKS[ $mark ] ) ? wp_kses( self::MARKS[ $mark ], self::TAGS ) : '';
	}

	/**
	 * A mark as a data URI for CSS backgrounds. Uses the plugin's own markup
	 * as it is, because an SVG loaded as an image needs the exact viewBox case.
	 *
	 * @param string $mark Mark name, for example smart-mcp.
	 */
	public static function data_uri( string $mark ): string {
		return isset( self::MARKS[ $mark ] ) ? 'data:image/svg+xml,' . rawurlencode( self::MARKS[ $mark ] ) : '';
	}

	/**
	 * Every app logo by app id, for the page scripts.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$out = array();
		foreach ( array_merge( array_keys( self::MARKS ), array_keys( self::APPS ) ) as $id ) {
			$svg = self::svg( $id );
			if ( '' !== $svg ) {
				$out[ $id ] = $svg;
			}
		}
		return $out;
	}
}
