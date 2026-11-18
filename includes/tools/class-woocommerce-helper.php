<?php
/**
 * WooCommerce helper — shared utilities for all WC tools.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

/**
 * Shared helper for WooCommerce tool operations. Provides WC detection,
 * safe access to WC classes, and data formatting across WC versions.
 */
class WooCommerce_Helper {

	/**
	 * Whether WooCommerce is active and loaded.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return function_exists( 'WC' ) && defined( 'WC_VERSION' );
	}

	/**
	 * Get the WooCommerce version.
	 *
	 * @return string
	 */
	public static function get_version(): string {
		return defined( 'WC_VERSION' ) ? WC_VERSION : '0';
	}

	/**
	 * Require WooCommerce to be active, returning an error if not.
	 *
	 * @return array|null Null if WC is active, or an error result array.
	 */
	public static function require_woocommerce(): ?array {
		if ( ! self::is_active() ) {
			return array(
				'success' => false,
				'error'   => __( 'WooCommerce is not active on this site. Install and activate WooCommerce first.', 'smarto-smart-mcp' ),
			);
		}
		return null;
	}

	/**
	 * Format a WC_Product for API response.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array<string, mixed>
	 */
	public static function format_product( \WC_Product $product ): array {
		$image_id = $product->get_image_id();
		$gallery  = $product->get_gallery_image_ids();

		$data = array(
			'id'             => $product->get_id(),
			'name'           => $product->get_name(),
			'slug'           => $product->get_slug(),
			'type'           => $product->get_type(),
			'status'         => $product->get_status(),
			'description'    => $product->get_description(),
			'short_description' => $product->get_short_description(),
			'price'          => $product->get_price(),
			'regular_price'  => $product->get_regular_price(),
			'sale_price'     => $product->get_sale_price(),
			'date_created'   => $product->get_date_created() ? $product->get_date_created()->__toString() : '',
			'date_modified'  => $product->get_date_modified() ? $product->get_date_modified()->__toString() : '',
			'sku'            => $product->get_sku(),
			'manage_stock'   => $product->get_manage_stock(),
			'stock_quantity' => $product->get_stock_quantity(),
			'stock_status'   => $product->get_stock_status(),
			'weight'         => $product->get_weight(),
			'length'         => $product->get_length(),
			'width'          => $product->get_width(),
			'height'         => $product->get_height(),
			'categories'     => self::term_list( $product->get_category_ids(), 'product_cat' ),
			'tags'           => self::term_list( $product->get_tag_ids(), 'product_tag' ),
			'image_id'       => (int) $image_id,
			'gallery_image_ids' => array_map( 'intval', $gallery ),
			'images'         => array_merge(
				$image_id ? array( wp_get_attachment_url( $image_id ) ) : array(),
				array_map( 'wp_get_attachment_url', $gallery )
			),
			'sale_from'      => $product->get_date_on_sale_from() ? $product->get_date_on_sale_from()->date( 'Y-m-d' ) : '',
			'sale_to'        => $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date( 'Y-m-d' ) : '',
			'backorders'     => $product->get_backorders(),
			'low_stock_amount' => $product->get_low_stock_amount(),
			'sold_individually' => $product->get_sold_individually(),
			'shipping_class' => $product->get_shipping_class(),
			'tax_status'     => $product->get_tax_status(),
			'tax_class'      => $product->get_tax_class(),
			'catalog_visibility' => $product->get_catalog_visibility(),
			'featured'       => $product->get_featured(),
			'virtual'        => $product->get_virtual(),
			'downloadable'   => $product->get_downloadable(),
			'reviews_allowed' => $product->get_reviews_allowed(),
			'menu_order'     => $product->get_menu_order(),
			'purchase_note'  => $product->get_purchase_note(),
			'upsell_ids'     => $product->get_upsell_ids(),
			'cross_sell_ids' => $product->get_cross_sell_ids(),
			'rating_count'   => $product->get_rating_count(),
			'average_rating' => $product->get_average_rating(),
			'total_sales'    => $product->get_total_sales(),
			'permalink'      => get_permalink( $product->get_id() ),
		);

		// Attributes (WC 3.0+).
		$attrs = array();
		foreach ( $product->get_attributes() as $name => $attr ) {
			if ( $attr instanceof \WC_Product_Attribute ) {
				$attrs[ $name ] = array(
					'name'      => $attr->get_name(),
					'label'     => wc_attribute_label( $attr->get_name() ),
					'options'   => $attr->is_taxonomy()
						? array_values( array_filter( array_map( static fn( $term ) => $term ? $term->name : '', $attr->get_terms() ? $attr->get_terms() : array() ) ) )
						: $attr->get_options(),
					'visible'   => $attr->get_visible(),
					'variation' => $attr->get_variation(),
				);
			}
		}
		$data['attributes'] = $attrs;
		if ( $product->is_type( 'variable' ) ) {
			$data['default_attributes'] = $product->get_default_attributes();
		}
		if ( $product->is_type( 'external' ) ) {
			$data['product_url'] = $product->get_product_url();
			$data['button_text'] = $product->get_button_text();
		}
		if ( $product->is_type( 'grouped' ) ) {
			$data['children'] = $product->get_children();
		}
		if ( $product->get_downloadable() ) {
			$data['downloads'] = array_values(
				array_map(
					static fn( $download ) => array(
						'name' => $download->get_name(),
						'file' => $download->get_file(),
					),
					$product->get_downloads()
				)
			);
			$data['download_limit']  = $product->get_download_limit();
			$data['download_expiry'] = $product->get_download_expiry();
		}

		// Variations (for variable products).
		if ( $product->is_type( 'variable' ) && $product->has_child() ) {
			$variations = array();
			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( $variation ) {
					$variations[] = array(
						'id'         => $variation->get_id(),
						'sku'        => $variation->get_sku(),
						'price'      => $variation->get_price(),
						'attributes' => $variation->get_attributes(),
						'stock'      => $variation->get_stock_quantity(),
					);
				}
			}
			$data['variations'] = $variations;
		}

		return $data;
	}

	/**
	 * Term ids to id and name pairs.
	 *
	 * @param int[]  $ids      Term ids.
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, array{id: int, name: string}>
	 */
	private static function term_list( array $ids, string $taxonomy ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$term = get_term( (int) $id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$out[] = array(
					'id'   => (int) $term->term_id,
					'name' => $term->name,
				);
			}
		}
		return $out;
	}

	/**
	 * Format a WC_Order for API response.
	 *
	 * @param \WC_Order $order Order object.
	 * @return array<string, mixed>
	 */
	public static function format_order( \WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$product  = $item->get_product();
			$items[] = array(
				'id'       => $item->get_id(),
				'name'     => $item->get_name(),
				'product_id' => $item->get_product_id(),
				'quantity' => $item->get_quantity(),
				'total'    => $item->get_total(),
				'sku'      => $product ? $product->get_sku() : '',
			);
		}

		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $note ) {
			$notes[] = array(
				'id'        => $note->id,
				'content'   => $note->content,
				'author'    => $note->added_by,
				'date'      => $note->date_created->__toString(),
				'customer_note' => (bool) $note->customer_note,
			);
		}

		return array(
			'id'              => $order->get_id(),
			'number'          => $order->get_order_number(),
			'status'          => $order->get_status(),
			'currency'        => $order->get_currency(),
			'date_created'    => $order->get_date_created() ? $order->get_date_created()->__toString() : '',
			'date_modified'   => $order->get_date_modified() ? $order->get_date_modified()->__toString() : '',
			'date_completed'  => $order->get_date_completed() ? $order->get_date_completed()->__toString() : '',
			'date_paid'       => $order->get_date_paid() ? $order->get_date_paid()->__toString() : '',
			'total'           => $order->get_total(),
			'subtotal'        => $order->get_subtotal(),
			'total_tax'       => $order->get_total_tax(),
			'shipping_total'  => $order->get_shipping_total(),
			'discount_total'  => $order->get_discount_total(),
			'payment_method'  => $order->get_payment_method(),
			'payment_method_title' => $order->get_payment_method_title(),
			'transaction_id'  => $order->get_transaction_id(),
			'billing'         => $order->get_address( 'billing' ),
			'shipping'        => $order->get_address( 'shipping' ),
			'customer_id'     => $order->get_customer_id(),
			'customer_note'   => $order->get_customer_note(),
			'items'           => $items,
			'notes'           => $notes,
			'coupons'         => $order->get_coupon_codes(),
			'refunds'         => $order->get_refunds(),
			'edit_url'        => $order->get_edit_order_url(),
		);
	}

	/**
	 * Format a WC_Customer for API response.
	 *
	 * @param \WC_Customer $customer Customer object.
	 * @return array<string, mixed>
	 */
	public static function format_customer( \WC_Customer $customer ): array {
		$orders = wc_get_orders( array(
			'customer' => $customer->get_id(),
			'limit'    => 5,
			'return'   => 'ids',
		) );

		return array(
			'id'            => $customer->get_id(),
			'email'         => $customer->get_email(),
			'first_name'    => $customer->get_first_name(),
			'last_name'     => $customer->get_last_name(),
			'username'      => $customer->get_username(),
			'role'          => $customer->get_role(),
			'date_created'  => $customer->get_date_created() ? $customer->get_date_created()->__toString() : '',
			'billing'       => $customer->get_billing(),
			'shipping'      => $customer->get_shipping(),
			'phone'         => $customer->get_billing_phone(),
			'is_paying_customer' => $customer->get_is_paying_customer(),
			'orders_count'  => $customer->get_order_count(),
			'total_spent'   => $customer->get_total_spent(),
			'avatar_url'    => get_avatar_url( $customer->get_email() ),
			'recent_orders' => $orders,
		);
	}

	/**
	 * Format a WC_Coupon for API response.
	 *
	 * @param \WC_Coupon $coupon Coupon object.
	 * @return array<string, mixed>
	 */
	public static function format_coupon( \WC_Coupon $coupon ): array {
		return array(
			'id'                  => $coupon->get_id(),
			'code'                => $coupon->get_code(),
			'description'         => $coupon->get_description(),
			'discount_type'       => $coupon->get_discount_type(),
			'amount'              => $coupon->get_amount(),
			'date_created'        => $coupon->get_date_created() ? $coupon->get_date_created()->__toString() : '',
			'date_expires'        => $coupon->get_date_expires() ? $coupon->get_date_expires()->__toString() : '',
			'usage_count'         => $coupon->get_usage_count(),
			'individual_use'      => $coupon->get_individual_use(),
			'minimum_amount'      => $coupon->get_minimum_amount(),
			'maximum_amount'      => $coupon->get_maximum_amount(),
			'product_ids'         => $coupon->get_product_ids(),
			'excluded_product_ids' => $coupon->get_excluded_product_ids(),
			'usage_limit'         => $coupon->get_usage_limit(),
			'usage_limit_per_user' => $coupon->get_usage_limit_per_user(),
			'limit_usage_to_x_items' => $coupon->get_limit_usage_to_x_items(),
			'free_shipping'       => $coupon->get_free_shipping(),
			'product_categories'  => $coupon->get_product_categories(),
			'excluded_categories' => $coupon->get_excluded_product_categories(),
			'exclude_sale_items'  => $coupon->get_exclude_sale_items(),
			'email_restrictions'  => $coupon->get_email_restrictions(),
			'product_categories'  => self::term_list( $coupon->get_product_categories(), 'product_cat' ),
			'excluded_product_categories' => self::term_list( $coupon->get_excluded_product_categories(), 'product_cat' ),
			'limit_usage_to_x_items' => $coupon->get_limit_usage_to_x_items(),
			'used_by'             => $coupon->get_used_by(),
		);
	}

	/**
	 * Sanitize a list of IDs from arguments.
	 *
	 * @param mixed $raw Raw input.
	 * @return array<int>
	 */
	public static function sanitize_ids( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return array_map( 'intval', $raw );
	}
}