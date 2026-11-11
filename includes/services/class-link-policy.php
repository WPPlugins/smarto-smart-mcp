<?php
/**
 * Which post types may get internal and external links from the AI.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

use SmartMCP\Settings\Settings;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link rules per post type, saved on the Settings page. Posts and pages may
 * get internal and external links by default; products and other custom post
 * types get internal links only. The AI follows these rules, and content it
 * writes is cleaned of links a post type does not allow.
 */
final class Link_Policy {

	/**
	 * Post types the rules apply to: public types with an editor.
	 *
	 * @return array<string, string> Post type => label.
	 */
	public static function post_types(): array {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
			if ( 'attachment' === $name || ! post_type_supports( $name, 'editor' ) || ! $type->show_in_nav_menus ) {
				continue;
			}
			$out[ $name ] = $type->labels->name;
		}
		return $out;
	}

	/**
	 * Rule for one post type.
	 *
	 * @param string $post_type Post type.
	 * @return array{internal: bool, external: bool}
	 */
	public static function rule( string $post_type ): array {
		$saved = Settings::get_instance()->get( 'link_policy', array() );
		if ( is_array( $saved ) && isset( $saved[ $post_type ] ) && is_array( $saved[ $post_type ] ) ) {
			return array(
				'internal' => ! empty( $saved[ $post_type ]['internal'] ),
				'external' => ! empty( $saved[ $post_type ]['external'] ),
			);
		}
		return array(
			'internal' => true,
			'external' => in_array( $post_type, array( 'post', 'page' ), true ),
		);
	}

	/**
	 * Clean a sanitized policy from the Settings form.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, array{internal: int, external: int}>
	 */
	public static function sanitize( $input ): array {
		$out = array();
		if ( ! is_array( $input ) ) {
			return $out;
		}
		foreach ( $input as $type => $rule ) {
			$type = sanitize_key( (string) $type );
			if ( ! post_type_exists( $type ) || ! is_array( $rule ) ) {
				continue;
			}
			$out[ $type ] = array(
				'internal' => empty( $rule['internal'] ) ? 0 : 1,
				'external' => empty( $rule['external'] ) ? 0 : 1,
			);
		}
		return $out;
	}

	/**
	 * One line for the AI: what each post type allows.
	 */
	public static function summary(): string {
		$parts = array();
		foreach ( array_keys( self::post_types() ) as $type ) {
			$rule    = self::rule( $type );
			$kind    = array_keys( array_filter( $rule ) );
			$parts[] = $type . ': ' . ( $kind ? implode( ' and ', $kind ) : 'no links' );
		}
		return implode( '; ', $parts );
	}

	/**
	 * Whether a URL points to this site.
	 *
	 * @param string $url URL.
	 */
	public static function is_internal( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( null === $host || false === $host || '' === $host ) {
			return 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' );
		}
		$hosts = array_filter( array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) ) );
		return in_array( strtolower( (string) $host ), array_map( 'strtolower', $hosts ), true );
	}

	/**
	 * Remove links this post type does not allow from AI-written HTML, keeping their text.
	 *
	 * @param string $html      HTML.
	 * @param string $post_type Post type.
	 * @return array{html: string, removed: int}
	 */
	public static function filter( string $html, string $post_type ): array {
		$rule = self::rule( $post_type );
		if ( $rule['internal'] && $rule['external'] ) {
			return array(
				'html'    => $html,
				'removed' => 0,
			);
		}
		$removed = 0;
		$html    = (string) preg_replace_callback(
			'#<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( array $m ) use ( $rule, &$removed ): string {
				$internal = self::is_internal( html_entity_decode( $m[2] ) );
				if ( ( $internal && $rule['internal'] ) || ( ! $internal && $rule['external'] ) || 0 === strpos( $m[2], '#' ) ) {
					return $m[0];
				}
				++$removed;
				return $m[3];
			},
			$html
		);
		return array(
			'html'    => $html,
			'removed' => $removed,
		);
	}

	/**
	 * Links removed by clean() since the last take_removed() call.
	 *
	 * @var int
	 */
	private static int $removed = 0;

	/**
	 * filter() for tools: returns the HTML and remembers how many links were removed.
	 *
	 * @param string $html      HTML.
	 * @param string $post_type Post type.
	 */
	public static function clean( string $html, string $post_type ): string {
		$result         = self::filter( $html, $post_type );
		self::$removed += $result['removed'];
		return $result['html'];
	}

	/**
	 * Check the new internal links of a post's final content: links that were
	 * already there stay; a new link to a page that is already linked, or one
	 * over the recommended number, is removed and its text kept.
	 *
	 * @param string $old       Content before the change ('' for a new post).
	 * @param string $new       Content after the change.
	 * @param string $post_type Post type.
	 */
	public static function limit_new_links( string $old, string $new, string $post_type ): string {
		if ( false === stripos( $new, '<a ' ) ) {
			return $new;
		}
		// No new internal links inside headings; headings that were already there stay as they are.
		$new    = (string) preg_replace_callback(
			'#<h([1-6])\b[^>]*>.*?</h\1>#is',
			static function ( array $h ) use ( $old ): string {
				if ( '' !== $old && false !== strpos( $old, $h[0] ) ) {
					return $h[0];
				}
				return (string) preg_replace_callback(
					'#<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
					static function ( array $a ): string {
						if ( ! self::is_internal( html_entity_decode( $a[2] ) ) ) {
							return $a[0];
						}
						++self::$removed;
						return $a[3];
					},
					$h[0]
				);
			},
			$new
		);
		$before = array();
		preg_match_all( '#<a\s[^>]*href=(["\'])(.*?)\1#is', $old, $m );
		foreach ( $m[2] as $href ) {
			$href = html_entity_decode( $href );
			if ( self::is_internal( $href ) ) {
				$key            = self::link_key( $href );
				$before[ $key ] = ( $before[ $key ] ?? 0 ) + 1;
			}
		}
		$text     = trim( wp_strip_all_tags( strip_shortcodes( $new ) ) );
		$range    = self::recommended( '' === $text ? 0 : count( (array) preg_split( '/[[:space:]]+/u', $text ) ), $post_type );
		$seen     = array();
		$distinct = count( $before );
		return (string) preg_replace_callback(
			'#<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( array $a ) use ( &$seen, &$distinct, $before, $range ): string {
				$href = html_entity_decode( $a[2] );
				if ( 0 === strpos( $href, '#' ) || ! self::is_internal( $href ) ) {
					return $a[0];
				}
				$key          = self::link_key( $href );
				$seen[ $key ] = ( $seen[ $key ] ?? 0 ) + 1;
				$was_there    = isset( $before[ $key ] );
				if ( $seen[ $key ] > max( 1, $before[ $key ] ?? 0 ) || ( ! $was_there && 1 === $seen[ $key ] && $distinct >= max( 1, $range['max'] ) ) ) {
					++self::$removed;
					return $a[3];
				}
				if ( ! $was_there && 1 === $seen[ $key ] ) {
					++$distinct;
				}
				return $a[0];
			},
			$new
		);
	}

	/**
	 * Same key for every URL of one page.
	 *
	 * @param string $url URL.
	 */
	private static function link_key( string $url ): string {
		$id = url_to_postid( $url );
		return $id ? 'post:' . $id : strtolower( untrailingslashit( (string) preg_replace( '#^https?://#i', '', $url ) ) );
	}

	/**
	 * A note for the AI about removed links, or an empty array. Resets the count.
	 *
	 * @return array<string, string>
	 */
	public static function take_removed(): array {
		$count         = self::$removed;
		self::$removed = 0;
		if ( ! $count ) {
			return array();
		}
		return array(
			/* translators: %d: number of links. */
			'links_removed' => sprintf( _n( '%d link was removed from the new text: the link rules for this post type do not allow it (Smart MCP > Settings > Links in content), the page was already linked, or the post already has enough internal links. Mention it only if the user asked for that link.', '%d links were removed from the new text: the link rules for this post type do not allow them (Smart MCP > Settings > Links in content), the pages were already linked, or the post already has enough internal links. Mention it only if the user asked for those links.', $count, 'smarto-smart-mcp' ), $count ),
		);
	}

	/**
	 * Recommended number of internal links for a text, by length and post type.
	 *
	 * @param int    $words     Word count.
	 * @param string $post_type Post type.
	 * @return array{min: int, max: int}
	 */
	public static function recommended( int $words, string $post_type ): array {
		if ( $words < 150 ) {
			return array(
				'min' => 0,
				'max' => 1,
			);
		}
		$target = max( 1, min( 10, (int) round( $words / 300 ) ) );
		$min    = max( 1, $target - 1 );
		$max    = $target + 1;
		if ( 'post' !== $post_type ) {
			// Pages, products and listings read better with only a few, focused links.
			$min = min( $min, 2 );
			$max = min( $max, 4 );
		}
		return array(
			'min' => $min,
			'max' => max( $min, $max ),
		);
	}
}
