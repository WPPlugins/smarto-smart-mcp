<?php
/**
 * Elementor widget operations — add free/pro widgets, update widgets, stock images.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Tree;
use SmartMCP\Services\Elementor_Widget_Normalizer;
use WP_User;

/**
 * Add, update, and manage Elementor widgets: free, Pro, stock images.
 */
class Elementor_Widget_Tool extends Abstract_Tool {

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
		return 'elementor_widget';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Add and update Elementor widgets: free widgets, Pro widgets, stock images, and SVG icons.', 'smarto-smart-mcp' );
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
				'action'       => array(
					'type'        => 'string',
					'enum'        => array(
						'add_free_widget', 'add_pro_widget', 'update_widget',
						'add_stock_image', 'upload_svg_icon', 'import_media',
						'add_heading_widget', 'add_text_widget', 'add_image_widget',
						'add_button_widget', 'add_divider_widget', 'add_spacer_widget',
						'add_icon_widget', 'add_icon_list_widget', 'add_video_widget',
						'add_google_maps_widget', 'add_progress_bar_widget',
						'add_counter_widget', 'add_accordion_widget', 'add_tabs_widget',
						'add_testimonial_widget', 'add_atomic_widget',
					),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'page_id'      => array(
					'type'        => 'integer',
					'description' => __( 'Page/post ID.', 'smarto-smart-mcp' ),
				),
				'element_id'   => array(
					'type'        => 'string',
					'description' => __( 'Target element/widget ID (update_widget).', 'smarto-smart-mcp' ),
				),
				'parent_id'    => array(
					'type'        => 'string',
					'description' => __( 'Parent element ID to add widget under.', 'smarto-smart-mcp' ),
				),
				'position'     => array(
					'type'        => 'integer',
					'description' => __( 'Position in parent (0 = first child). Omit to append at the end.', 'smarto-smart-mcp' ),
				),
				'widget_type'  => array(
					'type'        => 'string',
					'description' => __( 'Widget type (e.g. heading, text-editor, image, button, icon-box).', 'smarto-smart-mcp' ),
				),
				'settings'     => array(
					'type'        => 'object',
					'description' => __( 'Widget settings as key-value object.', 'smarto-smart-mcp' ),
				),
				'styles'       => array(
					'type'        => 'object',
					'description' => __( 'V4 atomic styles (add_atomic_widget).', 'smarto-smart-mcp' ),
				),
				'interactions' => array(
					'type'        => 'array',
					'description' => __( 'V4 interactions array (add_atomic_widget).', 'smarto-smart-mcp' ),
				),
				'label'        => array(
					'type'        => 'string',
					'description' => __( 'Widget label in Navigator.', 'smarto-smart-mcp' ),
				),
				'image_url'    => array(
					'type'        => 'string',
					'description' => __( 'Stock image URL (add_stock_image) or media URL (import_media).', 'smarto-smart-mcp' ),
				),
				'svg_content'  => array(
					'type'        => 'string',
					'description' => __( 'SVG markup content (upload_svg_icon).', 'smarto-smart-mcp' ),
				),
				'icon_name'    => array(
					'type'        => 'string',
					'description' => __( 'Name for the SVG icon.', 'smarto-smart-mcp' ),
				),
				// Widget factory convenience fields.
				'heading'      => array(
					'type'        => 'string',
					'description' => __( 'Heading text (add_heading_widget).', 'smarto-smart-mcp' ),
				),
				'heading_tag'  => array(
					'type'        => 'string',
					'enum'        => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ),
					'description' => __( 'Heading HTML tag.', 'smarto-smart-mcp' ),
				),
				'text'         => array(
					'type'        => 'string',
					'description' => __( 'Text content (add_text_widget).', 'smarto-smart-mcp' ),
				),
				'button_text'  => array(
					'type'        => 'string',
					'description' => __( 'Button text (add_button_widget).', 'smarto-smart-mcp' ),
				),
				'button_url'   => array(
					'type'        => 'string',
					'description' => __( 'Button URL.', 'smarto-smart-mcp' ),
				),
				'image_id'     => array(
					'type'        => 'integer',
					'description' => __( 'Media Library attachment ID (add_image_widget).', 'smarto-smart-mcp' ),
				),
				'icon_class'   => array(
					'type'        => 'string',
					'description' => __( 'Icon CSS class (e.g. "fas fa-star", "fab fa-facebook").', 'smarto-smart-mcp' ),
				),
				'view'         => array(
					'type'        => 'string',
					'enum'        => array( 'traditional', 'inline' ),
					'description' => __( 'Icon list layout (add_icon_list_widget).', 'smarto-smart-mcp' ),
				),
				'video_url'    => array(
					'type'        => 'string',
					'description' => __( 'YouTube/Vimeo URL (add_video_widget).', 'smarto-smart-mcp' ),
				),
				'map_address'  => array(
					'type'        => 'string',
					'description' => __( 'Location address (add_google_maps_widget).', 'smarto-smart-mcp' ),
				),
				'progress'     => array(
					'type'        => 'integer',
					'description' => __( 'Progress percentage 0-100 (add_progress_bar_widget).', 'smarto-smart-mcp' ),
				),
				'counter'      => array(
					'type'        => 'integer',
					'description' => __( 'Counter number (add_counter_widget).', 'smarto-smart-mcp' ),
				),
				'counter_prefix' => array(
					'type'        => 'string',
					'description' => __( 'Counter prefix text.', 'smarto-smart-mcp' ),
				),
				'counter_suffix' => array(
					'type'        => 'string',
					'description' => __( 'Counter suffix text.', 'smarto-smart-mcp' ),
				),
				'items'        => array(
					'type'        => 'array',
					'description' => __( 'Array of items (for accordion, tabs, icon-list, testimonials).', 'smarto-smart-mcp' ),
				),
				'author_name'  => array(
					'type'        => 'string',
					'description' => __( 'Author name (add_testimonial_widget).', 'smarto-smart-mcp' ),
				),
				'author_image' => array(
					'type'        => 'integer',
					'description' => __( 'Author image attachment ID.', 'smarto-smart-mcp' ),
				),
				'align'        => array(
					'type'        => 'string',
					'enum'        => array( 'left', 'center', 'right', 'justify' ),
					'description' => __( 'Alignment for the widget.', 'smarto-smart-mcp' ),
				),
				'color'        => array(
					'type'        => 'string',
					'description' => __( 'Text/primary color (hex or global color ID).', 'smarto-smart-mcp' ),
				),
				'background_color' => array(
					'type'        => 'string',
					'description' => __( 'Background color hex.', 'smarto-smart-mcp' ),
				),
				'size'         => array(
					'type'        => 'string',
					'description' => __( 'Size setting (e.g. "sm", "md", "lg", "xl").', 'smarto-smart-mcp' ),
				),
				'spacer_height' => array(
					'type'        => 'integer',
					'description' => __( 'Spacer height in pixels (add_spacer_widget).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action', 'page_id' ),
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
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->error( __( 'Elementor is not active on this site.', 'smarto-smart-mcp' ) );
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'add_free_widget'       => $this->add_widget( $arguments, false ),
			'add_pro_widget'        => $this->add_widget( $arguments, true ),
			'update_widget'         => $this->update_widget( $arguments ),
			'add_stock_image'       => $this->add_stock_image( $arguments ),
			'upload_svg_icon'       => $this->upload_svg_icon( $arguments ),
			'import_media'          => $this->import_media( $arguments ),
			'add_heading_widget'    => $this->add_heading_widget( $arguments ),
			'add_text_widget'       => $this->add_text_widget( $arguments ),
			'add_image_widget'      => $this->add_image_widget( $arguments ),
			'add_button_widget'     => $this->add_button_widget( $arguments ),
			'add_divider_widget'    => $this->add_divider_widget( $arguments ),
			'add_spacer_widget'     => $this->add_spacer_widget( $arguments ),
			'add_icon_widget'       => $this->add_icon_widget( $arguments ),
			'add_icon_list_widget'  => $this->add_icon_list_widget( $arguments ),
			'add_video_widget'      => $this->add_video_widget( $arguments ),
			'add_google_maps_widget' => $this->add_google_maps_widget( $arguments ),
			'add_progress_bar_widget' => $this->add_progress_bar_widget( $arguments ),
			'add_counter_widget'    => $this->add_counter_widget( $arguments ),
			'add_accordion_widget'  => $this->add_accordion_widget( $arguments ),
			'add_tabs_widget'       => $this->add_tabs_widget( $arguments ),
			'add_testimonial_widget' => $this->add_testimonial_widget( $arguments ),
			'add_atomic_widget'    => $this->add_atomic_widget( $arguments ),
			default                 => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Add a widget to a page.
	 *
	 * @param array $args   Arguments.
	 * @param bool  $is_pro Whether this is a Pro widget.
	 * @return array<string, mixed>
	 */
	private function add_widget( array $args, bool $is_pro ): array {
		$page_id     = (int) ( $args['page_id'] ?? 0 );
		$widget_type = sanitize_key( (string) ( $args['widget_type'] ?? '' ) );

		if ( '' === $widget_type ) {
			return $this->error( __( 'widget_type is required (e.g. heading, text-editor).', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$settings = is_array( $args['settings'] ?? null ) ? $args['settings'] : array();
		$settings = Elementor_Widget_Normalizer::normalize( $widget_type, $settings );

		$widget = array(
			'id'         => Elementor_Tree::generate_id(),
			'elType'     => 'widget',
			'widgetType' => $widget_type,
			'settings'   => array_merge(
				array( '_title' => sanitize_text_field( (string) ( $args['label'] ?? $widget_type ) ) ),
				$settings
			),
			'elements'   => array(),
		);

		if ( isset( $args['styles'] ) && is_array( $args['styles'] ) ) {
			$widget['styles'] = $args['styles'];
		}
		if ( isset( $args['interactions'] ) && is_array( $args['interactions'] ) ) {
			$widget['interactions'] = $args['interactions'];
		}

		$parent_id = isset( $args['parent_id'] ) ? sanitize_key( (string) $args['parent_id'] ) : '';
		$position  = isset( $args['position'] ) ? (int) $args['position'] : null;

		if ( '' === $parent_id ) {
			// Default to the first column/container when no parent is given.
			$parent_id = Elementor_Tree::find_first_container( $elements );

			if ( null === $parent_id ) {
				return $this->error( __( 'No column found to add the widget. Add a section or container first.', 'smarto-smart-mcp' ) );
			}
		}

		$inserted = Elementor_Tree::insert( $elements, $parent_id, $widget, $position );

		if ( is_wp_error( $inserted ) ) {
			return $this->error( $inserted->get_error_message() );
		}

		$saved = Elementor_Tree::save( $page_id, $inserted );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'widget_id'   => $widget['id'],
			'widget_type' => $widget_type,
			'page_id'     => $page_id,
			'is_pro'      => $is_pro,
		) );
	}

	/**
	 * Add an atomic (V4) widget such as e-heading, e-image, or e-button.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_atomic_widget( array $args ): array {
		$widget_type = sanitize_key( (string) ( $args['widget_type'] ?? '' ) );

		if ( '' === $widget_type || ! str_starts_with( $widget_type, 'e-' ) ) {
			return $this->error( __( 'widget_type must be an atomic type (e.g. e-heading, e-image, e-button).', 'smarto-smart-mcp' ) );
		}

		return $this->add_widget( $args, false );
	}

	/**
	 * Update a widget's settings.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_widget( array $args ): array {
		$page_id    = (int) ( $args['page_id'] ?? 0 );
		$element_id = sanitize_key( (string) ( $args['element_id'] ?? '' ) );
		$settings   = $args['settings'] ?? array();

		if ( ! $page_id || '' === $element_id || ! is_array( $settings ) ) {
			return $this->error( __( 'page_id, element_id, and settings are required.', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Tree::load( $page_id );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$updated = Elementor_Tree::update( $elements, $element_id, $settings );

		if ( is_wp_error( $updated ) ) {
			return $this->error( $updated->get_error_message() );
		}

		$saved = Elementor_Tree::save( $page_id, $updated );

		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}

		return $this->success( array(
			'updated'    => true,
			'element_id' => $element_id,
			'page_id'    => $page_id,
		) );
	}

	/**
	 * Add a stock image widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_stock_image( array $args ): array {
		$page_id   = (int) ( $args['page_id'] ?? 0 );
		$image_url = esc_url_raw( (string) ( $args['image_url'] ?? '' ) );

		if ( '' === $image_url ) {
			return $this->error( __( 'image_url is required.', 'smarto-smart-mcp' ) );
		}

		// Download the image to Media Library.
		$tmp = download_url( $image_url );
		if ( is_wp_error( $tmp ) ) {
			return $this->error( $tmp->get_error_message() );
		}

		$file_array = array(
			'name'     => basename( $image_url ),
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file_array, $page_id );

		if ( is_wp_error( $attachment_id ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp file from download_url() lives outside uploads; wp_delete_file() does not apply.
			@unlink( $tmp );
			return $this->error( $attachment_id->get_error_message() );
		}

		// Add image widget to the page.
		return $this->add_widget( array(
			'page_id'     => $page_id,
			'widget_type' => 'image',
			'settings'    => array(
				'image' => array(
					'id'  => $attachment_id,
					'url' => wp_get_attachment_url( $attachment_id ),
				),
			),
			'label'       => __( 'Stock Image', 'smarto-smart-mcp' ),
			'parent_id'   => $args['parent_id'] ?? '',
			'position'    => isset( $args['position'] ) ? (int) $args['position'] : null,
		) );
	}

	/**
	 * Upload an SVG icon to Media Library.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function upload_svg_icon( array $args ): array {
		$svg_content = isset( $args['svg_content'] ) ? (string) $args['svg_content'] : '';
		$icon_name   = isset( $args['icon_name'] ) ? sanitize_file_name( (string) $args['icon_name'] ) : 'icon.svg';

		if ( '' === $svg_content ) {
			return $this->error( __( 'svg_content is required.', 'smarto-smart-mcp' ) );
		}

		// Validate SVG.
		if ( false === stripos( $svg_content, '<svg' ) ) {
			return $this->error( __( 'Invalid SVG content.', 'smarto-smart-mcp' ) );
		}

		$uploads = wp_upload_dir();
		$filename = wp_unique_filename( $uploads['path'], $icon_name );
		$filepath = $uploads['path'] . '/' . $filename;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $filepath, $svg_content );

		$attachment = array(
			'post_title'     => $icon_name,
			'post_mime_type' => 'image/svg+xml',
			'guid'           => $uploads['url'] . '/' . $filename,
		);

		$attachment_id = wp_insert_attachment( $attachment, $filepath );
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		wp_generate_attachment_metadata( $attachment_id, $filepath );

		return $this->success( array(
			'attachment_id' => $attachment_id,
			'url'           => $uploads['url'] . '/' . $filename,
			'filename'      => $filename,
		) );
	}

	/**
	 * Import a media file from a URL into the WordPress Media Library.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function import_media( array $args ): array {
		$image_url = esc_url_raw( (string) ( $args['image_url'] ?? '' ) );

		if ( '' === $image_url ) {
			return $this->error( __( 'image_url is required.', 'smarto-smart-mcp' ) );
		}

		$tmp = download_url( $image_url );
		if ( is_wp_error( $tmp ) ) {
			return $this->error( $tmp->get_error_message() );
		}

		$file_array = array(
			'name'     => basename( $image_url ),
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file_array, 0 );

		if ( is_wp_error( $attachment_id ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp file from download_url() lives outside uploads; wp_delete_file() does not apply.
			@unlink( $tmp );
			return $this->error( $attachment_id->get_error_message() );
		}

		return $this->success( array(
			'attachment_id' => $attachment_id,
			'url'           => wp_get_attachment_url( $attachment_id ),
			'filename'      => basename( $image_url ),
		) );
	}

	// -------------------------------------------------------------------------
	// Widget Factory — convenience methods for common widgets
	// -------------------------------------------------------------------------

	/**
	 * Add a heading widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_heading_widget( array $args ): array {
		$heading    = isset( $args['heading'] ) ? (string) $args['heading'] : __( 'Heading', 'smarto-smart-mcp' );
		$heading_tag = $args['heading_tag'] ?? 'h2';

		$settings = array( 'title' => $heading, 'header_size' => $heading_tag );
		if ( isset( $args['align'] ) ) { $settings['align'] = $args['align']; }
		if ( isset( $args['color'] ) ) { $settings['title_color'] = $args['color']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'heading',
			'settings'    => $settings,
			'label'       => __( 'Heading', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a text editor widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_text_widget( array $args ): array {
		$text = isset( $args['text'] ) ? (string) $args['text'] : '';

		$settings = array( 'editor' => wp_kses_post( $text ) );
		if ( isset( $args['color'] ) ) { $settings['text_color'] = $args['color']; }
		if ( isset( $args['align'] ) ) { $settings['align'] = $args['align']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'text-editor',
			'settings'    => $settings,
			'label'       => __( 'Text', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add an image widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_image_widget( array $args ): array {
		$image_id = (int) ( $args['image_id'] ?? 0 );
		$settings = array();

		if ( $image_id ) {
			$settings['image'] = array(
				'id'  => $image_id,
				'url' => wp_get_attachment_url( $image_id ),
			);
		}
		if ( isset( $args['align'] ) ) { $settings['align'] = $args['align']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'image',
			'settings'    => $settings,
			'label'       => __( 'Image', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a button widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_button_widget( array $args ): array {
		$button_text = isset( $args['button_text'] ) ? (string) $args['button_text'] : __( 'Click here', 'smarto-smart-mcp' );
		$button_url  = isset( $args['button_url'] ) ? esc_url( (string) $args['button_url'] ) : '';

		$settings = array( 'text' => $button_text );
		if ( $button_url ) { $settings['link'] = array( 'url' => $button_url ); }
		if ( isset( $args['align'] ) ) { $settings['align'] = $args['align']; }
		if ( isset( $args['color'] ) ) { $settings['button_text_color'] = $args['color']; }
		if ( isset( $args['background_color'] ) && '' !== $args['background_color'] ) {
			$settings['background_background'] = 'classic';
			$settings['background_color']      = $args['background_color'];
		}
		if ( isset( $args['size'] ) ) { $settings['size'] = $args['size']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'button',
			'settings'    => $settings,
			'label'       => __( 'Button', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a divider widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_divider_widget( array $args ): array {
		$settings = array();
		if ( isset( $args['color'] ) ) { $settings['divider_color'] = $args['color']; }
		if ( isset( $args['align'] ) ) { $settings['align'] = $args['align']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'divider',
			'settings'    => $settings,
			'label'       => __( 'Divider', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a spacer widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_spacer_widget( array $args ): array {
		$settings = array(
			'spacer_height' => array(
				'size' => isset( $args['spacer_height'] ) ? (int) $args['spacer_height'] : 50,
				'unit' => 'px',
			),
		);

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'spacer',
			'settings'    => $settings,
			'label'       => __( 'Spacer', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add an icon widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_icon_widget( array $args ): array {
		$icon_class = isset( $args['icon_class'] ) ? sanitize_text_field( (string) $args['icon_class'] ) : 'fas fa-star';
		$settings   = array( 'selected_icon' => Elementor_Widget_Normalizer::build_selected_icon( $icon_class ) );
		if ( isset( $args['align'] ) ) { $settings['align'] = $args['align']; }
		if ( isset( $args['color'] ) ) { $settings['primary_color'] = $args['color']; }
		if ( isset( $args['size'] ) ) { $settings['size'] = $args['size']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'icon',
			'settings'    => $settings,
			'label'       => __( 'Icon', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add an icon list widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_icon_list_widget( array $args ): array {
		$items        = $args['items'] ?? array();
		$default_icon = isset( $args['icon_class'] ) ? sanitize_text_field( (string) $args['icon_class'] ) : 'fas fa-check';

		$icon_list = array();
		foreach ( $items as $i => $item ) {
			$entry = array(
				'_id'  => is_array( $item ) ? ( $item['_id'] ?? 'item_' . $i ) : 'item_' . $i,
				'text' => is_string( $item ) ? $item : ( is_array( $item ) ? ( $item['text'] ?? '' ) : '' ),
			);

			if ( is_array( $item ) && isset( $item['selected_icon'] ) && is_array( $item['selected_icon'] ) && ! empty( $item['selected_icon']['value'] ) ) {
				$entry['selected_icon'] = $item['selected_icon'];
			} else {
				$icon = is_array( $item ) && ! empty( $item['icon'] ) && is_string( $item['icon'] )
					? $item['icon']
					: $default_icon;

				$entry['selected_icon'] = Elementor_Widget_Normalizer::build_selected_icon( $icon );
			}

			if ( is_array( $item ) && ! empty( $item['link'] ) ) {
				$entry['link'] = $item['link'];
			}

			$icon_list[] = $entry;
		}

		$settings = array( 'icon_list' => $icon_list );

		if ( isset( $args['view'] ) && in_array( $args['view'], array( 'traditional', 'inline' ), true ) ) {
			$settings['view'] = $args['view'];
		}

		if ( isset( $args['color'] ) ) { $settings['text_color'] = $args['color']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'icon-list',
			'settings'    => $settings,
			'label'       => __( 'Icon List', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a video widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_video_widget( array $args ): array {
		$video_url = isset( $args['video_url'] ) ? esc_url( (string) $args['video_url'] ) : '';

		if ( '' === $video_url ) {
			return $this->error( __( 'video_url is required.', 'smarto-smart-mcp' ) );
		}

		$settings = array();
		if ( false !== strpos( $video_url, 'youtube' ) || false !== strpos( $video_url, 'youtu.be' ) ) {
			$settings['youtube_url'] = $video_url;
		} elseif ( false !== strpos( $video_url, 'vimeo' ) ) {
			$settings['vimeo_url'] = $video_url;
		} else {
			$settings['youtube_url'] = $video_url;
		}

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'video',
			'settings'    => $settings,
			'label'       => __( 'Video', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a Google Maps widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_google_maps_widget( array $args ): array {
		$address = isset( $args['map_address'] ) ? sanitize_text_field( (string) $args['map_address'] ) : '';

		if ( '' === $address ) {
			return $this->error( __( 'map_address is required.', 'smarto-smart-mcp' ) );
		}

		$settings = array( 'address' => $address );
		if ( isset( $args['spacer_height'] ) ) {
			$settings['height'] = array( 'size' => (int) $args['spacer_height'], 'unit' => 'px' );
		}

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'google_maps',
			'settings'    => $settings,
			'label'       => __( 'Google Maps', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a progress bar widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_progress_bar_widget( array $args ): array {
		$progress = max( 0, min( 100, (int) ( $args['progress'] ?? 50 ) ) );

		$settings = array(
			'percent' => array( 'size' => $progress, 'unit' => '%' ),
		);
		if ( isset( $args['title'] ) ) { $settings['title'] = (string) $args['title']; }
		if ( isset( $args['color'] ) ) { $settings['bar_color'] = $args['color']; }
		if ( isset( $args['background_color'] ) ) { $settings['background_color'] = $args['background_color']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'progress',
			'settings'    => $settings,
			'label'       => __( 'Progress Bar', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a counter widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_counter_widget( array $args ): array {
		$settings = array(
			'starting_number' => 0,
			'ending_number'   => isset( $args['counter'] ) ? (int) $args['counter'] : 100,
		);
		if ( isset( $args['counter_prefix'] ) ) { $settings['prefix'] = (string) $args['counter_prefix']; }
		if ( isset( $args['counter_suffix'] ) ) { $settings['suffix'] = (string) $args['counter_suffix']; }
		if ( isset( $args['title'] ) ) { $settings['title'] = (string) $args['title']; }
		if ( isset( $args['color'] ) ) { $settings['number_color'] = $args['color']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'counter',
			'settings'    => $settings,
			'label'       => __( 'Counter', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add an accordion widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_accordion_widget( array $args ): array {
		$items = $args['items'] ?? array();
		$tabs  = array();

		foreach ( $items as $i => $item ) {
			if ( is_array( $item ) ) {
				$tabs[] = array(
					'_id'       => 'tab_' . $i,
					'tab_title'   => $item['title'] ?? (string) ( $item[0] ?? '' ),
					'tab_content' => $item['content'] ?? (string) ( $item[1] ?? '' ),
				);
			}
		}

		if ( empty( $tabs ) ) {
			return $this->error( __( 'items array with title and content is required.', 'smarto-smart-mcp' ) );
		}

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'accordion',
			'settings'    => array( 'tabs' => $tabs ),
			'label'       => __( 'Accordion', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a tabs widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_tabs_widget( array $args ): array {
		$items = $args['items'] ?? array();
		$tabs  = array();

		foreach ( $items as $i => $item ) {
			if ( is_array( $item ) ) {
				$tabs[] = array(
					'_id'       => 'tab_' . $i,
					'tab_title'   => $item['title'] ?? (string) ( $item[0] ?? '' ),
					'tab_content' => $item['content'] ?? (string) ( $item[1] ?? '' ),
				);
			}
		}

		if ( empty( $tabs ) ) {
			return $this->error( __( 'items array with title and content is required.', 'smarto-smart-mcp' ) );
		}

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'tabs',
			'settings'    => array( 'tabs' => $tabs ),
			'label'       => __( 'Tabs', 'smarto-smart-mcp' ),
		) ), false );
	}

	/**
	 * Add a testimonial widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function add_testimonial_widget( array $args ): array {
		$settings = array(
			'testimonial_content' => isset( $args['text'] ) ? wp_kses_post( (string) $args['text'] ) : '',
			'testimonial_name'    => isset( $args['author_name'] ) ? sanitize_text_field( (string) $args['author_name'] ) : '',
		);

		$image_id = (int) ( $args['author_image'] ?? 0 );
		if ( $image_id ) {
			$settings['testimonial_image'] = array(
				'id'  => $image_id,
				'url' => wp_get_attachment_url( $image_id ),
			);
		}

		if ( isset( $args['align'] ) ) { $settings['align'] = $args['align']; }

		return $this->add_widget( array_merge( $args, array(
			'widget_type' => 'testimonial',
			'settings'    => $settings,
			'label'       => __( 'Testimonial', 'smarto-smart-mcp' ),
		) ), false );
	}

}