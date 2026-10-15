<?php
/**
 * Create an Elementor-built page.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Creates a page and marks it as built with Elementor, with optional
 * initial sections (hero, services, about, contact) defined as
 * Elementor JSON data.
 */
class Elementor_Page_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_MEDIUM;
		$this->internal   = true;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_page_create';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Create a new page built with Elementor, with optional ready-made sections (hero, services, about, contact) and a template style. Only available when Elementor is active.', 'smarto-smart-mcp' );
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
				'title'      => array(
					'type'        => 'string',
					'description' => __( 'Page title.', 'smarto-smart-mcp' ),
				),
				'sections'   => array(
					'type'        => 'array',
					'items'       => array(
						'type' => 'string',
						'enum' => array( 'hero', 'services', 'about', 'contact', 'portfolio' ),
					),
					'description' => __( 'Sections to include, in order. Leave empty for a blank Elementor page.', 'smarto-smart-mcp' ),
				),
				'heading'    => array(
					'type'        => 'string',
					'description' => __( 'Main heading text for the hero section.', 'smarto-smart-mcp' ),
				),
				'subheading' => array(
					'type'        => 'string',
					'description' => __( 'Subheading/subtitle text.', 'smarto-smart-mcp' ),
				),
				'status'     => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish', 'pending' ),
					'description' => __( 'Page status. Defaults to draft.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'title' ),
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
		// Elementor must be active.
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->error( __( 'Elementor is not active on this site. Install and activate Elementor first.', 'smarto-smart-mcp' ) );
		}

		$title = sanitize_text_field( (string) ( $arguments['title'] ?? '' ) );

		if ( '' === $title ) {
			return $this->error( __( 'A page title is required.', 'smarto-smart-mcp' ) );
		}

		$status = isset( $arguments['status'] ) && in_array( $arguments['status'], array( 'draft', 'publish', 'pending' ), true )
			? $arguments['status']
			: 'draft';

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

		// Mark the page as built with Elementor.
		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_template_type', 'wp-page' );
		update_post_meta( $post_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.0.0' );

		// Build Elementor JSON data from the requested sections.
		$sections = isset( $arguments['sections'] ) && is_array( $arguments['sections'] )
			? array_map( 'sanitize_key', $arguments['sections'] )
			: array();

		$heading    = sanitize_text_field( (string) ( $arguments['heading'] ?? $title ) );
		$subheading = sanitize_text_field( (string) ( $arguments['subheading'] ?? '' ) );

		$elements = $this->build_elements( $sections, $heading, $subheading );

		if ( ! empty( $elements ) ) {
			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		}

		return $this->success(
			array(
				'id'        => (int) $post_id,
				'title'     => $title,
				'status'    => $status,
				'edit_url'  => get_edit_post_link( $post_id, 'raw' ),
				'view_url'  => get_permalink( $post_id ),
				'elementor' => true,
				'sections'  => $sections,
			)
		);
	}

	/**
	 * Build the Elementor JSON structure for the requested sections.
	 *
	 * @param array<int, string> $sections    Section keys.
	 * @param string             $heading     Hero heading.
	 * @param string             $subheading  Hero subheading.
	 * @return array<int, array<string, mixed>>
	 */
	private function build_elements( array $sections, string $heading, string $subheading ): array {
		$elements = array();
		$el_id    = 0;

		$next = function () use ( &$el_id ): string {
			return (string) ( ++$el_id );
		};

		$section = static function ( array $columns = array(), string $content_width = 'full', array $bg = array() ) use ( $next ): array {
			return array(
				'id'       => $next(),
				'elType'   => 'section',
				'settings' => array_merge(
					array(
						'content_width' => $content_width,
					),
					$bg
				),
				'elements' => $columns,
				'isInner'  => false,
			);
		};

		$column = static function ( array $widgets, string $width = '100' ) use ( $next ): array {
			return array(
				'id'       => $next(),
				'elType'   => 'column',
				'settings' => array(
					'_column_size' => $width,
					'_inline_size' => $width,
				),
				'elements' => $widgets,
				'isInner'  => false,
			);
		};

		$heading_widget = static function ( string $text, string $tag = 'h1', string $align = 'center' ) use ( $next ): array {
			return array(
				'id'         => $next(),
				'elType'     => 'widget',
				'widgetType' => 'heading',
				'settings'   => array(
					'title'       => $text,
					'header_size' => $tag,
					'align'       => $align,
				),
				'elements'   => array(),
			);
		};

		$text_widget = static function ( string $text, string $align = 'center' ) use ( $next ): array {
			return array(
				'id'         => $next(),
				'elType'     => 'widget',
				'widgetType' => 'text-editor',
				'settings'   => array(
					'editor' => $text,
					'align'  => $align,
				),
				'elements'   => array(),
			);
		};

		$button_widget = static function ( string $text, string $url = '#' ) use ( $next ): array {
			return array(
				'id'         => $next(),
				'elType'     => 'widget',
				'widgetType' => 'button',
				'settings'   => array(
					'text' => $text,
					'link' => array( 'url' => $url ),
				),
				'elements'   => array(),
			);
		};

		foreach ( $sections as $key ) {
			switch ( $key ) {
				case 'hero':
					$widgets = array();

					if ( '' !== $heading ) {
						$widgets[] = $heading_widget( $heading, 'h1' );
					}

					if ( '' !== $subheading ) {
						$widgets[] = $text_widget( $subheading );
					}

					$elements[] = $section(
						array( $column( $widgets ) ),
						'full',
						array(
							'background_background' => 'classic',
							'background_color'      => '#0f172a',
						)
					);
					break;

				case 'services':
					$col_widgets = $text_widget( __( 'Describe the services you offer here.', 'smarto-smart-mcp' ) );
					$elements[]  = $section(
						array( $column( array( $col_widgets ) ) )
					);
					break;

				case 'about':
					$elements[] = $section(
						array( $column( array( $heading_widget( __( 'About', 'smarto-smart-mcp' ), 'h2', 'left' ), $text_widget( __( 'Tell your story here.', 'smarto-smart-mcp' ), 'left' ) ) ) )
					);
					break;

				case 'portfolio':
					$elements[] = $section(
						array( $column( array( $heading_widget( __( 'Portfolio', 'smarto-smart-mcp' ), 'h2' ), $text_widget( __( 'Showcase your best work here.', 'smarto-smart-mcp' ) ) ) ) )
					);
					break;

				case 'contact':
					$elements[] = $section(
						array( $column( array( $heading_widget( __( 'Contact', 'smarto-smart-mcp' ), 'h2' ), $text_widget( __( 'Add a contact form or your details here.', 'smarto-smart-mcp' ) ), $button_widget( __( 'Get in touch', 'smarto-smart-mcp' ) ) ) ) )
					);
					break;
			}
		}

		return $elements;
	}
}
