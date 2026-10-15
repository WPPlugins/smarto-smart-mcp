<?php
/**
 * Manage WooCommerce products — list, search, create, update, delete.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * List, search, create, update, and delete WooCommerce products.
 */
class WooCommerce_Product_Tool extends Abstract_Tool {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->permission = 'manage_woocommerce';
		$this->risk       = self::RISK_HIGH;
	}

	/**
	 * Tool name.
	 */
	public function get_name(): string {
		return 'woocommerce_product';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce products: list, search, create, update, delete. Supports simple, variable, grouped, and external products.', 'smarto-smart-mcp' );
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
				'action'    => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'search', 'get', 'create', 'update', 'delete', 'list_variations', 'get_variation', 'create_variation', 'update_variation', 'delete_variation' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'id'        => array(
					'type'        => 'integer',
					'description' => __( 'Product ID (required for get, update, delete).', 'smarto-smart-mcp' ),
				),
				'search'    => array(
					'type'        => 'string',
					'description' => __( 'Search term for product name/SKU.', 'smarto-smart-mcp' ),
				),
				'type'      => array(
					'type'        => 'string',
					'enum'        => array( 'simple', 'variable', 'grouped', 'external', 'variation' ),
					'description' => __( 'Product type filter (list) or type (create).', 'smarto-smart-mcp' ),
				),
				'status'    => array(
					'type'        => 'string',
					'enum'        => array( 'publish', 'draft', 'pending', 'private' ),
					'description' => __( 'Product status filter.', 'smarto-smart-mcp' ),
				),
				'category'  => array(
					'type'        => 'integer',
					'description' => __( 'Category ID filter.', 'smarto-smart-mcp' ),
				),
				'limit'     => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 20, max 100).', 'smarto-smart-mcp' ),
				),
				'page'      => array(
					'type'        => 'integer',
					'description' => __( 'Page number for pagination.', 'smarto-smart-mcp' ),
				),
				'orderby'   => array(
					'type'        => 'string',
					'enum'        => array( 'date', 'id', 'title', 'name', 'price', 'popularity', 'rating', 'sku' ),
					'description' => __( 'Sort order.', 'smarto-smart-mcp' ),
				),
				'order'     => array(
					'type'        => 'string',
					'enum'        => array( 'asc', 'desc' ),
					'description' => __( 'Sort direction.', 'smarto-smart-mcp' ),
				),
				'name'      => array(
					'type'        => 'string',
					'description' => __( 'Product name (create/update).', 'smarto-smart-mcp' ),
				),
				'regular_price' => array(
					'type'        => 'string',
					'description' => __( 'Regular price.', 'smarto-smart-mcp' ),
				),
				'sale_price'    => array(
					'type'        => 'string',
					'description' => __( 'Sale price.', 'smarto-smart-mcp' ),
				),
				'description'   => array(
					'type'        => 'string',
					'description' => __( 'Product description (HTML).', 'smarto-smart-mcp' ),
				),
				'short_description' => array(
					'type'        => 'string',
					'description' => __( 'Short description.', 'smarto-smart-mcp' ),
				),
				'sku'       => array(
					'type'        => 'string',
					'description' => __( 'SKU.', 'smarto-smart-mcp' ),
				),
				'manage_stock' => array(
					'type'        => 'boolean',
					'description' => __( 'Enable stock management.', 'smarto-smart-mcp' ),
				),
				'stock_quantity' => array(
					'type'        => 'integer',
					'description' => __( 'Stock quantity.', 'smarto-smart-mcp' ),
				),
				'stock_status' => array(
					'type'        => 'string',
					'enum'        => array( 'instock', 'outofstock', 'onbackorder' ),
					'description' => __( 'Stock status.', 'smarto-smart-mcp' ),
				),
				'weight'    => array(
					'type'        => 'string',
					'description' => __( 'Weight.', 'smarto-smart-mcp' ),
				),
				'categories' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Category IDs.', 'smarto-smart-mcp' ),
				),
				'tags'      => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Tag IDs.', 'smarto-smart-mcp' ),
				),
				'featured'  => array(
					'type'        => 'boolean',
					'description' => __( 'Mark as featured.', 'smarto-smart-mcp' ),
				),
				'virtual'   => array(
					'type'        => 'boolean',
					'description' => __( 'Virtual product.', 'smarto-smart-mcp' ),
				),
				'downloadable' => array(
					'type'        => 'boolean',
					'description' => __( 'Downloadable product.', 'smarto-smart-mcp' ),
				),
				// Variation fields.
				'parent_id'       => array(
					'type'        => 'integer',
					'description' => __( 'Parent product ID (required for variation operations).', 'smarto-smart-mcp' ),
				),
				'variation_id'    => array(
					'type'        => 'integer',
					'description' => __( 'Variation ID (get/update/delete variation).', 'smarto-smart-mcp' ),
				),
				'attributes'      => array(
					'type'        => 'object',
					'description' => __( 'Variation attributes as key-value object, e.g. {"pa_size": "large", "pa_color": "red"} (create/update variation).', 'smarto-smart-mcp' ),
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
		$wc_error = WooCommerce_Helper::require_woocommerce();
		if ( null !== $wc_error ) {
			return $wc_error;
		}

		$action = $arguments['action'] ?? '';

		return match ( $action ) {
			'list'   => $this->list_products( $arguments ),
			'search' => $this->search_products( $arguments ),
			'get'    => $this->get_product( $arguments ),
			'create' => $this->create_product( $arguments ),
			'update' => $this->update_product( $arguments ),
			'delete' => $this->delete_product( $arguments ),
			'list_variations'  => $this->list_variations( $arguments ),
			'get_variation'    => $this->get_variation( $arguments ),
			'create_variation' => $this->create_variation( $arguments ),
			'update_variation' => $this->update_variation( $arguments ),
			'delete_variation' => $this->delete_variation( $arguments ),
			default  => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List products with filters.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_products( array $args ): array {
		$query_args = $this->build_query( $args );
		$query      = new \WC_Product_Query( $query_args );
		$products   = $query->get_products();
		$total      = 0;

		// Count total for pagination.
		$count_args          = $query_args;
		$count_args['limit'] = -1;
		$count_args['return'] = 'ids';
		$count_query         = new \WC_Product_Query( $count_args );
		$total               = count( $count_query->get_products() );

		$data = array();
		foreach ( $products as $product ) {
			$data[] = WooCommerce_Helper::format_product( $product );
		}

		return $this->success( array(
			'products'   => $data,
			'total'      => $total,
			'page'       => (int) ( $args['page'] ?? 1 ),
			'per_page'   => min( (int) ( $args['limit'] ?? 20 ), 100 ),
		) );
	}

	/**
	 * Search products by name or SKU.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function search_products( array $args ): array {
		$query_args = $this->build_query( $args );
		$query_args['s'] = $args['search'] ?? '';

		$query    = new \WC_Product_Query( $query_args );
		$products = $query->get_products();

		$data = array();
		foreach ( $products as $product ) {
			$data[] = WooCommerce_Helper::format_product( $product );
		}

		return $this->success( array(
			'products' => $data,
			'search'   => $args['search'] ?? '',
			'count'    => count( $data ),
		) );
	}

	/**
	 * Get a single product.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_product( array $args ): array {
		$id      = (int) ( $args['id'] ?? 0 );
		$product = wc_get_product( $id );

		if ( ! $product ) {
			return $this->error( __( 'Product not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'product' => WooCommerce_Helper::format_product( $product ),
		) );
	}

	/**
	 * Create a product.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_product( array $args ): array {
		$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );

		if ( '' === $name ) {
			return $this->error( __( 'Product name is required.', 'smarto-smart-mcp' ) );
		}

		$type    = isset( $args['type'] ) && in_array( $args['type'], array( 'simple', 'variable', 'grouped', 'external' ), true )
			? $args['type']
			: 'simple';

		$product = new \WC_Product();
		if ( 'variable' === $type ) {
			$product = new \WC_Product_Variable();
		} elseif ( 'grouped' === $type ) {
			$product = new \WC_Product_Grouped();
		} elseif ( 'external' === $type ) {
			$product = new \WC_Product_External();
		}

		$product->set_name( $name );
		$product->set_status( $args['status'] ?? 'draft' );

		if ( isset( $args['regular_price'] ) ) {
			$product->set_regular_price( (string) $args['regular_price'] );
		}
		if ( isset( $args['sale_price'] ) ) {
			$product->set_sale_price( (string) $args['sale_price'] );
		}
		if ( isset( $args['description'] ) ) {
			$product->set_description( wp_kses_post( (string) $args['description'] ) );
		}
		if ( isset( $args['short_description'] ) ) {
			$product->set_short_description( wp_kses_post( (string) $args['short_description'] ) );
		}
		if ( isset( $args['sku'] ) ) {
			$product->set_sku( sanitize_text_field( (string) $args['sku'] ) );
		}
		if ( isset( $args['manage_stock'] ) ) {
			$product->set_manage_stock( (bool) $args['manage_stock'] );
		}
		if ( isset( $args['stock_quantity'] ) ) {
			$product->set_stock_quantity( (int) $args['stock_quantity'] );
		}
		if ( isset( $args['stock_status'] ) ) {
			$product->set_stock_status( $args['stock_status'] );
		}
		if ( isset( $args['weight'] ) ) {
			$product->set_weight( (string) $args['weight'] );
		}
		if ( isset( $args['categories'] ) && is_array( $args['categories'] ) ) {
			$product->set_category_ids( WooCommerce_Helper::sanitize_ids( $args['categories'] ) );
		}
		if ( isset( $args['tags'] ) && is_array( $args['tags'] ) ) {
			$product->set_tag_ids( WooCommerce_Helper::sanitize_ids( $args['tags'] ) );
		}
		if ( isset( $args['featured'] ) ) {
			$product->set_featured( (bool) $args['featured'] );
		}
		if ( isset( $args['virtual'] ) ) {
			$product->set_virtual( (bool) $args['virtual'] );
		}
		if ( isset( $args['downloadable'] ) ) {
			$product->set_downloadable( (bool) $args['downloadable'] );
		}

		$product_id = $product->save();

		if ( ! $product_id ) {
			return $this->error( __( 'Failed to create product.', 'smarto-smart-mcp' ) );
		}

		$saved = wc_get_product( $product_id );

		return $this->success( array(
			'product'  => WooCommerce_Helper::format_product( $saved ),
			'created'  => true,
			'edit_url' => get_edit_post_link( $product_id, 'raw' ),
		) );
	}

	/**
	 * Update a product.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_product( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		if ( ! $id ) {
			return $this->error( __( 'Product ID is required.', 'smarto-smart-mcp' ) );
		}

		$product = wc_get_product( $id );

		if ( ! $product ) {
			return $this->error( __( 'Product not found.', 'smarto-smart-mcp' ) );
		}

		if ( isset( $args['name'] ) ) {
			$product->set_name( sanitize_text_field( (string) $args['name'] ) );
		}
		if ( isset( $args['regular_price'] ) ) {
			$product->set_regular_price( (string) $args['regular_price'] );
		}
		if ( isset( $args['sale_price'] ) ) {
			$product->set_sale_price( (string) $args['sale_price'] );
		}
		if ( isset( $args['description'] ) ) {
			$product->set_description( wp_kses_post( (string) $args['description'] ) );
		}
		if ( isset( $args['short_description'] ) ) {
			$product->set_short_description( wp_kses_post( (string) $args['short_description'] ) );
		}
		if ( isset( $args['sku'] ) ) {
			$product->set_sku( sanitize_text_field( (string) $args['sku'] ) );
		}
		if ( isset( $args['status'] ) ) {
			$product->set_status( $args['status'] );
		}
		if ( isset( $args['manage_stock'] ) ) {
			$product->set_manage_stock( (bool) $args['manage_stock'] );
		}
		if ( isset( $args['stock_quantity'] ) ) {
			$product->set_stock_quantity( (int) $args['stock_quantity'] );
		}
		if ( isset( $args['stock_status'] ) ) {
			$product->set_stock_status( $args['stock_status'] );
		}
		if ( isset( $args['weight'] ) ) {
			$product->set_weight( (string) $args['weight'] );
		}
		if ( isset( $args['categories'] ) && is_array( $args['categories'] ) ) {
			$product->set_category_ids( WooCommerce_Helper::sanitize_ids( $args['categories'] ) );
		}
		if ( isset( $args['tags'] ) && is_array( $args['tags'] ) ) {
			$product->set_tag_ids( WooCommerce_Helper::sanitize_ids( $args['tags'] ) );
		}
		if ( isset( $args['featured'] ) ) {
			$product->set_featured( (bool) $args['featured'] );
		}

		$product->save();
		$saved = wc_get_product( $id );

		return $this->success( array(
			'product'  => WooCommerce_Helper::format_product( $saved ),
			'updated'  => true,
		) );
	}

	/**
	 * Delete a product.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_product( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		if ( ! $id ) {
			return $this->error( __( 'Product ID is required.', 'smarto-smart-mcp' ) );
		}

		$product = wc_get_product( $id );

		if ( ! $product ) {
			return $this->error( __( 'Product not found.', 'smarto-smart-mcp' ) );
		}

		$force = ! empty( $args['force'] );
		$product->delete( $force );

		return $this->success( array(
			'deleted'  => true,
			'id'       => $id,
			'force'    => $force,
		) );
	}

	/**
	 * List variations for a variable product.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_variations( array $args ): array {
		$parent_id = (int) ( $args['parent_id'] ?? 0 );
		$product   = wc_get_product( $parent_id );

		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return $this->error( __( 'Variable product not found.', 'smarto-smart-mcp' ) );
		}

		$children   = $product->get_children();
		$variations = array();

		foreach ( $children as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( $variation ) {
				$variations[] = $this->format_variation( $variation );
			}
		}

		return $this->success( array(
			'variations' => $variations,
			'parent_id'  => $parent_id,
			'count'      => count( $variations ),
		) );
	}

	/**
	 * Get a single variation.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_variation( array $args ): array {
		$variation_id = (int) ( $args['variation_id'] ?? 0 );
		$variation    = wc_get_product( $variation_id );

		if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
			return $this->error( __( 'Variation not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'variation' => $this->format_variation( $variation ),
		) );
	}

	/**
	 * Create a variation.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_variation( array $args ): array {
		$parent_id = (int) ( $args['parent_id'] ?? 0 );
		$product   = wc_get_product( $parent_id );

		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return $this->error( __( 'Variable product not found.', 'smarto-smart-mcp' ) );
		}

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent_id );

		if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
			$variation->set_attributes( $this->normalize_variation_attributes( $args['attributes'], $product ) );
		}
		if ( isset( $args['regular_price'] ) ) {
			$variation->set_regular_price( (string) $args['regular_price'] );
		}
		if ( isset( $args['sale_price'] ) ) {
			$variation->set_sale_price( (string) $args['sale_price'] );
		}
		if ( isset( $args['sku'] ) ) {
			$variation->set_sku( sanitize_text_field( (string) $args['sku'] ) );
		}
		if ( isset( $args['manage_stock'] ) ) {
			$variation->set_manage_stock( (bool) $args['manage_stock'] );
		}
		if ( isset( $args['stock_quantity'] ) ) {
			$variation->set_stock_quantity( (int) $args['stock_quantity'] );
		}
		if ( isset( $args['stock_status'] ) ) {
			$variation->set_stock_status( $args['stock_status'] );
		}

		$variation_id = $variation->save();

		if ( ! $variation_id ) {
			return $this->error( __( 'Failed to create variation.', 'smarto-smart-mcp' ) );
		}

		\WC_Product_Variable::sync( $parent_id );

		return $this->success( array(
			'variation' => $this->format_variation( wc_get_product( $variation_id ) ),
			'created'   => true,
		) );
	}

	/**
	 * Update a variation.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_variation( array $args ): array {
		$variation_id = (int) ( $args['variation_id'] ?? 0 );
		$variation    = wc_get_product( $variation_id );

		if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
			return $this->error( __( 'Variation not found.', 'smarto-smart-mcp' ) );
		}

		if ( isset( $args['regular_price'] ) ) {
			$variation->set_regular_price( (string) $args['regular_price'] );
		}
		if ( isset( $args['sale_price'] ) ) {
			$variation->set_sale_price( (string) $args['sale_price'] );
		}
		if ( isset( $args['sku'] ) ) {
			$variation->set_sku( sanitize_text_field( (string) $args['sku'] ) );
		}
		if ( isset( $args['manage_stock'] ) ) {
			$variation->set_manage_stock( (bool) $args['manage_stock'] );
		}
		if ( isset( $args['stock_quantity'] ) ) {
			$variation->set_stock_quantity( (int) $args['stock_quantity'] );
		}
		if ( isset( $args['stock_status'] ) ) {
			$variation->set_stock_status( $args['stock_status'] );
		}
		if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
			$parent = wc_get_product( $variation->get_parent_id() );
			$variation->set_attributes( $this->normalize_variation_attributes( $args['attributes'], $parent ? $parent : $variation ) );
		}

		$variation->save();
		\WC_Product_Variable::sync( $variation->get_parent_id() );

		return $this->success( array(
			'variation' => $this->format_variation( wc_get_product( $variation_id ) ),
			'updated'   => true,
		) );
	}

	/**
	 * Delete a variation.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_variation( array $args ): array {
		$variation_id = (int) ( $args['variation_id'] ?? 0 );
		$variation    = wc_get_product( $variation_id );

		if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
			return $this->error( __( 'Variation not found.', 'smarto-smart-mcp' ) );
		}

		$parent_id = $variation->get_parent_id();
		$variation->delete( true );
		\WC_Product_Variable::sync( $parent_id );

		return $this->success( array(
			'deleted'     => true,
			'variation_id' => $variation_id,
		) );
	}

	/**
	 * Format a variation for response.
	 *
	 * @param \WC_Product_Variation $variation Variation object.
	 * @return array
	 */
	private function format_variation( $variation ): array {
		return array(
			'id'             => $variation->get_id(),
			'sku'            => $variation->get_sku(),
			'price'          => $variation->get_price(),
			'regular_price'  => $variation->get_regular_price(),
			'sale_price'     => $variation->get_sale_price(),
			'attributes'     => $variation->get_attributes(),
			'manage_stock'   => $variation->get_manage_stock(),
			'stock_quantity' => $variation->get_stock_quantity(),
			'stock_status'   => $variation->get_stock_status(),
			'weight'         => $variation->get_weight(),
		);
	}

	/**
	 * Normalize variation attribute keys to match the parent product's
	 * attribute names. Supports both taxonomy attributes (pa_size) and
	 * custom attributes (Size). Uses fuzzy matching so the AI can pass
	 * short keys like "size" or "pa_size".
	 *
	 * @param array<string,string> $attributes Raw attributes from request.
	 * @param \WC_Product           $parent     Parent variable product.
	 * @return array<string,string>
	 */
	private function normalize_variation_attributes( array $attributes, \WC_Product $parent ): array {
		$parent_attrs = $parent->get_attributes();
		$normalized   = array();

		// Build a lookup: lowercase key => actual attribute name on the product.
		$key_map = array();
		foreach ( $parent_attrs as $name => $attr ) {
			$key_map[ strtolower( $name ) ] = $name;
			// Also map pa_name -> Name and name -> Name.
			if ( $attr instanceof \WC_Product_Attribute ) {
				$taxonomy = $attr->get_name(); // e.g. "pa_size" or "Size"
				$key_map[ strtolower( $taxonomy ) ] = $name;
				// Strip pa_ prefix for short matching.
				$short = str_replace( 'pa_', '', strtolower( $taxonomy ) );
				$key_map[ $short ] = $name;
			}
		}

		foreach ( $attributes as $key => $value ) {
			$lk = strtolower( sanitize_key( (string) $key ) );
			$actual_key = $key_map[ $lk ] ?? $key_map[ str_replace( 'pa_', '', $lk ) ] ?? $key;
			$normalized[ $actual_key ] = sanitize_text_field( (string) $value );
		}

		return $normalized;
	}

	/**
	 * Build a WC_Product_Query args array.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function build_query( array $args ): array {
		$query_args = array(
			'limit'  => min( (int) ( $args['limit'] ?? 20 ), 100 ),
			'page'   => max( 1, (int) ( $args['page'] ?? 1 ) ),
			'return' => 'objects',
		);

		if ( isset( $args['type'] ) ) {
			$query_args['type'] = $args['type'];
		}
		if ( isset( $args['status'] ) ) {
			$query_args['status'] = $args['status'];
		}
		if ( isset( $args['category'] ) ) {
			$query_args['category'] = array( (int) $args['category'] );
		}
		if ( isset( $args['orderby'] ) ) {
			$query_args['orderby'] = $args['orderby'];
		}
		if ( isset( $args['order'] ) ) {
			$query_args['order'] = strtoupper( $args['order'] );
		}

		return $query_args;
	}
}