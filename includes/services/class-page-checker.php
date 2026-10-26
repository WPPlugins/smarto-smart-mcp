<?php
/**
 * Quality checks for a page or post.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds common problems in Elementor and block content: empty widgets,
 * missing alt text, heading order, buttons without links, broken internal
 * links, hand-typed colors and missing SEO basics. Read only.
 */
final class Page_Checker {

	private const WEIGHTS = array(
		'high'   => 15,
		'medium' => 6,
		'low'    => 2,
	);

	private const MAX_LINKS = 20;

	/**
	 * Issues found while walking content.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $issues = array();

	/**
	 * Heading levels in document order.
	 *
	 * @var int[]
	 */
	private array $headings = array();

	/**
	 * Links to check.
	 *
	 * @var array<int, array{url: string, element: string}>
	 */
	private array $links = array();

	private int $raw_colors = 0;

	/**
	 * Check one post.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>
	 */
	public function check( int $post_id ): array {
		$this->issues     = array();
		$this->headings   = array();
		$this->links      = array();
		$this->raw_colors = 0;

		$post = get_post( $post_id );
		if ( ! $post ) {
			return array(
				'post_id' => $post_id,
				'issues'  => array(),
				'score'   => 0,
			);
		}

		$builder = 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true ) ? 'elementor' : 'blocks';

		if ( 'elementor' === $builder ) {
			$tree = Elementor_Tree::load( $post_id );
			if ( ! is_wp_error( $tree ) ) {
				$this->walk_elementor( $tree );
			}
		} else {
			$this->walk_blocks( parse_blocks( (string) $post->post_content ) );
		}

		$this->check_headings();
		$this->check_links();
		$this->check_colors( $builder );
		$this->check_seo( $post );

		$counts = array(
			'high'   => 0,
			'medium' => 0,
			'low'    => 0,
		);
		$score  = 100;
		foreach ( $this->issues as $issue ) {
			++$counts[ $issue['severity'] ];
			$score -= self::WEIGHTS[ $issue['severity'] ];
		}

		return array(
			'post_id' => $post_id,
			'title'   => get_the_title( $post ),
			'builder' => $builder,
			'score'   => max( 0, $score ),
			'counts'  => $counts,
			'issues'  => array_slice( $this->issues, 0, 30 ),
		);
	}

	/**
	 * Short result for after a change: high and medium issues only.
	 *
	 * @param int $post_id Post id.
	 * @return array<int, array<string, mixed>>
	 */
	public function serious( int $post_id ): array {
		$issues = array_filter( $this->check( $post_id )['issues'] ?? array(), static fn( $i ) => 'low' !== $i['severity'] );
		return array_slice( array_values( $issues ), 0, 6 );
	}

	/**
	 * Walk an Elementor tree.
	 *
	 * @param array<int, mixed> $elements Elements.
	 */
	private function walk_elementor( array $elements ): void {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$id       = (string) ( $element['id'] ?? '' );
			$type     = (string) ( $element['widgetType'] ?? '' );
			$settings = Elementor_Props::to_plain( (array) ( $element['settings'] ?? array() ) );
			$settings = is_array( $settings ) ? $settings : array();

			if ( '' !== $type ) {
				$this->check_widget( $type, $id, $settings, (array) ( $element['settings'] ?? array() ) );
			}
			if ( isset( $element['styles'] ) && is_array( $element['styles'] ) ) {
				$this->count_typed_colors( $element['styles'] );
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->walk_elementor( $element['elements'] );
			}
		}
	}

	/**
	 * Check one Elementor widget.
	 *
	 * @param string               $type     Widget type.
	 * @param string               $id       Element id.
	 * @param array<string, mixed> $settings Plain settings.
	 * @param array<string, mixed> $raw      Raw settings.
	 */
	private function check_widget( string $type, string $id, array $settings, array $raw ): void {
		switch ( $type ) {
			case 'heading':
			case 'e-heading':
				$text = $this->text( $settings['title'] ?? '' );
				if ( '' === $text ) {
					$this->add( 'high', 'empty_heading', __( 'Heading has no text.', 'smarto-smart-mcp' ), $id );
				}
				$tag              = (string) ( $settings['header_size'] ?? $settings['tag'] ?? 'h2' );
				$this->headings[] = (int) ( preg_match( '/^h([1-6])$/', $tag, $m ) ? $m[1] : 2 );
				break;
			case 'text-editor':
			case 'e-paragraph':
				if ( '' === $this->text( $settings['editor'] ?? $settings['paragraph'] ?? '' ) ) {
					$this->add( 'medium', 'empty_text', __( 'Text block is empty.', 'smarto-smart-mcp' ), $id );
				}
				break;
			case 'button':
			case 'e-button':
				if ( '' === $this->text( $settings['text'] ?? '' ) ) {
					$this->add( 'high', 'empty_button', __( 'Button has no label.', 'smarto-smart-mcp' ), $id );
				}
				$url = $this->url( $settings['link'] ?? '' );
				if ( '' === $url || '#' === $url ) {
					$this->add( 'medium', 'button_no_link', __( 'Button does not link anywhere.', 'smarto-smart-mcp' ), $id );
				} else {
					$this->links[] = array(
						'url'     => $url,
						'element' => $id,
					);
				}
				break;
			case 'image':
			case 'e-image':
				$this->check_image( $settings['image'] ?? array(), $id );
				break;
		}

		foreach ( $raw as $key => $value ) {
			if ( is_string( $value ) && preg_match( '/(^|_)color$/', (string) $key ) && preg_match( '/^(#|rgb|hsl)/i', $value ) && empty( $raw['__globals__'][ $key ] ) ) {
				++$this->raw_colors;
			}
		}
	}

	/**
	 * Check an image setting for a file and alt text.
	 *
	 * @param mixed  $image Plain image setting.
	 * @param string $id    Element id.
	 */
	private function check_image( $image, string $id ): void {
		$attachment = (int) $this->find_key( $image, 'id' );
		$url        = (string) $this->find_key( $image, 'url' );

		if ( ! $attachment && '' === $url ) {
			$this->add( 'high', 'empty_image', __( 'Image widget has no image.', 'smarto-smart-mcp' ), $id );
			return;
		}
		if ( $attachment && '' === trim( (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) ) ) {
			$this->add(
				'medium',
				'missing_alt',
				sprintf(
					/* translators: %d: attachment id. */
					__( 'Image (media #%d) has no alt text.', 'smarto-smart-mcp' ),
					$attachment
				),
				$id,
				array( 'attachment_id' => $attachment )
			);
		}
	}

	/**
	 * Walk blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 */
	private function walk_blocks( array $blocks ): void {
		foreach ( $blocks as $index => $block ) {
			$name  = (string) ( $block['blockName'] ?? '' );
			$attrs = (array) ( $block['attrs'] ?? array() );
			$html  = (string) ( $block['innerHTML'] ?? '' );
			$ref   = $name . '#' . $index;

			if ( 'core/heading' === $name ) {
				$this->headings[] = (int) ( $attrs['level'] ?? 2 );
				if ( '' === $this->text( $html ) ) {
					$this->add( 'high', 'empty_heading', __( 'Heading block has no text.', 'smarto-smart-mcp' ), $ref );
				}
			} elseif ( 'core/image' === $name ) {
				$has_alt = (bool) preg_match( '/\balt="[^"]+"/', $html );
				if ( ! $has_alt && ! empty( $attrs['id'] ) ) {
					$has_alt = '' !== trim( (string) get_post_meta( (int) $attrs['id'], '_wp_attachment_image_alt', true ) );
				}
				if ( ! $has_alt ) {
					$this->add( 'medium', 'missing_alt', __( 'Image block has no alt text.', 'smarto-smart-mcp' ), $ref, array( 'attachment_id' => (int) ( $attrs['id'] ?? 0 ) ) );
				}
			} elseif ( 'core/button' === $name ) {
				if ( '' === $this->text( $html ) ) {
					$this->add( 'high', 'empty_button', __( 'Button block has no label.', 'smarto-smart-mcp' ), $ref );
				}
				if ( ! preg_match( '/href="[^"#][^"]*"/', $html ) ) {
					$this->add( 'medium', 'button_no_link', __( 'Button block does not link anywhere.', 'smarto-smart-mcp' ), $ref );
				}
			}

			if ( preg_match_all( '/href="([^"]+)"/', $html, $m ) ) {
				foreach ( $m[1] as $url ) {
					$this->links[] = array(
						'url'     => html_entity_decode( $url ),
						'element' => $ref,
					);
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$this->walk_blocks( $block['innerBlocks'] );
			}
		}
	}

	/**
	 * Heading order and H1 count.
	 */
	private function check_headings(): void {
		$h1 = count( array_filter( $this->headings, static fn( $l ) => 1 === $l ) );
		if ( $h1 > 1 ) {
			$this->add( 'medium', 'multiple_h1', __( 'More than one H1 heading. Keep one H1 and use H2 for sections.', 'smarto-smart-mcp' ) );
		}
		$previous = 0;
		foreach ( $this->headings as $level ) {
			if ( $previous && $level > $previous + 1 ) {
				$this->add(
					'low',
					'skipped_heading',
					sprintf(
						/* translators: 1: previous heading level, 2: next heading level. */
						__( 'Heading level jumps from H%1$d to H%2$d.', 'smarto-smart-mcp' ),
						$previous,
						$level
					)
				);
				break;
			}
			$previous = $level;
		}
	}

	/**
	 * Internal links that do not resolve.
	 */
	private function check_links(): void {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( array_slice( $this->links, 0, self::MAX_LINKS ) as $link ) {
			$url   = $link['url'];
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || ( isset( $parts['host'] ) && $parts['host'] !== $home ) || str_starts_with( $url, '#' ) || preg_match( '/^(mailto|tel):/i', $url ) ) {
				continue;
			}
			$path = trim( (string) ( $parts['path'] ?? '' ), '/' );
			if ( '' === $path || str_starts_with( $path, 'wp-' ) || preg_match( '/\.[a-z0-9]{2,5}$/i', $path ) ) {
				continue;
			}
			if ( url_to_postid( $url ) || get_page_by_path( $path, OBJECT, get_post_types( array( 'public' => true ) ) ) || $this->is_archive_path( $path ) ) {
				continue;
			}
			$this->add(
				'medium',
				'broken_link',
				sprintf(
					/* translators: %s: URL. */
					__( 'Link to %s does not match any page on this site.', 'smarto-smart-mcp' ),
					$url
				),
				$link['element']
			);
		}
	}

	/**
	 * Hand-typed colors when the site has a design system.
	 *
	 * @param string $builder Builder.
	 */
	private function check_colors( string $builder ): void {
		if ( $this->raw_colors < 3 || 'elementor' !== $builder ) {
			return;
		}
		$this->add(
			'low',
			'hardcoded_colors',
			sprintf(
				/* translators: %d: number of colors. */
				__( '%d colors are typed in by hand. Use the site\'s global colors or design tokens so the page follows the brand.', 'smarto-smart-mcp' ),
				$this->raw_colors
			)
		);
	}

	/**
	 * Title length and meta description.
	 *
	 * @param \WP_Post $post Post.
	 */
	private function check_seo( \WP_Post $post ): void {
		if ( mb_strlen( $post->post_title ) > 60 ) {
			$this->add( 'low', 'long_title', __( 'Title is longer than 60 characters and may be cut off in search results.', 'smarto-smart-mcp' ) );
		}
		$keys = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$keys[] = '_yoast_wpseo_metadesc';
		}
		if ( class_exists( 'RankMath' ) ) {
			$keys[] = 'rank_math_description';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			$keys[] = '_seopress_titles_desc';
		}
		if ( ! $keys || 'publish' !== $post->post_status ) {
			return;
		}
		foreach ( $keys as $key ) {
			if ( '' !== trim( (string) get_post_meta( $post->ID, $key, true ) ) ) {
				return;
			}
		}
		$this->add( 'low', 'no_meta_description', __( 'No meta description is set.', 'smarto-smart-mcp' ) );
	}

	/**
	 * Count typed colors in Elementor 4 styles that are not tokens.
	 *
	 * @param array<string, mixed> $styles Styles.
	 */
	private function count_typed_colors( array $styles ): void {
		array_walk_recursive(
			$styles,
			function ( $value, $key ) {
				if ( '$$type' === $key && 'color' === $value ) {
					++$this->raw_colors;
				}
			}
		);
	}

	/**
	 * Whether a path is a category, tag or post type archive.
	 *
	 * @param string $path Path.
	 */
	private function is_archive_path( string $path ): bool {
		$slug = basename( $path );
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			if ( term_exists( $slug, $taxonomy ) ) {
				return true;
			}
		}
		return (bool) get_post_type_object( $slug );
	}

	/**
	 * Plain text of a value.
	 *
	 * @param mixed $value Value.
	 */
	private function text( $value ): string {
		if ( is_array( $value ) ) {
			$value = implode( ' ', array_filter( array_map( static fn( $v ) => is_scalar( $v ) ? (string) $v : '', $value ) ) );
		}
		return trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * URL from a link setting.
	 *
	 * @param mixed $link Plain link setting.
	 */
	private function url( $link ): string {
		if ( is_string( $link ) ) {
			return trim( $link );
		}
		$url = $this->find_key( $link, 'url' );
		if ( '' === (string) $url ) {
			$url = $this->find_key( $link, 'destination' );
		}
		return is_scalar( $url ) ? trim( (string) $url ) : '';
	}

	/**
	 * First scalar value for a key in a nested array.
	 *
	 * @param mixed  $data Data.
	 * @param string $key  Key.
	 * @return mixed
	 */
	private function find_key( $data, string $key ) {
		if ( ! is_array( $data ) ) {
			return '';
		}
		if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
			return $data[ $key ];
		}
		foreach ( $data as $value ) {
			$found = $this->find_key( $value, $key );
			if ( '' !== $found && null !== $found ) {
				return $found;
			}
		}
		return '';
	}

	/**
	 * Record an issue.
	 *
	 * @param string               $severity high, medium or low.
	 * @param string               $code     Code.
	 * @param string               $message  Message.
	 * @param string               $element  Element id or block reference.
	 * @param array<string, mixed> $extra    Extra data.
	 */
	private function add( string $severity, string $code, string $message, string $element = '', array $extra = array() ): void {
		$issue = array(
			'severity' => $severity,
			'code'     => $code,
			'message'  => $message,
		);
		if ( '' !== $element ) {
			$issue['element'] = $element;
		}
		$this->issues[] = $issue + $extra;
	}
}
