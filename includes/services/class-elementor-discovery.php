<?php
/**
 * Elementor capability discovery helpers.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Services;

/**
 * Read-only discovery of Elementor widgets (legacy V3 + atomic V4), dynamic
 * tags, media assets, components, and default styles. Every method degrades
 * gracefully when the requested Elementor subsystem is unavailable.
 */
class Elementor_Discovery {

	/**
	 * Whether Elementor has finished loading.
	 */
	public static function is_active(): bool {
		return did_action( 'elementor/loaded' );
	}

	/**
	 * Whether the atomic widgets experiment is active.
	 */
	public static function is_atomic_active(): bool {
		if ( ! self::is_active() || ! isset( \Elementor\Plugin::$instance->experiments ) ) {
			return false;
		}

		try {
			$name = defined( '\Elementor\Modules\AtomicWidgets\Module::EXPERIMENT_NAME' ) ? \Elementor\Modules\AtomicWidgets\Module::EXPERIMENT_NAME : 'e_atomic_elements';
			return (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( $name );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Legacy (V3) widget registry.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function legacy_widgets(): array {
		if ( ! self::is_active() || ! isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			return array();
		}

		$widgets = array();

		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name => $widget ) {
			if ( is_object( $widget ) && str_starts_with( (string) $name, 'e-' ) ) {
				continue;
			}

			$widgets[] = array(
				'name'       => $name,
				'title'      => is_object( $widget ) && method_exists( $widget, 'get_title' ) ? $widget->get_title() : $name,
				'categories' => is_object( $widget ) && method_exists( $widget, 'get_categories' ) ? $widget->get_categories() : array(),
				'is_atomic'  => false,
			);
		}

		usort( $widgets, static fn( $a, $b ) => strcmp( $a['name'], $b['name'] ) );

		return $widgets;
	}

	/**
	 * Atomic (V4) widget/element registry.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function atomic_widgets(): array {
		if ( ! self::is_active() ) {
			return array();
		}

		$found = array();

		$managers = array();
		if ( isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			$managers[] = \Elementor\Plugin::$instance->widgets_manager;
		}
		if ( isset( \Elementor\Plugin::$instance->elements_manager ) ) {
			$managers[] = \Elementor\Plugin::$instance->elements_manager;
		}

		foreach ( $managers as $manager ) {
			try {
				$types = method_exists( $manager, 'get_widget_types' ) ? $manager->get_widget_types() : $manager->get_element_types();
			} catch ( \Throwable $e ) {
				continue;
			}

			if ( ! is_array( $types ) ) {
				continue;
			}

			foreach ( $types as $name => $instance ) {
				if ( ! is_string( $name ) || ! str_starts_with( $name, 'e-' ) || ! is_object( $instance ) ) {
					continue;
				}

				$found[ $name ] = array(
					'type'        => $name,
					'title'       => method_exists( $instance, 'get_title' ) ? $instance->get_title() : $name,
					'description' => is_object( $instance ) && isset( $instance::$widget_description ) ? (string) $instance::$widget_description : '',
					'is_atomic'   => true,
				);
			}
		}

		$widgets = array_values( $found );
		usort( $widgets, static fn( $a, $b ) => strcmp( $a['type'], $b['type'] ) );

		return $widgets;
	}

	/**
	 * Merged legacy + atomic widget list.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all_widgets(): array {
		return array_merge( self::legacy_widgets(), self::atomic_widgets() );
	}

	/**
	 * Schema for a single widget (legacy controls or atomic props).
	 *
	 * @param string $type Widget type.
	 * @return array<string, mixed>|null
	 */
	public static function widget_schema( string $type ): ?array {
		if ( ! self::is_active() ) {
			return null;
		}

		$instance = null;

		if ( isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			$instance = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $type );
		}

		if ( ! $instance && isset( \Elementor\Plugin::$instance->elements_manager ) ) {
			$instance = \Elementor\Plugin::$instance->elements_manager->get_element_types( $type );
		}

		if ( ! is_object( $instance ) ) {
			return null;
		}

		$title = method_exists( $instance, 'get_title' ) ? $instance->get_title() : $type;
		$schema = array(
			'type'  => $type,
			'title' => $title,
		);

		if ( str_starts_with( $type, 'e-' ) ) {
			$props = array();

			if ( method_exists( $instance, 'get_props_schema' ) ) {
				foreach ( $instance->get_props_schema() as $key => $prop ) {
					$props[ (string) $key ] = array(
						'type'        => is_object( $prop ) && method_exists( $prop, 'get_type' ) ? $prop->get_type() : 'unknown',
						'description' => is_object( $prop ) && method_exists( $prop, 'get_description' ) ? $prop->get_description() : '',
						'default'     => is_object( $prop ) && method_exists( $prop, 'get_default' ) ? $prop->get_default() : null,
					);
				}
			}

			$schema['props'] = $props;
			$schema['description'] = is_object( $instance ) && isset( $instance::$widget_description ) ? (string) $instance::$widget_description : '';
			$schema['is_atomic'] = true;
		} else {
			$controls = array();

			if ( method_exists( $instance, 'get_controls' ) ) {
				foreach ( $instance->get_controls() as $key => $control ) {
					$controls[ (string) $key ] = array(
						'type'        => $control['type'] ?? '',
						'label'       => $control['label'] ?? $key,
						'description' => $control['description'] ?? '',
						'default'     => $control['default'] ?? null,
						'options'     => $control['options'] ?? null,
						'required'    => ! empty( $control['required'] ),
					);
				}
			}

			$schema['controls'] = $controls;
			$schema['is_atomic'] = false;
		}

		return $schema;
	}

	/**
	 * Registered dynamic tags.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function dynamic_tags(): array {
		if ( ! self::is_active() || ! isset( \Elementor\Plugin::$instance->dynamic_tags ) ) {
			return array();
		}

		$manager = \Elementor\Plugin::$instance->dynamic_tags;
		$tags    = method_exists( $manager, 'get_tags' ) ? $manager->get_tags() : array();
		$result  = array();

		foreach ( (array) $tags as $tag ) {
			if ( ! is_object( $tag ) ) {
				continue;
			}

			$result[] = array(
				'name'  => method_exists( $tag, 'get_name' ) ? $tag->get_name() : '',
				'title' => method_exists( $tag, 'get_title' ) ? $tag->get_title() : '',
			);
		}

		usort( $result, static fn( $a, $b ) => strcmp( $a['name'], $b['name'] ) );

		return $result;
	}

	/**
	 * Media library assets, optionally filtered by kind (svg|video).
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public static function assets( array $args = array() ): array {
		$kind    = isset( $args['kind'] ) ? sanitize_key( (string) $args['kind'] ) : '';
		$search  = isset( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';
		$limit   = min( (int) ( $args['limit'] ?? 50 ), 200 );

		$query = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( '' !== $search ) {
			$query['s'] = $search;
		}

		if ( 'svg' === $kind ) {
			$query['post_mime_type'] = 'image/svg+xml';
		} elseif ( 'video' === $kind ) {
			$query['post_mime_type'] = 'video';
		}

		$assets = array();

		foreach ( get_posts( $query ) as $attachment ) {
			$assets[] = array(
				'id'       => $attachment->ID,
				'title'    => $attachment->post_title,
				'filename' => basename( (string) get_attached_file( $attachment->ID ) ),
				'mime'     => $attachment->post_mime_type,
				'url'      => wp_get_attachment_url( $attachment->ID ),
			);
		}

		return $assets;
	}

	/**
	 * Reusable components.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function components(): array {
		if ( ! self::is_active() || ! class_exists( '\Elementor\Modules\Components\Components_Repository' ) ) {
			return array();
		}

		try {
			$collection = \Elementor\Modules\Components\Components_Repository::make()->all();

			$components = array();
			foreach ( $collection as $component ) {
				$components[] = array(
					'id'          => $component['id'] ?? 0,
					'title'       => $component['title'] ?? '',
					'uid'         => $component['uid'] ?? '',
					'is_archived' => $component['is_archived'] ?? false,
				);
			}

			return $components;
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Site-wide default styles. Pass a tag for a single style, omit for all.
	 *
	 * @param string $tag HTML wrapper tag.
	 * @return array<string, mixed>
	 */
	public static function default_styles( string $tag = '' ): array {
		if ( ! self::is_active() || ! class_exists( '\Elementor\Modules\DefaultStyles\Default_Styles_Repository' ) ) {
			return array();
		}

		try {
			$repository = \Elementor\Modules\DefaultStyles\Default_Styles_Repository::make();

			if ( '' !== $tag ) {
				$style = $repository->get( $tag );

				return $style ? array( $tag => $style ) : array();
			}

			return $repository->all();
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Layout element types across generations.
	 *
	 * @return array<string, string>
	 */
	public static function layout_types(): array {
		return array(
			'section'     => 'Legacy section (columns inside)',
			'column'      => 'Legacy column (direct widget parent)',
			'container'   => 'Flexbox container (Elementor 3.x)',
			'e-div-block' => 'Atomic div block (Elementor 4.0)',
			'e-flexbox'   => 'Atomic flexbox layout',
			'e-grid'      => 'Atomic grid layout',
		);
	}
}
