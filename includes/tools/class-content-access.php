<?php
/**
 * Shared helpers for content tools: object-level permission checks,
 * HTML sanitizing and a small line diff.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_Post;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static helpers used by several tools.
 */
final class Content_Access {

	/**
	 * Tag names clean_html() removed in this request.
	 *
	 * @var string[]
	 */
	private static array $removed = array();

	/**
	 * Load a post the user may edit.
	 *
	 * The tool-level capability is only a first gate; this checks the
	 * specific post with WordPress's meta capability mapping.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_User $user    Invoking user.
	 * @return WP_Post|string The post, or an error message.
	 */
	public static function editable_post( int $post_id, WP_User $user ) {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			return __( 'Post not found.', 'smarto-smart-mcp' );
		}
		if ( ! user_can( $user, 'edit_post', $post->ID ) ) {
			return __( 'You are not allowed to edit this item.', 'smarto-smart-mcp' );
		}
		return $post;
	}

	/**
	 * Give a link to this site the scheme of the saved site address. Behind a proxy
	 * WordPress can think the request is not HTTPS and build http:// preview links.
	 *
	 * @param string $url URL.
	 */
	public static function site_scheme( string $url ): string {
		$home = wp_parse_url( home_url() );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! empty( $home['scheme'] ) && $host && isset( $home['host'] ) && strtolower( $host ) === strtolower( $home['host'] ) ) {
			return set_url_scheme( $url, $home['scheme'] );
		}
		return $url;
	}

	/**
	 * Title, view link and edit link of an item, so the AI can name it as a link.
	 * Drafts get a preview link, because their normal address is not public yet.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string>
	 */
	public static function links( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return array();
		}
		$public = 'publish' === $post->post_status;
		$title  = html_entity_decode( get_the_title( $post ), ENT_QUOTES );
		$view   = self::site_scheme( (string) ( $public ? get_permalink( $post ) : get_preview_post_link( $post ) ) );
		$edit   = self::site_scheme( (string) get_edit_post_link( $post->ID, 'raw' ) );
		$label  = str_replace( array( '[', ']' ), array( '(', ')' ), '' !== $title ? $title : __( '(no title)', 'smarto-smart-mcp' ) );
		return array(
			'title'     => $title,
			'view_link' => $view,
			'edit_link' => $edit,
			'link_md'   => '[' . $label . '](' . $view . ')' . ( '' !== $edit ? ' ([' . __( 'edit', 'smarto-smart-mcp' ) . '](' . $edit . '))' : '' ),
		);
	}

	/**
	 * Whether a post uses the Elementor builder, so block tools leave it alone.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function is_elementor_post( WP_Post $post ): bool {
		return 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true );
	}

	/**
	 * Sanitize HTML with the same rules WordPress uses for post content.
	 * Scripts, styles, iframes and event handlers are removed for every user,
	 * so no tool can be used to insert arbitrary code.
	 *
	 * @param string $html HTML.
	 */
	public static function clean_html( string $html ): string {
		$custom = false !== strpos( $html, '-' ) ? self::custom_elements( $html ) : array();
		$allow  = static fn( $tags, $context ) => 'post' === $context && is_array( $tags ) ? array_merge( $tags, $custom ) : $tags;
		if ( $custom ) {
			add_filter( 'wp_kses_allowed_html', $allow, 10, 2 );
		}
		try {
			$clean = wp_kses_post( $html );
		} finally {
			remove_filter( 'wp_kses_allowed_html', $allow, 10 );
		}

		if ( false !== strpos( $html, '<' ) ) {
			$tags          = static function ( string $text ): array {
				preg_match_all( '/<([a-zA-Z][a-zA-Z0-9-]*)/', $text, $m );
				return array_unique( array_map( 'strtolower', $m[1] ) );
			};
			self::$removed = array_values( array_unique( array_merge( self::$removed, array_diff( $tags( $html ), $tags( $clean ) ) ) ) );
		}
		return $clean;
	}

	/**
	 * HTML tag names clean_html() removed since the last call, then cleared.
	 *
	 * @return string[]
	 */
	public static function take_removed(): array {
		$removed       = self::$removed;
		self::$removed = array();
		return $removed;
	}

	/**
	 * Add the removed tag names, and any advice from an add-on, to an error about
	 * missing HTML, so an AI that sent only a not-allowed tag is told why it is empty.
	 * Does not clear the removed list: the tool runner still records it.
	 *
	 * @param string $message Error text.
	 */
	public static function with_removed_tags( string $message ): string {
		if ( ! self::$removed ) {
			return $message;
		}
		$tags = implode( ', ', array_map( static fn( $tag ) => '<' . $tag . '>', self::$removed ) );
		/** This filter is documented in includes/tools/class-tool-runner.php */
		$hint = (string) apply_filters( 'smartmcp_html_removed_hint', '', self::$removed );
		return trim(
			$message . ' ' . sprintf(
				/* translators: %s: HTML tag names. */
				__( 'The HTML you sent had nothing left after these tags were removed, because post content only keeps tags the site accepts: %s.', 'smarto-smart-mcp' ),
				$tags
			) . ' ' . $hint
		);
	}

	/**
	 * A chat message as the user typed it, pasted HTML and embed codes included.
	 * It only goes to the AI, whose writes are filtered by clean_html(), and the
	 * chat shows it escaped. Invalid UTF-8 and control characters are removed.
	 *
	 * @param string $text Message.
	 */
	public static function clean_message( string $text ): string {
		$text = wp_check_invalid_utf8( $text, true );
		return trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text ) );
	}

	/**
	 * Remember custom elements that were removed, newest 20, so the Settings
	 * page can list them.
	 *
	 * @param string[] $tags Removed tag names.
	 */
	public static function remember_removed( array $tags ): void {
		$custom = array_filter( $tags, static fn( $tag ) => false !== strpos( (string) $tag, '-' ) );
		if ( ! $custom ) {
			return;
		}
		$list = get_option( 'smartmcp_removed_custom_elements', array() );
		$list = is_array( $list ) ? $list : array();
		foreach ( $custom as $tag ) {
			$list[ $tag ] = array(
				'times' => (int) ( $list[ $tag ]['times'] ?? 0 ) + 1,
				'last'  => time(),
			);
		}
		uasort( $list, static fn( $a, $b ) => (int) $b['last'] <=> (int) $a['last'] );
		update_option( 'smartmcp_removed_custom_elements', array_slice( $list, 0, 20, true ), false );
	}

	/**
	 * Custom elements (web components such as <my-widget>) the site allows,
	 * with the attributes this HTML gives them. Event handler attributes are
	 * never allowed, and link attributes still get WordPress's protocol check.
	 *
	 * @param string $html HTML.
	 * @return array<string, array<string, bool>>
	 */
	private static function custom_elements( string $html ): array {
		/**
		 * Custom element names (they always contain a hyphen) that AI tools may
		 * write in post content. Empty by default.
		 *
		 * @param string[] $names Element names.
		 */
		$names = (array) apply_filters( 'smartmcp_allowed_custom_elements', array() );
		$out   = array();
		foreach ( $names as $name ) {
			$name = strtolower( trim( (string) $name ) );
			if ( ! preg_match( '/^[a-z][a-z0-9._]*-[a-z0-9._-]*$/', $name ) || ! preg_match_all( '/<' . preg_quote( $name, '/' ) . '(?=[\s>\/])([^>]*)>/i', $html, $tags ) ) {
				continue;
			}
			$attrs = array();
			foreach ( $tags[1] as $attr_text ) {
				preg_match_all( '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*(?==|\s|\/|$)/', $attr_text, $found );
				foreach ( $found[1] as $attr ) {
					$attr = strtolower( $attr );
					if ( ! str_starts_with( $attr, 'on' ) ) {
						$attrs[ $attr ] = true;
					}
				}
			}
			$out[ $name ] = $attrs;
		}
		return $out;
	}

	/**
	 * Recursively sanitize a value made of scalars and arrays. Strings are
	 * filtered like post content; objects and resources are dropped.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Current depth.
	 * @return mixed
	 */
	public static function clean_value( $value, int $depth = 0 ) {
		if ( $depth > 10 ) {
			return null;
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$clean_key         = is_int( $key ) ? $key : sanitize_text_field( (string) $key );
				$out[ $clean_key ] = self::clean_value( $item, $depth + 1 );
			}
			return $out;
		}
		if ( is_string( $value ) ) {
			return self::clean_html( $value );
		}
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ) {
			return $value;
		}
		return null;
	}

	/**
	 * Shorten long text for tool results.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Maximum characters.
	 */
	public static function truncate( string $text, int $limit = 20000 ): string {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $limit ) {
			return mb_substr( $text, 0, $limit ) . "\n[truncated]";
		}
		return strlen( $text ) > $limit ? substr( $text, 0, $limit ) . "\n[truncated]" : $text;
	}

	/**
	 * Line diff between two texts ("- " removed, "+ " added, "  " unchanged),
	 * with unchanged runs collapsed. Good enough to show an AI what changed.
	 *
	 * @param string $from Old text.
	 * @param string $to   New text.
	 */
	public static function line_diff( string $from, string $to ): string {
		$a = explode( "\n", str_replace( "\r\n", "\n", $from ) );
		$b = explode( "\n", str_replace( "\r\n", "\n", $to ) );

		// Longest common subsequence is quadratic; keep it bounded.
		if ( count( $a ) * count( $b ) > 4000000 ) {
			return __( 'The texts are too long to compare line by line.', 'smarto-smart-mcp' );
		}

		$n   = count( $a );
		$m   = count( $b );
		$lcs = array_fill( 0, $n + 1, array_fill( 0, $m + 1, 0 ) );
		for ( $i = $n - 1; $i >= 0; $i-- ) {
			for ( $j = $m - 1; $j >= 0; $j-- ) {
				$lcs[ $i ][ $j ] = $a[ $i ] === $b[ $j ] ? $lcs[ $i + 1 ][ $j + 1 ] + 1 : max( $lcs[ $i + 1 ][ $j ], $lcs[ $i ][ $j + 1 ] );
			}
		}

		$lines = array();
		$i     = 0;
		$j     = 0;
		while ( $i < $n || $j < $m ) {
			if ( $i < $n && $j < $m && $a[ $i ] === $b[ $j ] ) {
				$lines[] = '  ' . $a[ $i ];
				++$i;
				++$j;
			} elseif ( $j < $m && ( $i >= $n || $lcs[ $i ][ $j + 1 ] >= $lcs[ $i + 1 ][ $j ] ) ) {
				$lines[] = '+ ' . $b[ $j ];
				++$j;
			} else {
				$lines[] = '- ' . $a[ $i ];
				++$i;
			}
		}

		// Keep two lines of context around changes.
		$keep  = array();
		$total = count( $lines );
		foreach ( $lines as $k => $line ) {
			if ( '  ' !== substr( $line, 0, 2 ) ) {
				$last = min( $total - 1, $k + 2 );
				for ( $c = max( 0, $k - 2 ); $c <= $last; $c++ ) {
					$keep[ $c ] = true;
				}
			}
		}
		if ( ! $keep ) {
			return __( 'No differences.', 'smarto-smart-mcp' );
		}

		$out  = array();
		$prev = -2;
		foreach ( array_keys( $keep ) as $k ) {
			if ( $k !== $prev + 1 ) {
				$out[] = '@@';
			}
			$out[] = $lines[ $k ];
			$prev  = $k;
		}
		return self::truncate( implode( "\n", $out ), 30000 );
	}
}
