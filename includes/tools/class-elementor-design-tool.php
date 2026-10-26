<?php
/**
 * Elementor 4 design: tokens, element styles, classes and animations.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use SmartMCP\Services\Elementor_Classes;
use SmartMCP\Services\Elementor_Props;
use SmartMCP\Services\Elementor_Tree;
use SmartMCP\Services\Elementor_Variables;
use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Design work on Elementor 4 (atomic) pages with plain values: the tool
 * converts and validates them against Elementor's own style schema.
 */
class Elementor_Design_Tool extends Abstract_Tool {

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
		return 'elementor_design';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Design Elementor 4 (atomic) pages with plain values. Design tokens (color and font variables): list_tokens, create_token, update_token, delete_token. Element look: style_element sets styles such as {"color": "#1a73e8", "padding": "16px 24px"} or {"color": {"variable": "brand-primary"}} on one element; add_class and remove_class attach global classes; animate and remove_animation set an entrance or scroll animation. Call style_properties first to see every supported property. Prefer tokens and global classes over one-off values.', 'smarto-smart-mcp' );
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
				'action'         => array(
					'type' => 'string',
					'enum' => array( 'style_properties', 'list_tokens', 'create_token', 'update_token', 'delete_token', 'style_element', 'add_class', 'remove_class', 'animate', 'remove_animation' ),
				),
				'page_id'        => array(
					'type'        => 'integer',
					'description' => __( 'Page or template ID (element actions).', 'smarto-smart-mcp' ),
				),
				'element_id'     => array(
					'type'        => 'string',
					'description' => __( 'Element ID (element actions).', 'smarto-smart-mcp' ),
				),
				'styles'         => array(
					'type'        => 'object',
					'description' => __( 'Plain values by CSS property for style_element. A null value removes the property.', 'smarto-smart-mcp' ),
				),
				'breakpoint'     => array(
					'type'        => 'string',
					'description' => __( 'desktop (default), tablet, mobile or another active breakpoint.', 'smarto-smart-mcp' ),
				),
				'state'          => array(
					'type' => 'string',
					'enum' => array( 'hover', 'focus', 'active' ),
				),
				'class'          => array(
					'type'        => 'string',
					'description' => __( 'Global class id or name (add_class/remove_class).', 'smarto-smart-mcp' ),
				),
				'kind'           => array(
					'type'        => 'string',
					'enum'        => array( 'color', 'font', 'size' ),
					'description' => __( 'Token kind (create_token). Size tokens need Elementor Pro.', 'smarto-smart-mcp' ),
				),
				'label'          => array(
					'type'        => 'string',
					'description' => __( 'Token label without spaces, e.g. brand-primary. For update/delete, the current label or id.', 'smarto-smart-mcp' ),
				),
				'new_label'      => array(
					'type'        => 'string',
					'description' => __( 'New token label (update_token).', 'smarto-smart-mcp' ),
				),
				'value'          => array(
					'type'        => 'string',
					'description' => __( 'Token value, e.g. #1a73e8, Inter or 16px.', 'smarto-smart-mcp' ),
				),
				'trigger'        => array(
					'type'        => 'string',
					'description' => __( 'Animation trigger: scrollIn (default) or load. scrollOut, scrollOn, hover and click need Elementor Pro.', 'smarto-smart-mcp' ),
				),
				'effect'         => array(
					'type'        => 'string',
					'description' => __( 'fade (default), slide or scale.', 'smarto-smart-mcp' ),
				),
				'animation_type' => array(
					'type'        => 'string',
					'enum'        => array( 'in', 'out' ),
					'description' => __( 'Animate in (default) or out.', 'smarto-smart-mcp' ),
				),
				'direction'      => array(
					'type'        => 'string',
					'description' => __( 'For slide: left, right, top or bottom.', 'smarto-smart-mcp' ),
				),
				'duration'       => array(
					'type'        => 'integer',
					'description' => __( 'Duration in milliseconds (default 600).', 'smarto-smart-mcp' ),
				),
				'delay'          => array(
					'type'        => 'integer',
					'description' => __( 'Delay in milliseconds (default 0).', 'smarto-smart-mcp' ),
				),
				'easing'         => array(
					'type'        => 'string',
					'description' => __( 'easeIn (default). easeOut, easeInOut, linear and others need Elementor Pro.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action' ),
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
		if ( ! did_action( 'elementor/loaded' ) ) {
			return $this->error( __( 'Elementor is not active on this site.', 'smarto-smart-mcp' ) );
		}
		if ( ! Elementor_Props::available() ) {
			return $this->error( __( 'These design tools need Elementor 4 (atomic editor). For classic pages use elementor_element and elementor_global.', 'smarto-smart-mcp' ) );
		}

		$action = (string) ( $arguments['action'] ?? '' );

		if ( in_array( $action, array( 'style_element', 'add_class', 'remove_class', 'animate', 'remove_animation' ), true ) ) {
			$page_id = absint( $arguments['page_id'] ?? 0 );
			if ( ! $page_id || ! user_can( $user, 'edit_post', $page_id ) ) {
				return $this->error( __( 'A page_id you can edit is required.', 'smarto-smart-mcp' ) );
			}
		}

		return match ( $action ) {
			'style_properties' => $this->style_properties(),
			'list_tokens'      => $this->success(
				array(
					'tokens' => Elementor_Variables::all(),
					'kinds'  => Elementor_Variables::kinds(),
				)
			),
			'create_token'     => $this->result( Elementor_Variables::create( (string) ( $arguments['kind'] ?? '' ), (string) ( $arguments['label'] ?? '' ), (string) ( $arguments['value'] ?? '' ) ) ),
			'update_token'     => $this->result(
				Elementor_Variables::update(
					(string) ( $arguments['label'] ?? '' ),
					isset( $arguments['new_label'] ) ? (string) $arguments['new_label'] : null,
					isset( $arguments['value'] ) ? (string) $arguments['value'] : null
				)
			),
			'delete_token'     => $this->result( Elementor_Variables::delete( (string) ( $arguments['label'] ?? '' ) ) ),
			'style_element'    => $this->style_element( $arguments ),
			'add_class'        => $this->change_class( $arguments, true ),
			'remove_class'     => $this->change_class( $arguments, false ),
			'animate'          => $this->animate( $arguments ),
			'remove_animation' => $this->save_fields( $arguments, array( 'interactions' => null ) ),
			default            => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Supported properties, breakpoints, tokens and animation options.
	 *
	 * @return array<string, mixed>
	 */
	private function style_properties(): array {
		$breakpoints = array( 'desktop' );
		try {
			$breakpoints = array_merge( $breakpoints, array_keys( (array) \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints() ) );
		} catch ( \Throwable $e ) {
			$breakpoints[] = 'tablet';
			$breakpoints[] = 'mobile';
		}

		return $this->success(
			array(
				'properties'  => Elementor_Props::describe_style_schema(),
				'breakpoints' => $breakpoints,
				'states'      => array( 'hover', 'focus', 'active' ),
				'tokens'      => Elementor_Variables::all(),
				'classes'     => array_map( static fn( $c ) => $c['label'], Elementor_Classes::all() ),
				'animation'   => $this->animation_options(),
				'note'        => __( 'Pass plain values. Reference a token with {"variable": "label"}.', 'smarto-smart-mcp' ),
			)
		);
	}

	/**
	 * Set local styles on one atomic element.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function style_element( array $args ): array {
		$styles = isset( $args['styles'] ) && is_array( $args['styles'] ) ? $args['styles'] : array();
		if ( ! $styles ) {
			return $this->error( __( 'styles is required.', 'smarto-smart-mcp' ) );
		}

		$loaded = $this->load_atomic( $args );
		if ( isset( $loaded['error'] ) ) {
			return $loaded;
		}

		$converted = Elementor_Props::style_props( $styles );
		if ( $converted['errors'] ) {
			return $this->error( Elementor_Classes::props_error( $converted['errors'] )->get_error_message() );
		}

		$node      = $loaded['node'];
		$style_map = isset( $node['styles'] ) && is_array( $node['styles'] ) ? $node['styles'] : array();
		$classes   = $this->classes_of( $node );
		$local_id  = '';
		foreach ( $classes as $class_id ) {
			if ( isset( $style_map[ $class_id ] ) ) {
				$local_id = $class_id;
				break;
			}
		}
		if ( '' === $local_id ) {
			$local_id = 'e-' . $node['id'] . '-' . substr( md5( wp_generate_uuid4() ), 0, 7 );
		}

		$style                  = $style_map[ $local_id ] ?? array(
			'id'       => $local_id,
			'label'    => 'local',
			'type'     => 'class',
			'variants' => array(),
		);
		$style['variants']      = Elementor_Props::merge_variant( (array) ( $style['variants'] ?? array() ), $converted['props'], $this->breakpoint( $args ), $this->state( $args ) );
		$style_map[ $local_id ] = $style;

		if ( ! in_array( $local_id, $classes, true ) ) {
			array_unshift( $classes, $local_id );
		}

		return $this->save_node( $args, $loaded['tree'], array( 'styles' => $style_map ), $classes, array( 'styled' => array_keys( $converted['props'] ) ) );
	}

	/**
	 * Attach or detach a global class.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @param bool                 $add  Add or remove.
	 * @return array<string, mixed>
	 */
	private function change_class( array $args, bool $add ): array {
		$class = Elementor_Classes::find( (string) ( $args['class'] ?? '' ) );
		if ( ! $class ) {
			return $this->error( __( 'Global class not found. List them with elementor_global list_global_classes.', 'smarto-smart-mcp' ) );
		}

		$loaded = $this->load_atomic( $args );
		if ( isset( $loaded['error'] ) ) {
			return $loaded;
		}

		$classes = array_values( array_diff( $this->classes_of( $loaded['node'] ), array( $class['id'] ) ) );
		if ( $add ) {
			$classes[] = $class['id'];
		}

		return $this->save_node( $args, $loaded['tree'], array(), $classes, array( 'class' => $class['label'] ) );
	}

	/**
	 * Set an entrance or scroll animation.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function animate( array $args ): array {
		if ( ! class_exists( '\Elementor\Modules\Interactions\Props\Interaction_Item_Prop_Type' ) ) {
			return $this->error( __( 'Animations need a newer Elementor 4 version.', 'smarto-smart-mcp' ) );
		}

		$options = $this->animation_options();
		$trigger = (string) ( $args['trigger'] ?? 'scrollIn' );
		$effect  = (string) ( $args['effect'] ?? 'fade' );
		$easing  = (string) ( $args['easing'] ?? 'easeIn' );

		foreach ( array(
			'triggers' => $trigger,
			'effects'  => $effect,
			'easing'   => $easing,
		) as $list => $value ) {
			if ( ! in_array( $value, $options[ $list ], true ) ) {
				return $this->error(
					sprintf(
						/* translators: 1: value, 2: allowed values. */
						__( '"%1$s" is not available here. Use one of: %2$s.', 'smarto-smart-mcp' ),
						$value,
						implode( ', ', $options[ $list ] )
					)
				);
			}
		}

		$animation = array(
			'effect'        => $effect,
			'type'          => 'out' === ( $args['animation_type'] ?? '' ) ? 'out' : 'in',
			'timing_config' => array(
				'duration' => max( 0, min( 10000, (int) ( $args['duration'] ?? 600 ) ) ) . 'ms',
				'delay'    => max( 0, min( 10000, (int) ( $args['delay'] ?? 0 ) ) ) . 'ms',
			),
			'config'        => array( 'easing' => $easing ),
		);
		if ( ! empty( $args['direction'] ) ) {
			$animation['direction'] = sanitize_key( (string) $args['direction'] );
		}

		$item = Elementor_Props::convert(
			\Elementor\Modules\Interactions\Props\Interaction_Item_Prop_Type::make(),
			array(
				'interaction_id' => 'smi-' . substr( md5( wp_generate_uuid4() ), 0, 8 ),
				'trigger'        => $trigger,
				'animation'      => $animation,
			)
		);
		if ( is_wp_error( $item ) ) {
			return $this->error( __( 'These animation settings are not valid.', 'smarto-smart-mcp' ) );
		}

		return $this->save_fields(
			$args,
			array(
				'interactions' => (string) wp_json_encode(
					array(
						'items'   => array( $item ),
						'version' => 1,
					)
				),
			)
		);
	}

	/**
	 * Allowed animation values, Pro-only ones when Elementor Pro is active.
	 *
	 * @return array<string, string[]>
	 */
	private function animation_options(): array {
		$pro = defined( 'ELEMENTOR_PRO_VERSION' );
		if ( ! class_exists( '\Elementor\Modules\Interactions\Presets' ) ) {
			return array(
				'triggers' => array(),
				'effects'  => array(),
				'easing'   => array(),
			);
		}
		$p = '\Elementor\Modules\Interactions\Presets';
		return array(
			'triggers' => $pro ? array_merge( $p::BASE_TRIGGERS, $p::ADDITIONAL_TRIGGERS ) : $p::BASE_TRIGGERS,
			'effects'  => $p::BASE_EFFECTS,
			'easing'   => $pro ? array_merge( $p::BASE_EASING, $p::ADDITIONAL_EASING ) : $p::BASE_EASING,
		);
	}

	/**
	 * Load the tree and an atomic element.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function load_atomic( array $args ): array {
		$page_id    = absint( $args['page_id'] ?? 0 );
		$element_id = sanitize_text_field( (string) ( $args['element_id'] ?? '' ) );
		$tree       = Elementor_Tree::load( $page_id );
		if ( is_wp_error( $tree ) ) {
			return $this->error( $tree->get_error_message() );
		}
		$node = Elementor_Tree::find( $tree, $element_id );
		if ( ! $node ) {
			return $this->error( __( 'Element not found. Read the page with elementor_query get_page_structure.', 'smarto-smart-mcp' ) );
		}
		$type = (string) ( $node['widgetType'] ?? $node['elType'] ?? '' );
		if ( ! str_starts_with( $type, 'e-' ) && ! str_starts_with( (string) ( $node['elType'] ?? '' ), 'e-' ) ) {
			return $this->error( __( 'This is a classic (v3) element. Change its look through its settings with elementor_element update_element.', 'smarto-smart-mcp' ) );
		}
		return array(
			'tree' => $tree,
			'node' => $node,
		);
	}

	/**
	 * Class ids on an element (typed or legacy plain list).
	 *
	 * @param array<string, mixed> $node Element.
	 * @return string[]
	 */
	private function classes_of( array $node ): array {
		$classes = $node['settings']['classes'] ?? array();
		if ( is_array( $classes ) && isset( $classes['value'] ) ) {
			$classes = $classes['value'];
		}
		return array_values( array_filter( array_map( 'strval', is_array( $classes ) ? $classes : array() ) ) );
	}

	/**
	 * Save node fields and classes.
	 *
	 * @param array<string, mixed>             $args    Arguments.
	 * @param array<int, array<string, mixed>> $tree    Tree.
	 * @param array<string, mixed>             $fields  Top-level fields.
	 * @param string[]                         $classes Class ids.
	 * @param array<string, mixed>             $extra   Extra result data.
	 * @return array<string, mixed>
	 */
	private function save_node( array $args, array $tree, array $fields, array $classes, array $extra ): array {
		$element_id = (string) $args['element_id'];
		if ( $fields ) {
			$tree = Elementor_Tree::set_node_fields( $tree, $element_id, $fields );
			if ( is_wp_error( $tree ) ) {
				return $this->error( $tree->get_error_message() );
			}
		}
		$tree = Elementor_Tree::update(
			$tree,
			$element_id,
			array(
				'classes' => array(
					'$$type' => 'classes',
					'value'  => array_values( array_unique( $classes ) ),
				),
			)
		);
		if ( is_wp_error( $tree ) ) {
			return $this->error( $tree->get_error_message() );
		}
		$saved = Elementor_Tree::save( absint( $args['page_id'] ), $tree );
		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved->get_error_message() );
		}
		return $this->success(
			array(
				'page_id'    => absint( $args['page_id'] ),
				'element_id' => $element_id,
			) + $extra
		);
	}

	/**
	 * Save top-level fields on an atomic element.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param array<string, mixed> $fields Fields (null removes).
	 * @return array<string, mixed>
	 */
	private function save_fields( array $args, array $fields ): array {
		$loaded = $this->load_atomic( $args );
		if ( isset( $loaded['error'] ) ) {
			return $loaded;
		}
		$tree = Elementor_Tree::set_node_fields( $loaded['tree'], (string) $args['element_id'], $fields );
		if ( is_wp_error( $tree ) ) {
			return $this->error( $tree->get_error_message() );
		}
		$saved = Elementor_Tree::save( absint( $args['page_id'] ), $tree );
		return is_wp_error( $saved ) ? $this->error( $saved->get_error_message() ) : $this->success(
			array(
				'page_id'    => absint( $args['page_id'] ),
				'element_id' => (string) $args['element_id'],
			)
		);
	}

	/**
	 * Wrap a service result.
	 *
	 * @param array<string, mixed>|\WP_Error $result Result.
	 * @return array<string, mixed>
	 */
	private function result( $result ): array {
		return is_wp_error( $result ) ? $this->error( $result->get_error_message() ) : $this->success( $result );
	}

	/**
	 * Breakpoint argument.
	 *
	 * @param array<string, mixed> $args Arguments.
	 */
	private function breakpoint( array $args ): string {
		$breakpoint = isset( $args['breakpoint'] ) ? sanitize_key( (string) $args['breakpoint'] ) : '';
		return '' === $breakpoint ? 'desktop' : $breakpoint;
	}

	/**
	 * State argument or null.
	 *
	 * @param array<string, mixed> $args Arguments.
	 */
	private function state( array $args ): ?string {
		$state = isset( $args['state'] ) ? sanitize_key( (string) $args['state'] ) : '';
		return in_array( $state, array( 'hover', 'focus', 'active' ), true ) ? $state : null;
	}
}
