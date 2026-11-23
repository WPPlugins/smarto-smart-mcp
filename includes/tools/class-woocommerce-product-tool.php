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
	 * Fields sent in this call that do not apply to the product type.
	 *
	 * @var string[]
	 */
	private array $not_applied = array();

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
		return __( 'Manage WooCommerce shop products only (not other listings such as properties or events): list, search, create, update, delete, and their variations. Supports simple, variable, grouped, and external products, with images and gallery, attributes on the product (product_attributes), sale dates, stock and backorders, shipping, tax, downloads, upsells and cross-sells. Pass category and tag names in categories and tags; missing ones are created, so there is no need to create them first. For a variable product, do it in one create call: product_attributes (each with variation true) plus variations (attributes and price for each).', 'smarto-smart-mcp' );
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
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Product category names or IDs. Missing categories are created.', 'smarto-smart-mcp' ),
				),
				'tags'      => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Product tag names or IDs. Missing tags are created.', 'smarto-smart-mcp' ),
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
				'image_id'  => array(
					'type'        => 'integer',
					'description' => __( 'Main image: media library attachment ID (0 removes it). Also sets a variation image.', 'smarto-smart-mcp' ),
				),
				'gallery_image_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Gallery images as attachment IDs, in order. Replaces the whole gallery; [] empties it.', 'smarto-smart-mcp' ),
				),
				'add_gallery_image_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Attachment IDs to add to the end of the gallery.', 'smarto-smart-mcp' ),
				),
				'remove_gallery_image_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Attachment IDs to remove from the gallery.', 'smarto-smart-mcp' ),
				),
				'product_attributes' => array(
					'type'        => 'array',
					'description' => __( 'Attributes on the product itself (create/update). Each: name (a global attribute such as "Color" or "pa_color", or any custom name), options (values), visible (show on product page, default true), variation (used for variations, default false). Missing global attribute values are created. Attributes not listed are kept.', 'smarto-smart-mcp' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'name'      => array( 'type' => 'string' ),
							'options'   => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'visible'   => array( 'type' => 'boolean' ),
							'variation' => array( 'type' => 'boolean' ),
						),
						'required'   => array( 'name', 'options' ),
					),
				),
				'remove_attributes' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Attribute names to remove from the product (update).', 'smarto-smart-mcp' ),
				),
				'default_attributes' => array(
					'type'        => 'object',
					'description' => __( 'Variable product: the variation selected by default, e.g. {"pa_size": "large"}.', 'smarto-smart-mcp' ),
				),
				'sale_from' => array(
					'type'        => 'string',
					'description' => __( 'Sale start date, YYYY-MM-DD ("" clears it).', 'smarto-smart-mcp' ),
				),
				'sale_to'   => array(
					'type'        => 'string',
					'description' => __( 'Sale end date, YYYY-MM-DD ("" clears it).', 'smarto-smart-mcp' ),
				),
				'backorders' => array(
					'type'        => 'string',
					'enum'        => array( 'no', 'notify', 'yes' ),
					'description' => __( 'Allow backorders.', 'smarto-smart-mcp' ),
				),
				'low_stock_amount' => array(
					'type'        => 'integer',
					'description' => __( 'Low stock threshold.', 'smarto-smart-mcp' ),
				),
				'sold_individually' => array(
					'type'        => 'boolean',
					'description' => __( 'Limit purchases to one per order.', 'smarto-smart-mcp' ),
				),
				'length'    => array(
					'type'        => 'string',
					'description' => __( 'Length.', 'smarto-smart-mcp' ),
				),
				'width'     => array(
					'type'        => 'string',
					'description' => __( 'Width.', 'smarto-smart-mcp' ),
				),
				'height'    => array(
					'type'        => 'string',
					'description' => __( 'Height.', 'smarto-smart-mcp' ),
				),
				'shipping_class' => array(
					'type'        => 'string',
					'description' => __( 'Shipping class name or slug ("" for none).', 'smarto-smart-mcp' ),
				),
				'tax_status' => array(
					'type'        => 'string',
					'enum'        => array( 'taxable', 'shipping', 'none' ),
					'description' => __( 'Tax status.', 'smarto-smart-mcp' ),
				),
				'tax_class' => array(
					'type'        => 'string',
					'description' => __( 'Tax class slug ("" for standard).', 'smarto-smart-mcp' ),
				),
				'slug'      => array(
					'type'        => 'string',
					'description' => __( 'URL slug.', 'smarto-smart-mcp' ),
				),
				'catalog_visibility' => array(
					'type'        => 'string',
					'enum'        => array( 'visible', 'catalog', 'search', 'hidden' ),
					'description' => __( 'Where the product shows: shop and search, shop only, search only, or hidden.', 'smarto-smart-mcp' ),
				),
				'menu_order' => array(
					'type'        => 'integer',
					'description' => __( 'Custom sort position.', 'smarto-smart-mcp' ),
				),
				'purchase_note' => array(
					'type'        => 'string',
					'description' => __( 'Note sent to the customer after purchase.', 'smarto-smart-mcp' ),
				),
				'reviews_allowed' => array(
					'type'        => 'boolean',
					'description' => __( 'Allow customer reviews.', 'smarto-smart-mcp' ),
				),
				'product_url' => array(
					'type'        => 'string',
					'description' => __( 'External product: the URL the buy button goes to.', 'smarto-smart-mcp' ),
				),
				'button_text' => array(
					'type'        => 'string',
					'description' => __( 'External product: buy button text.', 'smarto-smart-mcp' ),
				),
				'children'  => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Grouped product: IDs of the products in the group.', 'smarto-smart-mcp' ),
				),
				'downloads' => array(
					'type'        => 'array',
					'description' => __( 'Downloadable product: files, each with name and file (URL). Replaces the list.', 'smarto-smart-mcp' ),
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'name' => array( 'type' => 'string' ),
							'file' => array( 'type' => 'string' ),
						),
						'required'   => array( 'file' ),
					),
				),
				'download_limit' => array(
					'type'        => 'integer',
					'description' => __( 'Download limit (-1 for unlimited).', 'smarto-smart-mcp' ),
				),
				'download_expiry' => array(
					'type'        => 'integer',
					'description' => __( 'Days until download links expire (-1 for never).', 'smarto-smart-mcp' ),
				),
				'upsell_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Upsell product IDs.', 'smarto-smart-mcp' ),
				),
				'cross_sell_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Cross-sell product IDs.', 'smarto-smart-mcp' ),
				),
				'variations' => array(
					'type'        => 'array',
					'description' => __( 'Variable product (create/update): variations to add in the same call. Each: attributes (e.g. {"size": "Large", "color": "Blue"}), regular_price, sale_price, sku, stock_quantity. Set product_attributes with variation true in the same call.', 'smarto-smart-mcp' ),
					'items'       => array( 'type' => 'object' ),
				),
				'enabled'   => array(
					'type'        => 'boolean',
					'description' => __( 'Variation: enabled (false hides it from customers).', 'smarto-smart-mcp' ),
				),
				'force'     => array(
					'type'        => 'boolean',
					'description' => __( 'Delete permanently instead of moving to the trash (delete).', 'smarto-smart-mcp' ),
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

		$action            = $arguments['action'] ?? '';
		$this->not_applied = array();

		$result = match ( $action ) {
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

		if ( $this->not_applied && ! empty( $result['success'] ) ) {
			$result['not_applied_for_type'] = array_values( array_unique( $this->not_applied ) );
			$result['not_applied_note']     = __( 'These fields do not apply to this product type, so they were NOT changed. Do not tell the user they were changed.', 'smarto-smart-mcp' );
		}

		return $result;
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

		$error = $this->apply_fields( $product, $args );
		if ( '' !== $error ) {
			return $this->error( $error );
		}

		$product_id = $product->save();

		if ( ! $product_id ) {
			return $this->error( __( 'Failed to create product.', 'smarto-smart-mcp' ) );
		}

		$added = $this->add_variations( $product_id, $args );
		$saved = wc_get_product( $product_id );

		return $this->success( $this->with_variation_result( array(
			'product'  => WooCommerce_Helper::format_product( $saved ),
			'created'  => true,
			'edit_url' => get_edit_post_link( $product_id, 'raw' ),
		), $added ) );
	}

	/**
	 * Add the variation outcome. The product is already saved when a variation
	 * fails, so that is a partial result, not an error the AI might retry.
	 *
	 * @param array<string, mixed> $result Result so far.
	 * @param int|string           $added  Number created, or an error message.
	 * @return array<string, mixed>
	 */
	private function with_variation_result( array $result, $added ): array {
		if ( ! is_string( $added ) ) {
			$result['variations_created'] = $added;
			return $result;
		}
		$result['partial_failure'] = $added;
		$result['partial_note']    = __( 'The product was saved, but not all variations were created. Tell the user what failed. Do not create or save the product again; add the missing variations with create_variation.', 'smarto-smart-mcp' );
		return $result;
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

		$before = WooCommerce_Helper::format_product( $product );

		if ( isset( $args['name'] ) ) {
			$product->set_name( sanitize_text_field( (string) $args['name'] ) );
		}
		if ( isset( $args['status'] ) ) {
			$product->set_status( $args['status'] );
		}

		$error = $this->apply_fields( $product, $args );
		if ( '' !== $error ) {
			return $this->error( $error );
		}

		$product->save();

		$added = $this->add_variations( $id, $args );
		$saved = wc_get_product( $id );
		if ( ! $saved ) {
			return $this->error( __( 'The product could not be read back after saving.', 'smarto-smart-mcp' ) );
		}
		$after = WooCommerce_Helper::format_product( $saved );

		return $this->success( $this->with_variation_result( array(
			'product' => $after,
			'updated' => true,
			'receipt' => WooCommerce_Helper::receipt( $before, $after, array_diff_key( $args, array_flip( array( 'action', 'id' ) ) ) ),
		), $added ) );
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
		if ( ! $product->delete( $force ) ) {
			return $this->error( __( 'WooCommerce did not delete the product. It was not changed.', 'smarto-smart-mcp' ) );
		}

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
		$parent_id = (int) ( $args['parent_id'] ?? $args['id'] ?? 0 );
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
		$parent_id = (int) ( $args['parent_id'] ?? $args['id'] ?? 0 );
		$product   = wc_get_product( $parent_id );

		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			return $this->error( __( 'Variable product not found.', 'smarto-smart-mcp' ) );
		}

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent_id );

		if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
			$variation->set_attributes( $this->normalize_variation_attributes( $args['attributes'], $product ) );
		}

		$error = $this->apply_fields( $variation, $args );
		if ( '' !== $error ) {
			return $this->error( $error );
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

		$before = $this->format_variation( $variation );

		if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
			$parent = wc_get_product( $variation->get_parent_id() );
			$variation->set_attributes( $this->normalize_variation_attributes( $args['attributes'], $parent ? $parent : $variation ) );
		}

		$error = $this->apply_fields( $variation, $args );
		if ( '' !== $error ) {
			return $this->error( $error );
		}

		$variation->save();
		\WC_Product_Variable::sync( $variation->get_parent_id() );

		$saved = wc_get_product( $variation_id );
		if ( ! $saved ) {
			return $this->error( __( 'The variation could not be read back after saving.', 'smarto-smart-mcp' ) );
		}
		$after = $this->format_variation( $saved );

		return $this->success( array(
			'variation' => $after,
			'updated'   => true,
			'receipt'   => WooCommerce_Helper::receipt( $before, $after, array_diff_key( $args, array_flip( array( 'action', 'variation_id' ) ) ) ),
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
		if ( ! $variation->delete( true ) ) {
			return $this->error( __( 'WooCommerce did not delete the variation. It was not changed.', 'smarto-smart-mcp' ) );
		}
		\WC_Product_Variable::sync( $parent_id );

		return $this->success( array(
			'deleted'     => true,
			'variation_id' => $variation_id,
		) );
	}

	/**
	 * Apply the optional fields to a product or variation before saving.
	 *
	 * @param \WC_Product          $product Product or variation.
	 * @param array<string, mixed> $args    Arguments.
	 * @return string Error message, or '' on success.
	 */
	private function apply_fields( \WC_Product $product, array $args ): string {
		$is_variation = $product->is_type( 'variation' );

		try {
			foreach ( array( 'regular_price', 'sale_price', 'weight', 'length', 'width', 'height' ) as $field ) {
				if ( isset( $args[ $field ] ) ) {
					$product->{'set_' . $field}( wc_clean( (string) $args[ $field ] ) );
				}
			}
			if ( isset( $args['description'] ) ) {
				$product->set_description( Content_Access::clean_html( (string) $args['description'] ) );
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
				$product->set_stock_status( (string) $args['stock_status'] );
			}
			if ( isset( $args['backorders'] ) ) {
				$product->set_backorders( (string) $args['backorders'] );
				// WooCommerce resets backorders to "no" on save unless stock is managed.
				if ( 'no' !== $args['backorders'] && ! $product->get_manage_stock() ) {
					$this->not_applied[] = 'backorders (needs manage_stock true)';
				}
			}
			if ( isset( $args['low_stock_amount'] ) ) {
				$product->set_low_stock_amount( (int) $args['low_stock_amount'] );
			}
			foreach ( array( 'virtual', 'downloadable' ) as $field ) {
				if ( isset( $args[ $field ] ) ) {
					$product->{'set_' . $field}( (bool) $args[ $field ] );
				}
			}
			if ( array_key_exists( 'sale_from', $args ) ) {
				$product->set_date_on_sale_from( '' === (string) $args['sale_from'] ? null : sanitize_text_field( (string) $args['sale_from'] ) );
			}
			if ( array_key_exists( 'sale_to', $args ) ) {
				$product->set_date_on_sale_to( '' === (string) $args['sale_to'] ? null : sanitize_text_field( (string) $args['sale_to'] ) . ' 23:59:59' );
			}
			if ( isset( $args['tax_status'] ) && ! $is_variation ) {
				$product->set_tax_status( (string) $args['tax_status'] );
			}
			if ( isset( $args['tax_class'] ) ) {
				$class = sanitize_title( (string) $args['tax_class'] );
				if ( '' !== $class && 'standard' !== $class && ! in_array( $class, \WC_Tax::get_tax_class_slugs(), true ) ) {
					/* translators: %s: tax class. */
					return sprintf( __( 'Tax class "%s" does not exist.', 'smarto-smart-mcp' ), $class );
				}
				$product->set_tax_class( 'standard' === $class ? '' : $class );
			}
			if ( isset( $args['shipping_class'] ) ) {
				$class_id = $this->shipping_class_id( (string) $args['shipping_class'] );
				if ( $class_id < 0 ) {
					/* translators: %s: shipping class. */
					return sprintf( __( 'Shipping class "%s" does not exist. Create it in WooCommerce > Settings > Shipping > Classes first.', 'smarto-smart-mcp' ), sanitize_text_field( (string) $args['shipping_class'] ) );
				}
				$product->set_shipping_class_id( $class_id );
			}
			if ( isset( $args['image_id'] ) ) {
				$image_id = (int) $args['image_id'];
				if ( $image_id && ! wp_attachment_is_image( $image_id ) ) {
					/* translators: %d: attachment id. */
					return sprintf( __( 'Image %d is not an image in the media library.', 'smarto-smart-mcp' ), $image_id );
				}
				$product->set_image_id( $image_id ? $image_id : '' );
			}
			if ( isset( $args['downloads'] ) && is_array( $args['downloads'] ) ) {
				$product->set_downloads( $this->downloads( $args['downloads'] ) );
			}
			if ( isset( $args['download_limit'] ) ) {
				$product->set_download_limit( (int) $args['download_limit'] );
			}
			if ( isset( $args['download_expiry'] ) ) {
				$product->set_download_expiry( (int) $args['download_expiry'] );
			}

			if ( $is_variation ) {
				if ( isset( $args['enabled'] ) ) {
					$product->set_status( $args['enabled'] ? 'publish' : 'private' );
				}
				$this->skip( $args, array( 'short_description', 'categories', 'tags', 'featured', 'sold_individually', 'reviews_allowed', 'slug', 'catalog_visibility', 'menu_order', 'purchase_note', 'upsell_ids', 'cross_sell_ids', 'gallery_image_ids', 'add_gallery_image_ids', 'remove_gallery_image_ids', 'product_url', 'button_text', 'children', 'product_attributes', 'remove_attributes', 'default_attributes', 'tax_status' ) );
				return '';
			}
			$this->skip( $args, array( 'enabled' ) );

			if ( isset( $args['short_description'] ) ) {
				$product->set_short_description( Content_Access::clean_html( (string) $args['short_description'] ) );
			}
			foreach ( array( 'categories' => 'product_cat', 'tags' => 'product_tag' ) as $field => $taxonomy ) {
				if ( isset( $args[ $field ] ) && is_array( $args[ $field ] ) ) {
					$ids = Post_Fields::term_ids( $args[ $field ], $taxonomy, wp_get_current_user() );
					if ( is_string( $ids ) ) {
						return $ids;
					}
					if ( 'categories' === $field ) {
						$product->set_category_ids( $ids );
					} else {
						$product->set_tag_ids( $ids );
					}
				}
			}
			foreach ( array( 'featured', 'sold_individually', 'reviews_allowed' ) as $field ) {
				if ( isset( $args[ $field ] ) ) {
					$product->{'set_' . $field}( (bool) $args[ $field ] );
				}
			}
			if ( isset( $args['slug'] ) ) {
				$product->set_slug( sanitize_title( (string) $args['slug'] ) );
			}
			if ( isset( $args['catalog_visibility'] ) ) {
				$product->set_catalog_visibility( (string) $args['catalog_visibility'] );
			}
			if ( isset( $args['menu_order'] ) ) {
				$product->set_menu_order( (int) $args['menu_order'] );
			}
			if ( isset( $args['purchase_note'] ) ) {
				$product->set_purchase_note( Content_Access::clean_html( (string) $args['purchase_note'] ) );
			}
			foreach ( array( 'upsell_ids', 'cross_sell_ids' ) as $field ) {
				if ( isset( $args[ $field ] ) && is_array( $args[ $field ] ) ) {
					$product->{'set_' . $field}( array_values( array_filter( array_map( 'absint', $args[ $field ] ) ) ) );
				}
			}

			$gallery_error = $this->apply_gallery( $product, $args );
			if ( '' !== $gallery_error ) {
				return $gallery_error;
			}

			if ( $product->is_type( 'external' ) ) {
				if ( isset( $args['product_url'] ) ) {
					$product->set_product_url( esc_url_raw( (string) $args['product_url'] ) );
				}
				if ( isset( $args['button_text'] ) ) {
					$product->set_button_text( sanitize_text_field( (string) $args['button_text'] ) );
				}
			} else {
				$this->skip( $args, array( 'product_url', 'button_text' ) );
			}
			if ( $product->is_type( 'grouped' ) ) {
				if ( isset( $args['children'] ) && is_array( $args['children'] ) ) {
					$product->set_children( array_values( array_filter( array_map( 'absint', $args['children'] ) ) ) );
				}
			} else {
				$this->skip( $args, array( 'children' ) );
			}
			if ( ! $product->is_type( 'variable' ) ) {
				$this->skip( $args, array( 'default_attributes' ) );
			}

			$items = isset( $args['product_attributes'] ) && is_array( $args['product_attributes'] ) ? $args['product_attributes'] : array();
			// Models often send product attributes in the variation field; accept them instead of ignoring them.
			if ( ! $items && isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
				$items = $this->attributes_from_map( $args['attributes'] );
			}
			$remove = isset( $args['remove_attributes'] ) && is_array( $args['remove_attributes'] ) ? $args['remove_attributes'] : array();
			if ( $items || $remove ) {
				$attribute_error = $this->apply_attributes( $product, $items, $remove );
				if ( '' !== $attribute_error ) {
					return $attribute_error;
				}
			}
			if ( isset( $args['default_attributes'] ) && is_array( $args['default_attributes'] ) && $product->is_type( 'variable' ) ) {
				$product->set_default_attributes( $this->normalize_variation_attributes( $args['default_attributes'], $product ) );
			}
		} catch ( \WC_Data_Exception $e ) {
			return $e->getMessage();
		}

		return '';
	}

	/**
	 * Create the variations passed with a variable product.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $args       Arguments.
	 * @return int|string Number created, or an error message.
	 */
	private function add_variations( int $product_id, array $args ) {
		if ( empty( $args['variations'] ) || ! is_array( $args['variations'] ) ) {
			return 0;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_type( 'variable' ) ) {
			$this->not_applied[] = 'variations (only for type variable)';
			return 0;
		}
		$count = 0;
		foreach ( $args['variations'] as $variation ) {
			if ( ! is_array( $variation ) ) {
				continue;
			}
			$result = $this->create_variation( array( 'parent_id' => $product_id ) + $variation );
			if ( empty( $result['success'] ) ) {
				/* translators: 1: number created, 2: error. */
				return sprintf( __( 'Created %1$d variations, then one failed: %2$s', 'smarto-smart-mcp' ), $count, (string) ( $result['error'] ?? '' ) );
			}
			++$count;
		}
		return $count;
	}

	/**
	 * Remember fields that were sent but do not apply to this product type.
	 *
	 * @param array<string, mixed> $args   Arguments.
	 * @param string[]             $fields Fields that do not apply.
	 */
	private function skip( array $args, array $fields ): void {
		foreach ( $fields as $field ) {
			if ( array_key_exists( $field, $args ) ) {
				$this->not_applied[] = $field;
			}
		}
	}

	/**
	 * Attribute items from a list of items or a name => values map.
	 *
	 * @param array<mixed> $attributes Attributes as sent.
	 * @return array<int, array<string, mixed>>
	 */
	private function attributes_from_map( array $attributes ): array {
		if ( isset( $attributes[0] ) ) {
			return array_values( array_filter( $attributes, 'is_array' ) );
		}
		$items = array();
		foreach ( $attributes as $name => $values ) {
			$items[] = array(
				'name'    => (string) $name,
				'options' => is_array( $values ) ? $values : array_map( 'trim', explode( '|', str_replace( ',', '|', (string) $values ) ) ),
			);
		}
		return $items;
	}

	/**
	 * Replace, add to or remove from the gallery.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string, mixed> $args    Arguments.
	 * @return string Error message, or ''.
	 */
	private function apply_gallery( \WC_Product $product, array $args ): string {
		$touched = false;
		$gallery = array_map( 'intval', $product->get_gallery_image_ids() );
		if ( isset( $args['gallery_image_ids'] ) && is_array( $args['gallery_image_ids'] ) ) {
			$gallery = array_map( 'absint', $args['gallery_image_ids'] );
			$touched = true;
		}
		if ( isset( $args['add_gallery_image_ids'] ) && is_array( $args['add_gallery_image_ids'] ) ) {
			$gallery = array_merge( $gallery, array_map( 'absint', $args['add_gallery_image_ids'] ) );
			$touched = true;
		}
		if ( isset( $args['remove_gallery_image_ids'] ) && is_array( $args['remove_gallery_image_ids'] ) ) {
			$gallery = array_diff( $gallery, array_map( 'absint', $args['remove_gallery_image_ids'] ) );
			$touched = true;
		}
		if ( ! $touched ) {
			return '';
		}
		$gallery = array_values( array_unique( array_filter( $gallery ) ) );
		foreach ( $gallery as $image_id ) {
			if ( ! wp_attachment_is_image( $image_id ) ) {
				/* translators: %d: attachment id. */
				return sprintf( __( 'Image %d is not an image in the media library.', 'smarto-smart-mcp' ), $image_id );
			}
		}
		$product->set_gallery_image_ids( $gallery );
		return '';
	}

	/**
	 * Set and remove attributes on the product itself. Attributes that are
	 * not named are kept as they are.
	 *
	 * @param \WC_Product                      $product Product.
	 * @param array<int, array<string, mixed>> $items   Attributes to set.
	 * @param array<int, string>               $remove  Attribute names to remove.
	 * @return string Error message, or ''.
	 */
	private function apply_attributes( \WC_Product $product, array $items, array $remove ): string {
		$attrs = $product->get_attributes();

		foreach ( $remove as $name ) {
			$key = $this->attribute_key( $attrs, (string) $name );
			if ( null === $key ) {
				/* translators: %s: attribute name. */
				return sprintf( __( 'The product has no attribute "%s".', 'smarto-smart-mcp' ), sanitize_text_field( (string) $name ) );
			}
			unset( $attrs[ $key ] );
		}

		foreach ( $items as $item ) {
			$name = is_array( $item ) ? trim( sanitize_text_field( (string) ( $item['name'] ?? '' ) ) ) : '';
			if ( '' === $name ) {
				return __( 'Every attribute needs a name.', 'smarto-smart-mcp' );
			}
			$options = array_values(
				array_filter(
					array_map( static fn( $option ) => trim( sanitize_text_field( (string) $option ) ), (array) ( $item['options'] ?? array() ) ),
					'strlen'
				)
			);

			$attr     = new \WC_Product_Attribute();
			$taxonomy = $this->global_attribute( $name );
			if ( '' !== $taxonomy ) {
				$term_ids = array();
				foreach ( $options as $option ) {
					$term = get_term_by( 'name', $option, $taxonomy );
					if ( ! $term ) {
						$term = get_term_by( 'slug', sanitize_title( $option ), $taxonomy );
					}
					if ( ! $term ) {
						$inserted = wp_insert_term( $option, $taxonomy );
						if ( is_wp_error( $inserted ) ) {
							return $inserted->get_error_message();
						}
						$term_ids[] = (int) $inserted['term_id'];
					} else {
						$term_ids[] = (int) $term->term_id;
					}
				}
				$attr->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
				$attr->set_name( $taxonomy );
				$attr->set_options( $term_ids );
				$new_key = $taxonomy;
			} else {
				$attr->set_id( 0 );
				$attr->set_name( $name );
				$attr->set_options( $options );
				$new_key = sanitize_title( $name );
			}

			$old_key  = $this->attribute_key( $attrs, $name );
			$existing = null !== $old_key ? $attrs[ $old_key ] : null;
			$attr->set_visible( isset( $item['visible'] ) ? (bool) $item['visible'] : ( $existing ? $existing->get_visible() : true ) );
			$attr->set_variation( isset( $item['variation'] ) ? (bool) $item['variation'] : ( $existing ? $existing->get_variation() : false ) );
			$attr->set_position( $existing ? $existing->get_position() : count( $attrs ) );
			if ( null !== $old_key ) {
				unset( $attrs[ $old_key ] );
			}
			$attrs[ $new_key ] = $attr;
		}

		$product->set_attributes( $attrs );
		return '';
	}

	/**
	 * Taxonomy of the global attribute with this name or label, or ''.
	 *
	 * @param string $name Attribute name, label or pa_ taxonomy.
	 */
	private function global_attribute( string $name ): string {
		$slug = wc_sanitize_taxonomy_name( (string) preg_replace( '/^pa_/i', '', $name ) );
		foreach ( wc_get_attribute_taxonomies() as $tax ) {
			if ( $tax->attribute_name === $slug || 0 === strcasecmp( (string) $tax->attribute_label, $name ) ) {
				$taxonomy = wc_attribute_taxonomy_name( $tax->attribute_name );
				return taxonomy_exists( $taxonomy ) ? $taxonomy : '';
			}
		}
		return '';
	}

	/**
	 * Key of the product attribute that matches a name, or null.
	 *
	 * @param array<string, \WC_Product_Attribute> $attrs Product attributes.
	 * @param string                               $name  Name, label or pa_ taxonomy.
	 */
	private function attribute_key( array $attrs, string $name ): ?string {
		$want  = strtolower( trim( $name ) );
		$short = sanitize_title( (string) preg_replace( '/^pa_/', '', $want ) );
		foreach ( $attrs as $key => $attr ) {
			$attr_name = strtolower( $attr->get_name() );
			if ( $want === strtolower( (string) $key )
				|| $want === $attr_name
				|| $short === sanitize_title( (string) preg_replace( '/^pa_/', '', $attr_name ) )
				|| $want === strtolower( wc_attribute_label( $attr->get_name() ) ) ) {
				return (string) $key;
			}
		}
		return null;
	}

	/**
	 * Shipping class id from a name or slug: 0 for none, -1 when not found.
	 *
	 * @param string $value Name or slug.
	 */
	private function shipping_class_id( string $value ): int {
		$value = trim( sanitize_text_field( $value ) );
		if ( '' === $value ) {
			return 0;
		}
		$term = get_term_by( 'slug', sanitize_title( $value ), 'product_shipping_class' );
		if ( ! $term ) {
			$term = get_term_by( 'name', $value, 'product_shipping_class' );
		}
		return $term ? (int) $term->term_id : -1;
	}

	/**
	 * Download objects from name and file pairs.
	 *
	 * @param array<int, mixed> $items Downloads.
	 * @return array<string, \WC_Product_Download>
	 */
	private function downloads( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			$file = is_array( $item ) ? esc_url_raw( (string) ( $item['file'] ?? '' ) ) : '';
			if ( '' === $file ) {
				continue;
			}
			$download = new \WC_Product_Download();
			$download->set_id( md5( $file ) );
			$download->set_name( sanitize_text_field( (string) ( $item['name'] ?? wp_basename( $file ) ) ) );
			$download->set_file( $file );
			$out[ $download->get_id() ] = $download;
		}
		return $out;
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
			'length'         => $variation->get_length(),
			'width'          => $variation->get_width(),
			'height'         => $variation->get_height(),
			'image_id'       => (int) $variation->get_image_id(),
			'description'    => $variation->get_description(),
			'enabled'        => 'publish' === $variation->get_status(),
			'sale_from'      => $variation->get_date_on_sale_from() ? $variation->get_date_on_sale_from()->date( 'Y-m-d' ) : '',
			'sale_to'        => $variation->get_date_on_sale_to() ? $variation->get_date_on_sale_to()->date( 'Y-m-d' ) : '',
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
			$value      = sanitize_text_field( (string) $value );
			// Taxonomy attributes store the term slug; accept the term name too.
			if ( taxonomy_exists( (string) $actual_key ) && '' !== $value ) {
				$term = get_term_by( 'slug', sanitize_title( $value ), (string) $actual_key );
				if ( ! $term ) {
					$term = get_term_by( 'name', $value, (string) $actual_key );
				}
				if ( $term ) {
					$value = $term->slug;
				}
			}
			$normalized[ $actual_key ] = $value;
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