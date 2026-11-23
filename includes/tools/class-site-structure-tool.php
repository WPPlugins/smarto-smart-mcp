<?php
/**
 * Site structure tool.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only map of what is custom on this site: post types, taxonomies,
 * custom fields, shortcodes and blocks, plugins and themes that are not from
 * WordPress.org, must-use plugins and code snippets. Lets the AI understand a
 * custom-built site before it works on it.
 */
class Site_Structure_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'edit_posts';
		$this->risk       = self::RISK_LOW;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'site_structure';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Map what is custom on this site before working with it: custom post types (with counts), custom taxonomies, custom field groups and field names, custom shortcodes and blocks, plugins and themes not from WordPress.org (custom-made or premium), must-use plugins and code snippets. Call it when the user mentions content you do not recognize, custom fields, or asks what is custom on the site.', 'smarto-smart-mcp' );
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
				'post_type' => array(
					'type'        => 'string',
					'description' => __( 'Optional: only details for this post type (its taxonomies and fields).', 'smarto-smart-mcp' ),
				),
			),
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
		$only = sanitize_key( (string) ( $arguments['post_type'] ?? '' ) );
		if ( '' !== $only && ! post_type_exists( $only ) ) {
			return $this->error( __( 'That post type does not exist. Call site_structure without post_type to see them all.', 'smarto-smart-mcp' ) );
		}

		$types = $this->post_types( $only );
		$data  = array(
			'post_types' => $types,
			'taxonomies' => $this->taxonomies( $only ),
			'fields'     => $this->fields( $only ? array( $only ) : array_merge( array( 'post', 'page' ), array_keys( $types ) ) ),
		);

		if ( '' === $only ) {
			$data['shortcodes']    = $this->shortcodes();
			$data['custom_blocks'] = $this->custom_blocks();
			$data['code']          = $this->code();
		}

		$data['how_to_work'] = __( 'Use post_read, post_create and post_edit with post_type set to a custom type. Set custom taxonomy terms with the terms field and custom field values with the fields field of post_create or post_edit. Read field values with meta_read. Never edit plugin or theme code to change content.', 'smarto-smart-mcp' );
		if ( Tool_Registry::get_instance()->get( 'custom_fields' ) ) {
			$data['how_to_work'] .= ' ' . __( 'For custom field plugin fields with complex types (repeaters, groups, relationships), use the custom_fields tool.', 'smarto-smart-mcp' );
		}

		return $this->success( $data );
	}

	/**
	 * Custom post types with counts.
	 *
	 * @param string $only Single post type, or empty for all custom ones.
	 * @return array<string, array<string, mixed>>
	 */
	private function post_types( string $only ): array {
		$skip = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face' );
		$out  = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $name => $type ) {
			if ( '' !== $only ? $name !== $only : ( $type->_builtin || in_array( $name, $skip, true ) || 0 === strpos( $name, 'acf-' ) ) ) {
				continue;
			}
			$counts       = wp_count_posts( $name );
			$out[ $name ] = array(
				'label'        => $type->label,
				'public'       => (bool) $type->public,
				'hierarchical' => (bool) $type->hierarchical,
				'published'    => (int) ( $counts->publish ?? 0 ),
				'drafts'       => (int) ( $counts->draft ?? 0 ),
				'supports'     => array_keys( get_all_post_type_supports( $name ) ),
				'taxonomies'   => get_object_taxonomies( $name ),
			);
		}
		return $out;
	}

	/**
	 * Custom taxonomies.
	 *
	 * @param string $only Limit to taxonomies of this post type.
	 * @return array<string, array<string, mixed>>
	 */
	private function taxonomies( string $only ): array {
		$out = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $name => $tax ) {
			if ( '' !== $only ? ! in_array( $only, (array) $tax->object_type, true ) : $tax->_builtin ) {
				continue;
			}
			$out[ $name ] = array(
				'label'        => $tax->label,
				'post_types'   => array_values( (array) $tax->object_type ),
				'hierarchical' => (bool) $tax->hierarchical,
				'terms'        => (int) wp_count_terms(
					array(
						'taxonomy'   => $name,
						'hide_empty' => false,
					)
				),
			);
		}
		return $out;
	}

	/**
	 * Field groups from the active custom fields plugin, plus custom field names in use per post type.
	 *
	 * @param string[] $post_types Post types.
	 * @return array<string, mixed>
	 */
	private function fields( array $post_types ): array {
		$out = array( 'plugins' => array() );

		// Detection, then a function or class whose file tells which plugin it is.
		foreach ( array(
			array( function_exists( 'acf_get_field_groups' ), 'function', 'acf_get_field_groups' ),
			array( defined( 'RWMB_VER' ), 'function', 'rwmb_meta' ),
			array( defined( 'PODS_VERSION' ), 'function', 'pods' ),
			array( class_exists( 'Jet_Engine' ), 'class', 'Jet_Engine' ),
			array( defined( 'ACPT_PLUGIN_VERSION' ), '', '' ),
			array( defined( 'CMB2_LOADED' ), 'class', 'CMB2' ),
			array( class_exists( '\Carbon_Fields\Carbon_Fields' ), 'class', '\Carbon_Fields\Carbon_Fields' ),
		) as $probe ) {
			if ( $probe[0] ) {
				$out['plugins'][] = $this->plugin_name_for( $probe[1], $probe[2] );
			}
		}
		$out['plugins'] = array_values( array_unique( $out['plugins'] ) );

		if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			$groups = array();
			foreach ( (array) acf_get_field_groups() as $group ) {
				$fields = array();
				foreach ( (array) acf_get_fields( $group ) as $field ) {
					$fields[] = $field['name'] . ' (' . $field['type'] . ')';
				}
				$groups[] = array(
					'title'  => (string) ( $group['title'] ?? '' ),
					'fields' => array_slice( $fields, 0, 40 ),
				);
			}
			$out['acf_groups'] = array_slice( $groups, 0, 30 );
		}

		$in_use = array();
		foreach ( array_slice( $post_types, 0, 15 ) as $type ) {
			$keys = $this->meta_keys( $type );
			if ( $keys ) {
				$in_use[ $type ] = $keys;
			}
		}
		$out['field_names_in_use'] = $in_use;
		return $out;
	}

	/**
	 * Name of the active plugin that defines a function or class, from its plugin header.
	 *
	 * @param string $type   'function', 'class' or '' when there is nothing to look up.
	 * @param string $symbol Function or class name.
	 * @return string
	 */
	private function plugin_name_for( string $type, string $symbol ): string {
		$fallback = __( 'Custom fields plugin', 'smarto-smart-mcp' );
		$file     = '';
		try {
			if ( 'function' === $type && function_exists( $symbol ) ) {
				$file = (string) ( new \ReflectionFunction( $symbol ) )->getFileName();
			} elseif ( 'class' === $type && class_exists( $symbol ) ) {
				$file = (string) ( new \ReflectionClass( $symbol ) )->getFileName();
			}
		} catch ( \ReflectionException $e ) {
			return $fallback;
		}

		$dir  = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		$file = wp_normalize_path( $file );
		if ( '' === $file || 0 !== strpos( $file, $dir ) ) {
			return $fallback;
		}

		$folder = strtok( substr( $file, strlen( $dir ) ), '/' );
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $basename => $plugin ) {
			if ( 0 === strpos( $basename, $folder . '/' ) && ! empty( $plugin['Name'] ) ) {
				return wp_strip_all_tags( (string) $plugin['Name'] );
			}
		}
		return $fallback;
	}

	/**
	 * Custom field names for a post type: custom fields plugin fields first, then names in use.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	public static function field_names( string $post_type ): array {
		$names = array();
		if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			foreach ( (array) acf_get_field_groups( array( 'post_type' => $post_type ) ) as $group ) {
				foreach ( (array) acf_get_fields( $group ) as $field ) {
					$names[ $field['name'] ] = true;
				}
			}
		}
		foreach ( ( new self() )->meta_keys( $post_type ) as $key ) {
			$names[ $key ] = true;
		}
		return array_slice( array_keys( $names ), 0, 30 );
	}

	/**
	 * Public custom field names used by recent items of a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	private function meta_keys( string $post_type ): array {
		$ids  = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$keys = array();
		foreach ( $ids as $id ) {
			foreach ( array_keys( (array) get_post_meta( $id ) ) as $key ) {
				if ( ! is_protected_meta( $key, 'post' ) ) {
					$keys[ $key ] = true;
				}
			}
		}
		foreach ( array_keys( get_registered_meta_keys( 'post', $post_type ) ) as $key ) {
			if ( ! is_protected_meta( $key, 'post' ) ) {
				$keys[ $key ] = true;
			}
		}
		unset( $keys['footnotes'] );
		return array_slice( array_keys( $keys ), 0, 40 );
	}

	/**
	 * Shortcodes added by plugins and the theme.
	 *
	 * @return string[]
	 */
	private function shortcodes(): array {
		global $shortcode_tags;
		$core = array( 'audio', 'caption', 'embed', 'gallery', 'playlist', 'video', 'wp_caption' );
		return array_slice( array_values( array_diff( array_keys( (array) $shortcode_tags ), $core ) ), 0, 80 );
	}

	/**
	 * Block types that are not core blocks.
	 *
	 * @return string[]
	 */
	private function custom_blocks(): array {
		$names = array();
		foreach ( array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $name ) {
			if ( 0 !== strpos( $name, 'core/' ) ) {
				$names[] = $name;
			}
		}
		return array_slice( $names, 0, 80 );
	}

	/**
	 * Plugins and themes not from WordPress.org, must-use plugins and code snippets.
	 *
	 * @return array<string, mixed>
	 */
	private function code(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$updates = get_site_transient( 'update_plugins' );
		$known   = array_merge( array_keys( (array) ( $updates->response ?? array() ) ), array_keys( (array) ( $updates->no_update ?? array() ) ) );
		$custom  = array();
		foreach ( get_plugins() as $file => $plugin ) {
			if ( ! in_array( $file, $known, true ) ) {
				$custom[] = array(
					'name'   => $plugin['Name'],
					'active' => is_plugin_active( $file ),
					'author' => wp_strip_all_tags( (string) $plugin['Author'] ),
				);
			}
		}

		$theme       = wp_get_theme();
		$theme_info  = get_site_transient( 'update_themes' );
		$known_theme = array_merge( array_keys( (array) ( $theme_info->response ?? array() ) ), array_keys( (array) ( $theme_info->no_update ?? array() ) ) );

		$out = array(
			'plugins_not_from_wordpress_org' => $custom,
			'plugins_note'                   => $updates ? __( 'Custom-made or premium plugins: not listed on WordPress.org.', 'smarto-smart-mcp' ) : __( 'WordPress has not checked for plugin updates yet, so this list may include WordPress.org plugins.', 'smarto-smart-mcp' ),
			'theme'                          => array(
				'name'               => $theme->get( 'Name' ),
				'child_theme_of'     => $theme->parent() ? $theme->parent()->get( 'Name' ) : '',
				'from_wordpress_org' => in_array( $theme->get_stylesheet(), $known_theme, true ),
				'block_theme'        => $theme->is_block_theme(),
			),
			'must_use_plugins'               => array_values( wp_list_pluck( get_mu_plugins(), 'Name' ) ),
		);

		$snippets = $this->snippets();
		if ( $snippets ) {
			$out['code_snippets'] = $snippets;
		}
		return $out;
	}

	/**
	 * Titles of code snippets from snippet plugins (never their code).
	 *
	 * @return array<string, mixed>
	 */
	private function snippets(): array {
		$out = array();
		if ( post_type_exists( 'wpcode' ) ) {
			$out['WPCode'] = wp_list_pluck(
				get_posts(
					array(
						'post_type'      => 'wpcode',
						'post_status'    => array( 'publish', 'draft' ),
						'posts_per_page' => 50,
					)
				),
				'post_title'
			);
		}
		if ( function_exists( '\Code_Snippets\get_snippets' ) ) {
			$list = array();
			foreach ( (array) \Code_Snippets\get_snippets() as $snippet ) {
				$list[] = $snippet->name . ( $snippet->active ? '' : ' (inactive)' );
			}
			$out['Code Snippets'] = array_slice( $list, 0, 50 );
		}
		return $out;
	}
}
