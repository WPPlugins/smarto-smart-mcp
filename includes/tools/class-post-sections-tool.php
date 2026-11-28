<?php
/**
 * Section-level editing of a post or page.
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
 * Splits a post into numbered units (headings, paragraphs, images and other
 * blocks) so one heading, paragraph or section can be changed, or an image
 * placed under a heading, while every other unit stays exactly as it was.
 * Works for block editor and classic editor content.
 */
class Post_Sections_Tool extends Abstract_Tool {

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
		return 'post_sections';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Change one part of a post or page and leave the rest untouched. outline: numbered units (headings, paragraphs, images) and sections. replace: swap one unit (a heading or one paragraph), chosen by index, heading text or match (a few words from it); use it to change a single sentence or paragraph. replace_section: replace ALL text under a heading (including its sub-headings), keeping the heading; only when the user asks to rewrite the whole section. insert: add HTML after a unit. insert_image: place a media library image in a section given by heading text or heading_index (default after its first paragraph). delete: remove one unit, or an image by image_id. Always call outline first and use its index numbers. Not for Elementor pages.', 'smarto-smart-mcp' );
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
				'action'        => array(
					'type' => 'string',
					'enum' => array( 'outline', 'replace', 'replace_section', 'insert', 'insert_image', 'delete' ),
				),
				'id'            => array(
					'type'        => 'integer',
					'description' => __( 'Post or page ID.', 'smarto-smart-mcp' ),
				),
				'index'         => array(
					'type'        => 'integer',
					'description' => __( 'Unit number from outline (images have no number). For insert and insert_image the new content goes after this unit; use -1 for the very top.', 'smarto-smart-mcp' ),
				),
				'heading_index' => array(
					'type'        => 'integer',
					'description' => __( 'Unit number of a heading, for replace_section and insert_image. Prefer heading (the text).', 'smarto-smart-mcp' ),
				),
				'match'         => array(
					'type'        => 'string',
					'description' => __( 'For replace and delete: a few words from the paragraph to change, instead of index.', 'smarto-smart-mcp' ),
				),
				'heading'       => array(
					'type'        => 'string',
					'description' => __( 'The heading text instead of heading_index. Safer when making several changes in a row, because index numbers shift after an insert.', 'smarto-smart-mcp' ),
				),
				'html'          => array(
					'type'        => 'string',
					'description' => __( 'New HTML for replace, replace_section or insert, e.g. "<p>New text</p>" or "<h2>New heading</h2>". For replace_section send only the new body, without the heading.', 'smarto-smart-mcp' ),
				),
				'image_id'      => array(
					'type'        => 'integer',
					'description' => __( 'Media library attachment ID for insert_image.', 'smarto-smart-mcp' ),
				),
				'position'      => array(
					'type'        => 'string',
					'enum'        => array( 'after_heading', 'after_first_paragraph', 'end_of_section' ),
					'description' => __( 'Where insert_image puts the image in the section of heading_index. Default after_first_paragraph.', 'smarto-smart-mcp' ),
				),
				'alt'           => array(
					'type'        => 'string',
					'description' => __( 'Alt text for insert_image. Defaults to the image alt text.', 'smarto-smart-mcp' ),
				),
				'caption'       => array(
					'type'        => 'string',
					'description' => __( 'Caption for insert_image. Defaults to the image caption (for example a photo credit).', 'smarto-smart-mcp' ),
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
			return $this->error( __( 'This page is built with Elementor. Use the Elementor tools to change one element.', 'smarto-smart-mcp' ) );
		}

		$blocks = has_blocks( $post->post_content );
		$units  = $blocks ? $this->block_units( $post->post_content ) : $this->classic_units( $post->post_content );
		$action = sanitize_key( (string) ( $arguments['action'] ?? '' ) );

		if ( 'outline' === $action ) {
			return $this->success( $this->outline( $units, $blocks ) );
		}

		$this->map = self::index_map( $units );
		$replaced  = array();
		$index     = isset( $arguments['index'] ) ? (int) $arguments['index'] : null;
		if ( null !== $index && -1 !== $index ) {
			if ( ! isset( $this->map[ $index ] ) ) {
				return $this->error( __( 'No unit with that index. Call outline to see the units.', 'smarto-smart-mcp' ) );
			}
			$index = $this->map[ $index ];
		}
		$html = Link_Policy::clean( Content_Access::clean_html( (string) ( $arguments['html'] ?? '' ) ), $post->post_type );

		switch ( $action ) {
			case 'replace':
			case 'delete':
				if ( 'delete' === $action && ! empty( $arguments['image_id'] ) && null === $index ) {
					$index = self::image_position_in( $units, (int) $arguments['image_id'] );
					if ( null === $index ) {
						return $this->error( __( 'That image is not in this post.', 'smarto-smart-mcp' ) );
					}
				}
				$index = $this->target( $units, $arguments, $index );
				if ( is_string( $index ) ) {
					return $this->error( $index );
				}
				if ( 'delete' === $action ) {
					array_splice( $units, $index, 1 );
					break;
				}
				if ( '' === trim( $html ) ) {
					return $this->error( Content_Access::with_removed_tags( __( 'Give the new HTML.', 'smarto-smart-mcp' ) ) );
				}
				$new = $this->new_units( $html, $blocks, $units[ $index ] );
				if ( 'heading' === $units[ $index ]['type'] && $new && 'heading' !== $new[0]['type'] ) {
					// Body text aimed at a heading: rewrite that section and keep the heading.
					$end = $this->section_end( $units, $index );
					for ( $i = $index + 1; $i < $end; $i++ ) {
						$replaced[] = wp_html_excerpt( wp_strip_all_tags( $units[ $i ]['raw'] ), 80, '...' );
					}
					array_splice( $units, $index + 1, $end - $index - 1, $new );
					break;
				}
				if ( 'heading' === $units[ $index ]['type'] && count( $new ) > 1 && 'heading' === $new[0]['type'] ) {
					// New heading plus a section body: unchanged body means only the heading changes, a new body rewrites the section.
					$end  = $this->section_end( $units, $index );
					$old  = '';
					$body = '';
					for ( $i = $index + 1; $i < $end; $i++ ) {
						$old .= $units[ $i ]['raw'];
					}
					foreach ( array_slice( $new, 1 ) as $unit ) {
						$body .= $unit['raw'];
					}
					$units[ $index ] = $new[0];
					if ( self::plain( $old ) !== self::plain( $body ) ) {
						for ( $i = $index + 1; $i < $end; $i++ ) {
							$replaced[] = wp_html_excerpt( wp_strip_all_tags( $units[ $i ]['raw'] ), 80, '...' );
						}
						array_splice( $units, $index + 1, $end - $index - 1, array_slice( $new, 1 ) );
					}
					break;
				}
				array_splice( $units, $index, 1, $new );
				break;

			case 'replace_section':
				$heading = $this->heading( $units, $arguments );
				if ( is_string( $heading ) ) {
					return $this->error( $heading );
				}
				if ( '' === trim( $html ) ) {
					return $this->error( Content_Access::with_removed_tags( __( 'Give the new HTML for the section.', 'smarto-smart-mcp' ) ) );
				}
				$end = $this->section_end( $units, $heading );
				$new = $this->new_units( $html, $blocks, null );
				// A heading at the start of the new HTML replaces the section heading instead of doubling it.
				if ( $new && 'heading' === $new[0]['type'] ) {
					$units[ $heading ] = array_shift( $new );
				}
				$replaced = array();
				for ( $i = $heading + 1; $i < $end; $i++ ) {
					$replaced[] = wp_html_excerpt( wp_strip_all_tags( $units[ $i ]['raw'] ), 80, '...' );
				}
				array_splice( $units, $heading + 1, $end - $heading - 1, $new );
				break;

			case 'insert':
				if ( null === $index ) {
					return $this->error( __( 'Give the index of the unit to insert after, or -1 for the top.', 'smarto-smart-mcp' ) );
				}
				if ( '' === trim( $html ) ) {
					return $this->error( Content_Access::with_removed_tags( __( 'Give the HTML to insert.', 'smarto-smart-mcp' ) ) );
				}
				array_splice( $units, $index + 1, 0, $this->new_units( $html, $blocks, null ) );
				break;

			case 'insert_image':
				$image = $this->image_unit( $arguments, $blocks );
				if ( is_string( $image ) ) {
					return $this->error( $image );
				}
				if ( preg_match( '/wp-image-' . (int) $arguments['image_id'] . '\b/', $post->post_content ) ) {
					return $this->error( __( 'This image is already in the post. Use a different image for each section, or skip this section and tell the user.', 'smarto-smart-mcp' ) );
				}
				if ( isset( $arguments['heading_index'] ) || isset( $arguments['heading'] ) ) {
					$heading = $this->heading( $units, $arguments );
					if ( is_string( $heading ) ) {
						return $this->error( $heading );
					}
					$index = $this->image_position( $units, $heading, (string) ( $arguments['position'] ?? 'after_first_paragraph' ) );
				} elseif ( null === $index ) {
					return $this->error( __( 'Give heading (the heading text, recommended) or the index of the unit to place the image after.', 'smarto-smart-mcp' ) );
				}
				array_splice( $units, $index + 1, 0, array( $image ) );
				break;

			default:
				return $this->error( __( 'Unknown action.', 'smarto-smart-mcp' ) );
		}

		$content = Link_Policy::limit_new_links( $post->post_content, implode( "\n\n", array_column( $units, 'raw' ) ), $post->post_type );
		$result  = wp_update_post(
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

		$fresh = get_post( $post->ID );
		$units = $blocks ? $this->block_units( $fresh->post_content ) : $this->classic_units( $fresh->post_content );
		return $this->success(
			array(
				'post_id' => $post->ID,
				'action'  => $action,
			) + Content_Access::links( $post->ID ) + Link_Policy::take_removed() + array(
				'note' => __( 'Only the requested part changed. The new outline is below; use these index numbers for the next change.', 'smarto-smart-mcp' ),
			) + ( $replaced ? array( 'replaced_text' => $replaced ) : array() ) + $this->outline( $units, $blocks )
		);
	}

	/**
	 * Real positions of the numbered units. Images are not numbered, so adding images never shifts the numbers.
	 *
	 * @var int[]
	 */
	private array $map = array();

	/**
	 * Numbered index => real position, skipping images.
	 *
	 * @param array<int, array<string, mixed>> $units Units.
	 * @return int[]
	 */
	private static function index_map( array $units ): array {
		$map = array();
		foreach ( $units as $i => $unit ) {
			if ( 'image' !== $unit['type'] ) {
				$map[] = $i;
			}
		}
		return $map;
	}

	/**
	 * Real position of the unit that shows an image, or null.
	 *
	 * @param array<int, array<string, mixed>> $units    Units.
	 * @param int                              $image_id Attachment ID.
	 */
	private static function image_position_in( array $units, int $image_id ): ?int {
		foreach ( $units as $i => $unit ) {
			if ( preg_match( '/wp-image-' . $image_id . '\b/', $unit['raw'] ) ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Units of block content: one per top-level block.
	 *
	 * @param string $content Post content.
	 * @return array<int, array<string, mixed>>
	 */
	private function block_units( string $content ): array {
		$units = array();
		foreach ( Block_Read_Tool::top_blocks( parse_blocks( $content ) ) as $block ) {
			$raw     = serialize_block( $block );
			$name    = (string) $block['blockName'];
			$type    = 'core/heading' === $name ? 'heading' : ( in_array( $name, array( 'core/image', 'core/gallery', 'core/cover', 'core/media-text' ), true ) ? 'image' : ( 'core/paragraph' === $name ? 'paragraph' : ( '' !== $name ? str_replace( 'core/', '', $name ) : 'classic' ) ) );
			$units[] = array(
				'type'  => $type,
				'level' => 'heading' === $type ? (int) ( $block['attrs']['level'] ?? 2 ) : 0,
				'raw'   => $raw,
			);
		}
		return $units;
	}

	/**
	 * Units of classic content: headings, and the paragraphs between them.
	 *
	 * @param string $content Post content.
	 * @return array<int, array<string, mixed>>
	 */
	private function classic_units( string $content ): array {
		$units = array();
		$parts = preg_split( '#(<h[1-6][^>]*>.*?</h[1-6]>)#is', $content, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $parts as $part ) {
			if ( preg_match( '#^<h([1-6])#i', $part, $m ) ) {
				$units[] = array(
					'type'  => 'heading',
					'level' => (int) $m[1],
					'raw'   => $part,
				);
				continue;
			}
			foreach ( (array) preg_split( '#\n\s*\n|(?<=</p>)\s*(?=<p[\s>])#i', $part ) as $chunk ) {
				$chunk = trim( (string) $chunk );
				if ( '' === $chunk ) {
					continue;
				}
				$units[] = array(
					'type'  => preg_match( '#<img\s|\[caption|\[gallery#i', $chunk ) ? 'image' : 'paragraph',
					'level' => 0,
					'raw'   => $chunk,
				);
			}
		}
		return $units;
	}

	/**
	 * Readable outline with index numbers and sections.
	 *
	 * @param array<int, array<string, mixed>> $units  Units.
	 * @param bool                             $blocks Block content.
	 * @return array<string, mixed>
	 */
	private function outline( array $units, bool $blocks ): array {
		$list     = array();
		$sections = array();
		$number   = 0;
		foreach ( $units as $i => $unit ) {
			$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $unit['raw'] ) ) ) );
			if ( 'image' === $unit['type'] ) {
				preg_match( '/wp-image-(\d+)/', $unit['raw'], $m );
				$list[] = array(
					'type'     => 'image',
					'image_id' => isset( $m[1] ) ? (int) $m[1] : 0,
				);
				continue;
			}
			$list[] = array(
				'index' => $number++,
				'type'  => $unit['type'] . ( $unit['level'] ? ' h' . $unit['level'] : '' ),
				'text'  => 'heading' === $unit['type'] ? $text : wp_html_excerpt( $text, 110, '...' ),
			);
			if ( 'heading' === $unit['type'] ) {
				$end       = $this->section_end( $units, $i );
				$has_image = false;
				for ( $j = $i + 1; $j < $end; $j++ ) {
					$has_image = $has_image || 'image' === $units[ $j ]['type'];
				}
				$sections[] = array(
					'heading'   => $text,
					'units'     => ( $i + 1 < $end ) ? ( $i + 1 ) . '-' . ( $end - 1 ) : 'empty',
					'has_image' => $has_image,
				);
			}
		}
		return array(
			'editor'   => $blocks ? 'block' : 'classic',
			'units'    => $list,
			'sections' => $sections,
		);
	}

	/**
	 * The unit to replace or delete: index, heading text, heading_index or match (words from the unit).
	 *
	 * @param array<int, array<string, mixed>> $units     Units.
	 * @param array<string, mixed>             $arguments Arguments.
	 * @param int|null                         $index     Index argument.
	 * @return int|string Index, or an error message.
	 */
	private function target( array $units, array $arguments, ?int $index ) {
		if ( null !== $index ) {
			return isset( $units[ $index ] ) && -1 !== $index ? $index : __( 'No unit with that index. Call outline to see the units.', 'smarto-smart-mcp' );
		}
		if ( isset( $arguments['heading'] ) || isset( $arguments['heading_index'] ) ) {
			return $this->heading( $units, $arguments );
		}
		$match = self::plain( (string) ( $arguments['match'] ?? '' ) );
		if ( '' === $match ) {
			return __( 'Say which part to change: index, heading (its text) or match (a few words from the paragraph).', 'smarto-smart-mcp' );
		}
		$found = array();
		foreach ( $units as $i => $unit ) {
			if ( false !== strpos( self::plain( $unit['raw'] ), $match ) ) {
				$found[] = $i;
			}
		}
		if ( 1 === count( $found ) ) {
			return $found[0];
		}
		return $found ? __( 'Those words appear in more than one place. Use more words in match, or the index.', 'smarto-smart-mcp' ) : __( 'No paragraph contains those words. Call outline to see the text.', 'smarto-smart-mcp' );
	}

	/**
	 * Text without tags, case and spacing, for comparing.
	 *
	 * @param string $html HTML.
	 */
	private static function plain( string $html ): string {
		return strtolower( (string) preg_replace( '/\s+/', '', wp_strip_all_tags( strip_shortcodes( $html ) ) ) );
	}

	/**
	 * Validate heading_index.
	 *
	 * @param array<int, array<string, mixed>> $units     Units.
	 * @param array<string, mixed>             $arguments Arguments.
	 * @return int|string Index, or an error message.
	 */
	private function heading( array $units, array $arguments ) {
		if ( isset( $arguments['heading'] ) && '' !== trim( (string) $arguments['heading'] ) ) {
			$want  = strtolower( trim( wp_strip_all_tags( (string) $arguments['heading'] ) ) );
			$match = -1;
			foreach ( $units as $i => $unit ) {
				if ( 'heading' !== $unit['type'] ) {
					continue;
				}
				$text = strtolower( trim( wp_strip_all_tags( $unit['raw'] ) ) );
				if ( $text === $want ) {
					return $i;
				}
				if ( -1 === $match && false !== strpos( $text, $want ) ) {
					$match = $i;
				}
			}
			if ( -1 !== $match ) {
				return $match;
			}
			return __( 'No heading with that text. Call outline to see the headings.', 'smarto-smart-mcp' );
		}
		$i = (int) ( $arguments['heading_index'] ?? -1 );
		$i = $this->map[ $i ] ?? -1;
		if ( ! isset( $units[ $i ] ) || 'heading' !== $units[ $i ]['type'] ) {
			return __( 'heading_index must be the index of a heading from outline.', 'smarto-smart-mcp' );
		}
		return $i;
	}

	/**
	 * Index after the last unit of a heading's section (next heading of the same or higher level).
	 *
	 * @param array<int, array<string, mixed>> $units   Units.
	 * @param int                              $heading Heading index.
	 */
	private function section_end( array $units, int $heading ): int {
		$count = count( $units );
		for ( $i = $heading + 1; $i < $count; $i++ ) {
			if ( 'heading' === $units[ $i ]['type'] && $units[ $i ]['level'] <= $units[ $heading ]['level'] ) {
				return $i;
			}
		}
		return $count;
	}

	/**
	 * Unit index an image goes after.
	 *
	 * @param array<int, array<string, mixed>> $units    Units.
	 * @param int                              $heading  Heading index.
	 * @param string                           $position Position.
	 */
	private function image_position( array $units, int $heading, string $position ): int {
		$end = $this->section_end( $units, $heading );
		if ( 'end_of_section' === $position ) {
			return $end - 1;
		}
		if ( 'after_first_paragraph' === $position && isset( $units[ $heading + 1 ] ) && $heading + 1 < $end && 'paragraph' === $units[ $heading + 1 ]['type'] ) {
			return $heading + 1;
		}
		return $heading;
	}

	/**
	 * Turn new HTML into units in the post's format.
	 *
	 * @param string                    $html   Clean HTML.
	 * @param bool                      $blocks Block content.
	 * @param array<string, mixed>|null $old    Unit being replaced, if any.
	 * @return array<int, array<string, mixed>>
	 */
	private function new_units( string $html, bool $blocks, ?array $old ): array {
		if ( $blocks && false !== strpos( $html, '<!-- wp:' ) ) {
			return $this->block_units( $html );
		}
		if ( ! preg_match( '#^\s*<#', $html ) ) {
			$html = ( $old && 'heading' === $old['type'] ) ? '<h' . $old['level'] . '>' . trim( $html ) . '</h' . $old['level'] . '>' : '<p>' . trim( $html ) . '</p>';
		}
		$units = $this->classic_units( $html );
		if ( ! $blocks ) {
			return $units;
		}
		foreach ( $units as &$unit ) {
			if ( 'heading' === $unit['type'] ) {
				$inner       = preg_replace( '#^<h[1-6][^>]*>(.*)</h[1-6]>$#is', '$1', $unit['raw'] );
				$attrs       = 2 === $unit['level'] ? '' : ' {"level":' . $unit['level'] . '}';
				$unit['raw'] = '<!-- wp:heading' . $attrs . " -->\n<h" . $unit['level'] . ' class="wp-block-heading">' . $inner . '</h' . $unit['level'] . ">\n<!-- /wp:heading -->";
			} elseif ( preg_match( '#^<p[\s>]#i', $unit['raw'] ) ) {
				$unit['raw'] = "<!-- wp:paragraph -->\n" . $unit['raw'] . "\n<!-- /wp:paragraph -->";
			} elseif ( preg_match( '#^<(ul|ol)[\s>]#i', $unit['raw'], $m ) ) {
				$list         = preg_replace( '#<li([^>]*)>(.*?)</li>#is', "<!-- wp:list-item -->\n<li\$1>\$2</li>\n<!-- /wp:list-item -->", $unit['raw'] );
				$unit['raw']  = '<!-- wp:list' . ( 'ol' === strtolower( $m[1] ) ? ' {"ordered":true}' : '' ) . " -->\n" . preg_replace( '#^<(ul|ol)([^>]*)>#i', '<$1 class="wp-block-list"$2>', $list ) . "\n<!-- /wp:list -->";
				$unit['type'] = 'list';
			}
		}
		unset( $unit );
		return $units;
	}

	/**
	 * Image markup for insert_image.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param bool                 $blocks    Block content.
	 * @return array<string, mixed>|string Unit, or an error message.
	 */
	private function image_unit( array $arguments, bool $blocks ) {
		$id = (int) ( $arguments['image_id'] ?? 0 );
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return __( 'image_id must be an image in the media library (upload it with media_upload first).', 'smarto-smart-mcp' );
		}
		$src = wp_get_attachment_image_src( $id, 'large' );
		if ( ! $src ) {
			return __( 'The image file could not be found.', 'smarto-smart-mcp' );
		}
		$alt     = sanitize_text_field( (string) ( $arguments['alt'] ?? '' ) );
		$alt     = '' !== $alt ? $alt : (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		$alt     = '' !== $alt ? $alt : get_the_title( $id );
		$caption = sanitize_text_field( (string) ( $arguments['caption'] ?? wp_get_attachment_caption( $id ) ) );
		$url     = esc_url( $src[0] );

		if ( $blocks ) {
			$figcaption = '' !== $caption ? '<figcaption class="wp-element-caption">' . esc_html( $caption ) . '</figcaption>' : '';
			$raw        = '<!-- wp:image {"id":' . $id . ',"sizeSlug":"large","linkDestination":"none"} -->' . "\n"
				. '<figure class="wp-block-image size-large"><img src="' . $url . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $id . '"/>' . $figcaption . '</figure>' . "\n"
				. '<!-- /wp:image -->';
		} else {
			$img = '<img class="' . ( '' !== $caption ? '' : 'aligncenter ' ) . 'size-large wp-image-' . $id . '" src="' . $url . '" alt="' . esc_attr( $alt ) . '" width="' . (int) $src[1] . '" height="' . (int) $src[2] . '" />';
			$raw = '' !== $caption ? '[caption id="attachment_' . $id . '" align="aligncenter" width="' . (int) $src[1] . '"]' . $img . ' ' . esc_html( $caption ) . '[/caption]' : $img;
		}

		return array(
			'type'  => 'image',
			'level' => 0,
			'raw'   => $raw,
		);
	}
}
