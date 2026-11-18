<?php
/**
 * Manage WooCommerce coupons — list, search, get, create, update, delete.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * List, search, get, create, update, and delete WooCommerce coupons.
 */
class WooCommerce_Coupon_Tool extends Abstract_Tool {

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
		return 'woocommerce_coupon';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce coupons: list, search, get, create, update, delete.', 'smarto-smart-mcp' );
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
				'action'        => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'search', 'get', 'create', 'update', 'delete' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'id'            => array(
					'type'        => 'integer',
					'description' => __( 'Coupon ID (required for get, update, delete).', 'smarto-smart-mcp' ),
				),
				'search'        => array(
					'type'        => 'string',
					'description' => __( 'Search by coupon code.', 'smarto-smart-mcp' ),
				),
				'limit'         => array(
					'type'        => 'integer',
					'description' => __( 'Max results (default 20, max 100).', 'smarto-smart-mcp' ),
				),
				'page'          => array(
					'type'        => 'integer',
					'description' => __( 'Page number.', 'smarto-smart-mcp' ),
				),
				'code'          => array(
					'type'        => 'string',
					'description' => __( 'Coupon code (create/update).', 'smarto-smart-mcp' ),
				),
				'description'   => array(
					'type'        => 'string',
					'description' => __( 'Coupon description.', 'smarto-smart-mcp' ),
				),
				'discount_type' => array(
					'type'        => 'string',
					'enum'        => array( 'percent', 'fixed_cart', 'fixed_product' ),
					'description' => __( 'Discount type.', 'smarto-smart-mcp' ),
				),
				'amount'        => array(
					'type'        => 'string',
					'description' => __( 'Discount amount.', 'smarto-smart-mcp' ),
				),
				'expiry_date'   => array(
					'type'        => 'string',
					'description' => __( 'Expiry date (YYYY-MM-DD).', 'smarto-smart-mcp' ),
				),
				'minimum_amount' => array(
					'type'        => 'string',
					'description' => __( 'Minimum order amount.', 'smarto-smart-mcp' ),
				),
				'maximum_amount' => array(
					'type'        => 'string',
					'description' => __( 'Maximum order amount.', 'smarto-smart-mcp' ),
				),
				'individual_use' => array(
					'type'        => 'boolean',
					'description' => __( 'Individual use only.', 'smarto-smart-mcp' ),
				),
				'exclude_sale_items' => array(
					'type'        => 'boolean',
					'description' => __( 'Exclude sale items.', 'smarto-smart-mcp' ),
				),
				'free_shipping' => array(
					'type'        => 'boolean',
					'description' => __( 'Allow free shipping.', 'smarto-smart-mcp' ),
				),
				'usage_limit'   => array(
					'type'        => 'integer',
					'description' => __( 'Usage limit.', 'smarto-smart-mcp' ),
				),
				'usage_limit_per_user' => array(
					'type'        => 'integer',
					'description' => __( 'Usage limit per user.', 'smarto-smart-mcp' ),
				),
				'product_ids'   => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Product IDs the coupon applies to.', 'smarto-smart-mcp' ),
				),
				'product_categories' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Product category names or ids the coupon is limited to.', 'smarto-smart-mcp' ),
				),
				'excluded_product_categories' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Product category names or ids the coupon does not apply to.', 'smarto-smart-mcp' ),
				),
				'email_restrictions' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => __( 'Only these customer emails may use the coupon (wildcards like *@company.com allowed).', 'smarto-smart-mcp' ),
				),
				'limit_usage_to_x_items' => array(
					'type'        => 'integer',
					'description' => __( 'Apply the discount to at most this many items.', 'smarto-smart-mcp' ),
				),
				'excluded_product_ids' => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Product IDs excluded.', 'smarto-smart-mcp' ),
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

		// Models often give the code instead of the id.
		if ( empty( $arguments['id'] ) && ! empty( $arguments['code'] ) && in_array( $action, array( 'get', 'update', 'delete' ), true ) ) {
			$arguments['id'] = wc_get_coupon_id_by_code( (string) $arguments['code'] );
			unset( $arguments['code'] );
		}

		return match ( $action ) {
			'list'   => $this->list_coupons( $arguments ),
			'search' => $this->search_coupons( $arguments ),
			'get'    => $this->get_coupon( $arguments ),
			'create' => $this->create_coupon( $arguments ),
			'update' => $this->update_coupon( $arguments ),
			'delete' => $this->delete_coupon( $arguments ),
			default  => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List coupons.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_coupons( array $args ): array {
		$query_args = array(
			'post_type'      => 'shop_coupon',
			'posts_per_page' => min( (int) ( $args['limit'] ?? 20 ), 100 ),
			'paged'          => max( 1, (int) ( $args['page'] ?? 1 ) ),
			'post_status'    => 'publish',
		);

		$query  = new \WP_Query( $query_args );
		$coupons = array();

		foreach ( $query->posts as $post ) {
			$coupon = new \WC_Coupon( $post->ID );
			if ( $coupon->get_id() ) {
				$coupons[] = WooCommerce_Helper::format_coupon( $coupon );
			}
		}

		return $this->success( array(
			'coupons' => $coupons,
			'total'   => (int) $query->found_posts,
			'page'    => max( 1, (int) ( $args['page'] ?? 1 ) ),
		) );
	}

	/**
	 * Search coupons by code.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function search_coupons( array $args ): array {
		$term  = sanitize_text_field( (string) ( $args['search'] ?? '' ) );
		$limit = min( (int) ( $args['limit'] ?? 20 ), 100 );

		$query = new \WP_Query( array(
			'post_type'      => 'shop_coupon',
			'posts_per_page' => $limit,
			's'              => $term,
			'post_status'    => 'publish',
		) );

		$coupons = array();
		foreach ( $query->posts as $post ) {
			$coupon = new \WC_Coupon( $post->ID );
			if ( $coupon->get_id() ) {
				$coupons[] = WooCommerce_Helper::format_coupon( $coupon );
			}
		}

		return $this->success( array(
			'coupons' => $coupons,
			'search'  => $term,
			'count'   => count( $coupons ),
		) );
	}

	/**
	 * Get a single coupon.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_coupon( array $args ): array {
		$id     = (int) ( $args['id'] ?? 0 );
		$coupon = new \WC_Coupon( $id );

		if ( ! $coupon->get_id() ) {
			return $this->error( __( 'Coupon not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'coupon' => WooCommerce_Helper::format_coupon( $coupon ),
		) );
	}

	/**
	 * Create a coupon.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_coupon( array $args ): array {
		$code = isset( $args['code'] ) ? sanitize_text_field( (string) $args['code'] ) : '';

		if ( '' === $code ) {
			return $this->error( __( 'Coupon code is required.', 'smarto-smart-mcp' ) );
		}

		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );

		if ( isset( $args['description'] ) ) {
			$coupon->set_description( sanitize_textarea_field( (string) $args['description'] ) );
		}
		if ( isset( $args['discount_type'] ) ) {
			$coupon->set_discount_type( $args['discount_type'] );
		}
		if ( isset( $args['amount'] ) ) {
			$coupon->set_amount( (string) $args['amount'] );
		}
		if ( isset( $args['expiry_date'] ) ) {
			$coupon->set_date_expires( strtotime( (string) $args['expiry_date'] ) );
		}
		if ( isset( $args['minimum_amount'] ) ) {
			$coupon->set_minimum_amount( (string) $args['minimum_amount'] );
		}
		if ( isset( $args['maximum_amount'] ) ) {
			$coupon->set_maximum_amount( (string) $args['maximum_amount'] );
		}
		if ( isset( $args['individual_use'] ) ) {
			$coupon->set_individual_use( (bool) $args['individual_use'] );
		}
		if ( isset( $args['exclude_sale_items'] ) ) {
			$coupon->set_exclude_sale_items( (bool) $args['exclude_sale_items'] );
		}
		if ( isset( $args['free_shipping'] ) ) {
			$coupon->set_free_shipping( (bool) $args['free_shipping'] );
		}
		if ( isset( $args['usage_limit'] ) ) {
			$coupon->set_usage_limit( (int) $args['usage_limit'] );
		}
		if ( isset( $args['usage_limit_per_user'] ) ) {
			$coupon->set_usage_limit_per_user( (int) $args['usage_limit_per_user'] );
		}
		if ( isset( $args['product_ids'] ) && is_array( $args['product_ids'] ) ) {
			$coupon->set_product_ids( WooCommerce_Helper::sanitize_ids( $args['product_ids'] ) );
		}
		if ( isset( $args['excluded_product_ids'] ) && is_array( $args['excluded_product_ids'] ) ) {
			$coupon->set_excluded_product_ids( WooCommerce_Helper::sanitize_ids( $args['excluded_product_ids'] ) );
		}

		$extra_error = $this->apply_extra( $coupon, $args );
		if ( '' !== $extra_error ) {
			return $this->error( $extra_error );
		}

		$coupon_id = $coupon->save();

		if ( ! $coupon_id ) {
			return $this->error( __( 'Failed to create coupon.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'coupon'  => WooCommerce_Helper::format_coupon( new \WC_Coupon( $coupon_id ) ),
			'created' => true,
		) );
	}

	/**
	 * Update a coupon.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_coupon( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		if ( ! $id ) {
			return $this->error( __( 'Coupon ID is required.', 'smarto-smart-mcp' ) );
		}

		$coupon = new \WC_Coupon( $id );

		if ( ! $coupon->get_id() ) {
			return $this->error( __( 'Coupon not found.', 'smarto-smart-mcp' ) );
		}

		$updatable = array( 'description', 'discount_type', 'amount', 'minimum_amount', 'maximum_amount', 'expiry_date' );
		$boolean   = array( 'individual_use', 'exclude_sale_items', 'free_shipping' );
		$integer   = array( 'usage_limit', 'usage_limit_per_user' );
		$arrays    = array( 'product_ids', 'excluded_product_ids' );

		foreach ( $updatable as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$setter = 'set_' . $key;
				$value  = 'expiry_date' === $key ? strtotime( (string) $args[ $key ] ) : (string) $args[ $key ];
				$coupon->$setter( $value );
			}
		}

		foreach ( $boolean as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$setter = 'set_' . $key;
				$coupon->$setter( (bool) $args[ $key ] );
			}
		}

		foreach ( $integer as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$setter = 'set_' . $key;
				$coupon->$setter( (int) $args[ $key ] );
			}
		}

		foreach ( $arrays as $key ) {
			if ( isset( $args[ $key ] ) && is_array( $args[ $key ] ) ) {
				$setter = 'set_' . $key;
				$coupon->$setter( WooCommerce_Helper::sanitize_ids( $args[ $key ] ) );
			}
		}

		$extra_error = $this->apply_extra( $coupon, $args );
		if ( '' !== $extra_error ) {
			return $this->error( $extra_error );
		}

		$coupon->save();

		return $this->success( array(
			'coupon'  => WooCommerce_Helper::format_coupon( new \WC_Coupon( $id ) ),
			'updated' => true,
		) );
	}

	/**
	 * Category limits, allowed emails and the item limit.
	 *
	 * @param \WC_Coupon           $coupon Coupon.
	 * @param array<string, mixed> $args   Arguments.
	 * @return string Error message, or ''.
	 */
	private function apply_extra( \WC_Coupon $coupon, array $args ): string {
		foreach ( array( 'product_categories', 'excluded_product_categories' ) as $field ) {
			if ( ! isset( $args[ $field ] ) || ! is_array( $args[ $field ] ) ) {
				continue;
			}
			$ids = array();
			foreach ( $args[ $field ] as $ref ) {
				$ref  = trim( (string) $ref );
				$term = ctype_digit( $ref ) ? get_term( (int) $ref, 'product_cat' ) : get_term_by( 'name', $ref, 'product_cat' );
				if ( ! $term || is_wp_error( $term ) ) {
					$term = get_term_by( 'slug', sanitize_title( $ref ), 'product_cat' );
				}
				if ( ! $term || is_wp_error( $term ) ) {
					/* translators: %s: category. */
					return sprintf( __( 'Product category "%s" does not exist.', 'smarto-smart-mcp' ), sanitize_text_field( $ref ) );
				}
				$ids[] = (int) $term->term_id;
			}
			$setter = 'set_' . $field;
			$coupon->$setter( $ids );
		}
		if ( isset( $args['email_restrictions'] ) ) {
			$emails = is_array( $args['email_restrictions'] ) ? $args['email_restrictions'] : preg_split( '/[\s,;]+/', (string) $args['email_restrictions'] );
			// "@example.com" means everyone at that domain.
			$emails = array_map( static fn( $e ) => 0 === strpos( trim( (string) $e ), '@' ) ? '*' . trim( (string) $e ) : trim( (string) $e ), (array) $emails );
			$coupon->set_email_restrictions( array_values( array_filter( array_map( static fn( $e ) => strtolower( sanitize_text_field( $e ) ), $emails ) ) ) );
		}
		if ( isset( $args['limit_usage_to_x_items'] ) ) {
			$coupon->set_limit_usage_to_x_items( max( 0, (int) $args['limit_usage_to_x_items'] ) ?: null );
		}
		return '';
	}

	/**
	 * Delete a coupon.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_coupon( array $args ): array {
		$id = (int) ( $args['id'] ?? 0 );

		if ( ! $id ) {
			return $this->error( __( 'Coupon ID is required.', 'smarto-smart-mcp' ) );
		}

		$coupon = new \WC_Coupon( $id );

		if ( ! $coupon->get_id() ) {
			return $this->error( __( 'Coupon not found.', 'smarto-smart-mcp' ) );
		}

		$coupon->delete( true );

		return $this->success( array(
			'deleted' => true,
			'id'      => $id,
		) );
	}
}