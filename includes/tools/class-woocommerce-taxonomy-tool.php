<?php
/**
 * WooCommerce taxonomies — product categories, tags, attributes, and attribute terms.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Manage WooCommerce product categories, tags, attributes, and attribute terms.
 */
class WooCommerce_Taxonomy_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_woocommerce';
		$this->risk       = self::RISK_MEDIUM;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'woocommerce_taxonomy';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce taxonomies: product categories, tags, attributes, and attribute terms (CRUD). Only for WooCommerce products, never for blog categories. To put a product in a category, pass the name in the categories field of woocommerce_product.', 'smarto-smart-mcp' );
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
				'action'      => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'get', 'create', 'update', 'delete' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'taxonomy'    => array(
					'type'        => 'string',
					'enum'        => array( 'category', 'tag', 'attribute', 'attribute_term', 'shipping_class' ),
					'description' => __( 'Taxonomy type. shipping_class manages the shipping classes products can use.', 'smarto-smart-mcp' ),
				),
				'id'          => array(
					'type'        => 'integer',
					'description' => __( 'Term/attribute ID (required for get, update, delete).', 'smarto-smart-mcp' ),
				),
				'attribute_id' => array(
					'type'        => 'integer',
					'description' => __( 'Parent attribute ID (required for attribute_term operations).', 'smarto-smart-mcp' ),
				),
				'name'        => array(
					'type'        => 'string',
					'description' => __( 'Name (create/update).', 'smarto-smart-mcp' ),
				),
				'slug'        => array(
					'type'        => 'string',
					'description' => __( 'Slug (create/update).', 'smarto-smart-mcp' ),
				),
				'description' => array(
					'type'        => 'string',
					'description' => __( 'Description (categories/tags).', 'smarto-smart-mcp' ),
				),
				'parent_id'   => array(
					'type'        => 'integer',
					'description' => __( 'Parent term ID (categories).', 'smarto-smart-mcp' ),
				),
				'image_id'    => array(
					'type'        => 'integer',
					'description' => __( 'Category image: media library attachment ID (0 removes it). Product categories only.', 'smarto-smart-mcp' ),
				),
				'display'     => array(
					'type'        => 'string',
					'enum'        => array( 'select', 'text', 'color', 'image' ),
					'description' => __( 'Attribute display type (attribute create/update).', 'smarto-smart-mcp' ),
				),
				'order_by'    => array(
					'type'        => 'string',
					'enum'        => array( 'menu_order', 'name', 'name_num', 'id' ),
					'description' => __( 'Attribute sort order.', 'smarto-smart-mcp' ),
				),
				'has_archives' => array(
					'type'        => 'boolean',
					'description' => __( 'Enable attribute archives.', 'smarto-smart-mcp' ),
				),
				'limit'       => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 50, max 100).', 'smarto-smart-mcp' ),
				),
				'search'      => array(
					'type'        => 'string',
					'description' => __( 'Search term.', 'smarto-smart-mcp' ),
				),
			),
			'required'   => array( 'action', 'taxonomy' ),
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
		$wc_error = WooCommerce_Helper::require_woocommerce();
		if ( null !== $wc_error ) {
			return $wc_error;
		}

		$action   = $arguments['action'] ?? '';
		$taxonomy = $arguments['taxonomy'] ?? '';

		return match ( $taxonomy ) {
			'category'       => $this->handle_term( 'product_cat', $action, $arguments ),
			'tag'            => $this->handle_term( 'product_tag', $action, $arguments ),
			'shipping_class' => $this->handle_term( 'product_shipping_class', $action, $arguments ),
			'attribute'      => $this->handle_attribute( $action, $arguments ),
			'attribute_term' => $this->handle_attribute_term( $action, $arguments ),
			default          => $this->error( __( 'Invalid taxonomy.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * Set or remove a product category's image.
	 *
	 * @param string               $taxonomy Taxonomy.
	 * @param int                  $term_id  Term id.
	 * @param array<string, mixed> $args     Arguments.
	 * @return string Error message, or ''.
	 */
	private function apply_term_image( string $taxonomy, int $term_id, array $args ): string {
		if ( ! isset( $args['image_id'] ) ) {
			return '';
		}
		if ( 'product_cat' !== $taxonomy ) {
			return __( 'Only product categories have an image.', 'smarto-smart-mcp' );
		}
		$image_id = (int) $args['image_id'];
		if ( $image_id && ! wp_attachment_is_image( $image_id ) ) {
			/* translators: %d: attachment id. */
			return sprintf( __( 'Image %d is not an image in the media library.', 'smarto-smart-mcp' ), $image_id );
		}
		if ( $image_id ) {
			update_term_meta( $term_id, 'thumbnail_id', $image_id );
		} else {
			delete_term_meta( $term_id, 'thumbnail_id' );
		}
		return '';
	}

	/**
	 * Handle product category/tag term operations.
	 *
	 * @param string               $taxonomy Taxonomy name.
	 * @param string               $action   Action.
	 * @param array<string, mixed> $args     Arguments.
	 * @return array<string, mixed>
	 */
	private function handle_term( string $taxonomy, string $action, array $args ): array {
		$labels = array(
			'product_cat'            => __( 'category', 'smarto-smart-mcp' ),
			'product_tag'            => __( 'tag', 'smarto-smart-mcp' ),
			'product_shipping_class' => __( 'shipping class', 'smarto-smart-mcp' ),
		);
		$label  = $labels[ $taxonomy ] ?? $taxonomy;

		return match ( $action ) {
			'list'   => $this->list_terms( $taxonomy, $args, $label ),
			'get'    => $this->get_term( $taxonomy, $args, $label ),
			'create' => $this->create_term( $taxonomy, $args, $label ),
			'update' => $this->update_term( $taxonomy, $args, $label ),
			'delete' => $this->delete_term( $taxonomy, $args, $label ),
			default  => $this->error( sprintf(
				/* translators: %s: taxonomy label */
				__( 'Invalid action for %s.', 'smarto-smart-mcp' ),
				$label
			) ),
		};
	}

	/**
	 * List terms.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Arguments.
	 * @param string $label    Label.
	 * @return array<string, mixed>
	 */
	private function list_terms( string $taxonomy, array $args, string $label ): array {
		$limit = min( (int) ( $args['limit'] ?? 50 ), 100 );
		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => $limit,
			'search'     => $args['search'] ?? '',
		) );

		if ( is_wp_error( $terms ) ) {
			return $this->error( $terms->get_error_message() );
		}

		$data = array();
		foreach ( $terms as $term ) {
			$data[] = array(
				'id'          => $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
				'parent'      => $term->parent,
				'count'       => $term->count,
			);
		}

		return $this->success( array(
			'taxonomy' => $taxonomy,
			'items'    => $data,
			'count'    => count( $data ),
		) );
	}

	/**
	 * Get a single term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Arguments.
	 * @param string $label    Label.
	 * @return array<string, mixed>
	 */
	private function get_term( string $taxonomy, array $args, string $label ): array {
		$id   = (int) ( $args['id'] ?? 0 );
		$term = get_term( $id, $taxonomy );

		if ( ! $term || is_wp_error( $term ) ) {
			return $this->error( sprintf(
				/* translators: %s: taxonomy label */
				__( '%s not found.', 'smarto-smart-mcp' ),
				ucfirst( $label )
			) );
		}

		return $this->success( array(
			'taxonomy' => $taxonomy,
			'item'     => array(
				'id'          => $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
				'parent'      => $term->parent,
				'count'       => $term->count,
			),
		) );
	}

	/**
	 * Create a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Arguments.
	 * @param string $label    Label.
	 * @return array<string, mixed>
	 */
	private function create_term( string $taxonomy, array $args, string $label ): array {
		$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		if ( '' === $name ) {
			return $this->error( sprintf(
				/* translators: %s: taxonomy label */
				__( '%s name is required.', 'smarto-smart-mcp' ),
				ucfirst( $label )
			) );
		}

		$term_data = array(
			'description' => isset( $args['description'] ) ? sanitize_textarea_field( (string) $args['description'] ) : '',
			'slug'        => isset( $args['slug'] ) ? sanitize_title( (string) $args['slug'] ) : '',
			'parent'      => isset( $args['parent_id'] ) ? (int) $args['parent_id'] : 0,
		);

		$result = wp_insert_term( $name, $taxonomy, $term_data );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		$image_error = $this->apply_term_image( $taxonomy, (int) $result['term_id'], $args );
		if ( '' !== $image_error ) {
			return $this->error( $image_error );
		}
		$term = get_term( $result['term_id'], $taxonomy );

		return $this->success( array(
			'taxonomy' => $taxonomy,
			'created'  => true,
			'item'     => array(
				'id'          => $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'description' => $term->description,
				'parent'      => $term->parent,
				'count'       => $term->count,
			),
		) );
	}

	/**
	 * Update a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Arguments.
	 * @param string $label    Label.
	 * @return array<string, mixed>
	 */
	private function update_term( string $taxonomy, array $args, string $label ): array {
		$id   = (int) ( $args['id'] ?? 0 );
		$term = get_term( $id, $taxonomy );

		if ( ! $term || is_wp_error( $term ) ) {
			return $this->error( sprintf(
				/* translators: %s: taxonomy label */
				__( '%s not found.', 'smarto-smart-mcp' ),
				ucfirst( $label )
			) );
		}

		$update = array();
		if ( isset( $args['name'] ) ) { $update['name'] = sanitize_text_field( (string) $args['name'] ); }
		if ( isset( $args['slug'] ) ) { $update['slug'] = sanitize_title( (string) $args['slug'] ); }
		if ( isset( $args['description'] ) ) { $update['description'] = sanitize_textarea_field( (string) $args['description'] ); }
		if ( isset( $args['parent_id'] ) ) { $update['parent'] = (int) $args['parent_id']; }

		$result = wp_update_term( $id, $taxonomy, $update );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		$image_error = $this->apply_term_image( $taxonomy, (int) $result['term_id'], $args );
		if ( '' !== $image_error ) {
			return $this->error( $image_error );
		}
		$updated = get_term( $result['term_id'], $taxonomy );

		return $this->success( array(
			'taxonomy' => $taxonomy,
			'updated'  => true,
			'item'     => array(
				'id'          => $updated->term_id,
				'name'        => $updated->name,
				'slug'        => $updated->slug,
				'description' => $updated->description,
				'parent'      => $updated->parent,
				'count'       => $updated->count,
			),
		) );
	}

	/**
	 * Delete a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Arguments.
	 * @param string $label    Label.
	 * @return array<string, mixed>
	 */
	private function delete_term( string $taxonomy, array $args, string $label ): array {
		$id = (int) ( $args['id'] ?? 0 );

		$result = wp_delete_term( $id, $taxonomy );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		return $this->success( array(
			'deleted'  => true,
			'taxonomy' => $taxonomy,
			'id'       => $id,
		) );
	}

	/**
	 * Handle attribute operations.
	 *
	 * @param string               $action Action.
	 * @param array<string, mixed> $args   Arguments.
	 * @return array<string, mixed>
	 */
	private function handle_attribute( string $action, array $args ): array {
		global $wpdb;

		return match ( $action ) {
			'list'   => $this->list_attributes(),
			'get'    => $this->get_attribute( $args ),
			'create' => $this->create_attribute( $args ),
			'update' => $this->update_attribute( $args ),
			'delete' => $this->delete_attribute( $args ),
			default  => $this->error( __( 'Invalid action for attribute.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List product attributes.
	 *
	 * @return array<string, mixed>
	 */
	private function list_attributes(): array {
		global $wpdb;
		$attributes = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}woocommerce_attribute_taxonomies" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		$data = array();
		foreach ( $attributes as $attr ) {
			$data[] = array(
				'id'           => (int) $attr->attribute_id,
				'name'         => $attr->attribute_label,
				'slug'         => $attr->attribute_name,
				'type'         => $attr->attribute_type,
				'order_by'     => $attr->attribute_orderby,
				'has_archives' => (bool) $attr->attribute_public,
			);
		}

		return $this->success( array(
			'taxonomy' => 'attribute',
			'items'    => $data,
			'count'    => count( $data ),
		) );
	}

	/**
	 * Get a single attribute.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_attribute( array $args ): array {
		global $wpdb;
		$id   = (int) ( $args['id'] ?? 0 );
		$attr = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT * FROM {$wpdb->prefix}woocommerce_attribute_taxonomies WHERE attribute_id = %d",
			$id
		) );

		if ( ! $attr ) {
			return $this->error( __( 'Attribute not found.', 'smarto-smart-mcp' ) );
		}

		// Count terms.
		$taxonomy_name = wc_attribute_taxonomy_name( $attr->attribute_name );
		$terms         = wp_count_terms( $taxonomy_name );

		return $this->success( array(
			'taxonomy' => 'attribute',
			'item'     => array(
				'id'           => (int) $attr->attribute_id,
				'name'         => $attr->attribute_label,
				'slug'         => $attr->attribute_name,
				'type'         => $attr->attribute_type,
				'order_by'     => $attr->attribute_orderby,
				'has_archives' => (bool) $attr->attribute_public,
				'term_count'   => is_numeric( $terms ) ? (int) $terms : 0,
			),
		) );
	}

	/**
	 * Create an attribute.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_attribute( array $args ): array {
		$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		if ( '' === $name ) {
			return $this->error( __( 'Attribute name is required.', 'smarto-smart-mcp' ) );
		}

		$slug = isset( $args['slug'] ) ? sanitize_title( (string) $args['slug'] ) : sanitize_title( $name );

		$attribute_id = wc_create_attribute( array(
			'name'         => $name,
			'slug'         => $slug,
			'type'         => $args['display'] ?? 'select',
			'order_by'     => $args['order_by'] ?? 'menu_order',
			'has_archives' => ! empty( $args['has_archives'] ),
		) );

		if ( is_wp_error( $attribute_id ) ) {
			return $this->error( $attribute_id->get_error_message() );
		}

		// Clear cache so the new attribute is visible.
		delete_transient( 'wc_attribute_taxonomies' );

		return $this->success( array(
			'taxonomy' => 'attribute',
			'created'  => true,
			'id'       => $attribute_id,
		) );
	}

	/**
	 * Update an attribute.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_attribute( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		$data = array();
		if ( isset( $args['name'] ) ) { $data['name'] = sanitize_text_field( (string) $args['name'] ); }
		if ( isset( $args['slug'] ) ) { $data['slug'] = sanitize_title( (string) $args['slug'] ); }
		if ( isset( $args['display'] ) ) { $data['type'] = $args['display']; }
		if ( isset( $args['order_by'] ) ) { $data['order_by'] = $args['order_by']; }
		if ( isset( $args['has_archives'] ) ) { $data['has_archives'] = (bool) $args['has_archives']; }

		$result = wc_update_attribute( $id, $data );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		delete_transient( 'wc_attribute_taxonomies' );

		return $this->success( array(
			'taxonomy' => 'attribute',
			'updated'  => true,
			'id'       => $id,
		) );
	}

	/**
	 * Delete an attribute.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_attribute( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		$result = wc_delete_attribute( $id );

		if ( is_wp_error( $result ) ) {
			return $this->error( $result->get_error_message() );
		}

		delete_transient( 'wc_attribute_taxonomies' );

		return $this->success( array(
			'deleted'  => true,
			'id'       => $id,
		) );
	}

	/**
	 * Handle attribute term operations.
	 *
	 * @param string               $action Action.
	 * @param array<string, mixed> $args   Arguments.
	 * @return array<string, mixed>
	 */
	private function handle_attribute_term( string $action, array $args ): array {
		$attribute_id = (int) ( $args['attribute_id'] ?? 0 );
		if ( ! $attribute_id ) {
			return $this->error( __( 'attribute_id is required for attribute term operations.', 'smarto-smart-mcp' ) );
		}

		// Get the attribute taxonomy name.
		global $wpdb;
		$attr = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT attribute_name FROM {$wpdb->prefix}woocommerce_attribute_taxonomies WHERE attribute_id = %d",
			$attribute_id
		) );

		if ( ! $attr ) {
			return $this->error( __( 'Attribute not found.', 'smarto-smart-mcp' ) );
		}

		$taxonomy = wc_attribute_taxonomy_name( $attr->attribute_name );

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return $this->error( __( 'Attribute taxonomy does not exist. Try saving the attribute first.', 'smarto-smart-mcp' ) );
		}

		return $this->handle_term( $taxonomy, $action, $args );
	}
}