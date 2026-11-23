<?php
/**
 * Elementor query/discovery — list widgets, pages, templates, get schemas and structure.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Data;
use SmartMCP\Services\Elementor_Discovery;
use WP_User;

/**
 * Query and discover Elementor data: widgets, pages, templates, schemas, element tree.
 */
class Elementor_Query_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_pages';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'elementor_query';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Query Elementor data: list widgets, list pages, list templates, get widget schema, get page structure, get element settings, find element, detect version.', 'smarto-smart-mcp' );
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
				'action'   => array(
					'type'        => 'string',
					'enum'        => array(
						'list_widgets', 'get_widget_schema', 'get_widget_defaults',
						'get_container_schema', 'list_pages', 'list_templates',
						'get_page_structure', 'get_element_settings', 'find_element',
						'detect_version', 'list_assets', 'list_dynamic_tags',
						'list_components', 'get_default_styles', 'list_layout_types',
					),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'page_id'  => array(
					'type'        => 'integer',
					'description' => __( 'Page/post ID (for get_page_structure, get_element_settings, find_element).', 'smarto-smart-mcp' ),
				),
				'element_id' => array(
					'type'        => 'string',
					'description' => __( 'Element ID (for get_element_settings).', 'smarto-smart-mcp' ),
				),
				'selector' => array(
					'type'        => 'string',
					'description' => __( 'CSS selector (for find_element).', 'smarto-smart-mcp' ),
				),
				'widget_name' => array(
					'type'        => 'string',
					'description' => __( 'Widget name (for get_widget_schema).', 'smarto-smart-mcp' ),
				),
				'kind'      => array(
					'type'        => 'string',
					'enum'        => array( 'svg', 'video' ),
					'description' => __( 'Filter media assets by kind (list_assets).', 'smarto-smart-mcp' ),
				),
				'search'    => array(
					'type'        => 'string',
					'description' => __( 'Keyword for list_assets.', 'smarto-smart-mcp' ),
				),
				'tag'       => array(
					'type'        => 'string',
					'description' => __( 'HTML wrapper tag (get_default_styles).', 'smarto-smart-mcp' ),
				),
				'limit'    => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 50, max 200).', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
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
			'list_widgets'        => $this->list_widgets(),
			'get_widget_schema'   => $this->get_widget_schema( $arguments ),
			'get_widget_defaults' => $this->get_widget_defaults( $arguments ),
			'get_container_schema' => $this->get_container_schema(),
			'list_pages'          => $this->list_pages( $arguments ),
			'list_templates'      => $this->list_templates( $arguments ),
			'get_page_structure'  => $this->get_page_structure( $arguments ),
			'get_element_settings' => $this->get_element_settings( $arguments ),
			'find_element'        => $this->find_element( $arguments ),
			'detect_version'      => $this->detect_version(),
			'list_assets'         => $this->list_assets( $arguments ),
			'list_dynamic_tags'   => $this->list_dynamic_tags(),
			'list_components'     => $this->list_components(),
			'get_default_styles'  => $this->get_default_styles( $arguments ),
			'list_layout_types'   => $this->list_layout_types(),
			default               => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List all registered Elementor widgets.
	 *
	 * @return array<string, mixed>
	 */
	private function list_widgets(): array {
		$widgets_manager = \Elementor\Plugin::$instance->widgets_manager;
		$widget_types    = $widgets_manager->get_widget_types();
		$widgets         = array();

		foreach ( $widget_types as $name => $widget ) {
			$widgets[] = array(
				'name'        => $name,
				'title'       => $widget->get_title(),
				'icon'        => $widget->get_icon(),
				'categories'  => $widget->get_categories(),
				'is_pro'      => in_array( 'pro-elements', $widget->get_categories(), true ) || in_array( 'pro-widgets', $widget->get_categories(), true ),
			);
		}

		usort( $widgets, static fn( $a, $b ) => strcmp( $a['name'], $b['name'] ) );

		return $this->success( array(
			'widgets' => $widgets,
			'count'   => count( $widgets ),
		) );
	}

	/**
	 * Get widget control schema.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_widget_schema( array $args ): array {
		$widget_name = sanitize_key( (string) ( $args['widget_name'] ?? '' ) );

		if ( '' === $widget_name ) {
			return $this->error( __( 'widget_name is required.', 'smarto-smart-mcp' ) );
		}

		// Atomic (V4) widgets expose a props schema rather than legacy controls.
		if ( str_starts_with( $widget_name, 'e-' ) ) {
			$schema = Elementor_Discovery::widget_schema( $widget_name );

			if ( null === $schema ) {
				return $this->error( __( 'Widget not found.', 'smarto-smart-mcp' ) );
			}

			return $this->success( array(
				'widget_name' => $widget_name,
				'title'       => $schema['title'] ?? $widget_name,
				'description' => $schema['description'] ?? '',
				'props'       => $schema['props'] ?? array(),
				'is_atomic'   => true,
			) );
		}

		$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_name );

		if ( ! $widget ) {
			return $this->error( __( 'Widget not found.', 'smarto-smart-mcp' ) );
		}

		$controls = $widget->get_controls();
		$schema   = array();

		foreach ( $controls as $key => $control ) {
			$schema[ $key ] = array(
				'type'        => $control['type'] ?? '',
				'label'       => $control['label'] ?? $key,
				'description' => $control['description'] ?? '',
				'default'     => $control['default'] ?? null,
				'options'     => $control['options'] ?? null,
				'required'    => ! empty( $control['required'] ),
			);
		}

		return $this->success( array(
			'widget_name' => $widget_name,
			'title'       => $widget->get_title(),
			'controls'    => $schema,
			'control_count' => count( $schema ),
			'is_atomic'   => false,
		) );
	}

	/**
	 * Get ready-to-use Elementor element JSON with defaults for a widget.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_widget_defaults( array $args ): array {
		$widget_name = sanitize_key( (string) ( $args['widget_name'] ?? '' ) );

		if ( '' === $widget_name ) {
			return $this->error( __( 'widget_name is required.', 'smarto-smart-mcp' ) );
		}

		$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_name );

		if ( ! $widget ) {
			return $this->error( __( 'Widget not found.', 'smarto-smart-mcp' ) );
		}

		$defaults = array();
		foreach ( $widget->get_controls() as $key => $control ) {
			if ( array_key_exists( 'default', $control ) ) {
				$defaults[ $key ] = $control['default'];
			}
		}

		$chars = 'abcdef0123456789';
		$id = '';
		for ( $i = 0; $i < 10; $i++ ) {
			$id .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
		}

		$element_json = array(
			'id'         => $id,
			'elType'     => 'widget',
			'widgetType' => $widget_name,
			'settings'   => $defaults,
			'elements'   => array(),
		);

		return $this->success( array(
			'widget_name' => $widget_name,
			'title'       => $widget->get_title(),
			'defaults'    => $defaults,
			'element'     => $element_json,
		) );
	}

	/**
	 * Get container element schema.
	 *
	 * @return array<string, mixed>
	 */
	private function get_container_schema(): array {
		$container = \Elementor\Plugin::$instance->elements_manager->get_element_types( 'container' );

		if ( ! $container ) {
			return $this->error( __( 'Container element not found. Elementor 3.0+ required.', 'smarto-smart-mcp' ) );
		}

		$controls = $container->get_controls();
		$schema   = array();

		foreach ( $controls as $key => $control ) {
			$schema[ $key ] = array(
				'type'        => $control['type'] ?? '',
				'label'       => $control['label'] ?? $key,
				'default'     => $control['default'] ?? null,
				'options'     => $control['options'] ?? null,
			);
		}

		$is_container_active = \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' );

		return $this->success( array(
			'container_mode'     => $is_container_active,
			'flexbox_container'   => $is_container_active ? 'container' : 'section',
			'controls'           => $schema,
			'control_count'      => count( $schema ),
		) );
	}

	/**
	 * List Elementor-built pages.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_pages( array $args ): array {
		$limit = min( (int) ( $args['limit'] ?? 50 ), 200 );

		$query = new \WP_Query( array(
			'post_type'      => \Elementor\TemplateLibrary\Source_Local::CPT,
			'post_status'    => array( 'publish', 'draft', 'pending' ),
			'posts_per_page' => $limit,
			'meta_key'       => '_elementor_edit_mode',
			'meta_value'     => 'builder',
			'orderby'        => 'modified',
			'order'          => 'DESC',
		) );

		$pages = array();
		foreach ( $query->posts as $post ) {
			$pages[] = array(
				'id'        => $post->ID,
				'title'     => $post->post_title,
				'type'      => $post->post_type,
				'status'    => $post->post_status,
				'modified'  => $post->post_modified,
				'edit_url'  => get_edit_post_link( $post->ID, 'raw' ),
				'view_url'  => get_permalink( $post->ID ),
			);
		}

		return $this->success( array(
			'pages' => $pages,
			'total' => (int) $query->found_posts,
		) );
	}

	/**
	 * List saved Elementor templates.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_templates( array $args ): array {
		$limit = min( (int) ( $args['limit'] ?? 50 ), 200 );

		$query = new \WP_Query( array(
			'post_type'      => \Elementor\TemplateLibrary\Source_Local::CPT,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		$templates = array();
		foreach ( $query->posts as $post ) {
			$type = get_post_meta( $post->ID, '_elementor_template_type', true );
			$templates[] = array(
				'id'        => $post->ID,
				'title'     => $post->post_title,
				'type'      => $type ?: 'page',
				'slug'      => $post->post_name,
				'modified'  => $post->post_modified,
			);
		}

		return $this->success( array(
			'templates' => $templates,
			'total'     => (int) $query->found_posts,
		) );
	}

	/**
	 * Get the element tree structure of a page.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_page_structure( array $args ): array {
		$page_id = (int) ( $args['page_id'] ?? 0 );

		if ( ! $page_id ) {
			return $this->error( __( 'page_id is required.', 'smarto-smart-mcp' ) );
		}

		$raw = get_post_meta( $page_id, '_elementor_data', true );

		if ( ! $raw ) {
			return $this->error( __( 'Page is not built with Elementor or has no content.', 'smarto-smart-mcp' ) );
		}

		$elements = Elementor_Data::decode( $raw );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$elements = $this->migrate_container_settings( $page_id, $elements );

		$structure = $this->extract_structure( $elements );

		return $this->success( array(
			'page_id'       => $page_id,
			'layout_mode'   => Elementor_Data::detect_layout_mode( $elements ),
			'structure'     => $structure,
			'element_count' => $this->count_elements( $elements ),
		) );
	}

	/**
	 * Strip legacy column settings from Flexbox container nodes and persist
	 * the repaired tree back to the page meta when anything changed.
	 *
	 * @param int   $page_id  Page ID.
	 * @param array $elements Decoded element tree.
	 * @return array Sanitized element tree.
	 */
	private function migrate_container_settings( int $page_id, array $elements ): array {
		$sanitized = Elementor_Data::sanitize( $elements );

		if ( $sanitized !== $elements ) {
			$json = Elementor_Data::encode( $sanitized );

			if ( ! is_wp_error( $json ) ) {
				// Existing content repaired in place, not written by the AI: keep it as it is.
				\SmartMCP\Services\Elementor_Sanitizer::without(
					static function () use ( $page_id, $json ): void {
						update_post_meta( $page_id, '_elementor_data', wp_slash( $json ) );
					}
				);

				try {
					\Elementor\Plugin::$instance->files_manager->clear_cache();
				} catch ( \Throwable $e ) {
					// Cache clearing is best-effort.
				}
			}
		}

		return $sanitized;
	}

	/**
	 * Extract lightweight structure from element tree.
	 *
	 * @param array $elements Element array.
	 * @return array
	 */
	private function extract_structure( array $elements ): array {
		$result = array();
		foreach ( $elements as $element ) {
			$item = array(
				'id'       => $element['id'] ?? '',
				'type'     => $element['elType'] ?? $element['widgetType'] ?? 'unknown',
				'label'    => $element['settings']['_title'] ?? $element['elType'] ?? '',
			);

			if ( ! empty( $element['widgetType'] ) ) {
				$item['widget_type'] = $element['widgetType'];
			}
			if ( isset( $element['version'] ) ) {
				$item['version'] = $element['version'];
			}
			if ( ! empty( $element['settings'] ) && is_array( $element['settings'] ) ) {
				$item['has_settings'] = true;
			}
			if ( ! empty( $element['styles'] ) ) {
				$item['has_styles'] = true;
			}
			if ( ! empty( $element['interactions'] ) ) {
				$item['has_interactions'] = true;
			}

			if ( ! empty( $element['elements'] ) ) {
				$item['children'] = $this->extract_structure( $element['elements'] );
			}
			$result[] = $item;
		}
		return $result;
	}

	/**
	 * Count all elements recursively.
	 *
	 * @param array $elements Element array.
	 * @return int
	 */
	private function count_elements( array $elements ): int {
		$count = 0;
		foreach ( $elements as $el ) {
			$count++;
			if ( ! empty( $el['elements'] ) ) {
				$count += $this->count_elements( $el['elements'] );
			}
		}
		return $count;
	}

	/**
	 * Get settings for a single element.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_element_settings( array $args ): array {
		$page_id    = (int) ( $args['page_id'] ?? 0 );
		$element_id = sanitize_key( (string) ( $args['element_id'] ?? '' ) );

		if ( ! $page_id || '' === $element_id ) {
			return $this->error( __( 'page_id and element_id are required.', 'smarto-smart-mcp' ) );
		}

		$raw      = get_post_meta( $page_id, '_elementor_data', true );
		$elements = Elementor_Data::decode( $raw );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$found = $this->find_element_by_id( $elements, $element_id );

		if ( null === $found ) {
			return $this->error( __( 'Element not found on this page.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'element'  => $found,
			'page_id'  => $page_id,
		) );
	}

	/**
	 * Find an element by CSS selector.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function find_element( array $args ): array {
		$page_id  = (int) ( $args['page_id'] ?? 0 );
		$selector = sanitize_text_field( (string) ( $args['selector'] ?? '' ) );

		if ( ! $page_id || '' === $selector ) {
			return $this->error( __( 'page_id and selector are required.', 'smarto-smart-mcp' ) );
		}

		$raw      = get_post_meta( $page_id, '_elementor_data', true );
		$elements = Elementor_Data::decode( $raw );

		if ( is_wp_error( $elements ) ) {
			return $this->error( $elements->get_error_message() );
		}

		$results = $this->search_elements( $elements, $selector );

		return $this->success( array(
			'matches' => $results,
			'count'   => count( $results ),
			'page_id' => $page_id,
		) );
	}

	/**
	 * Detect Elementor version and capabilities.
	 *
	 * @return array<string, mixed>
	 */
	private function detect_version(): array {
		$version = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '0';
		$experiments = array();

		$experiments_manager = \Elementor\Plugin::$instance->experiments ?? null;

		if ( $experiments_manager && method_exists( $experiments_manager, 'is_feature_active' ) ) {
			$experiments = array(
				'container' => $experiments_manager->is_feature_active( 'container' ),
				'atomic'    => $experiments_manager->is_feature_active( 'atomic' ),
			);
		}

		$has_pro = defined( 'ELEMENTOR_PRO_VERSION' );

		return $this->success( array(
			'version'       => $version,
			'has_pro'       => $has_pro,
			'pro_version'   => $has_pro ? ELEMENTOR_PRO_VERSION : null,
			'experiments'   => $experiments,
			'container_mode' => $experiments['container'] ?? false,
		) );
	}

	/**
	 * List media library assets.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_assets( array $args ): array {
		$assets = Elementor_Discovery::assets( array(
			'kind'   => $args['kind'] ?? '',
			'search' => $args['search'] ?? '',
			'limit'  => $args['limit'] ?? 50,
		) );

		return $this->success( array(
			'assets' => $assets,
			'count'  => count( $assets ),
		) );
	}

	/**
	 * List registered dynamic tags.
	 *
	 * @return array<string, mixed>
	 */
	private function list_dynamic_tags(): array {
		$tags = Elementor_Discovery::dynamic_tags();

		return $this->success( array(
			'tags'  => $tags,
			'count' => count( $tags ),
		) );
	}

	/**
	 * List reusable components.
	 *
	 * @return array<string, mixed>
	 */
	private function list_components(): array {
		$components = Elementor_Discovery::components();

		return $this->success( array(
			'components' => $components,
			'count'      => count( $components ),
		) );
	}

	/**
	 * Get site-wide default styles (all or for a single tag).
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_default_styles( array $args ): array {
		$tag    = isset( $args['tag'] ) ? sanitize_key( (string) $args['tag'] ) : '';
		$styles = Elementor_Discovery::default_styles( $tag );

		return $this->success( array(
			'styles' => $styles,
			'tag'    => $tag,
		) );
	}

	/**
	 * List layout element types across generations.
	 *
	 * @return array<string, mixed>
	 */
	private function list_layout_types(): array {
		return $this->success( array(
			'layout_types' => Elementor_Discovery::layout_types(),
		) );
	}

	/**
	 * Recursively find an element by ID.
	 *
	 * @param array  $elements   Element array.
	 * @param string $element_id Element ID.
	 * @return array|null
	 */
	private function find_element_by_id( array $elements, string $element_id ): ?array {
		foreach ( $elements as $el ) {
			if ( ( $el['id'] ?? '' ) === $element_id ) {
				return $el;
			}
			if ( ! empty( $el['elements'] ) ) {
				$found = $this->find_element_by_id( $el['elements'], $element_id );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Recursively search elements by CSS selector.
	 *
	 * @param array  $elements Element array.
	 * @param string $selector CSS selector.
	 * @return array
	 */
	private function search_elements( array $elements, string $selector ): array {
		$results = array();
		$lower   = strtolower( $selector );

		foreach ( $elements as $el ) {
			$el_type = strtolower( $el['elType'] ?? $el['widgetType'] ?? '' );
			$css_classes = strtolower( $el['settings']['css_classes'] ?? '' );
			$el_id_attr  = strtolower( $el['settings']['_css_id'] ?? '' );

			$match = false;
			// Match by type (e.g. "section", "widget", "heading").
			if ( false !== strpos( $el_type, $lower ) ) {
				$match = true;
			}
			// Match by CSS class.
			if ( false !== strpos( $css_classes, ltrim( $lower, '.' ) ) ) {
				$match = true;
			}
			// Match by ID.
			if ( $el_id_attr === ltrim( $lower, '#' ) ) {
				$match = true;
			}
			// Match by element ID.
			if ( strtolower( $el['id'] ?? '' ) === $lower ) {
				$match = true;
			}

			if ( $match ) {
				$results[] = array(
					'id'   => $el['id'] ?? '',
					'type' => $el_type,
					'label' => $el['settings']['_title'] ?? '',
				);
			}

			if ( ! empty( $el['elements'] ) ) {
				$results = array_merge( $results, $this->search_elements( $el['elements'], $selector ) );
			}
		}

		return $results;
	}
}