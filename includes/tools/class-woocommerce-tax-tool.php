<?php
/**
 * WooCommerce tax — tax classes and tax rates.
 *
 * @package SmartMCP
 */

namespace SmartMCP\Tools;

use WP_User;

/**
 * Manage WooCommerce tax classes and tax rates.
 */
class WooCommerce_Tax_Tool extends Abstract_Tool {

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
		return 'woocommerce_tax';
	}

	/**
	 * Tool description.
	 */
	public function get_description(): string {
		return __( 'Manage WooCommerce tax: list/create/delete tax classes, and CRUD tax rates.', 'smarto-smart-mcp' );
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
				'action'       => array(
					'type'        => 'string',
					'enum'        => array( 'list_classes', 'create_class', 'delete_class', 'list_rates', 'get_rate', 'create_rate', 'update_rate', 'delete_rate' ),
					'description' => __( 'Operation to perform.', 'smarto-smart-mcp' ),
				),
				'id'           => array(
					'type'        => 'integer',
					'description' => __( 'Tax rate ID (required for get, update, delete).', 'smarto-smart-mcp' ),
				),
				'name'         => array(
					'type'        => 'string',
					'description' => __( 'Tax class name (create_class) or tax rate name (create_rate).', 'smarto-smart-mcp' ),
				),
				'slug'         => array(
					'type'        => 'string',
					'description' => __( 'Tax class slug (sanitized automatically if empty).', 'smarto-smart-mcp' ),
				),
				'rate'         => array(
					'type'        => 'string',
					'description' => __( 'Tax rate percentage (e.g. "20.0000").', 'smarto-smart-mcp' ),
				),
				'class'        => array(
					'type'        => 'string',
					'description' => __( 'Tax class slug (e.g. "standard", "reduced-rate"). Default: "standard".', 'smarto-smart-mcp' ),
				),
				'country'      => array(
					'type'        => 'string',
					'description' => __( 'Country code (e.g. "US", "GB").', 'smarto-smart-mcp' ),
				),
				'state'        => array(
					'type'        => 'string',
					'description' => __( 'State code (e.g. "CA", "*" for all).', 'smarto-smart-mcp' ),
				),
				'city'         => array(
					'type'        => 'string',
					'description' => __( 'City name.', 'smarto-smart-mcp' ),
				),
				'postcode'     => array(
					'type'        => 'string',
					'description' => __( 'Postcode/ZIP.', 'smarto-smart-mcp' ),
				),
				'priority'     => array(
					'type'        => 'integer',
					'description' => __( 'Tax rate priority.', 'smarto-smart-mcp' ),
				),
				'compound'     => array(
					'type'        => 'boolean',
					'description' => __( 'Whether this is a compound tax rate.', 'smarto-smart-mcp' ),
				),
				'shipping'     => array(
					'type'        => 'boolean',
					'description' => __( 'Whether tax is applied to shipping.', 'smarto-smart-mcp' ),
				),
				'order'        => array(
					'type'        => 'integer',
					'description' => __( 'Sort order.', 'smarto-smart-mcp' ),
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
			'list_classes' => $this->list_classes(),
			'create_class' => $this->create_class( $arguments ),
			'delete_class' => $this->delete_class( $arguments ),
			'list_rates'   => $this->list_rates( $arguments ),
			'get_rate'     => $this->get_rate( $arguments ),
			'create_rate'  => $this->create_rate( $arguments ),
			'update_rate'  => $this->update_rate( $arguments ),
			'delete_rate'  => $this->delete_rate( $arguments ),
			default        => $this->error( __( 'Invalid action.', 'smarto-smart-mcp' ) ),
		};
	}

	/**
	 * List tax classes.
	 *
	 * @return array<string, mixed>
	 */
	private function list_classes(): array {
		$classes = \WC_Tax::get_tax_classes();
		$data    = array();

		// Standard class is always first.
		$data[] = array(
			'slug' => 'standard',
			'name' => __( 'Standard Rate', 'smarto-smart-mcp' ),
		);

		foreach ( $classes as $class ) {
			$slug = sanitize_title( $class );
			$data[] = array(
				'slug' => $slug,
				'name' => $class,
			);
		}

		return $this->success( array(
			'classes' => $data,
			'count'   => count( $data ),
		) );
	}

	/**
	 * Create a tax class.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_class( array $args ): array {
		$name = sanitize_text_field( (string) ( $args['name'] ?? '' ) );
		if ( '' === $name ) {
			return $this->error( __( 'Tax class name is required.', 'smarto-smart-mcp' ) );
		}

		$slug = isset( $args['slug'] ) ? sanitize_title( (string) $args['slug'] ) : sanitize_title( $name );

		// Check if already exists.
		$existing = \WC_Tax::get_tax_classes();
		foreach ( $existing as $class ) {
			if ( sanitize_title( $class ) === $slug ) {
				return $this->error( __( 'A tax class with this slug already exists.', 'smarto-smart-mcp' ) );
			}
		}

		\WC_Tax::create_tax_class( $name, $slug );

		return $this->success( array(
			'created'  => true,
			'class'    => array( 'slug' => $slug, 'name' => $name ),
		) );
	}

	/**
	 * Delete a tax class.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_class( array $args ): array {
		$slug = sanitize_title( (string) ( $args['slug'] ?? $args['name'] ?? '' ) );
		if ( '' === $slug || 'standard' === $slug ) {
			return $this->error( __( 'Cannot delete the standard tax class.', 'smarto-smart-mcp' ) );
		}

		\WC_Tax::delete_tax_class_by( 'slug', $slug );

		return $this->success( array(
			'deleted'  => true,
			'slug'     => $slug,
		) );
	}

	/**
	 * List tax rates.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function list_rates( array $args ): array {
		$class  = isset( $args['class'] ) ? sanitize_text_field( (string) $args['class'] ) : '';
		$limit  = max( 1, min( (int) ( $args['limit'] ?? 100 ), 200 ) );
		$offset = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $limit;

		// WooCommerce's own API instead of a direct query. '' is the standard class.
		if ( '' === $class ) {
			$classes = array_merge( array( '' ), \WC_Tax::get_tax_class_slugs() );
		} else {
			$classes = array( 'standard' === $class ? '' : $class );
		}

		$rates = array();
		foreach ( $classes as $slug ) {
			foreach ( \WC_Tax::get_rates_for_tax_class( $slug ) as $rate ) {
				$rates[] = $rate;
			}
		}
		usort(
			$rates,
			static function ( $a, $b ) {
				return (int) $a->tax_rate_order <=> (int) $b->tax_rate_order;
			}
		);

		$data = array();
		foreach ( array_slice( $rates, $offset, $limit ) as $rate ) {
			$data[] = $this->format_rate( $rate );
		}

		return $this->success( array(
			'rates' => $data,
			'count' => count( $data ),
			'total' => count( $rates ),
		) );
	}

	/**
	 * Get a single tax rate.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function get_rate( array $args ): array {
		global $wpdb;
		$id   = (int) ( $args['id'] ?? 0 );
		$rate = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT * FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate_id = %d",
			$id
		) );

		if ( ! $rate ) {
			return $this->error( __( 'Tax rate not found.', 'smarto-smart-mcp' ) );
		}

		return $this->success( array(
			'rate' => $this->format_rate( $rate ),
		) );
	}

	/**
	 * Create a tax rate.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function create_rate( array $args ): array {
		$rate       = (string) ( $args['rate'] ?? '' );
		$rate_name  = sanitize_text_field( (string) ( $args['name'] ?? '' ) );

		if ( '' === $rate ) {
			return $this->error( __( 'Tax rate percentage is required.', 'smarto-smart-mcp' ) );
		}

		$data = array(
			'tax_rate_country'  => isset( $args['country'] ) ? sanitize_text_field( (string) $args['country'] ) : '',
			'tax_rate_state'    => isset( $args['state'] ) ? sanitize_text_field( (string) $args['state'] ) : '*',
			'tax_rate'          => (string) $args['rate'],
			'tax_rate_name'     => $rate_name,
			'tax_rate_priority' => isset( $args['priority'] ) ? (int) $args['priority'] : 1,
			'tax_rate_compound' => ! empty( $args['compound'] ),
			'tax_rate_shipping' => ! empty( $args['shipping'] ),
			'tax_rate_order'    => isset( $args['order'] ) ? (int) $args['order'] : 0,
			'tax_rate_class'    => isset( $args['class'] ) && 'standard' !== $args['class'] ? sanitize_title( (string) $args['class'] ) : '',
		);

		$rate_id = \WC_Tax::_insert_tax_rate( $data );

		// Postcode and city.
		if ( isset( $args['postcode'] ) ) {
			$postcodes = explode( ',', (string) $args['postcode'] );
			foreach ( $postcodes as $pc ) {
				\WC_Tax::_insert_tax_rate_postcode( $rate_id, trim( $pc ) );
			}
		}
		if ( isset( $args['city'] ) ) {
			$cities = explode( ',', (string) $args['city'] );
			foreach ( $cities as $c ) {
				\WC_Tax::_insert_tax_rate_city( $rate_id, trim( $c ) );
			}
		}

		return $this->success( array(
			'created' => true,
			'id'      => $rate_id,
		) );
	}

	/**
	 * Update a tax rate.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function update_rate( array $args ): array {
		global $wpdb;
		$id = (int) ( $args['id'] ?? 0 );

		$existing = $wpdb->get_row( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT * FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate_id = %d",
			$id
		) );

		if ( ! $existing ) {
			return $this->error( __( 'Tax rate not found.', 'smarto-smart-mcp' ) );
		}

		$update = array();
		if ( isset( $args['rate'] ) ) { $update['tax_rate'] = (string) $args['rate']; }
		if ( isset( $args['name'] ) ) { $update['tax_rate_name'] = sanitize_text_field( (string) $args['name'] ); }
		if ( isset( $args['country'] ) ) { $update['tax_rate_country'] = sanitize_text_field( (string) $args['country'] ); }
		if ( isset( $args['state'] ) ) { $update['tax_rate_state'] = sanitize_text_field( (string) $args['state'] ); }
		if ( isset( $args['priority'] ) ) { $update['tax_rate_priority'] = (int) $args['priority']; }
		if ( isset( $args['compound'] ) ) { $update['tax_rate_compound'] = (int) (bool) $args['compound']; }
		if ( isset( $args['shipping'] ) ) { $update['tax_rate_shipping'] = (int) (bool) $args['shipping']; }
		if ( isset( $args['order'] ) ) { $update['tax_rate_order'] = (int) $args['order']; }
		if ( isset( $args['class'] ) ) { $update['tax_rate_class'] = sanitize_title( (string) $args['class'] ); }

		if ( ! empty( $update ) ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prefix . 'woocommerce_tax_rates',
				$update,
				array( 'tax_rate_id' => $id )
			);
		}

		return $this->success( array(
			'updated' => true,
			'id'      => $id,
		) );
	}

	/**
	 * Delete a tax rate.
	 *
	 * @param array $args Arguments.
	 * @return array<string, mixed>
	 */
	private function delete_rate( array $args ): array {
		global $wpdb;
		$id = (int) ( $args['id'] ?? 0 );

		$wpdb->delete( $wpdb->prefix . 'woocommerce_tax_rates', array( 'tax_rate_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $wpdb->prefix . 'woocommerce_tax_rate_locations', array( 'tax_rate_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $this->success( array(
			'deleted' => true,
			'id'      => $id,
		) );
	}

	/**
	 * Format a tax rate row for response.
	 *
	 * @param object $rate Database row.
	 * @return array
	 */
	private function format_rate( $rate ): array {
		global $wpdb;

		$postcodes = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT location_code FROM {$wpdb->prefix}woocommerce_tax_rate_locations WHERE tax_rate_id = %d AND location_type = 'postcode'",
			$rate->tax_rate_id
		) );

		$cities = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT location_code FROM {$wpdb->prefix}woocommerce_tax_rate_locations WHERE tax_rate_id = %d AND location_type = 'city'",
			$rate->tax_rate_id
		) );

		return array(
			'id'        => (int) $rate->tax_rate_id,
			'country'   => $rate->tax_rate_country,
			'state'     => $rate->tax_rate_state,
			'rate'      => $rate->tax_rate,
			'name'      => $rate->tax_rate_name,
			'priority'  => (int) $rate->tax_rate_priority,
			'compound'  => (bool) $rate->tax_rate_compound,
			'shipping'  => (bool) $rate->tax_rate_shipping,
			'order'     => (int) $rate->tax_rate_order,
			'class'     => '' === $rate->tax_rate_class ? 'standard' : $rate->tax_rate_class,
			'postcodes' => $postcodes,
			'cities'    => $cities,
		);
	}
}