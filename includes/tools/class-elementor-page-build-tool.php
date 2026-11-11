<?php
/**
 * Build a complete Elementor page from JSON structure.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Data;
use SmartMCP\Services\Elementor_Tree;
use WP_User;

/**
 * Build a complete Elementor page from a JSON structure. Creates the page,
 * writes proper _elementor_data with sections/columns/widgets, and clears
 * the CSS cache. This is the main tool for creating native Elementor pages.
 */
class Elementor_Page_Build_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_page_build';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Build a complete Elementor page from a JSON structure. Without page_id it creates a new page. With page_id it edits that existing page instead: mode "replace" (default) swaps the whole layout, mode "append" adds the sections after the current ones. The previous layout is backed up first. The saved layout is read back and verified. Elementor 4 (atomic) pages: use elType e-flexbox or e-div-block for layout and widgetType e-heading, e-paragraph, e-button, e-image and so on. Give their settings as plain values (title, paragraph, text, tag, link {destination}, image {src: {id}}) and add a styles object per node with plain CSS values, e.g. {"desktop": {"font-size": "64px", "background-image": 20, "background-size": "cover"}, "mobile": {"font-size": "38px"}, "hover": {"color": "#9B2C5F"}}. Everything is converted and checked against the Elementor schema in one call.', 'smarto-smart-mcp' );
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
				'title'         => array(
					'type'        => 'string',
					'description' => __( 'Page title. Required for a new page; optional with page_id (renames the page).', 'smarto-smart-mcp' ),
				),
				'page_id'       => array(
					'type'        => 'integer',
					'description' => __( 'Edit this existing page or post instead of creating a new one.', 'smarto-smart-mcp' ),
				),
				'mode'          => array(
					'type'        => 'string',
					'enum'        => array( 'replace', 'append' ),
					'description' => __( 'With page_id: replace the whole layout (default) or append the sections after the existing ones.', 'smarto-smart-mcp' ),
				),
				'sections'      => array(
					'type'        => 'array',
					'description' => __( 'Array of section/container elements, or a single element object. Each element is a native Elementor node.', 'smarto-smart-mcp' ),
					'items'       => array(
						'type'       => 'object',
						'required'   => array( 'elType', 'settings', 'elements' ),
						'properties' => array(
							'id'         => array(
								'type'        => 'string',
								'description' => __( 'Unique element ID (auto-generated when omitted).', 'smarto-smart-mcp' ),
							),
							'elType'     => array(
								'type'        => 'string',
								'enum'        => array( 'section', 'column', 'container', 'widget', 'e-flexbox', 'e-div-block', 'e-grid' ),
								'description' => __( 'Element type. Prefer "container" for classic pages, and e-flexbox or e-div-block for Elementor 4 (atomic) layouts.', 'smarto-smart-mcp' ),
							),
							'widgetType' => array(
								'type'        => 'string',
								'description' => __( 'Required for widget nodes (e.g. heading, text-editor, button, image, or e-heading, e-paragraph, e-button, e-image).', 'smarto-smart-mcp' ),
							),
							'styles'     => array(
								'type'        => 'object',
								'description' => __( 'Elementor 4 nodes only: plain CSS values for this element, flat for desktop or grouped by desktop, tablet, mobile, hover. No CSS code.', 'smarto-smart-mcp' ),
							),
							'settings'   => array(
								'type'        => 'object',
								'description' => __( 'Elementor settings key-value object.', 'smarto-smart-mcp' ),
							),
							'elements'   => array(
								'type'        => 'array',
								'description' => __( 'Child nodes. Must be a list (not an associative object). May nest containers and widgets recursively.', 'smarto-smart-mcp' ),
								'items'       => array(
									'type'        => 'object',
									'description' => __( 'A nested Elementor node with the same shape as its parent.', 'smarto-smart-mcp' ),
								),
							),
						),
					),
				),
				'status'        => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish', 'pending' ),
					'description' => __( 'Page status. Defaults to draft.', 'smarto-smart-mcp' ),
				),
				'global_colors' => array(
					'type'        => 'object',
					'description' => __( 'Global colors from elementor_style_kit to reference by ID.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'sections' ),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param WP_User              $user      Invoking user.
	 * @return array<string, mixed>
	 */
	public function execute( array $arguments, WP_User $user ): array {
		$title    = isset( $arguments['title'] ) ? sanitize_text_field( (string) $arguments['title'] ) : '';
		$sections = isset( $arguments['sections'] ) ? $arguments['sections'] : array();
		$status   = isset( $arguments['status'] ) && in_array( $arguments['status'], array( 'draft', 'publish', 'pending' ), true )
			? $arguments['status'] : 'draft';
		$page_id  = isset( $arguments['page_id'] ) ? absint( $arguments['page_id'] ) : 0;
		$mode     = isset( $arguments['mode'] ) && 'append' === $arguments['mode'] ? 'append' : 'replace';

		if ( '' === $title && ! $page_id ) {
			return $this->error( __( 'A page title is required.', 'smarto-smart-mcp' ) );
		}

		// Accept a single section object (not wrapped in array) or an array of sections.
		if ( is_array( $sections ) && ! empty( $sections ) && isset( $sections['elType'] ) ) {
			$sections = array( $sections );
		}

		if ( ! is_array( $sections ) || empty( $sections ) ) {
			return $this->error( __( 'Provide sections as an array of section/container objects, or a single section object.', 'smarto-smart-mcp' ) );
		}

		$sections       = Elementor_Tree::ensure_ids( $sections );
		$sections       = $this->normalize_elements( $sections );
		$expected_count = Elementor_Tree::count_elements( $sections );

		$validation = Elementor_Data::validate( $sections );

		if ( is_wp_error( $validation ) ) {
			return $this->error( $validation->get_error_message() );
		}

		if ( $page_id ) {
			return $this->edit_existing( $page_id, $sections, $mode, $title, $user );
		}

		$json = Elementor_Data::encode( $sections );

		if ( is_wp_error( $json ) ) {
			return $this->error( $json->get_error_message() );
		}

		$post_id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_type'    => 'page',
				'post_status'  => $status,
				'post_author'  => $user->ID,
				'post_content' => '',
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $this->error( $post_id->get_error_message() );
		}

		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_template_type', 'wp-page' );
		update_post_meta( $post_id, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $post_id, '_elementor_data', wp_slash( $json ) );
		update_post_meta( $post_id, '_elementor_controls_usage', array() );

		Elementor_Tree::clear_cache();

		$verification = $this->verify_saved( $post_id, $expected_count );

		return $this->success(
			array(
				'id'           => $post_id,
				'created'      => true,
				'title'        => $title,
				'status'       => $status,
				'sections'     => count( $sections ),
				'layout_mode'  => Elementor_Data::detect_layout_mode( $sections ),
				'edit_url'     => get_edit_post_link( $post_id, 'raw' ),
				'view_url'     => get_permalink( $post_id ),
				'verification' => $verification,
				'message'      => __( 'Page built with native Elementor widgets.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Write the sections into an existing page.
	 *
	 * @param int                              $page_id  Page ID.
	 * @param array<int, array<string, mixed>> $sections New sections (validated).
	 * @param string                           $mode     replace or append.
	 * @param string                           $title    New title, or '' to keep it.
	 * @param WP_User                          $user     Acting user.
	 * @return array<string, mixed>
	 */
	private function edit_existing( int $page_id, array $sections, string $mode, string $title, WP_User $user ): array {
		$post = get_post( $page_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) ) {
			return $this->error( __( 'Page not found. Use a page or post ID, or leave page_id out to create a new page.', 'smarto-smart-mcp' ) );
		}
		if ( ! $user->has_cap( 'edit_post', $page_id ) ) {
			return $this->error( __( 'You are not allowed to edit this page.', 'smarto-smart-mcp' ) );
		}

		// Someone is editing this page in wp-admin or Elementor right now: do not overwrite their work.
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$lock = wp_check_post_lock( $page_id );
		if ( $lock && (int) $lock !== (int) $user->ID ) {
			$editor = get_userdata( (int) $lock );
			/* translators: %s: user display name. */
			return $this->error( sprintf( __( '%s is editing this page right now. Try again after they close the editor.', 'smarto-smart-mcp' ), $editor ? $editor->display_name : __( 'Another user', 'smarto-smart-mcp' ) ) );
		}

		$existing = array();
		$raw      = get_post_meta( $page_id, '_elementor_data', true );
		if ( '' !== $raw && null !== $raw ) {
			$decoded = Elementor_Data::decode( $raw );
			if ( is_wp_error( $decoded ) ) {
				if ( 'append' === $mode ) {
					return $this->error( __( 'The current layout cannot be read, so sections cannot be appended. Use mode "replace" instead.', 'smarto-smart-mcp' ) );
				}
			} else {
				$existing = $decoded;
			}
			// Keep the previous layout so the change can be undone.
			update_post_meta(
				$page_id,
				'_smartmcp_elementor_data_backup',
				wp_slash(
					array(
						'time'  => gmdate( 'c' ),
						'value' => is_string( $raw ) ? $raw : (string) wp_json_encode( $raw ),
					)
				)
			);
		}

		$tree           = 'append' === $mode ? array_merge( $existing, $sections ) : $sections;
		$expected_count = Elementor_Tree::count_elements( $tree );
		$json           = Elementor_Data::encode( $tree );
		if ( is_wp_error( $json ) ) {
			return $this->error( $json->get_error_message() );
		}

		if ( '' !== $title && $title !== $post->post_title ) {
			$updated = wp_update_post(
				array(
					'ID'         => $page_id,
					'post_title' => $title,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return $this->error( $updated->get_error_message() );
			}
		}

		update_post_meta( $page_id, '_elementor_edit_mode', 'builder' );
		if ( '' === (string) get_post_meta( $page_id, '_elementor_template_type', true ) ) {
			update_post_meta( $page_id, '_elementor_template_type', 'page' === $post->post_type ? 'wp-page' : 'wp-post' );
		}
		update_post_meta( $page_id, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta( $page_id, '_elementor_data', wp_slash( $json ) );

		Elementor_Tree::clear_cache();

		return $this->success(
			array(
				'id'           => $page_id,
				'created'      => false,
				'mode'         => $mode,
				'title'        => get_the_title( $page_id ),
				'status'       => get_post_status( $page_id ),
				'sections'     => count( $tree ),
				'edit_url'     => add_query_arg(
					array(
						'post'   => $page_id,
						'action' => 'elementor',
					),
					admin_url( 'post.php' )
				),
				'view_url'     => get_permalink( $page_id ),
				'preview_url'  => Content_Access::site_scheme( (string) get_preview_post_link( $page_id ) ),
				'verification' => $this->verify_saved( $page_id, $expected_count ),
				'backup_meta'  => $existing || '' !== $raw ? '_smartmcp_elementor_data_backup' : '',
				'message'      => 'append' === $mode ? __( 'Sections added to the existing page.', 'smarto-smart-mcp' ) : __( 'Page layout replaced. The previous layout is saved as a backup.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Read the saved tree back and verify it validates and matches expectations.
	 *
	 * @param int $post_id        Page ID.
	 * @param int $expected_count Expected element count.
	 * @return array<string, mixed>
	 */
	private function verify_saved( int $post_id, int $expected_count ): array {
		$raw   = get_post_meta( $post_id, '_elementor_data', true );
		$saved = Elementor_Data::decode( $raw );

		if ( is_wp_error( $saved ) ) {
			return array(
				'valid'         => false,
				'error'         => $saved->get_error_message(),
				'element_count' => 0,
			);
		}

		$valid = Elementor_Data::validate( $saved );
		$count = Elementor_Tree::count_elements( $saved );

		return array(
			'valid'         => ! is_wp_error( $valid ),
			'element_count' => $count,
			'count_matches' => $count === $expected_count,
			'error'         => is_wp_error( $valid ) ? $valid->get_error_message() : '',
		);
	}

	/**
	 * Recursively normalize all elements: fill in missing default keys
	 * that Elementor's PHP renderer expects on the frontend.
	 *
	 * - Columns always need _column_size and _inline_size.
	 * - Sections need content_width, padding defaults.
	 *
	 * @param array<int, array<string, mixed>> $elements Elements.
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize_elements( array $elements ): array {
		foreach ( $elements as &$element ) {
			if ( ! isset( $element['settings'] ) || ! is_array( $element['settings'] ) ) {
				$element['settings'] = array();
			}

			$el_type = $element['elType'] ?? '';

			if ( 'column' === $el_type ) {
				// _column_size is required by Elementor's column.php renderer.
				if ( ! isset( $element['settings']['_column_size'] ) ) {
					$element['settings']['_column_size'] = 100;
				}
				if ( ! isset( $element['settings']['_inline_size'] ) ) {
					$element['settings']['_inline_size'] = null;
				}
				if ( ! isset( $element['settings']['_inline_size_tablet'] ) ) {
					$element['settings']['_inline_size_tablet'] = null;
				}
				if ( ! isset( $element['settings']['_inline_size_mobile'] ) ) {
					$element['settings']['_inline_size_mobile'] = null;
				}
			}

			if ( 'section' === $el_type ) {
				if ( ! isset( $element['settings']['content_width'] ) ) {
					$element['settings']['content_width'] = 'boxed';
				}
				if ( ! isset( $element['settings']['padding'] ) ) {
					$element['settings']['padding'] = array(
						'unit'     => 'px',
						'top'      => '0',
						'right'    => '0',
						'bottom'   => '0',
						'left'     => '0',
						'isLinked' => true,
					);
				}
			}

			// Recurse into children.
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = $this->normalize_elements( $element['elements'] );
			}
		}
		return $elements;
	}
}
