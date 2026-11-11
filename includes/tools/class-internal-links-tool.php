<?php
/**
 * Internal linking tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Link_Policy;
use WP_Post;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds related published content for a post, adds internal links on natural
 * anchor text, and audits the links of a post. Follows the link rules per
 * post type from the Settings page.
 */
class Internal_Links_Tool extends Abstract_Tool {

	/**
	 * Words that never make a keyword or the edge of an anchor.
	 */
	private const STOPWORDS = array( 'a', 'an', 'and', 'are', 'as', 'at', 'be', 'but', 'by', 'can', 'do', 'for', 'from', 'has', 'have', 'how', 'if', 'in', 'into', 'is', 'it', 'its', 'my', 'no', 'not', 'of', 'on', 'or', 'our', 'so', 'than', 'that', 'the', 'their', 'them', 'then', 'there', 'these', 'they', 'this', 'to', 'up', 'was', 'we', 'were', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'you', 'your', 'about', 'also', 'more', 'most', 'some', 'such', 'very', 'just', 'like', 'make', 'best', 'guide', 'tips', 'every', 'each', 'other', 'into', 'over', 'only', 'here', 'after', 'before', 'while', 'would', 'could', 'should', 'been', 'being', 'does', 'many', 'much', 'well' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'internal_links';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Internal linking like an SEO expert. suggest: related published posts and pages for a post, with anchor phrases already in its text and the recommended number of links for its length and type. apply: link chosen anchors to those pages (one link per target, never in headings or existing links). audit: count internal and external links and find broken internal links. Follows the link rules per post type set in Smart MCP settings.', 'smarto-smart-mcp' );
	}

	/**
	 * Parameter schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_parameters(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action' => array(
					'type' => 'string',
					'enum' => array( 'suggest', 'apply', 'audit' ),
				),
				'id'     => array(
					'type'        => 'integer',
					'description' => __( 'The post or page to work on.', 'smarto-smart-mcp' ),
				),
				'focus'  => array(
					'type'        => 'string',
					'description' => __( 'Optional for suggest: the main topic or keywords, to find better matches.', 'smarto-smart-mcp' ),
				),
				'links'  => array(
					'type'        => 'array',
					'description' => __( 'For apply: the links to add, each {"post_id": 123, "anchor": "exact phrase from the text"}.', 'smarto-smart-mcp' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'post_id' => array( 'type' => 'integer' ),
							'anchor'  => array( 'type' => 'string' ),
						),
					),
				),
			),
			'required'   => array( 'action', 'id' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user     Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$post = Content_Access::editable_post( (int) ( $arguments['id'] ?? 0 ), $user );
		if ( is_string( $post ) ) {
			return $this->error( $post );
		}
		if ( Content_Access::is_elementor_post( $post ) ) {
			return $this->error( __( 'This page is built with Elementor. Add links in its text widgets with the Elementor tools.', 'smarto-smart-mcp' ) );
		}

		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );
		$rule   = Link_Policy::rule( $post->post_type );
		$words  = self::word_count( $post->post_content );
		$range  = Link_Policy::recommended( $words, $post->post_type );
		$links  = self::links_in( $post->post_content );

		if ( 'audit' === $action ) {
			return $this->success( $this->audit( $post, $links, $words, $range, $rule ) );
		}

		if ( ! $rule['internal'] ) {
			return $this->error( __( 'Internal links are turned off for this post type in Smart MCP > Settings > Links in content. Tell the user; they can turn them on there.', 'smarto-smart-mcp' ) );
		}

		if ( 'suggest' === $action ) {
			return $this->success( $this->suggest( $post, $links, $words, $range, (string) ( $arguments['focus'] ?? '' ) ) );
		}

		if ( 'apply' === $action ) {
			return $this->apply( $post, $links, $range, (array) ( $arguments['links'] ?? array() ) );
		}

		return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
	}

	/**
	 * Related published content and anchor phrases for a post.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<int, string>[] $links Existing links: internal and external URLs.
	 * @param int                  $words Word count.
	 * @param array<string, int>   $range Recommended range.
	 * @param string               $focus Optional topic.
	 * @return array<string, mixed>
	 */
	private function suggest( WP_Post $post, array $links, int $words, array $range, string $focus ): array {
		$keywords = $this->keywords( $post, $focus );
		$linked   = $this->linked_ids( $links['internal'] );
		$source   = $this->term_ids( $post );
		$linkable = strtolower( $this->linkable_text( $post->post_content ) );
		$types    = array_keys( Link_Policy::post_types() );
		$scores   = array();

		foreach ( $keywords as $keyword ) {
			$ids = get_posts(
				array(
					'post_type'      => $types,
					'post_status'    => 'publish',
					's'              => $keyword,
					'posts_per_page' => 15,
					'fields'         => 'ids',
					'post__not_in'   => array( $post->ID ),
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$scores[ $id ] = ( $scores[ $id ] ?? 0 ) + 1 + ( false !== stripos( get_the_title( $id ), $keyword ) ? 2 : 0 );
			}
		}

		$candidates = array();
		foreach ( $scores as $id => $score ) {
			if ( in_array( (int) $id, $linked, true ) ) {
				continue;
			}
			$score       += 2 * count( array_intersect( $source, $this->term_ids( get_post( $id ) ) ) );
			$anchors      = $this->anchors( html_entity_decode( get_the_title( $id ), ENT_QUOTES ), $linkable );
			$candidates[] = array(
				'post_id' => (int) $id,
				'title'   => html_entity_decode( get_the_title( $id ), ENT_QUOTES ),
				'type'    => get_post_type( $id ),
				'url'     => get_permalink( $id ),
				'score'   => $score + ( $anchors ? 3 : 0 ),
				'anchors' => $anchors,
			);
		}
		usort(
			$candidates,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		$need = max( 0, $range['max'] - count( $links['internal'] ) );
		return array(
			'post_id'           => $post->ID,
			'words'             => $words,
			'recommended_links' => $range,
			'existing_internal' => count( $links['internal'] ),
			'can_add_up_to'     => $need,
			'keywords_used'     => $keywords,
			'candidates'        => array_slice( $candidates, 0, 12 ),
			'note'              => $need
				? __( 'Pick the most relevant candidates, up to can_add_up_to, spread over different sections. Use an anchor from anchors (it is already in the text). If a strong match has no anchor, you may reword one sentence with post_sections so it contains a natural, descriptive phrase, then apply. Never link the same page twice or use "click here".', 'smarto-smart-mcp' )
				: __( 'This post already has enough internal links for its length. Only add one if the user asks.', 'smarto-smart-mcp' ),
		);
	}

	/**
	 * Add internal links on anchor text.
	 *
	 * @param WP_Post              $post   Post.
	 * @param array<int, string>[] $links  Existing links.
	 * @param array<string, int>   $range  Recommended range.
	 * @param array<int, mixed>    $wanted Links to add.
	 * @return array<string, mixed>
	 */
	private function apply( WP_Post $post, array $links, array $range, array $wanted ): array {
		if ( ! $wanted ) {
			return $this->error( __( 'Give the links to add: [{"post_id": 123, "anchor": "phrase from the text"}]. Call suggest first.', 'smarto-smart-mcp' ) );
		}
		$content = $post->post_content;
		$linked  = $this->linked_ids( $links['internal'] );
		$topic   = array_slice( $this->keywords( $post, '' ), 0, 2 );
		$added   = array();
		$skipped = array();

		foreach ( array_slice( $wanted, 0, 15 ) as $item ) {
			$target = (int) ( is_array( $item ) ? ( $item['post_id'] ?? 0 ) : 0 );
			$anchor = trim( sanitize_text_field( (string) ( is_array( $item ) ? ( $item['anchor'] ?? '' ) : '' ) ) );
			$why    = '';
			if ( $target === $post->ID ) {
				$why = __( 'a post cannot link to itself', 'smarto-smart-mcp' );
			} elseif ( ! $target || 'publish' !== get_post_status( $target ) ) {
				$why = __( 'the target is not a published post or page', 'smarto-smart-mcp' );
			} elseif ( in_array( $target, $linked, true ) ) {
				$why = __( 'the post already links to this page', 'smarto-smart-mcp' );
			} elseif ( '' === $anchor ) {
				$why = __( 'no anchor text', 'smarto-smart-mcp' );
			} elseif ( str_word_count( $anchor ) > 8 ) {
				$why = __( 'the anchor is too long; use a descriptive phrase of 2 to 6 words', 'smarto-smart-mcp' );
			} elseif ( 1 === count( preg_split( '/\s+/', $anchor ) ) && in_array( strtolower( $anchor ), $topic, true ) ) {
				$why = __( 'the anchor is the main topic word of this post; linking it to another page hurts SEO. Use a more specific phrase from the suggestions', 'smarto-smart-mcp' );
			} else {
				$new = $this->link_anchor( $content, $anchor, (string) get_permalink( $target ) );
				if ( null === $new ) {
					$why = __( 'the anchor text was not found in a paragraph without a link (headings and existing links are skipped)', 'smarto-smart-mcp' );
				} else {
					$content  = $new;
					$linked[] = $target;
					$added[]  = array(
						'anchor' => $anchor,
						'to'     => html_entity_decode( get_the_title( $target ), ENT_QUOTES ),
						'url'    => get_permalink( $target ),
					);
				}
			}
			if ( '' !== $why ) {
				$skipped[] = array(
					'post_id' => $target,
					'anchor'  => $anchor,
					'reason'  => $why,
				);
			}
		}

		if ( $added ) {
			$result = wp_update_post(
				wp_slash(
					array(
						'ID'           => $post->ID,
						'post_content' => $content,
					)
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				return $this->error( $result->get_error_message() );
			}
		}

		$total = count( $links['internal'] ) + count( $added );
		return $this->success(
			array(
				'post_id'        => $post->ID,
				'added'          => $added,
				'skipped'        => $skipped,
				'internal_links' => $total,
				'recommended'    => $range,
				'note'           => $total > $range['max'] ? __( 'The post now has more internal links than recommended for its length. Tell the user, or remove the weakest ones.', 'smarto-smart-mcp' ) : '',
			) + Content_Access::links( $post->ID )
		);
	}

	/**
	 * Count links and find broken internal ones.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<int, string>[] $links Links.
	 * @param int                  $words Word count.
	 * @param array<string, int>   $range Recommended range.
	 * @param array<string, bool>  $rule  Link rule.
	 * @return array<string, mixed>
	 */
	private function audit( WP_Post $post, array $links, int $words, array $range, array $rule ): array {
		$internal = array();
		foreach ( $links['internal'] as $url ) {
			$id         = url_to_postid( $url );
			$path       = (string) wp_parse_url( $url, PHP_URL_PATH );
			$internal[] = array(
				'url'    => $url,
				'target' => $id ? html_entity_decode( get_the_title( $id ), ENT_QUOTES ) : '',
				'status' => $id ? ( 'publish' === get_post_status( $id ) ? 'ok' : 'not published' ) : ( in_array( $path, array( '', '/' ), true ) ? 'home page' : 'not a post or page (archive, file or broken)' ),
			);
		}
		$count   = count( $internal );
		$verdict = $count < $range['min'] ? 'too few' : ( $count > $range['max'] ? 'too many' : 'good' );
		$domains = array_values( array_unique( array_filter( array_map( static fn( $u ) => (string) wp_parse_url( $u, PHP_URL_HOST ), $links['external'] ) ) ) );
		return array(
			'post_id'           => $post->ID,
			'words'             => $words,
			'rules'             => $rule,
			'internal_links'    => $internal,
			'external_links'    => count( $links['external'] ),
			'external_domains'  => $domains,
			'recommended_links' => $range,
			'verdict'           => $rule['internal'] ? $verdict : 'internal links are off for this post type',
		);
	}

	/**
	 * Internal and external link URLs in HTML.
	 *
	 * @param string $html HTML.
	 * @return array{internal: string[], external: string[]}
	 */
	private static function links_in( string $html ): array {
		$out = array(
			'internal' => array(),
			'external' => array(),
		);
		preg_match_all( '#<a\s[^>]*href=(["\'])(.*?)\1#is', $html, $m );
		foreach ( $m[2] as $href ) {
			$href = html_entity_decode( $href );
			if ( '' === $href || '#' === $href[0] || 0 === stripos( $href, 'mailto:' ) || 0 === stripos( $href, 'tel:' ) ) {
				continue;
			}
			$out[ Link_Policy::is_internal( $href ) ? 'internal' : 'external' ][] = $href;
		}
		return $out;
	}

	/**
	 * Post IDs the internal links point to.
	 *
	 * @param string[] $urls URLs.
	 * @return int[]
	 */
	private function linked_ids( array $urls ): array {
		return array_values( array_filter( array_map( 'url_to_postid', $urls ) ) );
	}

	/**
	 * Category and tag IDs of a post.
	 *
	 * @param WP_Post|null $post Post.
	 * @return int[]
	 */
	private function term_ids( $post ): array {
		if ( ! $post instanceof WP_Post ) {
			return array();
		}
		$ids = wp_get_object_terms( $post->ID, array_values( array_intersect( get_object_taxonomies( $post->post_type ), get_taxonomies( array( 'public' => true ) ) ) ), array( 'fields' => 'ids' ) );
		return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
	}

	/**
	 * Words in a text.
	 *
	 * @param string $html HTML.
	 */
	private static function word_count( string $html ): int {
		$text = trim( wp_strip_all_tags( strip_shortcodes( $html ) ) );
		return '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
	}

	/**
	 * Main keywords of a post: the focus words, then words from the title and headings, then frequent words.
	 *
	 * @param WP_Post $post  Post.
	 * @param string  $focus Focus words.
	 * @return string[]
	 */
	private function keywords( WP_Post $post, string $focus ): array {
		preg_match_all( '#<h[1-6][^>]*>(.*?)</h[1-6]>#is', $post->post_content, $h );
		$weights = array();
		$sources = array(
			array( $focus, 6 ),
			array( $post->post_title, 4 ),
			array( implode( ' ', $h[1] ), 2 ),
			array( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 1 ),
		);
		foreach ( $sources as $source ) {
			foreach ( preg_split( '/[^\p{L}\p{N}]+/u', strtolower( wp_strip_all_tags( (string) $source[0] ) ) ) as $word ) {
				if ( mb_strlen( $word ) < 4 || in_array( $word, self::STOPWORDS, true ) || is_numeric( $word ) ) {
					continue;
				}
				$weights[ $word ] = ( $weights[ $word ] ?? 0 ) + $source[1];
			}
		}
		arsort( $weights );
		return array_slice( array_keys( $weights ), 0, 8 );
	}

	/**
	 * Text outside headings and existing links, where new links may go.
	 *
	 * @param string $html HTML.
	 */
	private function linkable_text( string $html ): string {
		$html = (string) preg_replace( '#<(h[1-6]|a|figcaption|code|pre|button)\b[^>]*>.*?</\1>#is', ' ', $html );
		return (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $html ) ) );
	}

	/**
	 * Anchor phrases for a target title that already appear in the text.
	 *
	 * @param string $title    Target title.
	 * @param string $linkable Lowercase linkable text.
	 * @return string[]
	 */
	private function anchors( string $title, string $linkable ): array {
		$found = array();
		$words = array_values( array_filter( preg_split( '/[^\p{L}\p{N}\'-]+/u', strtolower( $title ) ) ) );
		$count = count( $words );
		for ( $len = min( 5, $count ); $len >= 2; $len-- ) {
			for ( $i = 0; $i + $len <= $count; $i++ ) {
				$gram = array_slice( $words, $i, $len );
				if ( in_array( $gram[0], self::STOPWORDS, true ) || in_array( $gram[ $len - 1 ], self::STOPWORDS, true ) ) {
					continue;
				}
				$phrase = implode( ' ', $gram );
				if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}])/u', $linkable ) && ! in_array( $phrase, $found, true ) ) {
					$found[] = $phrase;
				}
			}
			if ( count( $found ) >= 3 ) {
				break;
			}
		}
		return array_slice( $found, 0, 3 );
	}

	/**
	 * Link the first suitable occurrence of an anchor: in body text, not in a
	 * heading, caption, code or existing link, and not in a paragraph that already has a link.
	 *
	 * @param string $content Post content.
	 * @param string $anchor  Anchor text.
	 * @param string $url     Target URL.
	 * @return string|null New content, or null when no place was found.
	 */
	private function link_anchor( string $content, string $anchor, string $url ): ?string {
		$parts = preg_split( '/(<!--.*?-->|<[^>]+>)/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		$parts = is_array( $parts ) ? $parts : array();

		// First pass: number the paragraphs and note which already contain a link.
		$para     = 0;
		$owner    = array();
		$has_link = array();
		foreach ( $parts as $i => $part ) {
			if ( '' !== $part && '<' === $part[0] ) {
				if ( preg_match( '#^<(p|li|td|blockquote)[\s>]#i', $part ) ) {
					++$para;
				} elseif ( preg_match( '#^<a[\s>]#i', $part ) ) {
					$has_link[ $para ] = true;
				}
			} elseif ( preg_match( '/\n\s*\n/', $part ) && ! preg_match( '#<p[\s>]#i', $content ) ) {
				++$para;
			}
			$owner[ $i ] = $para;
		}

		$skip    = 0;
		$in_link = 0;
		$pattern = '/(?<![\p{L}\p{N}])' . preg_quote( $anchor, '/' ) . '(?![\p{L}\p{N}])/iu';
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^<a[\s>]#i', $part ) ) {
					++$in_link;
				} elseif ( preg_match( '#^</a>#i', $part ) ) {
					$in_link = max( 0, $in_link - 1 );
				} elseif ( preg_match( '#^<(h[1-6]|figcaption|code|pre|button)[\s>]#i', $part ) ) {
					++$skip;
				} elseif ( preg_match( '#^</(h[1-6]|figcaption|code|pre|button)>#i', $part ) ) {
					$skip = max( 0, $skip - 1 );
				}
				continue;
			}
			if ( $skip || $in_link || ! empty( $has_link[ $owner[ $i ] ] ) ) {
				continue;
			}
			if ( preg_match( $pattern, $part, $m, PREG_OFFSET_CAPTURE ) ) {
				$parts[ $i ] = substr( $part, 0, $m[0][1] ) . '<a href="' . esc_url( $url ) . '">' . $m[0][0] . '</a>' . substr( $part, $m[0][1] + strlen( $m[0][0] ) );
				return implode( '', $parts );
			}
		}
		return null;
	}
}
